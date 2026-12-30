<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The record choice of the designer's "Clicks" layer: which records of a
 * page (an article, a product, a product group) were counted, by name, and
 * whether one of them is told to the person. The figures themselves are read
 * by pg_page_clicks_page(); the layer is assets/js/style_designer_clicks.js.
 *
 * A page can hold tens of thousands of records, so no read here adds up all
 * of them: the list takes the newest rows up to a bound, and a day is always
 * named, which lets the table's (kind, day, page_id) key find a page's rows
 * without passing over the other pages'. The key is named: the optimizer else
 * takes its first column alone and reads every page's rows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The records the list shows at once. */
const PG_DESIGNER_CLICKS_RECORDS = 20;

/** The view rows the list is made from, the newest first. */
const PG_DESIGNER_CLICKS_ROWS = 10000;

/** The records asked about at once while the list is filled. */
const PG_DESIGNER_CLICKS_CHUNK = 200;

/** The rounds of a search before it stops looking for more. */
const PG_DESIGNER_CLICKS_ROUNDS = 5;

/**
 * A record from its written form, "form.55", as in the signed tag of the
 * visitors' script. Pure.
 *
 * @param mixed $value
 * @return array type, id; '' and 0 when it names none
 */
function pg_designer_clicks_record($value)
{
    if (!is_string($value) || !preg_match('/^([a-z_]{1,20})\.([1-9][0-9]{0,9})$/D', $value, $parts)) {
        return array('type' => '', 'id' => 0);
    }

    return pg_page_clicks_item(array('type' => $parts[1], 'id' => $parts[2]));
}

/**
 * What the address the editor is opened with asks of the layer. Pure.
 *
 * @param mixed $value ?clicks=
 * @return string '' to leave it closed, '1' for all records, else the record
 */
function pg_designer_clicks_open($value)
{
    if (!is_string($value) || ($value === '') || ($value === '0')) {
        return '';
    }

    if ($value === '1') {
        return '1';
    }

    $record = pg_designer_clicks_record($value);

    // 'x' names no record, so the layer says that it could not be shown.
    return ($record['id'] > 0) ? $record['type'] . '.' . $record['id'] : 'x';
}

/**
 * The days of a period, the newest first, for an IN (). Pure.
 *
 * @param string $to   Y-m-d
 * @param int    $days
 * @return string
 */
function pg_designer_clicks_days_sql($to, $days)
{
    $list = array();
    $at = strtotime($to . ' 12:00:00 UTC');

    for ($i = 0; $i < $days; $i++) {
        $list[] = "'" . gmdate('Y-m-d', $at - ($i * 86400)) . "'";
    }

    return implode(',', $list);
}

/**
 * The first day within so many days that a record of the page was viewed.
 *
 * @param int    $page_id
 * @param string $to   Y-m-d
 * @param int    $days
 * @return string Y-m-d, '' when none was
 */
function pg_designer_clicks_since($page_id, $to, $days)
{
    if (!pg_page_clicks_records_ready()) {
        return '';
    }

    return (string) db_value("SELECT day FROM page_click_daily FORCE INDEX (idx_kind_day_page) WHERE kind = 'view' AND page_id = " . (int) $page_id
        . " AND day IN (" . pg_designer_clicks_days_sql($to, $days) . ") AND item_id > 0 ORDER BY day LIMIT 1");
}

/**
 * Of the records asked, those the person is told by name: articles and
 * products by the one rule (pg_content_named()), whatever the role, so a
 * record that is gone or not complete is not told either; a product group
 * that is not in the bin, with commerce on, and to a user (role 3) who does
 * not manage the shop only one that is on, as a product.
 *
 * @param array $user
 * @param array $ids  form, product, product_group => ids
 * @return array the same, only the ids told
 */
