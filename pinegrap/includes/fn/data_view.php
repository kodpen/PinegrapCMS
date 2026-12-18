<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A Data table shown on a site page: the description a page keeps (the
 * Design Canvas data layer's, with the columns of a table and a filter), the
 * site reader that hands a visitor only what the table's site access opens,
 * and the drawing as an SVG chart or an HTML table.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: data_view.
//
// The description holds no rows and writes nothing. A read goes through
// pg_data_site_may() for 'view' and hands out only the columns that the
// table's site_rules.columns open, whose kind the site may read, and that
// the description names; every other cell, column name or filter on a
// closed column stays on the server. The chart is the data layer's marks
// (includes/fn/image_draw_data.php) written as SVG text in the page's own
// font; no picture file is made.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw_data.php');

// The most columns a table view shows.
const PG_DATA_VIEW_COLUMNS_MAX = 12;

// The most conditions of a view's filter.
const PG_DATA_VIEW_WHERE_MAX = 3;

// The most rows a table view shows.
const PG_DATA_VIEW_TABLE_ROWS = 100;

// The box a chart is laid out in; the SVG scales to its place.
const PG_DATA_VIEW_CHART_W = 800;
const PG_DATA_VIEW_CHART_H = 450;

/**
 * Load the Data tables' functions (they live with the Workspace module,
 * which holds functions only).
 */
function pg_data_view_load()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
}

/**
 * A description checked and filled with its defaults: the data layer's
 * (pg_image_draw_data_check()) and two fields more, columns (a table's
 * columns in order, 12 at most) and where (a filter of 3 conditions at
 * most, all of which must hold). A table without a label takes its first
 * column as the label. limit is up to 50 labels for a chart, 100 rows for a
 * table; 0 is the kind's own cap. Pure but for loading the filter's reader.
 *
 * @param mixed $cfg the widget's stored description, decoded as arrays
 * @return array ok, data; or ok false, error (a data layer's code,
 *               data_view_columns, data_view_where)
 */
