<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Keeps a product's rows in the tag clouds of the search results pages that
 * also search the shop: in the cloud of each page whose product group covers
 * a group the product is in, and in no other. Every door that writes a
 * product's groups, its keywords or whether it is on sale calls
 * pg_tag_cloud_follow_products() after its write, and the maker of a variant
 * set pg_tag_cloud_follow_set(); a change of a product group itself builds
 * the page again (includes/fn/seo.php).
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

/**
 * The search results pages whose product group covers what is listed in a
 * group, by the rule pg_product_group_covers() walks down with: the page's own
 * group, or a browse group reached from it through browse groups; a variant
 * set as an item is listed in the group above it. A page set to a group that is gone covers nothing; one set
 * to no group (0) covers the whole shop. Pure.
 *
 * @param int   $group_id
 * @param array $groups   group id => parent_id, display_type; the group and
 *                        those above it, and the pages' own groups
 * @param array $pages    page id => product group id
 * @param bool  $is_item  the group is a variant set asked for itself, not for
 *                        the products in it
 * @return int[] page ids
 */
function pg_tag_cloud_group_pages($group_id, $groups, $pages, $is_item = false)
{
    // Each group the walk up from here passes covers this one.
    $covering = array();

    if (isset($groups[$group_id])) {
        $covering[$group_id] = true;
        $at = $group_id;

        while (isset($groups[$at]) && (($groups[$at]['display_type'] === 'browse') || ($is_item && ($at === $group_id)))) {
            $at = (int) $groups[$at]['parent_id'];

            if (isset($covering[$at])) {
                break;
            }

            $covering[$at] = true;
        }
    }

    $found = array();

    foreach ($pages as $page_id => $root_id) {
        if (isset($covering[$root_id]) && (($root_id === 0) || isset($groups[$root_id]))) {
            $found[] = $page_id;
        }
    }

    return $found;
}

/**
 * The words a product offers, as the build of a whole page stores them: each
 * trimmed and once, "10.0" counted as "10", cut to the column's 100
 * characters. Pure.
 *
 * @param string $keywords comma separated
 * @return string[]
 */
function pg_tag_cloud_product_words($keywords)
{
    $words = array();

    foreach (explode(',', (string) $keywords) as $word) {
        $word = trim($word);

        // Compared loosely on purpose, as the build does.
        if (($word !== '') && !in_array($word, $words)) {
            $words[] = $word;
        }
    }

    return array_values(array_unique(array_map(function ($word) {
        return mb_substr($word, 0, 100);
    }, $words)));
}

/**
 * Brings the tag cloud rows of these products in line with the products as
 * they are stored now. Only the difference is written, for these products
 * alone, so a product's save costs the same in a shop of any size. A shop
 * without a search results page that searches products is one read.
 *
 * @param int|int[] $product_ids
 */
function pg_tag_cloud_follow_products($product_ids)
{
    $product_ids = array_filter(array_unique(array_map('intval', (array) $product_ids)), function ($product_id) {
        return $product_id > 0;
    });

    if (!$product_ids) {
        return;
    }

    $pages = _pg_tag_cloud_pages();

    if (!$pages) {
        return;
    }

    foreach (array_chunk($product_ids, 500) as $chunk) {
        _pg_tag_cloud_follow_chunk($chunk, $pages);
    }
}

/**
 * Brings the tag cloud rows of one variant set in line with the set as it is
 * stored: its own keywords, in the cloud of each page that lists it. For a
 * set just made, so that making many of them builds no page.
 *
 * @param int $group_id
 */
function pg_tag_cloud_follow_set($group_id)
{
    $group_id = (int) $group_id;
    $pages = ($group_id > 0) ? _pg_tag_cloud_pages() : array();
    $set = $pages ? db_item("SELECT id, keywords FROM product_groups WHERE (id = '" . $group_id . "') AND (display_type = 'select')") : null;

    if (!is_array($set)) {
        return;
    }

    $groups = _pg_tag_cloud_groups_above(array_merge(array($group_id), array_values($pages)));
    $member_of = array_fill_keys(pg_tag_cloud_group_pages($group_id, $groups, $pages, true), true);

    _pg_tag_cloud_write('product_group', array($group_id), array($group_id => $member_of), $member_of ? array($group_id => pg_tag_cloud_product_words($set['keywords'])) : array());
}

/**
 * The search results pages that search the shop: page id => product group id.
 *
 * @return array
 */
function _pg_tag_cloud_pages()
{
    $pages = array();

    foreach (db_items("SELECT page_id, product_group_id FROM search_results_pages WHERE search_catalog_items = '1'") as $page) {
        $pages[(int) $page['page_id']] = (int) $page['product_group_id'];
    }

    return $pages;
}

/**
 * These groups and all above them, read a level at a time.
 *
 * @param int[] $wanted
 * @return array group id => id, parent_id, display_type
 */
