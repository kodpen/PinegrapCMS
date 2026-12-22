<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: the series of a Data widget's chart as a list
// (widgets_lists.php), the chart's legend in the designer's own elements.
//
// Loaded by functions.php through require_once, never on its own.
//
// The list is keyed by ^^data_table_id^^, the id of the table the widget
// shows, which the widget fills in its layout: one set of rows, read
// wherever the list stands. The rows are built here from the drawing's
// series (pg_data_view_chart()), so their shape is tested without a
// database.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The series source, in the shape of pg_sw_list_sources(). The name comes
// first: the A to Z order compares a row's first value.
function pg_sw_list_data_sources()
{
    return array(
        'data.series' => array(
            'family'       => 'data',
            'key'          => 'data_table_id',
            'label'        => lang('Series of the chart'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__series_name', lang('Series name')),
                array('__series_mark_html', lang('Series mark')),
            ),
        ),
    );
}

// The rows of the series list for table $table_id, in the shape the list
// pass reads. $series: each name and colour (#rrggbb), in the order drawn;
// $paint: pg_data_view_paint(), so a mark follows the page's theme as the
// drawing does. The mark is a small square the size of the text beside it;
// a screen reader passes over it. A colour that is none writes no style.
function pg_sw_list_data_rows($table_id, $series, $paint = array())
{
    $rows = array();
    foreach ((array)$series as $one) {
        $hex = (isset($one['colour']) && is_string($one['colour']) && preg_match('/^#[0-9a-fA-F]{6}$/D', $one['colour'])) ? strtolower($one['colour']) : '';
        $css = ($hex !== '' && isset($paint[$hex]) && is_string($paint[$hex])) ? $paint[$hex] : '';
        $rows[] = array(
            '__series_name'      => isset($one['name']) ? (string)$one['name'] : '',
            '__series_mark_html' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" width="1em" height="1em" aria-hidden="true" focusable="false">'
                . '<rect width="16" height="16" fill="' . ($hex !== '' ? $hex : 'currentColor') . '"' . ($css !== '' ? ' style="fill:' . h($css) . '"' : '') . '/></svg>',
        );
    }
    return array('data.series' => array((int)$table_id => $rows));
}