function pg_designer_clicks_told($user, array $ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/moves.php');

    $ids += array('form' => array(), 'product' => array(), 'product_group' => array());
    $named = pg_content_named($user, array('form' => $ids['form'], 'product' => $ids['product']));
    $told = array(
        'form' => array_values(array_intersect($ids['form'], array_keys($named['form']))),
        'product' => array_values(array_intersect($ids['product'], array_keys($named['product']))),
        'product_group' => array(),
    );

    if ($ids['product_group'] && defined('ECOMMERCE') && (ECOMMERCE === true)) {
        $all = ((int) $user['role'] < 3) || !empty($user['manage_ecommerce']);
        $told['product_group'] = array_map('intval', (array) db_values(
            "SELECT id FROM product_groups WHERE id IN (" . implode(',', array_map('intval', $ids['product_group'])) . ")"
            . ($all ? '' : " AND enabled = '1'") . pg_catalog_bin_live_sql('product_groups')));
    }

    return $told;
}

/**
 * The records with their names and a quiet word beside each: the form of an
 * article, or what the record is.
 *
 * @param array[] $records type, id, any other key kept
 * @return array[] with key, name, detail
 */
function pg_designer_clicks_named(array $records)
{
    $ids = array('form' => array(), 'product' => array(), 'product_group' => array());

    foreach ($records as $record) {
        $ids[$record['type']][] = (int) $record['id'];
    }

    $names = array();

    if ($ids['form']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_records.php');

        foreach (pg_visitor_records_read($ids['form']) as $id => $form) {
            $names['form.' . $id] = array(($form['title'] !== '') ? $form['title'] : $form['reference_code'], $form['form_name']);
        }
    }

    foreach (array('product' => array('products', lang('Product')), 'product_group' => array('product_groups', lang('Product Group'))) as $type => $kind) {
        $rows = $ids[$type] ? db_items("SELECT id, name, short_description FROM " . $kind[0] . " WHERE id IN (" . implode(',', $ids[$type]) . ")") : array();

        foreach (is_array($rows) ? $rows : array() as $row) {
            $name = trim((string) $row['name']);
            $names[$type . '.' . (int) $row['id']] = array(($name !== '') ? $name : trim((string) $row['short_description']), $kind[1]);
        }
    }

    foreach ($records as $i => $record) {
        $key = $record['type'] . '.' . (int) $record['id'];
        $name = isset($names[$key]) ? $names[$key] : array('', '');
        $records[$i]['key'] = $key;
        $records[$i]['name'] = ($name[0] !== '') ? $name[0] : lang('Untitled');
        $records[$i]['detail'] = (string) $name[1];
    }

    return $records;
}

/**
 * One record of the layer, or null when it is unknown, gone or not told to
 * the person; the answer does not tell which.
 *
 * @param array $user
 * @param mixed $value "form.55"
 * @return array|null type, id, key, name, detail
 */
function pg_designer_clicks_one($user, $value)
{
    $record = pg_designer_clicks_record($value);

    if (($record['id'] <= 0) || !pg_page_clicks_records_ready()) {
        return null;
    }

    $told = pg_designer_clicks_told($user, array($record['type'] => array($record['id'])));

    if (!$told[$record['type']]) {
        return null;
    }

    $named = pg_designer_clicks_named(array($record));

    return $named[0];
}

/**
 * The records with views added up from the newest rows, most viewed first.
 *
 * @param int    $page_id
 * @param string $days_sql
 * @param int    $rows     the most rows read
 * @return array "form.55" => views in the rows read
 */
function pg_designer_clicks_counted($page_id, $days_sql, $rows)
{
    $views = array();
    $read = db_items("SELECT item_type, item_id, hits FROM page_click_daily FORCE INDEX (idx_kind_day_page) WHERE kind = 'view' AND page_id = " . (int) $page_id
        . " AND day IN (" . $days_sql . ") AND item_id > 0 ORDER BY day DESC LIMIT " . (int) $rows);

    foreach (is_array($read) ? $read : array() as $row) {
        $key = $row['item_type'] . '.' . (int) $row['item_id'];
        $views[$key] = (isset($views[$key]) ? $views[$key] : 0) + (int) $row['hits'];
    }

    arsort($views);

    return $views;
}

