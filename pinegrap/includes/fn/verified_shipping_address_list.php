<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The All Verified Shipping Addresses list
 * (view_verified_shipping_addresses.php) read from the server a batch at a
 * time by the list table driver (includes/fn/list_table.php): what each
 * column sorts by, the search over what the cells show and the rows, drawn by
 * the function its quick edit draws them with.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/verified_shipping_address_list_edit.php');

/**
 * The states an address can be in, by country and name, and whether one of
 * them belongs to another country than the default. Read once a request.
 *
 * @return array array('states' => rows of id, name, country_name,
 *               country_code, 'foreign' => bool)
 */
function pg_verified_address_list_states()
{
    static $answer = null;

    if ($answer === null) {
        $answer = array(
            'states' => (array) db_items(
                "SELECT
                    states.id,
                    states.name,
                    countries.name AS country_name,
                    countries.code AS country_code
                FROM states
                LEFT JOIN countries ON states.country_id = countries.id
                ORDER BY countries.name ASC, states.name ASC"),
            'foreign' => (bool) db_value(
                "SELECT COUNT(*)
                FROM states
                LEFT JOIN countries ON states.country_id = countries.id
                WHERE countries.default_selected = '0'"),
        );
    }

    return $answer;
}

/**
 * The countries as the Country column names them, in the panel's language.
 *
 * @return array country code => name
 */
function pg_verified_address_list_countries()
{
    $labels = array();

    foreach ((array) db_items("SELECT code, name FROM countries") as $country) {
        $labels[(string) $country['code']] = pg_geo_country_label($country['name'], $country['code']);
    }

    return $labels;
}

/**
 * What each column sorts by. The company is the shown one: an address
 * without a company shows its number. The country sorts by its name in the
 * panel's language, not by the stored English one.
 *
 * @param array $country_labels pg_verified_address_list_countries()
 * @return array column key => SQL
 */
function pg_verified_address_list_sort_sql(array $country_labels)
{
    $table = 'verified_shipping_addresses';

    return array(
        'company' => pg_commerce_list_text_sort_sql('IF(' . $table . ".company = '', CONCAT('#', LPAD(" . $table . ".id, 10, '0')), " . $table . '.company)'),
        'address_1' => pg_commerce_list_text_sort_sql($table . '.address_1'),
        'address_2' => pg_commerce_list_text_sort_sql($table . '.address_2'),
        'city' => pg_commerce_list_text_sort_sql($table . '.city'),
        'state' => pg_commerce_list_text_sort_sql('states.name'),
        'zip_code' => pg_commerce_list_text_sort_sql($table . '.zip_code'),
        // Never NULL: MariaDB takes a FIELD() compared in WHERE to be false for
        // a NULL, reads the outer join as an inner one, and the addresses
        // without a country were left out of every batch but the first.
        'country' => pg_list_label_order("COALESCE(countries.code, '')", $country_labels),
        'created' => $table . '.created_timestamp',
        'last_modified' => $table . '.last_modified_timestamp',
    );
}

/** The sort codes of the screen's sort menu, in the order the table shows them. */
function pg_verified_address_list_sort_columns()
{
    return array_map(function ($column) {
        return $column['heading'];
    }, pg_verified_address_list_columns(false));
}

function pg_verified_address_list_sort_default()
{
    return array('sort' => 'last_modified', 'order' => 'desc');
}

/**
 * What the search reads: the cells as they are shown, hidden columns too.
 *
 * @param array $country_labels pg_verified_address_list_countries()
 * @return array pg_list_table_source()'s 'search'
 */
function pg_verified_address_list_search(array $country_labels)
{
    $table = 'verified_shipping_addresses';
    $texts = array(
        'IF(' . $table . ".company = '', CONCAT('#', " . $table . '.id), ' . $table . '.company)',
        $table . '.address_1',
        $table . '.address_2',
        $table . '.city',
        'states.name',
        $table . '.zip_code',
    );

    return array(
        'columns' => array_merge($texts, array(
            pg_commerce_list_moment_search($table . '.created_timestamp'),
            pg_commerce_list_moment_search($table . '.last_modified_timestamp'),
            pg_commerce_list_username_sql($table . '.created_user_id'),
            pg_commerce_list_username_sql($table . '.last_modified_user_id'),
        ), pg_commerce_list_letter_i_search($texts)),
        'labels' => array(array('expr' => 'countries.code', 'labels' => $country_labels)),
    );
}

/**
 * The list's source, null for a user who may not open it.
 *
 * @param mixed $user   validate_user()'s answer
 * @param mixed $params 'state_id': the state filter, '[All]' or '' for every
 *                      state
 * @return array|null pg_list_table_source()
 */
function pg_verified_address_list_source($user, $params)
{
    if (!pg_commerce_list_allowed($user)) {
        return null;
    }

    $state_id = is_array($params) ? ($params['state_id'] ?? '') : '';
    $state_id = (is_scalar($state_id) && ctype_digit((string) $state_id)) ? (string) $state_id : '[All]';
    $states = pg_verified_address_list_states();
    $quick_edit = pg_verified_address_quick_edit_columns(pg_verified_address_state_options($states['states'], $states['foreign']));
    $country_labels = pg_verified_address_list_countries();
    $columns = pg_verified_address_list_columns(true);

    foreach (pg_verified_address_list_sort_sql($country_labels) as $key => $sql) {
        $columns[$key]['sort'] = $sql;
    }

    $state = pg_list_state('view_verified_shipping_addresses', pg_verified_address_list_sort_columns(), pg_verified_address_list_sort_default());

    return pg_list_table_source(array(
        'list' => 'view_verified_shipping_addresses',
        'records' => 'verified_address',
        'columns' => $columns,
        'from' => 'verified_shipping_addresses',
        // Each stands alone: a batch is picked with the ones its SQL names.
        'joins' => array(
            'states' => 'LEFT JOIN states ON verified_shipping_addresses.state_id = states.id',
            'countries' => 'LEFT JOIN states AS country_states ON verified_shipping_addresses.state_id = country_states.id
                LEFT JOIN countries ON country_states.country_id = countries.id',
        ),
        'where' => ($state_id === '[All]') ? '1 = 1' : 'verified_shipping_addresses.state_id = ?',
        'params' => ($state_id === '[All]') ? array() : array($state_id),
        'id' => 'verified_shipping_addresses.id',
        'select' => 'verified_shipping_addresses.id',
        'search' => pg_verified_address_list_search($country_labels),
        'levels' => $state['sorts'],
        'rows' => function ($records) use ($quick_edit) {
            $rows = array();

            foreach (pg_commerce_list_records($records, pg_verified_address_list_sql(), 'verified_shipping_addresses.id') as $address) {
                $rows[] = array('id' => (int) $address['id'], 'cells' => pg_verified_address_list_cells($address, $quick_edit));
            }

            return $rows;
        },
        'params_out' => array('state_id' => $state_id),
        'edit' => array('url' => 'view_verified_shipping_addresses.php', 'columns' => $quick_edit),
    ));
}
