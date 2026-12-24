<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The All Key Codes list (view_key_codes.php) read from the server a batch
 * at a time: what each column sorts by, the search over what the cells show
 * and the rows, drawn by the function its quick edit draws them with.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/commerce_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/key_code_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/key_code_list_edit.php');

/**
 * The message of the offer the row names (pg_key_code_list_sql()), as SQL:
 * of the offers with the code a running one, else the first.
 *
 * @param string $today Y-m-d
 * @return string
 */
function pg_key_code_list_offer_message_sql($today)
{
    return '(SELECT pg_o.description FROM offers AS pg_o WHERE pg_o.code = key_codes.offer_code ORDER BY ('
        . pg_key_code_list_offer_running_sql($today) . ') DESC, pg_o.id LIMIT 1)';
}

function pg_key_code_list_offer_running_sql($today)
{
    $today = "'" . escape($today) . "'";

    return "pg_o.status = 'enabled' AND pg_o.start_date <= " . $today . ' AND pg_o.end_date >= ' . $today;
}

/**
 * What each column sorts by.
 *
 * @param string $today Y-m-d
 * @return array column key => SQL
 */
function pg_key_code_list_sort_sql($today)
{
    return array(
        'code' => 'key_codes.code',
        'offer_code' => 'key_codes.offer_code',
        'offer_message' => pg_key_code_list_offer_message_sql($today),
        'enabled' => 'key_codes.enabled',
        'expiration_date' => 'key_codes.expiration_date',
        // The start of a note is enough to sort by, and keeps whole notes out
        // of the sort and of the next batch's place.
        'notes' => 'LEFT(key_codes.notes, 100)',
        'single_use' => 'key_codes.single_use',
        // As text: an enum is ordered by its place in the list but compared
        // as a word, so the next batch would not start where this one ends.
        'report' => 'CAST(key_codes.report AS CHAR)',
        'last_modified' => 'key_codes.timestamp',
    );
}

/** The sort codes of the screen's sort menu, in the order the table shows them. */
function pg_key_code_list_sort_columns()
{
    return array_map(function ($column) {
        return $column['heading'];
    }, array_intersect_key(pg_key_code_list_columns(), pg_key_code_list_sort_sql('')));
}

function pg_key_code_list_sort_default()
{
    return array('sort' => 'last_modified', 'order' => 'desc');
}

/**
 * What the search reads: the cells as they are shown, hidden columns too.
 *
 * @param string $today Y-m-d
 * @return array pg_list_table_source()'s 'search'
 */
function pg_key_code_list_search($today)
{
    $offer = 'SELECT 1 FROM offers AS pg_o WHERE pg_o.code = key_codes.offer_code';

    return array(
        'columns' => array_merge(array(
            'key_codes.code',
            'key_codes.offer_code',
            pg_key_code_list_offer_message_sql($today),
            pg_commerce_list_day_search('key_codes.expiration_date'),
            'key_codes.notes',
            pg_commerce_list_moment_search('key_codes.timestamp'),
            pg_commerce_list_username_sql('key_codes.user'),
        ), pg_commerce_list_letter_i_search(array('key_codes.code', 'key_codes.offer_code', pg_key_code_list_offer_message_sql($today), 'key_codes.notes'))),
        'labels' => array(
            // The word under the code: pg_key_code_list_cells()'s reason.
            array(
                'expr' => "CASE WHEN key_codes.enabled = 0 THEN 'disabled'"
                    . " WHEN key_codes.expiration_date <> '0000-00-00' AND key_codes.expiration_date < '" . escape($today) . "' THEN 'expired'"
                    . ' WHEN EXISTS (' . $offer . ' AND ' . pg_key_code_list_offer_running_sql($today) . ") THEN ''"
                    . ' WHEN EXISTS (' . $offer . ") THEN 'waits' ELSE 'none' END",
                'labels' => array(
                    'disabled' => lang('Disabled'),
                    'expired' => lang('Expired'),
                    'waits' => lang('Offer not running'),
                    'none' => lang('No offer has this code'),
                ),
            ),
            array('expr' => 'IF(key_codes.enabled <> 0 OR key_codes.single_use <> 0, 1, 0)', 'labels' => array('1' => lang('Yes'))),
            array('expr' => "IF(key_codes.report = 'offer_code', 'offer_code', 'key_code')", 'labels' => array('key_code' => lang('Key Code'), 'offer_code' => lang('Offer Code'))),
        ),
    );
}

/**
 * The list's source, null for a user who may not open it.
 *
 * @param mixed $user   validate_user()'s answer
 * @param mixed $params none are read
 * @return array|null pg_list_table_source()
 */
function pg_key_code_list_source($user, $params)
{
    if (!pg_commerce_list_allowed($user)) {
        return null;
    }

    $today = date('Y-m-d');
    $quick_edit = pg_key_code_edit_columns();
    $columns = pg_commerce_list_specs(pg_key_code_list_columns(), pg_key_code_list_sort_columns(), $quick_edit);

    foreach (pg_key_code_list_sort_sql($today) as $key => $sql) {
        $columns[$key]['sort'] = $sql;
    }

    $state = pg_list_state('view_key_codes', pg_key_code_list_sort_columns(), pg_key_code_list_sort_default());

    return pg_list_table_source(array(
        'list' => 'view_key_codes',
        'columns' => $columns,
        'from' => 'key_codes',
        'id' => 'key_codes.id',
        'select' => 'key_codes.id',
        'search' => pg_key_code_list_search($today),
        'levels' => $state['sorts'],
        'rows' => function ($records) use ($today, $quick_edit) {
            $rows = array();

            foreach (pg_commerce_list_records($records, pg_key_code_list_sql(), 'key_codes.id') as $key_code) {
                $rows[] = array('id' => (int) $key_code['id'], 'cells' => pg_key_code_list_row_cells($key_code, $today, $quick_edit));
            }

            return $rows;
        },
        'edit' => array('url' => 'view_key_codes.php', 'columns' => $quick_edit),
    ));
}
