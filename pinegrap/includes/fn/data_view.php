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
 * table; 0 is the kind's own cap. show 'json' (Only JSON) reads as a table
 * does and is drawn as JSON alone; json (0 or 1, default 0) adds a chart's
 * or a table's rows as JSON too; data json is 1 for Only JSON. Pure but
 * for loading the filter's reader.
 * show 'rows' (designed rows) reads as a table does, every open column,
 * and needs no label; its sort may name a column id (sorted by it, in dir)
 * besides none, label and value.
 *
 * @param mixed $cfg the widget's stored description, decoded as arrays
 * @return array ok, data; or ok false, error (a data layer's code,
 *               data_view_columns, data_view_where, data_view_json)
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
    $json = array_key_exists('json', $cfg) ? $cfg['json'] : 0;

    if (!in_array($json, array(0, 1, true, false, '0', '1'), true)) {
        return $fail('data_view_json');
    }

    // Only JSON reads its rows as a table view does: its columns, its row
    // limit, its label taken from its first column.
    $json_only = (($cfg['show'] ?? '') === 'json');
    $rows = (($cfg['show'] ?? '') === 'rows');
    $layer = $cfg;
    unset($layer['columns'], $layer['where'], $layer['json']);
    $layer['limit'] = 0;
    $sort_column = '';

    if ($json_only || $rows) {
        $layer['show'] = 'table';
    }

    // Designed rows may sort by any column: the id is held aside while the
    // layer checks the direction against its own sort.
    if ($rows && isset($layer['sort']) && (is_string($layer['sort']) || is_int($layer['sort']))
        && ctype_digit((string) $layer['sort']) && pg_image_draw_data_column_id($layer['sort'])) {
        $sort_column = (string) $layer['sort'];
        $layer['sort'] = 'label';
    }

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

    // Designed rows read every open column: a label is only a sort, and
    // none given sorts by none.
    $no_label = $rows && !array_key_exists('label', $layer) && !$ids;

    if ((($layer['show'] ?? '') === 'table') && !array_key_exists('label', $layer) && $ids) {
        $layer['label'] = $ids[0];
    } elseif ($no_label) {
        $layer['label'] = '0';
    }

    $checked = pg_image_draw_data_check($layer);

    if (!$checked['ok']) {
        return $checked;
    }

    $d = $checked['data'];
    $d['columns'] = $ids;

    if ($json_only) {
        $d['show'] = 'json';
    }

    if ($rows) {
        $d['show'] = 'rows';

        if ($no_label) {
            $d['label'] = '';
        }

        if ($sort_column !== '') {
            $d['sort'] = $sort_column;
        }
    }

    $d['json'] = ($json_only || ($json === 1) || ($json === true) || ($json === '1')) ? 1 : 0;
    $top = pg_data_view_rowed($d) ? PG_DATA_VIEW_TABLE_ROWS : pg_image_draw_data_max()['tableRows'];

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
 * Whether a checked description reads rows as a table view does (a table,
 * Only JSON or designed rows): its columns, sorted and cut at its row
 * limit. Pure.
 *
 * @param array $d pg_data_view_check()'s data
 * @return bool
 */
