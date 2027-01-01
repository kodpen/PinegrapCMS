<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The page a content import leads to for what it made: the record page of a
 * form, for an imported post's comments and its old address, and the product
 * page, for an imported product's old address. Both may be a page made in
 * the Page Design Studio (a widget on a standard page) or one of the classic
 * page types. A page in the Recycle Bin, among the drafts or in an archived
 * folder does not count.
 *
 * The comment writer, the redirect writer and the check before the import
 * ask here, so that all of them mean the same page.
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
 * The page to use of a form's record pages, null when none fits. Pure.
 *
 * The first of: takes comments (asked for comments only), shows this record,
 * is open to everybody, is a designed page (as the address the API gives a
 * record), has the lowest id. A page that fails one of these still counts
 * when no other is better; only one that draws no comments of this form's
 * records is left out for comments.
 *
 * @param array $pages        page_id, designed, open, comments, thread, shows
 * @param bool  $for_comments
 * @return array|null
 */
function pg_import_item_page_pick(array $pages, $for_comments = false)
{
    $best = null;
    $best_rank = null;

    foreach ($pages as $page) {
        if ($for_comments && empty($page['thread'])) {
            continue;
        }

        $rank = array(
            ($for_comments && empty($page['comments'])) ? 1 : 0,
            empty($page['shows']) ? 1 : 0,
            empty($page['open']) ? 1 : 0,
            empty($page['designed']) ? 1 : 0,
            (int) $page['page_id'],
        );

        if (($best === null) || ($rank < $best_rank)) {
            $best = $page;
            $best_rank = $rank;
        }
    }

    return $best;
}

/**
 * The live record pages of a form, designed and classic, read once a form
 * and request.
 *
 * @param int $form_page_id
 * @return array[] page_id, page_name, designed, comments (switched on), open
 *                 (to everybody, signed in or not), thread (the comments the
 *                 page draws are those of this form's records)
 */
function pg_import_item_pages($form_page_id)
{
    static $known = array();

    $form_page_id = (int) $form_page_id;

    // A form without a page is asked again: one may be made meanwhile.
    if (!empty($known[$form_page_id])) {
        return $known[$form_page_id];
    }

    if (!function_exists('pg_reference_views')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/reference_choices.php');
    }

    $open = array();

    foreach (($form_page_id > 0) ? pg_reference_views($form_page_id, true) : array() as $view) {
        $id = (int) $view['page_id'];
        $open[$id] = !empty($open[$id])
            || (!empty($view['viewable']) && ($view['access'] === 'public') && !pg_sw_filters_compare_viewer($view['filters']));
    }

    $pages = array();

    $rows = $open ? (array) db_items("SELECT page_id, page_name, comments FROM page WHERE page_id IN (" . implode(',', array_keys($open)) . ")") : array();

    foreach ($rows as $row) {
        $id = (int) $row['page_id'];
        // A page draws the comments of its first record view's record.
        $view = pg_sw_page_widget($id, 'form_item_view');
        $pages[] = array(
            'page_id'   => $id,
            'page_name' => (string) $row['page_name'],
            'designed'  => ($view !== null),
            'comments'  => ((int) $row['comments'] === 1),
            'open'      => $open[$id],
            'thread'    => ($view === null) || (pg_sw_form_widget_form_page_id($view['cfg']) === $form_page_id),
        );
    }

    return $known[$form_page_id] = $pages;
}

/**
 * The page an imported record is led to: its comments are written on it, its
 * old address goes there.
 *
 * @param int  $form_page_id
 * @param int  $record_id
 * @param bool $for_comments
 * @return array|null page_id, page_name, ...
 */
function pg_import_item_page($form_page_id, $record_id, $for_comments = false)
{
    $pages = pg_import_item_pages($form_page_id);

    // With one page there is nothing to choose, and nothing to ask.
    if (count($pages) > 1) {
        if (!function_exists('pg_comment_record_state')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_record_threads.php');
        }

        foreach ($pages as $at => $page) {
            $pages[$at]['shows'] = !$page['designed'] || (pg_comment_record_state($page['page_id'], $form_page_id, $record_id) === 'pass');
        }
    }

    return pg_import_item_page_pick($pages, $for_comments);
}

