<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Content moves card: the three articles or products whose views rose
 * most over the last 30 days against the 30 days before, and the three that
 * fell most, each named with its kind.
 *
 * The rule of a move (pg_content_move()), its reading (pg_content_moves())
 * and the rule of which records a person is told by name
 * (pg_content_named()) are the Visitors screen's as well, so this file loads
 * without the dashboard. Views come from visitor_content_hourly alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The least change between the two periods that counts, in percent. */
const PG_CONTENT_MOVE_PERCENT = 25;

/** The least change that counts, in views. */
const PG_CONTENT_MOVE_VIEWS = 10;

/** The views the earlier period needs, unless the record is new. */
const PG_CONTENT_MOVE_BEFORE = 20;

/** How many records each of the card's two lists names. */
const PG_DASHBOARD_V2_MOVES_ROWS = 3;

/**
 * How a record moved between two periods of the same length, null when the
 * change is too small to be told. Pure.
 *
 * @param int  $now    views in the period
 * @param int  $before views in the earlier period
 * @param bool $is_new published in the period (pg_content_move_is_new())
 * @return array|null kind (rising, falling, new), percent (0 for a new one)
 */
function pg_content_move($now, $before, $is_new = false)
{
    $now = max(0, (int) $now);
    $before = max(0, (int) $before);
    $change = $now - $before;

    if (abs($change) < PG_CONTENT_MOVE_VIEWS) {
        return null;
    }

    if ($is_new && ($change > 0)) {
        return array('kind' => 'new', 'percent' => 0);
    }

    if (($before < PG_CONTENT_MOVE_BEFORE) || (abs($change) * 100 < PG_CONTENT_MOVE_PERCENT * $before)) {
        return null;
    }

    return array(
        'kind'    => ($change > 0) ? 'rising' : 'falling',
        'percent' => (int) round(abs($change) * 100 / $before),
    );
}

/**
 * Whether a record was published in a period. A date not known (0) is not.
 * Pure.
 *
 * @param int $published
 * @param int $from_ts
 * @param int $to_ts excluded
 * @return bool
 */
function pg_content_move_is_new($published, $from_ts, $to_ts)
{
    return ((int) $published > 0) && ((int) $published >= (int) $from_ts) && ((int) $published < (int) $to_ts);
}

/**
 * The two lists: the largest rise first with the new records after the
 * risen ones, the most viewed first; the largest fall first. The same share
 * is ordered by the views it stands for. Pure.
 *
 * @param array[] $rows  each with type, id, now, before, is_new
 * @param int     $limit rows a list, 0 for all
 * @return array rising, falling: the rows with their kind and percent
 */
function pg_content_moves_pick(array $rows, $limit = 0)
{
    $lists = array('rising' => array(), 'falling' => array());

    foreach ($rows as $row) {
        $move = pg_content_move($row['now'], $row['before'], !empty($row['is_new']));

        if ($move !== null) {
            $lists[($move['kind'] === 'falling') ? 'falling' : 'rising'][] = $move + $row;
        }
    }

    foreach ($lists as $name => $list) {
        usort($list, function ($a, $b) {
            return ((int) ($a['kind'] === 'new') <=> (int) ($b['kind'] === 'new'))
                ?: ($b['percent'] <=> $a['percent'])
                ?: (abs($b['now'] - $b['before']) <=> abs($a['now'] - $a['before']))
                ?: strcmp($a['type'], $b['type'])
                ?: ($a['id'] <=> $b['id']);
        });

        $lists[$name] = ($limit > 0) ? array_slice($list, 0, (int) $limit) : $list;
    }

    return $lists;
}

/**
 * The query of the views each record had in the two periods, those left out
 * whose change is under the least one. The earlier period stops at the hour
 * the period has reached. Pure.
 *
 * CONCAT() keeps the read on idx_date_content, which holds every column it
 * needs; the index that starts with the item's type would read the whole
 * history. The rows are grouped by numbers: a grouping by the text of the
 * type takes half as long again.
 *
 * @param array    $period pg_visitor_period()
 * @param string[] $types  form, product
 * @return string
 */