function pg_data_view_rowed($d)
{
    return in_array($d['show'] ?? '', array('table', 'json', 'rows'), true);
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
    $ids = (pg_data_view_rowed($d) && $d['columns']) ? $d['columns'] : array_merge(array($d['label']), $d['values']);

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

    if (!pg_data_view_rowed($d)) {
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

    // Only JSON with no columns ticked holds every open column, twelve at
    // most, as a table view's panel offers them. Designed rows hold every
    // open column: a part reads the one it is bound to.
    if ($d['show'] === 'rows') {
        $shown = $open;
    } elseif (($d['show'] === 'json') && !$d['columns']) {
        $shown = array_slice($open, 0, PG_DATA_VIEW_COLUMNS_MAX);
    } else {
        $shown = array_values(array_intersect(pg_data_view_shown($d), $open));
    }

    if (!$shown) {
        return $state((($d['show'] !== 'rows') && $lost(pg_data_view_shown($d))) ? 'description' : 'closed');
    }

    $columns = array();

    foreach ($open as $id) {
        $columns[$id] = $all[$id];
    }

    pg_data_view_load();

    // A filter on a column that was deleted, closed or given a type its
    // comparison or value does not fit keeps no row: said to staff rather
    // than drawn as a table with nothing in it.
    foreach ($d['where'] as $condition) {
        $id = (string) $condition['column'];

        if (!isset($columns[$id])) {
            return $state(isset($all[$id]) ? 'closed' : 'description');
        }

        // An empty value is no fault here: it keeps the empty cells.
        if (!in_array(ws_wtable_where_value_fault($columns[$id], $condition['op'], (string) $condition['value']), array('', 'empty_value'), true)) {
            return $state('description');
        }
    }

    $rows = ws_wtable_rows_where($columns, array_slice((array) $reader['rows']((int) $table['id'], $all), 0, PG_DATA_SITE_ROWS_MAX), $d['where'], 'all');
    $cut = 0;

    if (pg_data_view_rowed($d)) {
        $by = ($d['sort'] === 'label') ? $d['label'] : (($d['sort'] === 'value') ? ($d['values'][0] ?? '') : '');

        // Designed rows sorted by a column; a closed one sorts nothing.
        if (($d['show'] === 'rows') && ctype_digit((string) $d['sort'])) {
            $by = (string) $d['sort'];
        }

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
 * its anchor; role img with a title. $class sizes it: by its width, or
 * (w-100 h-100) by the element it stands in. No font is named: the words take the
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
 * @param string $class
 * @return string
 */
function pg_data_view_svg($marks, $w, $h, $title, $id, $paint = array(), $class = 'd-block w-100 h-auto')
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
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $num($w) . ' ' . $num($h) . '" role="img" aria-labelledby="' . $id . '" class="' . h($class) . '">'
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
    return pg_image_draw_data_date($value, $format);
}

/**
 * A figure written with its separators (en 1,234.5, tr 1.234,5, else the
 * sample's: pg_image_draw_data_separators()) and at most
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
    $marks = pg_image_draw_data_separators($format) ?: array('.', ',');
    $parts = explode('.', number_format(abs((float) $n), max(0, min(6, (int) $places)), '.', ''));
    $fraction = $parts[1] ?? '';

    if (($fraction !== '') && !$pad) {
        $fraction = rtrim($fraction, '0');
    }

    if (trim($fraction, '0') === '') {
        $fraction = '';
    }

    $whole = (string) preg_replace('/\B(?=(\d{3})+(?!\d))/', $marks[1], $parts[0]);
    $minus = (($n < 0) && (($parts[0] !== '0') || ($fraction !== ''))) ? '-' : '';

    return $minus . $whole . (($fraction !== '') ? $marks[0] . $fraction : '');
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
 * A designed row's tokens: __data_col_<column id> => the cell as the table
 * writes it (pg_data_view_cell_text(), the description's format), raw, for
 * the open columns pg_data_view_rows() handed out only. Pure.
 *
 * @param array $read pg_data_view_rows() of a view that is shown
 * @param array $row  one of its rows
 * @return array token => text
 */
function pg_data_view_row_tokens($read, $row)
{
    $tokens = array();

    foreach ((array) $read['columns'] as $id => $column) {
        $tokens['__data_col_' . $id] = pg_data_view_cell_text($column['type'], $row['cells'][$id] ?? null, $read['data']['format'], (int) ($column['decimals'] ?? 2));
    }

    return $tokens;
}

/**
 * A designed view's tokens printed once, raw: __data_title (the title,
 * else the table's name, as a table's caption), __data_more_rows ("%d more
 * rows", '' when none was left out) and __data_head_<column id> (the
 * column's name) for each open column. Pure but for lang().
 *
 * @param array $read pg_data_view_rows() of a view that is shown
 * @return array token => text
 */
function pg_data_view_static_tokens($read)
{
    $d = $read['data'];
    $tokens = array(
        '__data_title'     => ($d['title'] !== '') ? $d['title'] : (string) $read['name'],
        '__data_more_rows' => ($read['cut'] > 0) ? str_replace('%d', (string) $read['cut'], lang('%d more rows')) : '',
    );

    foreach ((array) $read['columns'] as $id => $column) {
        $tokens['__data_head_' . $id] = (string) $column['name'];
    }

    return $tokens;
}

/**
 * A view's rows as JSON for tools reading the page: the columns shown
 * (id, name, type, a money column's decimals) and each row's cells by
 * column id as the site reads them (ws_canvas_data_cell()), a money cell
 * in minor units as stored (1250 with two decimals is 12.50), more the
 * rows left out. A chart's rows are those it is drawn from, before
 * grouping, 100 at most. Nothing but what pg_data_view_rows() handed out.
 * Pure.
 *
 * @param array $read pg_data_view_rows() of a view that is shown
 * @return array table, name, title, columns, rows, more
 */
function pg_data_view_json_data($read)
{
    $d = $read['data'];
    $rows = (array) $read['rows'];
    $more = (int) $read['cut'];

    if (!pg_data_view_rowed($d)) {
        $more = max(0, count($rows) - PG_DATA_VIEW_TABLE_ROWS);
        $rows = array_slice($rows, 0, PG_DATA_VIEW_TABLE_ROWS);
    }

    $out = array('table' => (int) $d['table'], 'name' => (string) $read['name'], 'title' => (string) $d['title'], 'columns' => array(), 'rows' => array(), 'more' => $more);

    foreach ($read['columns'] as $id => $column) {
        $item = array('id' => (string) $id, 'name' => (string) $column['name'], 'type' => (string) $column['type']);

        if (isset($column['decimals'])) {
            $item['decimals'] = (int) $column['decimals'];
        }

        $out['columns'][] = $item;
    }

    foreach ($rows as $row) {
        $cells = array();

        foreach ($read['columns'] as $id => $column) {
            $value = $row['cells'][$id] ?? null;

            if ($column['type'] === 'money') {
                $value = is_numeric($value) ? (int) round((float) $value * pow(10, (int) ($column['decimals'] ?? 2))) : null;
            } elseif (is_float($value) && !is_finite($value)) {
                $value = null;
            }

            $cells[(string) $id] = $value;
        }

        // An object even when it holds no cell, so every row reads alike.
        $out['rows'][] = (object) $cells;
    }

    return $out;
}

/**
 * The script element that puts a view's rows on the page as JSON
 * (pg_data_view_json_data()): type application/json, class
 * pg-data-view-json, data-pg-data-view the widget's id. Every <, >, &, '
 * and " in the text is written as \u00XX, so a cell holding </script>
 * cannot end the element. '' when the rows cannot be written. Pure.
 *
 * @param array $read      pg_data_view_rows() of a view that is shown
 * @param int   $widget_id
 * @return string
 */
function pg_data_view_json_html($read, $widget_id)
{
    // PHP 7.1 has no substitute flag: a cell of broken UTF-8 then makes the
    // encoding fail and nothing is printed.
    $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0); // phpcs:ignore PHPCompatibility.Constants.NewConstants.json_invalid_utf8_substituteFound -- guarded by defined()

    $json = json_encode(pg_data_view_json_data($read), $flags);

    if (!is_string($json)) {
        return '';
    }

    return '<script type="application/json" class="pg-data-view-json" data-pg-data-view="' . (int) $widget_id . '">' . $json . '</script>' . "\n";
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
 * A Data view read for a page: the rows pg_data_view_rows() hands out, or,
 * when it cannot be shown, what is printed in its place (nothing for a
 * visitor, one muted line for staff).
 *
 * @param mixed      $cfg     the stored description
 * @param int        $user_id the signed-in account, 0 when signed out
 * @param bool       $staff   whether the viewer may edit the page
 * @param array|null $reader  pg_data_view_reader() (tests give their own)
 * @param array|null $table   the table (tests give their own; else read)
 * @param array      $options as pg_data_view_html()
 * @return array read (null when not shown), line, designing
 */
function pg_data_view_read($cfg, $user_id, $staff, $reader = null, $table = null, $options = array())
{
    if (($table === null) && !pg_data_enabled()) {
        return array('read' => null, 'line' => $staff ? pg_data_view_staff_line('off') : '', 'designing' => false);
    }

    if ($table === null) {
        $table = pg_data_view_table(is_array($cfg) && isset($cfg['table']) && is_numeric($cfg['table']) ? (int) $cfg['table'] : 0);
    }

    $options = is_array($options) ? $options : array();
    $designing = $staff && !empty($options['designing']);
    $read = pg_data_view_rows($table, $cfg, $user_id, $reader, $designing);

    if ($read['state'] === '') {
        return array('read' => $read, 'line' => '', 'designing' => $designing);
    }

    if (!$staff) {
        return array('read' => null, 'line' => '', 'designing' => $designing);
    }

    $operator = (int) ($options['operator'] ?? 0);
    $hint = ($read['state'] === 'refused') && ($operator > 0) && pg_data_site_may($table, 'view', $operator, $read['people']);

    return array('read' => null, 'line' => pg_data_view_staff_line($read['state'], $read['level'], $hint), 'designing' => $designing);
}

/**
 * A view's chart: the drawing as SVG text, whether there is nothing to
 * draw (no row, or a donut with no value above zero) and the series the
 * legend names, each with the colour it is drawn in; none for one series,
 * for a donut, whose keys are part of the drawing, and for an empty chart.
 * $bare: the drawing alone, its heading and legend left to the layout's
 * own elements, and sized by the element it stands in; its title stays for
 * screen readers.
 *
 * @param array $read pg_data_view_rows() of a chart that is shown
 * @param bool  $bare
 * @return array svg, empty, series (each name and colour)
 */
function pg_data_view_chart($read, $bare = false)
{
    static $count = 0;

    $d = $read['data'];
    $words = array('empty' => lang('No rows to show.'), 'refused' => lang('You cannot read this table.'), 'more' => lang('%d more rows'), 'count' => lang('Count'), 'other' => lang('Other'));
    $guide = pg_image_draw_data_guide()['palettes']['light'];
    $layer = $d;
    unset($layer['columns'], $layer['where']);

    if ($bare) {
        $layer['title'] = '';
        $layer['legend'] = false;
    }

    $source = array('columns' => $read['columns'], 'rows' => $read['rows']);
    $marks = (array) pg_image_draw_data_layer_marks($layer, PG_DATA_VIEW_CHART_W, PG_DATA_VIEW_CHART_H, $source, $words)['marks'];

    // The palette's ground under the whole chart is left out: the chart
    // stands on the page's own background, not on a white card.
    if (isset($marks[0]['t'], $marks[0]['fill']) && ($marks[0]['t'] === 'poly') && (strtolower((string) $marks[0]['fill']) === $guide['background'])) {
        array_shift($marks);
    }

    // The same reading and the same rules as the drawing's own.
    $c = pg_image_draw_data_check($layer);
    $shown = $c['ok'] ? pg_image_draw_data_series($c['data'], $read['columns'], $read['rows'], $words) : array('labels' => array(), 'series' => array());
    $donut = $c['ok'] && ($c['data']['kind'] === 'donut');
    $empty = !count($shown['labels']) || ($donut && !count(array_filter((array) ($shown['series'][0]['values'] ?? array()), function ($v) {
        return $v > 0;
    })));
    $series = array();

    if (!$empty && !$donut && (count($shown['series']) > 1)) {
        $colours = $c['data']['colours'] ? $c['data']['colours'] : $guide['series'];

        foreach (array_values($shown['series']) as $j => $one) {
            $series[] = array('name' => (string) $one['name'], 'colour' => (string) $colours[$j % count($colours)]);
        }
    }

    $count++;

    return array(
        'svg'    => pg_data_view_svg($marks, PG_DATA_VIEW_CHART_W, PG_DATA_VIEW_CHART_H, ($d['title'] !== '') ? $d['title'] : $read['name'], 'pg-data-view-' . $count, pg_data_view_paint(),
            $bare ? 'd-block w-100 h-100' : 'd-block w-100 h-auto'),
        'empty'  => $empty,
        'series' => $series,
    );
}

/**
 * A Data view as a site page prints it: a chart as SVG in a figure, a
 * table as HTML. A view that cannot be shown prints nothing for a visitor
 * and one muted line for staff. Designed rows are drawn by the widget's
 * layout (pg_data_view_widget_rows_view()), never here: they print nothing.
 *
 * @param mixed      $cfg     the stored description
 * @param int        $user_id the signed-in account, 0 when signed out
 * @param bool       $staff   whether the viewer may edit the page
 * @param array|null $reader  pg_data_view_reader() (tests give their own)
 * @param array|null $table   the table (tests give their own; else read)
 * @param array      $options designing (pg_data_view_rows()), operator:
 *                            the account behind a Preview drawn signed out,
 *                            0 none; json: the site widget's id, which
 *                            lets a description's JSON be written (no
 *                            other caller writes it); canvas: drawn on the
 *                            Page Design Studio canvas, where Only JSON
 *                            carries its line even when not designing
 * @return string
 */
function pg_data_view_html($cfg, $user_id, $staff, $reader = null, $table = null, $options = array())
{
    $options = is_array($options) ? $options : array();
    $got = pg_data_view_read($cfg, $user_id, $staff, $reader, $table, $options);

    if ($got['read'] === null) {
        return $got['line'];
    }

    $read = $got['read'];
    $designing = $got['designing'];
    $d = $read['data'];

    if ($d['show'] === 'rows') {
        return '';
    }

    $under = $designing ? pg_data_view_audience_line($read['level']) : '';
    $widget_id = (int) ($options['json'] ?? 0);
    $json = (($widget_id > 0) && $d['json']) ? pg_data_view_json_html($read, $widget_id) : '';

    if ($d['show'] === 'json') {
        if ($widget_id <= 0) {
            return '';
        }

        // The line saying what it is belongs to the canvas alone: a site
        // page and the Preview print the script element by itself.
        $canvas = $designing || ($staff && !empty($options['canvas']));

        return $json . ($canvas ? '<p class="text-body-secondary small mb-0">' . h(lang('This Data view is added to the page as JSON only.')) . '</p>' . "\n" : '') . $under;
    }

    if ($d['show'] === 'table') {
        return '<div class="pg-data-view">' . pg_data_view_table_html($read) . $under . '</div>' . "\n" . $json;
    }

    return '<figure class="pg-data-view mb-0">'
        . pg_data_view_chart($read)['svg']
        . ($under !== '' ? '<figcaption>' . $under . '</figcaption>' : '')
        . '</figure>' . "\n" . $json;
}