/**
 * The name of the page an imported record's own name stands under, '' when
 * it is opened by its code: a designed page answers for its records' names
 * itself, a classic one by the code alone, its records' names stand under a
 * classic list that opens it (/<list>/<name>, get_page.php).
 *
 * @param array $page         pg_import_item_page()
 * @param int   $form_page_id
 * @return string
 */
function pg_import_item_named_page($page, $form_page_id)
{
    static $known = array();

    if (!pg_sw_record_named_on_page($page['page_id'], $form_page_id)) {
        return '';
    }

    if (!empty($page['designed'])) {
        return (string) $page['page_name'];
    }

    $key = (int) $page['page_id'] . ':' . (int) $form_page_id;

    if (!isset($known[$key])) {
        $known[$key] = '';

        foreach ((array) db_items("SELECT page.page_name, page.page_folder, folder.folder_archived
            FROM form_list_view_pages
            JOIN page ON page.page_id = form_list_view_pages.page_id
            JOIN folder ON folder.folder_id = page.page_folder
            WHERE form_list_view_pages.form_item_view_page_id = '" . (int) $page['page_id'] . "'
                AND form_list_view_pages.custom_form_page_id = '" . (int) $form_page_id . "'
                AND form_list_view_pages.collection = 'a'
                AND page.page_type = 'form list view'" . pg_designer_not_binned_sql('page.page_folder') . "
            ORDER BY page.page_id") as $list) {
            if (((int) $list['folder_archived'] !== 1) && !pg_page_is_draft($list['page_folder']) && ((get_access_control_type($list['page_folder']) ?: 'public') === 'public')) {
                $known[$key] = (string) $list['page_name'];
                break;
            }
        }
    }

    return $known[$key];
}

/**
 * Whether any form has a page that takes its records' comments. The form is
 * chosen after the check, so of a post that is not made yet the check knows
 * only that no choice will do.
 *
 * @return bool
 */
function pg_import_item_page_any()
{
    $forms = (array) db_values("SELECT DISTINCT custom_form_page_id FROM form_item_view_pages WHERE collection = 'a'");

    foreach ((array) db_values("SELECT system_region_config FROM shared_components WHERE system_region_config LIKE '%\"regionType\":\"form_item_view\"%'") as $config) {
        $forms[] = pg_sw_form_widget_form_page_id(json_decode((string) $config, true));
    }

    foreach (array_intersect(array_unique(array_map('intval', $forms)), array_map('intval', (array) db_values("SELECT page_id FROM custom_form_pages"))) as $form_page_id) {
        if (pg_import_item_page_pick(pg_import_item_pages($form_page_id), true) !== null) {
            return true;
        }
    }

    return false;
}

/**
 * The product page to use: the first one a visitor may open, else the first
 * one on the site. Pure.
 *
 * @param array    $pages     rows with page_id and page_folder, best first
 * @param callable $access_of folder id => its access type, '' when its pages
 *                            are not on the site
 * @return int 0 with none
 */
function pg_import_product_page_pick(array $pages, $access_of)
{
    $first = 0;

    foreach ($pages as $page) {
        $access = (string) call_user_func($access_of, (int) $page['page_folder']);

        // As a product's own link asks it (pg_sw_auto_catalog_detail_page()).
        if (in_array($access, array('public', 'guest', 'registration'), true)) {
            return (int) $page['page_id'];
        }

        if (($access !== '') && ($first === 0)) {
            $first = (int) $page['page_id'];
        }
    }

    return $first;
}

/**
 * The page an imported product's old address leads to, 0 with none: a page
 * with the Catalog Detail widget, else one of the classic type.
 *
 * @return int
 */
function pg_import_product_page()
{
    static $known = null;

    if ($known === null) {
        $classic = (array) db_items("SELECT page_id, page_folder FROM page WHERE page_type = 'catalog detail'" . pg_designer_not_binned_sql('page_folder') . " ORDER BY page_id");
        $known = pg_import_product_page_pick(array_merge(pg_sw_widget_pages('catalog_item_view'), $classic), function ($folder_id) {
            if (pg_page_is_draft($folder_id) || ((int) db_value("SELECT folder_archived FROM folder WHERE folder_id = '" . (int) $folder_id . "'") === 1)) {
                return '';
            }

            return (string) get_access_control_type($folder_id) ?: 'public';
        });
    }

    return $known;
}