/**
 * The records counted on the page whose name holds the words, a part at a
 * time, the newest records first.
 *
 * @param string $type
 * @param int    $page_id
 * @param string $days_sql
 * @param string $term
 * @param bool   $shop     the person manages the shop: the barcodes too,
 *                         which are the shop's own
 * @param int[]  $forms    the forms the page's articles are of
 * @param int    $below    ids under this one, 0 for all
 * @return int[]
 */
function pg_designer_clicks_search($type, $page_id, $days_sql, $term, $shop, array $forms, $below)
{
    $like = e(pg_preview_as_like($term));
    $table = ($type === 'form') ? 'forms' : (($type === 'product') ? 'products' : 'product_groups');
    $counted = " AND EXISTS (SELECT 1 FROM page_click_daily AS c WHERE c.item_type = '" . $type . "' AND c.item_id = " . $table . ".id"
        . " AND c.kind = 'view' AND c.day IN (" . $days_sql . ") AND c.page_id = " . (int) $page_id . ")"
        . (($below > 0) ? ' AND ' . $table . '.id < ' . (int) $below : '')
        . ' ORDER BY ' . $table . '.id DESC LIMIT ' . PG_DESIGNER_CLICKS_CHUNK;

    if ($type === 'form') {
        if (!$forms) {
            return array();
        }

        $sql = "SELECT forms.id FROM forms WHERE forms.page_id IN (" . implode(',', array_map('intval', $forms)) . ")"
            . " AND (forms.reference_code LIKE '" . $like . "' OR EXISTS (SELECT 1 FROM form_data"
            . " INNER JOIN form_fields ON form_fields.id = form_data.form_field_id AND form_fields.rss_field = 'title'"
            . " WHERE form_data.form_id = forms.id AND form_data.data LIKE '" . $like . "'))";
    } elseif ($type === 'product') {
        $sql = 'SELECT products.id FROM products WHERE ' . pg_product_search_sql($term, 'products', 'panel', array(), null, $shop ? null : false);
    } else {
        // The name the list shows (pg_designer_clicks_named()).
        $sql = "SELECT product_groups.id FROM product_groups"
            . " WHERE (CASE WHEN product_groups.name <> '' THEN product_groups.name ELSE product_groups.short_description END) LIKE '" . $like . "'";
    }

    $ids = db_values($sql . $counted);

    return array_map('intval', is_array($ids) ? $ids : array());
}

/**
 * The records the choice offers: those viewed on the page in the period, told
 * to the person, most viewed first. Judged before the cut, so the list is
 * full and nobody learns of a record they are not told.
 *
 * @param array  $user
 * @param int    $page_id
 * @param string $to   the last day, Y-m-d
 * @param int    $days
 * @param string $q    '' for all, else words of the name
 * @return array rows (key, name, detail, views), more
 */