function _pg_tag_cloud_groups_above($wanted)
{
    $groups = array();
    $asked = array(0 => true);

    while ($wanted = array_diff(array_unique($wanted), array_keys($asked))) {
        $asked += array_fill_keys($wanted, true);
        $rows = db_items("SELECT id, parent_id, display_type FROM product_groups WHERE id IN (" . implode(',', $wanted) . ")");
        $wanted = array();

        foreach ($rows as $row) {
            $groups[(int) $row['id']] = $row;
            $wanted[] = (int) $row['parent_id'];
        }
    }

    return $groups;
}

/**
 * pg_tag_cloud_follow_products() for up to 500 products.
 *
 * @param int[] $product_ids not empty
 * @param array $pages       page id => product group id, not empty
 */
function _pg_tag_cloud_follow_chunk($product_ids, $pages)
{
    $sql_ids = implode(',', $product_ids);
    $products = array();
    $listed_in = array();

    foreach (db_items("SELECT id, enabled, keywords FROM products WHERE id IN (" . $sql_ids . ")") as $row) {
        $products[(int) $row['id']] = $row;
    }

    foreach (db_items("SELECT product, product_group FROM products_groups_xref WHERE product IN (" . $sql_ids . ")") as $row) {
        $listed_in[(int) $row['product_group']][(int) $row['product']] = true;
    }

    $groups = _pg_tag_cloud_groups_above(array_merge(array_keys($listed_in), array_values($pages)));

    // A page whose group is gone covers nothing, so what an earlier build
    // left there goes; one without rows is one read.
    foreach ($pages as $page_id => $root_id) {
        if (($root_id !== 0) && !isset($groups[$root_id])) {
            delete_tag_cloud_keywords_for_search_results_page($page_id);
        }
    }

    // product id => page id => true
    $member_of = array();

    foreach ($listed_in as $group_id => $group_products) {
        foreach (pg_tag_cloud_group_pages($group_id, $groups, $pages) as $page_id) {
            foreach (array_intersect_key($group_products, $products) as $product_id => $listed) {
                $member_of[$product_id][$page_id] = true;
            }
        }
    }

    // product id => its words; a product off sale, or in no cloud, offers none
    $new_words = array();

    foreach ($products as $product_id => $product) {
        if (((string) $product['enabled'] === '1') && isset($member_of[$product_id])) {
            $new_words[$product_id] = pg_tag_cloud_product_words($product['keywords']);
        }
    }

    _pg_tag_cloud_write('product', $product_ids, $member_of, $new_words);
}

/**
 * Writes the difference between the rows stored for these items and the rows
 * they should have.
 *
 * @param string $type      'product' or 'product_group'
 * @param int[]  $item_ids  not empty
 * @param array  $member_of item id => page id => true
 * @param array  $new_words item id => its words
 */
function _pg_tag_cloud_write($type, $item_ids, $member_of, $new_words)
{
    $sql_ids = implode(',', $item_ids);
    $new_members = $member_of;
    $left = array();

    foreach (db_items("SELECT DISTINCT search_results_page_id, item_id FROM tag_cloud_keywords_xref WHERE (item_id IN (" . $sql_ids . ")) AND (item_type = '" . $type . "')") as $row) {
        $page_id = (int) $row['search_results_page_id'];
        $item_id = (int) $row['item_id'];

        if (isset($member_of[$item_id][$page_id])) {
            unset($new_members[$item_id][$page_id]);
        } else {
            $left[$page_id][] = $item_id;
        }
    }

    foreach ($left as $page_id => $left_ids) {
        db("DELETE FROM tag_cloud_keywords_xref
            WHERE (item_id IN (" . implode(',', $left_ids) . ")) AND (item_type = '" . $type . "') AND (search_results_page_id = '" . (int) $page_id . "')");
    }

    // The rows that stay are not written again: the storefront reads the
    // table meanwhile.
    $gone = array();

    foreach (db_items("SELECT id, item_id, keyword FROM tag_cloud_keywords WHERE (item_id IN (" . $sql_ids . ")) AND (item_type = '" . $type . "')") as $row) {
        $item_id = (int) $row['item_id'];
        $at = array_search((string) $row['keyword'], $new_words[$item_id] ?? array(), true);

        if ($at === false) {
            $gone[] = (int) $row['id'];
        } else {
            unset($new_words[$item_id][$at]);
        }
    }

    if ($gone) {
        db("DELETE FROM tag_cloud_keywords WHERE id IN (" . implode(',', $gone) . ")");
    }

    $rows = array();

    foreach ($new_words as $item_id => $words) {
        foreach ($words as $word) {
            $rows[] = array($word, $item_id, $type);
        }
    }

    pg_tag_cloud_insert_rows('tag_cloud_keywords', array('keyword', 'item_id', 'item_type'), $rows);

    $rows = array();

    foreach ($new_members as $item_id => $page_ids) {
        foreach (array_keys($page_ids) as $page_id) {
            $rows[] = array($page_id, $item_id, $type);
        }
    }

    pg_tag_cloud_insert_rows('tag_cloud_keywords_xref', array('search_results_page_id', 'item_id', 'item_type'), $rows);
}
