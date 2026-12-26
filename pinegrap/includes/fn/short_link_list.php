<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Short Links list (view_short_links.php) as a list the server reads a
 * batch at a time: its source for the list table driver
 * (includes/fn/list_table.php), what each column sorts by and what the
 * search box looks in. An import makes a redirect for every old address, so
 * the list grows to thousands of links.
 *
 * The driver's query reads ids of the one table; the page, the product
 * group, the product and the file a link shows are looked up by its sort
 * and its search alone. The cells and their quick edit fields come from
 * includes/fn/short_link_list_edit.php.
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

// The Recycle Bin and the short link helpers live with the File Manager; the
// screen's form code checks and saves a quick edit.
require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/short_link_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/short_link_list_edit.php');

/**
 * The columns of the screen's sort menu, in the order the table shows them.
 *
 * @return array sort code => heading
 */
function pg_short_link_list_sort_columns()
{
    return array(
        'name' => lang('Name'),
        'destination_type' => lang('Destination Type'),
        'created' => lang('Created'),
        'last_modified' => lang('Last Modified'),
    );
}

function pg_short_link_list_sort_default()
{
    return array('sort' => 'last_modified', 'order' => 'desc');
}

/**
 * The name a page or file is shown under: one parked in the Recycle Bin
 * without its pgbin_<id>_ prefix (pg_short_link_binned_original()).
 *
 * @param string $table 'page' or 'files'
 * @param bool   $binned whether to answer 1 for a parked one and 0 for any
 *                       other instead of the name
 * @return string SQL
 */
function pg_short_link_list_shown_name_sql($table, $binned = false)
{
    $prefix = defined('PG_RECYCLE_PARK_PREFIX') ? PG_RECYCLE_PARK_PREFIX : 'pgbin_';
    $file = ($table === 'files');
    $name = $file ? 'pg_sl_f.name' : 'pg_sl_p.page_name';
    $id = $file ? 'pg_sl_f.id' : 'pg_sl_p.page_id';
    $parked = 'CONCAT(' . "'" . escape($prefix) . "', " . $id . ", '_')";
    $is_parked = '(LEFT(' . $name . ', CHAR_LENGTH(' . $parked . ')) = ' . $parked . ' AND CHAR_LENGTH(' . $name . ') > CHAR_LENGTH(' . $parked . '))';
    $shown = $binned
        ? 'IF(' . $is_parked . ', 1, 0)'
        : 'IF(' . $is_parked . ', SUBSTRING(' . $name . ', CHAR_LENGTH(' . $parked . ') + 1), ' . $name . ')';

    // file_id is a text column; read as a number, the file is found by its key.
    return $file
        ? '(SELECT ' . $shown . ' FROM files AS pg_sl_f WHERE pg_sl_f.id = CAST(short_links.file_id AS UNSIGNED))'
        : '(SELECT ' . $shown . ' FROM page AS pg_sl_p WHERE pg_sl_p.page_id = short_links.page_id)';
}

/**
 * The text of the Page and of the Destination cell; '' for a link whose
 * type has none.
 *
 * @return array 'page', 'destination' => SQL
 */
function pg_short_link_list_text_sql()
{
    return array(
        'page' => "IF(short_links.destination_type IN ('page', 'product_group', 'product'), COALESCE(" . pg_short_link_list_shown_name_sql('page') . ", ''), '')",
        'destination' => "COALESCE(CASE short_links.destination_type"
            . " WHEN 'url' THEN short_links.url"
            . " WHEN 'file' THEN " . pg_short_link_list_shown_name_sql('files')
            . " WHEN 'product_group' THEN (SELECT pg_sl_g.address_name FROM product_groups AS pg_sl_g WHERE pg_sl_g.id = short_links.product_group_id)"
            . " WHEN 'product' THEN (SELECT pg_sl_d.address_name FROM products AS pg_sl_d WHERE pg_sl_d.id = short_links.product_id)"
            . " ELSE '' END, '')",
    );
}

/**
 * The status a link answers with, as pg_short_link_status() reads it: a
 * link that closes answers 302 whatever was saved.
 *
 * @param bool $modes pg_short_link_modes_ready()
 * @return string SQL
 */