function pg_content_moves_views_sql(array $period, array $types)
{
    $before_end = max((int) $period['previous_from_ts'], (int) $period['previous_to_ts'] - 1);
    $before_last = date('Y-m-d', $before_end);
    $types = array_intersect(array('form', 'product'), $types);

    return "SELECT (item_type = 'product') AS is_product, item_id,
            SUM(CASE WHEN stat_date >= '" . date('Y-m-d', (int) $period['from_ts']) . "' THEN views ELSE 0 END) AS views_now,
            SUM(CASE WHEN stat_date < '" . $before_last . "' OR (stat_date = '" . $before_last . "' AND stat_hour <= " . (int) date('G', $before_end) . ") THEN views ELSE 0 END) AS views_before
        FROM visitor_content_hourly
        WHERE stat_date >= '" . date('Y-m-d', (int) $period['previous_from_ts']) . "'
            AND stat_date <= '" . date('Y-m-d', max((int) $period['from_ts'], (int) $period['to_ts'] - 1)) . "'
            AND CONCAT(item_type, '') IN ('" . implode("', '", $types) . "')
            AND item_id > 0
        GROUP BY is_product, item_id
        HAVING ABS(views_now - views_before) >= " . PG_CONTENT_MOVE_VIEWS;
}

/**
 * The records that rose and fell in the last 30 days, of those the person
 * may see, with their names. Articles are the records of the blog's form and
 * of the collections; another form's records are never among them.
 *
 * @param array    $user  id, role, manage_ecommerce
 * @param string[] $types form, product; a product only with commerce on
 * @param int      $limit rows a list, 0 for all
 * @param int|null $now
 * @return array rising, falling: rows with type, id, name, group (an
 *               article's form), now, before, kind, percent
 */
function pg_content_moves($user, array $types = array('form', 'product'), $limit = 0, $now = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_periods.php');

    $none = array('rising' => array(), 'falling' => array());

    if (!defined('ECOMMERCE') || (ECOMMERCE !== true)) {
        $types = array_diff($types, array('product'));
    }

    if (!$types || !pg_visitor_rollup_ready()) {
        return $none;
    }

    $period = pg_visitor_period(array('p' => '30d'), ($now === null) ? time() : (int) $now);
    $views = array();

    foreach ((array) db_items(pg_content_moves_views_sql($period, $types)) as $row) {
        $views[] = array('type' => $row['is_product'] ? 'product' : 'form', 'id' => (int) $row['item_id'], 'now' => (int) $row['views_now'], 'before' => (int) $row['views_before']);
    }

    $rows = pg_content_moves_candidates($views);
    $named = pg_content_named($user, array('form' => array_keys($rows['form']), 'product' => array_keys($rows['product'])));
    $lists = pg_content_moves_pick(array_merge(
        pg_content_moves_articles($rows['form'], $named['form'], $period),
        pg_content_moves_products($rows['product'], $named['product'], $period)), $limit);

    return pg_content_moves_names($lists);
}

/**
 * The rows that may be a move, by type and id: one the rule leaves out
 * whenever it was published is not looked up. Pure.
 *
 * @param array[] $views each with type, id, now, before
 * @return array form => id => row, product => id => row
 */
function pg_content_moves_candidates(array $views)
{
    $rows = array('form' => array(), 'product' => array());

    foreach ($views as $row) {
        if (pg_content_move($row['now'], $row['before']) || pg_content_move($row['now'], $row['before'], true)) {
            $rows[$row['type']][$row['id']] = $row;
        }
    }

    return $rows;
}

/**
 * The records a person is told by name, of those asked: the one rule of
 * every list that names a record by its title. Articles are the complete
 * records of the blog's form and of the collections, never of another form:
 * a user (role 3) is told one in a folder they may edit or one its record
 * page shows them. Products and product groups only with commerce on and out
 * of the recycle bin: a user is told one on sale, any one when they manage
 * the shop. The rights are read once however many records are asked; a failed
 * read names none.
 *
 * @param array $user id, role, manage_ecommerce
 * @param array $ids  form => record ids, product => product ids,
 *                    product_group => group ids
 * @return array form => id => array(form_page_id, submitted), product => id
 *               => array(created), product_group => id => array()
 */