function pg_data_view_check($cfg)
{
    $fail = function ($code) {
        return array('ok' => false, 'error' => $code);
    };

    if (!is_array($cfg) || (($cfg !== array()) && (array_keys($cfg) === range(0, count($cfg) - 1)))) {
        return $fail('data_table');
    }

    $columns = array_key_exists('columns', $cfg) ? $cfg['columns'] : array();
    $where = array_key_exists('where', $cfg) ? $cfg['where'] : array();
    $limit = array_key_exists('limit', $cfg) ? $cfg['limit'] : 0;
    $layer = $cfg;
    unset($layer['columns'], $layer['where']);
    $layer['limit'] = 0;

    $ids = array();

    if (!pg_image_draw_data_list($columns) || (count($columns) > PG_DATA_VIEW_COLUMNS_MAX)) {
        $ids = null;
    } else {
        foreach ($columns as $id) {
            if (!pg_image_draw_data_column_id($id) || !ctype_digit((string) (is_string($id) ? $id : pg_image_draw_data_js_number($id)))) {
                $ids = null;
                break;
            }

            $id = is_string($id) ? $id : pg_image_draw_data_js_number($id);

            if (!in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
    }

    if ($ids === null) {
        return $fail('data_view_columns');
    }

    if ((($layer['show'] ?? '') === 'table') && !array_key_exists('label', $layer) && $ids) {
        $layer['label'] = $ids[0];
    }

    $checked = pg_image_draw_data_check($layer);

    if (!$checked['ok']) {
        return $checked;
    }

    $d = $checked['data'];
    $d['columns'] = $ids;
    $top = ($d['show'] === 'table') ? PG_DATA_VIEW_TABLE_ROWS : pg_image_draw_data_max()['tableRows'];

    if (!is_int($limit) || ($limit < 0) || ($limit > $top)) {
        return $fail('data_limit');
    }

    $d['limit'] = $limit;

    pg_data_view_load();
    $conditions = ws_wtable_where_list($where);

    if (!is_array($conditions) || (count($conditions) > PG_DATA_VIEW_WHERE_MAX)) {
        return $fail('data_view_where');
    }

    foreach ($conditions as $condition) {
        if (($condition['column'] <= 0) || ($condition['op'] === '')) {
            return $fail('data_view_where');
        }
    }

    $d['where'] = $conditions;

    return array('ok' => true, 'data' => $d);
}

/**
 * The column ids a checked description shows, in order: a table's columns
 * (or its label and values when it names none), a chart's label and
 * values. Pure.
 *
 * @param array $d pg_data_view_check()'s data
 * @return string[]
 */
function pg_data_view_shown($d)
{
    $ids = (($d['show'] === 'table') && $d['columns']) ? $d['columns'] : array_merge(array($d['label']), $d['values']);

    return array_values(array_unique(array_map('strval', $ids)));
}

/**
 * The columns of a table the site may read: named in its rules' columns and
 * of a kind the site reads (pg_data_site_open_kinds()). Pure.
 *
 * @param array $table   ws_wtables row
 * @param array $columns column id => column (ws_wtable_columns())
 * @return string[] column ids
 */
function pg_data_view_open_ids($table, $columns)
{
    $rules = pg_data_site_rules_read(is_array($table) ? ($table['site_rules'] ?? null) : null);
    $open = array();

    foreach ($rules['columns'] as $id) {
        $id = (string) $id;

        if (isset($columns[$id]) && in_array((string) ($columns[$id]['type'] ?? ''), pg_data_site_open_kinds(), true)) {
            $open[] = $id;
        }
    }

    return $open;
}

/**
 * The reader of the database: a table's named people for an action, its
 * columns, its rows as read (formulas worked out). A site visitor never
 * reads through a team reader's rights: what may be shown is decided by
 * pg_data_view_rows().
 *
 * @return array people, columns, rows (callables)
 */
function pg_data_view_reader()
{
    return array(
        'people' => function ($table_id, $action) {
            $number = pg_data_site_actions()[$action] ?? 0;

            return array_map('intval', (array) db_values("SELECT user_id FROM ws_wtable_site_people
                WHERE table_id = '" . (int) $table_id . "' AND action = '" . (int) $number . "'"));
        },
        'columns' => function ($table_id) {
            pg_data_view_load();

            return ws_wtable_columns((int) $table_id);
        },
        'rows' => function ($table_id, $columns) {
            pg_data_view_load();

            return ws_wtable_rows((int) $table_id, $columns);
        },
    );
}

/**
 * The ws_wtables row a description names, with its site access; null when
 * Data is off, the step that brings site access has not run, or the table
 * is not there.
 *
 * @param int $table_id
 * @return array|null
 */
function pg_data_view_table($table_id)
{
    if (((int) $table_id <= 0) || !pg_data_enabled() || !pg_data_site_ready()) {
        return null;
    }

    pg_data_view_load();
    $bin = ws_wtable_bin_ready() ? ', deleted_at' : '';
    $row = db_item("SELECT id, name, site_view, site_add, site_update, site_delete, site_rules" . $bin . "
        FROM ws_wtables WHERE id = '" . (int) $table_id . "'");

    return is_array($row) ? $row : null;
}

/**
 * A table's rows as a site visitor may see them under a description:
 * refused unless pg_data_site_may() lets them view, and then only the
 * columns both the rules open and the description shows, the filter over
 * open columns alone (a condition on another holds for no row), cells as
 * a data layer shapes them (ws_canvas_data_cell()). A table view is sorted
 * and cut here; a chart's rows go to pg_image_draw_data_series().
 *
 * @param array|null $table   pg_data_view_table()
 * @param mixed      $cfg     the stored description
 * @param int        $user_id the signed-in account, 0 when signed out
 * @param array|null $reader  pg_data_view_reader() (tests give their own)
 * @param bool       $designing drawn on the canvas for a person who reads
 *                              the table in the Workspace: the View level
 *                              (above Nobody) is not asked of $user_id;
 *                              the open columns still are
 * @return array state ('' shown; gone, description, closed, refused), data
 *               (the checked description), name, columns {id: {name, type,
 *               a money column's decimals}},
 *               rows [{cells}], cut, level (the View level), people (a
 *               refused view's named people)
 */
function pg_data_view_rows($table, $cfg, $user_id, $reader = null, $designing = false)
{
    $out = array('state' => '', 'data' => null, 'name' => '', 'columns' => array(), 'rows' => array(), 'cut' => 0, 'level' => 0, 'people' => array());
    $state = function ($state) use ($out) {
        return array('state' => $state) + $out;
    };

    if (!is_array($table) || ((int) ($table['id'] ?? 0) <= 0) || ((int) ($table['deleted_at'] ?? 0) > 0)) {
        return $state('gone');
    }

    $checked = pg_data_view_check($cfg);

    if (!$checked['ok']) {
        return $state('description');
    }

    $d = $checked['data'];

    if ($d['table'] !== (int) $table['id']) {
        return $state('gone');
    }

    $level = pg_data_site_level($table, 'view');
    $out['level'] = $level;

    if ($level === PG_DATA_SITE_NOBODY) {
        return array('level' => $level) + $state('closed');
    }

    $reader = is_array($reader) ? $reader : pg_data_view_reader();
    $people = (!$designing && ($level === PG_DATA_SITE_NAMED)) ? (array) $reader['people']((int) $table['id'], 'view') : array();

    if (!$designing && !pg_data_site_may($table, 'view', $user_id, $people)) {
        return array('people' => $people, 'level' => $level) + $state('refused');
    }

    $all = (array) $reader['columns']((int) $table['id']);
    $open = pg_data_view_open_ids($table, $all);
    // A column deleted since the view was described asks for the columns
    // again; one that is there but not open names Site access.
    $lost = function ($ids) use ($all) {
        return $ids && !array_intersect(array_map('strval', $ids), array_map('strval', array_keys($all)));
    };

    if ($d['show'] !== 'table') {
        // A chart needs its label column, and a value column unless it
        // counts rows: without them it drew nameless bars or a series of
        // zeros. A value column that is gone is left out of the series.
        $values = array_values(array_filter($d['values'], function ($id) use ($open) {
            return in_array((string) $id, $open, true);
        }));

        if (!in_array((string) $d['label'], $open, true)) {
            return $state($lost(array($d['label'])) ? 'description' : 'closed');
        }

        if (!$values && ($d['group'] !== 'count')) {
            return $state($lost($d['values']) ? 'description' : 'closed');
        }

        $d['values'] = $values;
    }

    $shown = array_values(array_intersect(pg_data_view_shown($d), $open));

    if (!$shown) {
        return $state($lost(pg_data_view_shown($d)) ? 'description' : 'closed');
    }

    $columns = array();

    foreach ($open as $id) {
        $columns[$id] = $all[$id];
    }

    pg_data_view_load();
    $rows = ws_wtable_rows_where($columns, array_slice((array) $reader['rows']((int) $table['id'], $all), 0, PG_DATA_SITE_ROWS_MAX), $d['where'], 'all');
    $cut = 0;

    if ($d['show'] === 'table') {
        $by = ($d['sort'] === 'label') ? $d['label'] : (($d['sort'] === 'value') ? ($d['values'][0] ?? '') : '');

        if (($by !== '') && isset($columns[$by])) {
            $rows = ws_wtable_rows_sorted($columns, $rows, (int) $by, $d['dir']);
        }

        $most = $d['limit'] ?: PG_DATA_VIEW_TABLE_ROWS;
        $cut = max(0, count($rows) - $most);
        $rows = array_slice($rows, 0, $most);
    }

    $out['data'] = $d;
    $out['name'] = (string) ($table['name'] ?? '');
    $out['cut'] = $cut;

    foreach ($shown as $id) {
        $out['columns'][$id] = array('name' => (string) ($columns[$id]['name'] ?? ''), 'type' => (string) ($columns[$id]['type'] ?? ''));

        // A money cell comes as major units; the table writes it with the
        // column's own decimals (0-3), not a fixed two.
        if ($out['columns'][$id]['type'] === 'money') {
            $out['columns'][$id]['decimals'] = isset($columns[$id]['options']['decimals']) ? max(0, min(3, (int) $columns[$id]['options']['decimals'])) : 2;
        }
    }

    foreach ($rows as $row) {
        $cells = array();

        foreach ($shown as $id) {
            $cells[$id] = ws_canvas_data_cell($columns[$id], $row['cells'][$id] ?? null);
        }

        $out['rows'][] = array('cells' => $cells);
    }

    return $out;
}

/**
 * The page's colours for a chart drawn on the data layer's light palette:
 * each palette colour (ground, words, grid, baseline, the automatic series
 * and an area's wash of them) => the CSS value from the design's Bootstrap
 * tokens, its palette colour as the fallback, so a chart follows a dark
 * page, a dark section (data-bs-theme) and the site's dark mode. A colour
 * chosen under "Colours" is no palette colour and keeps its own. Pure.
 *
 * @return array #rrggbb => CSS colour
 */
function pg_data_view_paint()
{
    $guide = pg_image_draw_data_guide();
    $p = $guide['palettes']['light'];
    $mix = (int) $guide['marks']['areaMix'];
    $ground = 'var(--bs-body-bg, ' . $p['background'] . ')';
    $paint = array(
        $p['background'] => $ground,
        $p['ink']        => 'var(--bs-body-color, ' . $p['ink'] . ')',
        $p['ink2']       => 'var(--bs-secondary-color, ' . $p['ink2'] . ')',
        $p['ink3']       => 'var(--bs-tertiary-color, ' . $p['ink3'] . ')',
        $p['grid']       => 'var(--bs-border-color-translucent, ' . $p['grid'] . ')',
        $p['baseline']   => 'var(--bs-border-color, ' . $p['baseline'] . ')',
        $p['other']      => 'var(--bs-secondary-color, ' . $p['other'] . ')',
    );
    $tokens = array('primary', 'success', 'warning', 'danger', 'info');

    foreach ($p['series'] as $i => $hex) {
        $token = 'var(--bs-' . $tokens[$i % count($tokens)] . ', ' . $hex . ')';
        $paint[$hex] = $token;
        $wash = pg_image_draw_data_wash($hex, $p['background']);

        if (!isset($paint[$wash])) {
            $paint[$wash] = 'color-mix(in srgb, ' . $token . ' ' . $mix . '%, ' . $ground . ')';
        }
    }

    return $paint;
}

/**
 * Marks as SVG text (pg_image_draw_data_marks()): a filled outline as a
 * polygon, a line as a round-capped polyline, a text at its baseline with
 * its anchor; role img with a title. No font is named: the words take the
 * page's. Every value is written as a number, one of its known words or a
 * #rrggbb colour, and every text escaped, whatever the marks carry. Pure.
 *
 * @param array  $marks
 * @param float  $w
 * @param float  $h
 * @param string $title
 * @param string $id    the title's id, unique on the page
 * @param array  $paint pg_data_view_paint(): a colour found in it is also
 *                      written as a style over the attribute
 * @return string
 */
function pg_data_view_svg($marks, $w, $h, $title, $id, $paint = array())
{
    $num = function ($n) {
        return pg_image_draw_data_js_number(pg_image_draw_data_round(is_numeric($n) ? (float) $n : 0));
    };
    $colour = function ($c, $prop = 'fill') use ($paint) {
        $hex = (is_string($c) && preg_match('/^#[0-9a-fA-F]{6}$/D', $c)) ? strtolower($c) : 'none';
        $css = (is_array($paint) && isset($paint[$hex]) && is_string($paint[$hex])) ? $paint[$hex] : '';

        // The attribute stays for a browser that drops the style.
        return $hex . (($css !== '') ? '" style="' . $prop . ':' . h($css) : '');
    };
    $points = function ($pts) use ($num) {
        $out = array();

        foreach ((array) $pts as $p) {
            $out[] = $num($p[0] ?? 0) . ',' . $num($p[1] ?? 0);
        }

        return implode(' ', $out);
    };
    $id = (string) preg_replace('/[^A-Za-z0-9_-]/', '', (string) $id);
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $num($w) . ' ' . $num($h) . '" role="img" aria-labelledby="' . $id . '" class="d-block w-100 h-auto">'
        . '<title id="' . $id . '">' . h((string) $title) . '</title>';

    foreach ((array) $marks as $mark) {
        switch ($mark['t'] ?? '') {
            case 'poly':
                $svg .= '<polygon points="' . $points($mark['pts'] ?? array()) . '" fill="' . $colour($mark['fill'] ?? '') . '"/>';
                break;

            case 'line':
                $svg .= '<polyline points="' . $points($mark['pts'] ?? array()) . '" fill="none" stroke="' . $colour($mark['stroke'] ?? '', 'stroke') . '" stroke-width="' . $num($mark['width'] ?? 1)
                    . '" stroke-linecap="round" stroke-linejoin="round"/>';
                break;

            case 'text':
                $anchor = in_array($mark['anchor'] ?? '', array('start', 'middle', 'end'), true) ? $mark['anchor'] : 'start';
                $weight = in_array($mark['weight'] ?? 0, array(400, 600, 700), true) ? $mark['weight'] : 400;
                $svg .= '<text x="' . $num($mark['x'] ?? 0) . '" y="' . $num($mark['y'] ?? 0) . '" font-size="' . $num($mark['size'] ?? 12) . '" font-weight="' . $weight
                    . '" fill="' . $colour($mark['fill'] ?? '') . '" text-anchor="' . $anchor . '">' . h((string) ($mark['v'] ?? '')) . '</text>';
                break;
        }
    }

    return $svg . '</svg>';
}

/**
 * A date cell as the description's format writes it: en Dec 1, 2026, tr
 * 01.12.2026, with its time when it has one; anything else as it is. Pure.
 *
 * @param string $value
 * @param string $format en | tr
 * @return string
 */
function pg_data_view_date($value, $format)
{
    if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})(?: (\d{2}:\d{2}))?$/', $value, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        return pg_image_draw_data_text($value);
    }

    $months = array('Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec');
    $day = ($format === 'tr') ? $m[3] . '.' . $m[2] . '.' . $m[1] : $months[(int) $m[2] - 1] . ' ' . (int) $m[3] . ', ' . $m[1];

    return $day . (isset($m[4]) ? ' ' . $m[4] : '');
}

/**
 * A figure written with its separators (en 1,234.5, tr 1.234,5) and at most
 * $places decimals: padded to them when $pad, else without trailing zeros.
 * A whole figure is written whole either way. Pure.
 *
 * @param float  $n
 * @param int    $places 0-6
 * @param bool   $pad
 * @param string $format en | tr
 * @return string
 */
function pg_data_view_figure($n, $places, $pad, $format)
{
    $tr = ($format === 'tr');
    $parts = explode('.', number_format(abs((float) $n), max(0, min(6, (int) $places)), '.', ''));
    $fraction = $parts[1] ?? '';

    if (($fraction !== '') && !$pad) {
        $fraction = rtrim($fraction, '0');
    }

    if (trim($fraction, '0') === '') {
        $fraction = '';
    }

    $whole = (string) preg_replace('/\B(?=(\d{3})+(?!\d))/', $tr ? '.' : ',', $parts[0]);
    $minus = (($n < 0) && (($parts[0] !== '0') || ($fraction !== ''))) ? '-' : '';

    return $minus . $whole . (($fraction !== '') ? ($tr ? ',' : '.') . $fraction : '');
}

/**
 * A cell of a table view as words: a number or formula figure by the
 * format with every decimal it holds (up to the six a column keeps); money
 * by its column's decimals, a whole amount whole (1,200.50, 49); a date by
 * the format; the rest as the data layer writes it. Pure.
 *
 * @param string $type     the column's kind
 * @param mixed  $value    pg_data_view_rows()'s cell
 * @param string $format   en | tr
 * @param int    $decimals a money column's decimals (0-3)
 * @return string
 */
function pg_data_view_cell_text($type, $value, $format, $decimals = 2)
{
    if (in_array($type, array('number', 'money', 'formula'), true) && (pg_image_draw_data_number($value) !== null)) {
        $n = (float) pg_image_draw_data_number($value);

        return ($type === 'money') ? pg_data_view_figure($n, $decimals, true, $format) : pg_data_view_figure($n, 6, false, $format);
    }

    return ($type === 'date') ? pg_data_view_date($value, $format) : pg_image_draw_data_text($value);
}

/**
 * A table view as HTML: a caption (the title, else the table's name),
 * the columns' heads and the rows, numbers to the end; a line under it says
 * how many rows were left out. Bootstrap 5.3.8 classes, as site output
 * keeps. Pure but for lang().
 *
 * @param array $read pg_data_view_rows() of a table view
 * @return string
 */
function pg_data_view_table_html($read)
{
    $d = $read['data'];
    $numeric = function ($type) {
        return in_array($type, array('number', 'money', 'formula'), true);
    };
    $caption = ($d['title'] !== '') ? $d['title'] : (string) $read['name'];
    $html = '<div class="table-responsive"><table class="table table-sm align-middle">'
        . (($caption !== '') ? '<caption class="caption-top">' . h($caption) . '</caption>' : '')
        . '<thead><tr>';

    foreach ($read['columns'] as $column) {
        $html .= '<th scope="col"' . ($numeric($column['type']) ? ' class="text-end"' : '') . '>' . h($column['name']) . '</th>';
    }

    $html .= '</tr></thead><tbody>';

    foreach ($read['rows'] as $row) {
        $html .= '<tr>';

        foreach ($read['columns'] as $id => $column) {
            $html .= '<td' . ($numeric($column['type']) ? ' class="text-end"' : '') . '>' . h(pg_data_view_cell_text($column['type'], $row['cells'][$id] ?? null, $d['format'], (int) ($column['decimals'] ?? 2))) . '</td>';
        }

        $html .= '</tr>';
    }

    $html .= '</tbody></table></div>';

    if (!$read['rows']) {
        $html .= '<p class="text-body-secondary small mb-0">' . h(lang('No rows to show.')) . '</p>';
    } elseif ($read['cut'] > 0) {
        $html .= '<p class="text-body-secondary small mb-0">' . h(str_replace('%d', (string) $read['cut'], lang('%d more rows'))) . '</p>';
    }

    return $html;
}

/**
 * The one muted line staff see where a visitor sees nothing, saying why;
 * '' for a view that is shown. A refused view names who sees it, and in a
 * Preview drawn signed out, when the operator would see it, the bar's
 * "Visitor" > "Signed in" that shows it.
 *
 * @param string $state pg_data_view_rows()'s state, or off
 * @param int    $level the table's View level (PG_DATA_SITE_*)
 * @param bool   $hint  name "Visitor" > "Signed in"
 * @return string
 */
function pg_data_view_staff_line($state, $level = 0, $hint = false)
{
    $why = array(
        'off'         => lang('Data tables are not on at this site.'),
        'gone'        => lang('The Data table this view shows is not there.'),
        'description' => lang('This Data view cannot be read: choose its table and columns again.'),
        'closed'      => lang('This Data table is not open to the site: open its Site access, and the columns this view shows.'),
        'refused'     => ((int) $level === PG_DATA_SITE_NAMED) ? lang('Only the people named under Site access see this Data table.')
            : (((int) $level === PG_DATA_SITE_MEMBERS) ? lang('Only signed-in members see this Data table.') : lang('Visitors who may view this Data table see it here.')),
    );

    if (!isset($why[$state])) {
        return '';
    }

    $line = $why[$state];

    if ($hint && ($state === 'refused')) {
        $line .= ' ' . lang('Choose Visitor › Signed in in the bar above to see it.');
    }

    return '<p class="text-body-secondary small mb-0">' . h($line) . '</p>' . "\n";
}

/**
 * The muted line under a view drawn on the canvas for the person
 * designing: who sees it on the site. '' for a level that shows nobody.
 *
 * @param int $level the table's View level (PG_DATA_SITE_*)
 * @return string
 */
function pg_data_view_audience_line($level)
{
    $who = array(
        PG_DATA_SITE_EVERYONE => lang('On the site: everyone'),
        PG_DATA_SITE_MEMBERS  => lang('On the site: every signed-in member'),
        PG_DATA_SITE_NAMED    => lang('On the site: the people named under Site access'),
    );

    return isset($who[(int) $level]) ? '<p class="text-body-secondary small mt-2 mb-0">' . h($who[(int) $level]) . '</p>' . "\n" : '';
}

/**
 * A Data view as a site page prints it: a chart as SVG in a figure, a
 * table as HTML. A view that cannot be shown prints nothing for a visitor
 * and one muted line for staff.
 *
 * @param mixed      $cfg     the stored description
 * @param int        $user_id the signed-in account, 0 when signed out
 * @param bool       $staff   whether the viewer may edit the page
 * @param array|null $reader  pg_data_view_reader() (tests give their own)
 * @param array|null $table   the table (tests give their own; else read)
 * @param array      $options designing (pg_data_view_rows()), operator:
 *                            the account behind a Preview drawn signed out,
 *                            0 none
 * @return string
 */
function pg_data_view_html($cfg, $user_id, $staff, $reader = null, $table = null, $options = array())
{
    static $count = 0;

    if (($table === null) && !pg_data_enabled()) {
        return $staff ? pg_data_view_staff_line('off') : '';
    }

    if ($table === null) {
        $table = pg_data_view_table(is_array($cfg) && isset($cfg['table']) && is_numeric($cfg['table']) ? (int) $cfg['table'] : 0);
    }

    $options = is_array($options) ? $options : array();
    $designing = $staff && !empty($options['designing']);
    $read = pg_data_view_rows($table, $cfg, $user_id, $reader, $designing);

    if ($read['state'] !== '') {
        if (!$staff) {
            return '';
        }

        $operator = (int) ($options['operator'] ?? 0);
        $hint = ($read['state'] === 'refused') && ($operator > 0) && pg_data_site_may($table, 'view', $operator, $read['people']);

        return pg_data_view_staff_line($read['state'], $read['level'], $hint);
    }

    $d = $read['data'];
    $under = $designing ? pg_data_view_audience_line($read['level']) : '';

    if ($d['show'] === 'table') {
        return '<div class="pg-data-view">' . pg_data_view_table_html($read) . $under . '</div>' . "\n";
    }

    $words = array('empty' => lang('No rows to show.'), 'refused' => lang('You cannot read this table.'), 'more' => lang('%d more rows'), 'count' => lang('Count'), 'other' => lang('Other'));
    $layer = $d;
    unset($layer['columns'], $layer['where']);
    $drawn = pg_image_draw_data_layer_marks($layer, PG_DATA_VIEW_CHART_W, PG_DATA_VIEW_CHART_H, array('columns' => $read['columns'], 'rows' => $read['rows']), $words);
    $marks = (array) $drawn['marks'];
    $ground = pg_image_draw_data_guide()['palettes']['light']['background'];

    // The palette's ground under the whole chart is left out: the chart
    // stands on the page's own background, not on a white card.
    if (isset($marks[0]['t'], $marks[0]['fill']) && ($marks[0]['t'] === 'poly') && (strtolower((string) $marks[0]['fill']) === $ground)) {
        array_shift($marks);
    }

    $count++;

    return '<figure class="pg-data-view mb-0">'
        . pg_data_view_svg($marks, PG_DATA_VIEW_CHART_W, PG_DATA_VIEW_CHART_H, ($d['title'] !== '') ? $d['title'] : $read['name'], 'pg-data-view-' . $count, pg_data_view_paint())
        . ($under !== '' ? '<figcaption>' . $under . '</figcaption>' : '')
        . '</figure>' . "\n";
}