function pg_short_link_list_answer_sql($modes)
{
    $code = 'IF(short_links.redirect_code IN (301, 302), short_links.redirect_code, 0)';

    return $modes
        ? "IF(short_links.redirect_code IN (301, 302) AND (short_links.link_mode <> 'permanent' OR short_links.expires_at > 0), 302, " . $code . ')'
        : $code;
}

/**
 * Where a link stands, as pg_short_link_state() reads it: 'expired',
 * 'used', 'once', 'timed', or '' for a link with no line under its name.
 *
 * @param int $now
 * @return string SQL
 */
function pg_short_link_list_state_sql($now)
{
    return 'CASE WHEN short_links.expires_at > 0 AND short_links.expires_at <= ' . (int) $now . " THEN 'expired'"
        . " WHEN short_links.link_mode = 'once' AND short_links.used_at > 0 THEN 'used'"
        . " WHEN short_links.link_mode = 'once' THEN 'once'"
        . " WHEN short_links.expires_at > 0 THEN 'timed' ELSE '' END";
}

/**
 * What each column sorts by.
 *
 * @param bool $answers pg_short_link_redirects_ready()
 * @param bool $modes   pg_short_link_modes_ready()
 * @return array column key => SQL
 */
function pg_short_link_list_sort_sql($answers, $modes)
{
    $text = pg_short_link_list_text_sql();
    $sorts = array(
        'name' => 'short_links.name',
        'destination_type' => pg_list_label_order('short_links.destination_type', pg_short_link_list_type_names()),
        'page' => $text['page'],
        // The start of an address is enough to sort by, and keeps whole
        // addresses out of the sort and of the next batch's place.
        'destination' => 'LEFT(' . $text['destination'] . ', 100)',
        'tracking_code' => 'short_links.tracking_code',
        'created' => 'short_links.created_timestamp',
        'last_modified' => 'short_links.last_modified_timestamp',
    );

    if ($answers) {
        $sorts['redirect_code'] = pg_short_link_list_answer_sql($modes);
    }

    return $sorts;
}

/**
 * What the search reads: the cells as they are shown. A relative time ("3
 * days ago") is not searched; the day behind it is.
 *
 * @param bool     $answers pg_short_link_redirects_ready()
 * @param bool     $modes   pg_short_link_modes_ready()
 * @param int|null $now
 * @return array pg_list_table_source()'s 'search'
 */
function pg_short_link_list_search($answers, $modes, $now = null)
{
    $now = ($now === null) ? time() : (int) $now;
    $text = pg_short_link_list_text_sql();
    // A one-time link has no name: the list knows it by its first characters.
    $name = $modes ? "IF(short_links.name = '', CONCAT(short_links.token_hint, '…'), short_links.name)" : 'short_links.name';
    $columns = array(
        $name,
        $text['page'],
        $text['destination'],
        'short_links.tracking_code',
        pg_commerce_list_username_sql('short_links.created_user_id'),
        pg_commerce_list_username_sql('short_links.last_modified_user_id'),
    );
    $labels = array(
        array('expr' => 'short_links.destination_type', 'labels' => pg_short_link_list_type_names()),
        array(
            'expr' => "CASE WHEN short_links.destination_type IN ('page', 'product_group', 'product') THEN " . pg_short_link_list_shown_name_sql('page', true)
                . " WHEN short_links.destination_type = 'file' THEN " . pg_short_link_list_shown_name_sql('files', true) . ' ELSE 0 END',
            'labels' => array('1' => '[' . lang('IN RECYCLE BIN') . ']'),
        ),
    );

    $columns = array_merge($columns, pg_commerce_list_letter_i_search($columns), array(
        pg_commerce_list_moment_search('short_links.created_timestamp', $now),
        pg_commerce_list_moment_search('short_links.last_modified_timestamp', $now),
    ));

    if ($answers) {
        $labels[] = array('expr' => 'short_links.is_pattern', 'labels' => array('1' => lang('Wildcard')));
        $labels[] = array('expr' => pg_short_link_list_answer_sql($modes), 'labels' => array('301' => pg_short_link_answer_label(301), '302' => pg_short_link_answer_label(302)));
    }

    if ($modes) {
        $state = pg_short_link_list_state_sql($now);
        $labels[] = array('expr' => $state, 'labels' => array(
            'expired' => trim(lang(array('string' => 'Expired on {var:1}', 'vars' => ''))),
            'used' => trim(lang(array('string' => 'Opened on {var:1}; no longer works', 'vars' => ''))),
            'once' => lang('One-time: works for the first visit'),
            'timed' => trim(lang(array('string' => 'Valid until {var:1}', 'vars' => ''))),
        ));
        $columns[] = pg_short_link_list_state_day_search($state, $now);
    }

    return array('columns' => $columns, 'labels' => $labels);
}