function pg_designer_clicks_records($user, $page_id, $to, $days, $q = '')
{
    $out = array('rows' => array(), 'more' => false);

    if (!pg_page_clicks_records_ready() || ((int) $page_id <= 0)) {
        return $out;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_preview_render.php');

    $days_sql = pg_designer_clicks_days_sql($to, $days);
    $term = pg_preview_as_search_term($q);
    // A search needs the forms of the page's articles alone.
    $counted = pg_designer_clicks_counted($page_id, $days_sql, ($term === '') ? PG_DESIGNER_CLICKS_ROWS : 1000);
    $most = PG_DESIGNER_CLICKS_RECORDS + 1;
    $kept = array();

    if ($term === '') {
        foreach (array_chunk(array_keys($counted), PG_DESIGNER_CLICKS_CHUNK) as $keys) {
            $told = pg_designer_clicks_told_keys($user, $keys);
            $kept = array_merge($kept, $told);

            if (count($kept) >= $most) {
                break;
            }
        }

        $out['more'] = count($kept) >= $most;
        $kept = array_slice($kept, 0, PG_DESIGNER_CLICKS_RECORDS);
    } else {
        $ids = array('form' => array(), 'product' => array(), 'product_group' => array());

        foreach (array_keys($counted) as $key) {
            $record = pg_designer_clicks_record($key);

            if ($record['id'] > 0) {
                $ids[$record['type']][] = $record['id'];
            }
        }

        $forms = $ids['form'] ? db_values("SELECT DISTINCT page_id FROM forms WHERE id IN (" . implode(',', $ids['form']) . ")") : array();
        $shop = ((int) $user['role'] < 3) || !empty($user['manage_ecommerce']);

        foreach (array_keys(array_filter($ids)) as $type) {
            $below = 0;

            for ($round = 1; $round <= PG_DESIGNER_CLICKS_ROUNDS; $round++) {
                $found = pg_designer_clicks_search($type, $page_id, $days_sql, $term, $shop, is_array($forms) ? $forms : array(), $below);
                $told = pg_designer_clicks_told($user, array($type => $found));

                foreach ($told[$type] as $id) {
                    $kept[] = $type . '.' . $id;
                }

                if (count($found) < PG_DESIGNER_CLICKS_CHUNK) {
                    break;
                }

                if ((count($kept) >= $most) || ($round === PG_DESIGNER_CLICKS_ROUNDS)) {
                    $out['more'] = true;
                    break;
                }

                $below = min($found);
            }
        }
    }

    $views = pg_designer_clicks_views($kept, $page_id, $days_sql);
    $order = array_flip($kept);

    uksort($views, function ($a, $b) use ($views, $order) {
        return ($views[$b] - $views[$a]) ?: ($order[$a] - $order[$b]);
    });

    if (count($views) > PG_DESIGNER_CLICKS_RECORDS) {
        $out['more'] = true;
        $views = array_slice($views, 0, PG_DESIGNER_CLICKS_RECORDS, true);
    }

    $records = array();

    foreach ($views as $key => $count) {
        $records[] = pg_designer_clicks_record($key) + array('views' => $count);
    }

    foreach (pg_designer_clicks_named($records) as $record) {
        $out['rows'][] = array('key' => $record['key'], 'name' => $record['name'], 'detail' => $record['detail'], 'views' => $record['views']);
    }

    return $out;
}

/**
 * pg_designer_clicks_told() over written records, in the order they came.
 *
 * @param array    $user
 * @param string[] $keys "form.55"
 * @return string[]
 */
function pg_designer_clicks_told_keys($user, array $keys)
{
    $ids = array('form' => array(), 'product' => array(), 'product_group' => array());

    foreach ($keys as $key) {
        $record = pg_designer_clicks_record($key);

        if ($record['id'] > 0) {
            $ids[$record['type']][] = $record['id'];
        }
    }

    $told = array();

    foreach (pg_designer_clicks_told($user, $ids) as $type => $list) {
        foreach ($list as $id) {
            $told[$type . '.' . $id] = true;
        }
    }

    return array_values(array_filter($keys, function ($key) use ($told) {
        return isset($told[$key]);
    }));
}

/**
 * The views of a few records on the page, over all devices.
 *
 * @param string[] $keys
 * @param int      $page_id
 * @param string   $days_sql
 * @return array "form.55" => views
 */
function pg_designer_clicks_views(array $keys, $page_id, $days_sql)
{
    $views = array_fill_keys($keys, 0);
    $ids = array();

    foreach ($keys as $key) {
        $record = pg_designer_clicks_record($key);
        $ids[$record['type']][] = $record['id'];
    }

    foreach ($ids as $type => $list) {
        $rows = db_items("SELECT item_id, SUM(hits) AS views FROM page_click_daily WHERE item_type = '" . $type . "' AND item_id IN (" . implode(',', $list) . ")"
            . " AND kind = 'view' AND day IN (" . $days_sql . ") AND page_id = " . (int) $page_id . " GROUP BY item_id");

        foreach (is_array($rows) ? $rows : array() as $row) {
            $views[$type . '.' . (int) $row['item_id']] = (int) $row['views'];
        }
    }

    return $views;
}
