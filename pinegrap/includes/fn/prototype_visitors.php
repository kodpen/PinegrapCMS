<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Prototype view's Visitors lens (the designer's sub-action
 * prototype_visitors): the views of each live page of a design over the
 * last 30 days, from the visitor rollup (visitor_content_hourly), by page
 * id so a page renamed since keeps its figures. Only totals a page, never a
 * row about a visitor. The selected page's clicks come from the page_clicks
 * sub-action the editor's Clicks layer reads.
 *
 * Read-only, for whoever may open Visitors (pg_page_clicks_may_view());
 * a content-level operator is told nothing about a page hidden from them.
 * Needs page_clicks.php.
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
 * The editor's settings for the lens (sdDesign.protoVisitors): null for
 * whoever may not open Visitors or while the rollup is not there, so the
 * lens is not offered; features is the address of the Features card
 * "Clicks and scrolling" for whoever may turn it on (role up to 2), else
 * ''. Pure.
 *
 * @param array  $user
 * @param bool   $rollup   pg_visitor_rollup_ready()
 * @param string $software OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY
 * @return array|null features
 */
function pg_proto_visitors_config(array $user, $rollup, $software)
{
    if (!$rollup || !pg_page_clicks_may_view($user)) {
        return null;
    }

    return array(
        'features' => ((int) $user['role'] <= 2) ? $software . '/settings_features.php#pgset-page-clicks' : '',
    );
}

/**
 * The views a live page: every page of the design gets its sum (0 without
 * a row), a page hidden from the operator is left out, and a row of a page
 * not in the design counts for nothing. Pure.
 *
 * @param array[] $pages  the design's live pages (page_id)
 * @param array[] $rows   rollup sums (page_id, views)
 * @param int[]   $hidden the ids of the pages hidden from the operator
 * @return array page id => views
 */
function pg_proto_visitors_fold($pages, $rows, $hidden)
{
    $gone = array();

    foreach ((array) $hidden as $id) {
        $gone[(int) $id] = true;
    }

    $out = array();

    foreach ((array) $pages as $page) {
        $id = (is_array($page) && isset($page['page_id'])) ? (int) $page['page_id'] : 0;

        if (($id > 0) && !isset($gone[$id])) {
            $out[$id] = 0;
        }
    }

    foreach ((array) $rows as $row) {
        $id = (is_array($row) && isset($row['page_id'])) ? (int) $row['page_id'] : 0;

        if (isset($out[$id])) {
            $out[$id] += max(0, (int) $row['views']);
        }
    }

    ksort($out);

    return $out;
}

/**
 * The live pages of a design: its visual design pages neither in the
 * drafts folder nor in a recycle bin.
 *
 * @param int $style_id
 * @return array[] page_id, page_folder
 */
function pg_proto_visitors_live_pages($style_id)
{
    $style_id = (int) $style_id;

    if ($style_id <= 0) {
        return array();
    }

    $draft_folder = (int) pg_page_draft_folder_id(false);
    $rows = db_items(
        "SELECT page_id, page_folder
        FROM page
        WHERE page_style = '" . $style_id . "'
            AND " . pg_page_visual_design_sql() . "
            AND page_folder != '" . $draft_folder . "'" . pg_designer_not_binned_sql('page_folder') . "
        ORDER BY page_id");

    return is_array($rows) ? $rows : array();
}

/**
 * The sub-action prototype_visitors: the views of a design's live pages,
 * the window and whether "Clicks and scrolling" is on.
 *
 * @param array $request style_id
 * @param array $user
 * @return array status, pages (page id => views, an object), from, to, on
 */
function pg_proto_visitors($request, $user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');

    if (!pg_page_clicks_may_view($user)) {
        return array('status' => 'error', 'message' => lang('Permission denied.'));
    }

    if (!function_exists('pg_visitor_rollup_ready') || !pg_visitor_rollup_ready()) {
        return array('status' => 'error', 'message' => lang('The database has not been upgraded yet. Run the software update first.'));
    }

    $style_id = isset($request['style_id']) ? (int) $request['style_id'] : 0;
    $window = pg_page_clicks_designer_window(time());
    $pages = pg_proto_visitors_live_pages($style_id);
    $hidden = array();

    if (!pg_designer_is_full($user)) {
        foreach ($pages as $page) {
            if (pg_designer_page_access(array('page_id' => (int) $page['page_id'], 'page_folder' => (int) $page['page_folder']), $user) === 'hidden') {
                $hidden[] = (int) $page['page_id'];
            }
        }
    }

    $ids = array();

    foreach ($pages as $page) {
        if (!in_array((int) $page['page_id'], $hidden, true)) {
            $ids[] = (int) $page['page_id'];
        }
    }

    $rows = $ids ? db_items(
        "SELECT page_id, SUM(views) AS views
        FROM visitor_content_hourly
        WHERE stat_date >= '" . e($window[0]) . "' AND stat_date <= '" . e($window[1]) . "'
            AND page_id IN (" . implode(',', $ids) . ")
        GROUP BY page_id") : array();
    $views = array();

    foreach (pg_proto_visitors_fold($pages, is_array($rows) ? $rows : array(), $hidden) as $id => $count) {
        $views[(string) $id] = $count;
    }

    return array(
        'status' => 'success',
        'pages'  => (object) $views,
        'from'   => $window[0],
        'to'     => $window[1],
        'on'     => pg_page_clicks_switch_on(),
    );
}