/**
 * The search column of the day in the line under a name (when a link
 * expires, expired or was opened), as get_absolute_time() writes it.
 *
 * @param string $state pg_short_link_list_state_sql()
 * @param int    $now
 * @return array a pg_list_search_where() column
 */
function pg_short_link_list_state_day_search($state, $now)
{
    $moment = '(CASE ' . $state . " WHEN 'used' THEN short_links.used_at WHEN 'expired' THEN short_links.expires_at WHEN 'timed' THEN short_links.expires_at ELSE 0 END)";
    $zone = pg_time_uses_user_zone(array()) ? (string) USER_TIMEZONE : null;

    // The clock changes of the year on both sides: the farthest a link is
    // made to last, and long enough for one that has closed.
    $date = pg_commerce_list_date_sql(function ($format) use ($moment, $now, $zone) {
        return pg_site_time_sql($moment, $format, $now - 31536000, $now + 31536000, $zone);
    }, pg_date_pattern('short', DATE_FORMAT));

    return array('expr' => 'IF(' . $moment . " = 0, '', " . $date . ')', 'term' => 'pg_commerce_list_date_term');
}

/**
 * The list's source, null for a user who may not open it.
 *
 * @param mixed      $user       validate_user()'s answer
 * @param mixed      $params     none are read
 * @param array|null $quick_edit pg_short_link_quick_edit_columns(), read
 *                               here when null
 * @return array|null pg_list_table_source()
 */
function pg_short_link_list_source($user, $params, $quick_edit = null)
{
    // The screen's gate, validate_area_access($user, 'manager').
    if (!is_array($user) || ((int) ($user['role'] ?? 9) > 2)) {
        return null;
    }

    $answers = pg_short_link_redirects_ready();
    $modes = pg_short_link_modes_ready();
    $quick_edit = is_array($quick_edit) ? $quick_edit : pg_short_link_quick_edit_columns(pg_short_link_quick_choices(), $answers, pg_short_link_name_max(), pg_short_link_url_max(), !pg_shop_off());
    $columns = pg_short_link_list_columns($answers, true);

    foreach (pg_short_link_list_sort_sql($answers, $modes) as $key => $sql) {
        $columns[$key]['sort'] = $sql;
    }

    $state = pg_list_state('view_short_links', pg_short_link_list_sort_columns(), pg_short_link_list_sort_default());

    return pg_list_table_source(array(
        'list' => 'view_short_links',
        'records' => 'short_link',
        'columns' => $columns,
        'from' => 'short_links',
        'where' => pg_short_link_list_where(),
        'id' => 'short_links.id',
        'select' => 'short_links.id',
        'search' => pg_short_link_list_search($answers, $modes),
        'levels' => $state['sorts'],
        'rows' => function ($records) use ($quick_edit) {
            $ids = array_map('intval', array_column($records, 'id'));
            $links = $ids ? array_column((array) db_items(pg_short_link_list_sql($ids)), null, 'id') : array();
            $rows = array();

            foreach ($ids as $id) {
                if (isset($links[$id])) {
                    $rows[] = array('id' => $id, 'cells' => pg_short_link_list_cells($links[$id], $quick_edit));
                }
            }

            return $rows;
        },
        'edit' => array('url' => 'view_short_links.php', 'columns' => $quick_edit),
    ));
}
