<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Helper of tests/list_table_test.php: which condition pg_list_table_page()
 * asks for the first batch, for the next one, for the next one of a search
 * and for the next one of a selection. The queries are recorded and answered
 * as failed. Prints them as JSON.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');

$asked = array();

function db_q($sql, $params = array())
{
    $GLOBALS['asked'][] = $sql;

    return false;
}

function lang($text)
{
    return is_array($text) ? 'en' : $text;
}

require PG_FUNCTIONS_DIR . '/includes/fn/pasted_address.php';
require PG_FUNCTIONS_DIR . '/includes/fn/list_paging.php';
require PG_FUNCTIONS_DIR . '/includes/fn/list_table.php';

$source = pg_list_table_source(array(
    'list' => 'things',
    'columns' => array('name' => array('heading' => 'Name', 'sort' => 'thing.name')),
    'from' => 'thing',
    'where' => 'thing.site = 1 AND SLOW',
    'id' => 'thing.id',
    'select' => 'thing.id, thing.name',
    'search' => array('columns' => array('thing.name')),
    'next_where' => function ($where) {
        return str_replace('SLOW', 'QUICK', $where);
    },
));

$cursor = pg_list_table_cursor_encode($source, array(), 9);
$picked = $source;
$picked['where'] = '(' . $source['where'] . ') AND thing.id IN (4, 5)';
$word = pg_list_table_search_terms($source, 'bag');
$answers = array();

foreach (array(
    'first' => array($source, array(), null),
    'next' => array($source, array(), $cursor),
    'searched' => array($source, $word, $cursor),
    'picked' => array($picked, array(), $cursor),
) as $name => $call) {
    $asked = array();
    pg_list_table_page($call[0], $call[1], $call[2], 5);
    $answers[$name] = implode("\n", $asked);
}

echo json_encode($answers);