function pg_content_named($user, array $ids)
{
    $shop = defined('ECOMMERCE') && (ECOMMERCE === true);

    return array(
        'form'          => empty($ids['form']) ? array() : pg_content_named_articles($ids['form'], $user),
        'product'       => (!$shop || empty($ids['product'])) ? array() : pg_content_named_products($ids['product'], $user),
        'product_group' => (!$shop || empty($ids['product_group'])) ? array() : pg_content_named_groups($ids['product_group'], $user),
    );
}

/**
 * The articles of pg_content_named().
 *
 * @param int[] $ids
 * @param array $user id, role
 * @return array record id => form_page_id, submitted
 */
function pg_content_named_articles(array $ids, $user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');

    $all = ((int) $user['role'] < 3);
    $edits = $all ? '1' : pg_page_judged_folder_sql(get_folders_that_user_has_access_to((int) $user['id']));
    $forms = array();

    foreach ((array) db_items(
        "SELECT forms.id, forms.page_id, forms.submitted_timestamp, " . $edits . " AS edits
        FROM forms
        INNER JOIN page ON page.page_id = forms.page_id
        WHERE forms.id IN (" . implode(',', array_map('intval', $ids)) . ")
            AND forms.complete = 1
            AND " . pg_form_content_sql('forms', pg_form_content_context()) . pg_designer_not_binned_sql('page.page_folder')) as $record) {
        $forms[(int) $record['page_id']][(int) $record['id']] = array('submitted' => (int) $record['submitted_timestamp'], 'edits' => !empty($record['edits']));
    }

    $named = array();

    foreach ($forms as $form_page_id => $records) {
        $hidden = array_keys(array_filter($records, function ($record) {
            return !$record['edits'];
        }));

        if ($hidden) {
            $records = array_diff_key($records, array_flip(array_diff($hidden, pg_content_moves_shown($form_page_id, $hidden))));
        }

        foreach ($records as $id => $record) {
            $named[$id] = array('form_page_id' => $form_page_id, 'submitted' => $record['submitted']);
        }
    }

    return $named;
}

/**
 * The products of pg_content_named().
 *
 * @param int[] $ids
 * @param array $user role, manage_ecommerce
 * @return array product id => created
 */
function pg_content_named_products(array $ids, $user)
{
    $all = ((int) $user['role'] < 3) || !empty($user['manage_ecommerce']);
    $named = array();

    foreach ((array) db_items(
        "SELECT products.id, products.created_timestamp FROM products
        WHERE products.id IN (" . implode(',', array_map('intval', $ids)) . ")"
        . ($all ? '' : " AND products.enabled = '1'") . pg_catalog_bin_live_sql('products')) as $product) {
        $named[(int) $product['id']] = array('created' => (int) $product['created_timestamp']);
    }

    return $named;
}

/**
 * The product groups of pg_content_named().
 *
 * @param int[] $ids
 * @param array $user role, manage_ecommerce
 * @return array group id => array()
 */
function pg_content_named_groups(array $ids, $user)
{
    $all = ((int) $user['role'] < 3) || !empty($user['manage_ecommerce']);

    return array_fill_keys(array_map('intval', (array) db_values(
        "SELECT id FROM product_groups WHERE id IN (" . implode(',', array_map('intval', $ids)) . ")"
        . ($all ? '' : " AND enabled = '1'") . pg_catalog_bin_live_sql('product_groups'))), array());
}

/**
 * Lists of content rows without the records a user (role 3) is not told by
 * name; any other person's lists are answered as they came. Judge a list
 * before it is cut, so it stays full. All the lists are judged together.
 *
 * @param array $lists name => rows with item_type (form, product,
 *                     product_group; any other is no record) and item_id
 * @param array $user  id, role, manage_ecommerce
 * @return array
 */
function pg_content_named_lists(array $lists, $user)
{
    if ((int) $user['role'] < 3) {
        return $lists;
    }

    $ids = array('form' => array(), 'product' => array(), 'product_group' => array());

    foreach ($lists as $rows) {
        foreach ($rows as $row) {
            if (isset($ids[$row['item_type']])) {
                $ids[$row['item_type']][(int) $row['item_id']] = (int) $row['item_id'];
            }
        }
    }

    $named = pg_content_named($user, $ids);

    foreach ($lists as $name => $rows) {
        $lists[$name] = pg_content_named_keep($rows, $named);
    }

    return $lists;
}

/**
 * The rows that are no record, and the records named. Pure.
 *
 * @param array $rows  as in pg_content_named_lists()
 * @param array $named pg_content_named()
 * @return array a list
 */
function pg_content_named_keep(array $rows, array $named)
{
    return array_values(array_filter($rows, function ($row) use ($named) {
        return !in_array($row['item_type'], array('form', 'product', 'product_group'), true) || isset($named[$row['item_type']][(int) $row['item_id']]);
    }));
}

/**
 * The moved articles the person is told by name, each with whether it is
 * new.
 *
 * @param array $rows   record id => row
 * @param array $named  pg_content_named()['form']
 * @param array $period pg_visitor_period()
 * @return array[] rows with is_new
 */
function pg_content_moves_articles(array $rows, array $named, array $period)
{
    $forms = array();

    foreach ($named as $id => $record) {
        $forms[$record['form_page_id']][$id] = $record['submitted'];
    }

    $out = array();

    foreach ($forms as $form_page_id => $records) {
        // Only one that rose from too few views, sent before the period, can
        // turn new by the date its record page held it back to.
        $late = array();

        foreach ($records as $id => $submitted) {
            if (($rows[$id]['now'] > $rows[$id]['before']) && ($submitted < $period['from_ts'])) {
                $late[$id] = $submitted;
            }
        }

        $published = $late ? pg_content_moves_published($form_page_id, $late) : array();

        foreach ($records as $id => $submitted) {
            $out[] = $rows[$id] + array('is_new' => pg_content_move_is_new($published[$id] ?? $submitted, $period['from_ts'], $period['to_ts']));
        }
    }

    return $out;
}

/**
 * Those of a form's records that its record pages show to the person signed
 * in. A form without a record page shows none.
 *
 * @param int   $form_page_id
 * @param int[] $ids
 * @return int[]
 */
function pg_content_moves_shown($form_page_id, array $ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reference_titles.php');

    if (!pg_form_reference_has_record_page($form_page_id)) {
        return array();
    }

    $shown = pg_reference_shown_sql($form_page_id, false);

    if ($shown === null) {
        return $ids;
    }

    return array_map('intval', (array) db_values(
        "SELECT forms.id FROM forms
        WHERE forms.page_id = '" . (int) $form_page_id . "' AND forms.id IN (" . implode(',', array_map('intval', $ids)) . ") AND " . $shown));
}

/**
 * When some of a form's records went on the site (pg_record_published()),
 * the date field its record page holds them back with read for all at once.
 *
 * @param int   $form_page_id
 * @param array $submitted record id => forms.submitted_timestamp
 * @return array record id => moment; empty when no date holds them back
 */
function pg_content_moves_published($form_page_id, array $submitted)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_live_time.php');

    $page = pg_ap_record_page($form_page_id);
    $filters = $page ? pg_sw_record_view_filters($page['cfg']) : array();
    $field_id = pg_record_published_field_id($form_page_id, $filters);
    $out = array();

    if ($field_id <= 0) {
        return $out;
    }

    foreach ((array) db_items(
        "SELECT form_id, data FROM form_data
        WHERE form_id IN (" . implode(',', array_map('intval', array_keys($submitted))) . ") AND form_field_id = '" . (int) $field_id . "'") as $row) {
        $out[(int) $row['form_id']] = pg_record_published($submitted[(int) $row['form_id']], (string) $row['data'], $filters);
    }

    return $out;
}

/**
 * The moved products the person is told by name, each with whether it is
 * new.
 *
 * @param array $rows   product id => row
 * @param array $named  pg_content_named()['product']
 * @param array $period pg_visitor_period()
 * @return array[] rows with is_new
 */
function pg_content_moves_products(array $rows, array $named, array $period)
{
    $out = array();

    foreach ($named as $id => $product) {
        $out[] = $rows[$id] + array('is_new' => pg_content_move_is_new($product['created'], $period['from_ts'], $period['to_ts']));
    }

    return $out;
}

/**
 * The lists with each row's name and an article's form, one read a kind.
 *
 * @param array $lists pg_content_moves_pick()
 * @return array
 */
function pg_content_moves_names(array $lists)
{
    $ids = array('form' => array(), 'product' => array());

    foreach ($lists as $list) {
        foreach ($list as $row) {
            $ids[$row['type']][] = (int) $row['id'];
        }
    }

    $names = array('form' => array(), 'product' => array());

    if ($ids['form']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_records.php');

        foreach (pg_visitor_records_read($ids['form']) as $id => $record) {
            $names['form'][$id] = array(($record['title'] !== '') ? $record['title'] : $record['reference_code'], $record['form_name']);
        }
    }

    if ($ids['product']) {
        foreach ((array) db_items("SELECT id, name, short_description FROM products WHERE id IN (" . implode(',', $ids['product']) . ")") as $product) {
            $names['product'][(int) $product['id']] = array(trim(pg_product_store_name($product['short_description'], $product['name'])), '');
        }
    }

    foreach ($lists as $kind => $list) {
        foreach ($list as $index => $row) {
            list($name, $group) = $names[$row['type']][$row['id']] ?? array('', '');
            $lists[$kind][$index] += array('name' => ($name !== '') ? $name : lang('Untitled'), 'group' => $group);
        }
    }

    return $lists;
}

/**
 * One row of the card. Pure apart from lang().
 *
 * @param array $row of pg_content_moves()
 * @return array text, note, value, label, move, change (as drawn), spoken
 *               (as read out)
 */
function pg_dashboard_v2_moves_row(array $row)
{
    if ($row['type'] === 'product') {
        $note = lang('Product');
    } else {
        $note = ($row['group'] === '') ? lang('Article') : lang(array('string' => 'Article · {var:1}', 'vars' => $row['group']));
    }

    $percent = pg_format_number($row['percent'], 0);
    $words = array(
        'new'     => lang('New'),
        'rising'  => lang(array('string' => 'up {var:1}%', 'vars' => $percent)),
        'falling' => lang(array('string' => 'down {var:1}%', 'vars' => $percent)),
    );

    return array(
        'text'   => $row['name'],
        'note'   => $note,
        'value'  => pg_format_number($row['now'], 0),
        'label'  => lang(array('string' => 'Views: {var:1}, in the 30 days before: {var:2}', 'vars' => array(pg_format_number($row['now'], 0), pg_format_number($row['before'], 0)))),
        'move'   => $row['kind'],
        'change' => ($row['kind'] === 'new') ? $words['new'] : lang(array('string' => '{var:1}%', 'vars' => $percent)),
        'spoken' => $words[$row['kind']],
    );
}

function pg_dashboard_v2_card_moves($user, $period, $compare)
{
    if (!pg_dashboard_v2_gate('visitors', $user)) {
        return array('status' => 'denied');
    }

    $lists = pg_content_moves($user, array('form', 'product'), PG_DASHBOARD_V2_MOVES_ROWS);
    $groups = array();

    foreach (array('rising' => lang('Rising'), 'falling' => lang('Falling')) as $kind => $title) {
        if ($lists[$kind]) {
            $groups[] = array('title' => $title, 'rows' => array_map('pg_dashboard_v2_moves_row', $lists[$kind]));
        }
    }

    return array('status' => 'success', 'data' => array(
        'span'   => lang('last 30 days'),
        'groups' => $groups,
        'none'   => lang('No article or product rose or fell enough to be listed.'),
        'url'    => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_visitors_section_url('content', 'p=30d'),
        'link'   => lang('Open in Visitors'),
    ));
}
