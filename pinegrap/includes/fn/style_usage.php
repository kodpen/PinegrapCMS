<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How many folders and pages use each style (view_styles.php). A folder or
 * page with no style of its own takes its parent folder's, desktop and
 * mobile apart, as get_style() does; a mobile style that works out to the
 * same style as the desktop one is counted once.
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
 * Pure: no query.
 *
 * @param array $folders  rows: id, parent_folder_id, style_id, mobile_style_id
 * @param array $pages    rows: folder_id, style_id, mobile_style_id
 * @return array  style id => array('number_of_folders' => n, 'number_of_pages' => n);
 *                styles nothing uses are left out
 */
function pg_style_usage($folders, $pages)
{
    $children = array();
    foreach ((array)$folders as $folder) {
        if (is_array($folder) && isset($folder['id'])) {
            $children[(int)($folder['parent_folder_id'] ?? 0)][] = $folder;
        }
    }

    $pages_in = array();
    foreach ((array)$pages as $page) {
        if (is_array($page)) {
            $pages_in[(int)($page['folder_id'] ?? 0)][] = $page;
        }
    }

    $usage = array();
    $count = function ($desktop, $mobile, $key) use (&$usage) {
        foreach (array_unique(array($desktop, $mobile)) as $style_id) {
            if ($style_id > 0) {
                if (!isset($usage[$style_id])) {
                    $usage[$style_id] = array('number_of_folders' => 0, 'number_of_pages' => 0);
                }
                ++$usage[$style_id][$key];
            }
        }
    };

    // Folders walked from the top, each with the styles it passes down. A
    // folder seen twice (a loop in the rows) is not walked again.
    $queue = array(array(0, 0, 0));
    $seen = array();
    while ($queue) {
        list($parent_id, $desktop, $mobile) = array_shift($queue);

        foreach ($pages_in[$parent_id] ?? array() as $page) {
            $count(
                ((int)($page['style_id'] ?? 0)) ?: $desktop,
                ((int)($page['mobile_style_id'] ?? 0)) ?: $mobile,
                'number_of_pages'
            );
        }

        foreach ($children[$parent_id] ?? array() as $folder) {
            $id = (int)$folder['id'];
            if (isset($seen[$id]) || $id === 0) {
                continue;
            }
            $seen[$id] = true;
            $folder_desktop = ((int)($folder['style_id'] ?? 0)) ?: $desktop;
            $folder_mobile = ((int)($folder['mobile_style_id'] ?? 0)) ?: $mobile;
            $count($folder_desktop, $folder_mobile, 'number_of_folders');
            $queue[] = array($id, $folder_desktop, $folder_mobile);
        }
    }

    return $usage;
}

/**
 * The pages that keep a style from being deleted (delete_styles.php, Edit
 * Page Style's Delete), as a WHERE condition on `page`. Pure.
 *
 * $bin_folder_ids are passed only once the Recycle Bin keeps styles
 * (pg_recycle_style_ready()): a page in the bin that was built on the style
 * is written in the style's restore record, and restoring the page brings
 * the style back with it, as a design deleted with its pages does. Before
 * that the style is deleted for good, so every page holds it. A page's
 * mobile style always holds: nothing brings that back with the page.
 *
 * @param int   $style_id
 * @param array $bin_folder_ids the bin folder and the folders under it
 * @return string
 */
function pg_style_pages_holding_sql($style_id, $bin_folder_ids)
{
    $id = "'" . (int)$style_id . "'";
    $bins = array_values(array_unique(array_filter(array_map('intval', (array)$bin_folder_ids))));

    $built_on = $bins
        ? "((page_style = $id) AND (page_folder NOT IN (" . implode(',', $bins) . ")))"
        : "(page_style = $id)";

    return $built_on . " OR (mobile_style_id = $id)";
}

/**
 * pg_style_pages_holding_sql() for this site: the bin folders once the
 * Recycle Bin keeps styles, none before.
 *
 * @param int $style_id
 * @return string
 */
function pg_style_pages_holding_where($style_id)
{
    require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

    return pg_style_pages_holding_sql($style_id, pg_recycle_style_ready() ? pg_recycle_bin_folder_ids() : array());
}

/**
 * Edit Page Style's refusal to delete a style, naming what holds it: at most
 * five names, then how many more. '' when nothing holds it. Pure.
 *
 * @param array $names the folders' and pages' names, folders first
 * @param int   $total how many folders and pages hold the style
 * @return string
 */
function pg_style_holders_message($names, $total)
{
    $total = (int)$total;

    if ($total <= 0) {
        return '';
    }

    $shown = array_slice(array_values((array)$names), 0, 5);
    $list = implode(', ', $shown);
    $more = $total - count($shown);

    if ($more > 0) {
        return lang(array('string' => 'You may not delete this page style because it is used by: {var:1} and {var:2} more.', 'vars' => array($list, $more)));
    }

    return lang(array('string' => 'You may not delete this page style because it is used by: {var:1}.', 'vars' => array($list)));
}

/**
 * What holds a style from being deleted (Edit Page Style's Delete and its
 * post read the same): every folder that uses it, and the pages by
 * pg_style_pages_holding_where(), so a page in the bin built on the style
 * holds it on neither side once the bin keeps styles. A parked name of a
 * binned row is shown as the row's own name.
 *
 * @param int $style_id
 * @return array array('names' => up to six names, 'folders' => count,
 *               'pages' => count, 'total' => both)
 */
function pg_style_holders($style_id)
{
    $id = (int)$style_id;
    $condition = "(folder_style = '$id') OR (mobile_style_id = '$id')";
    $folders = (int)db_value("SELECT COUNT(*) FROM folder WHERE $condition");
    $names = array();

    foreach ((array)db_items("SELECT folder_id AS id, folder_name AS name FROM folder WHERE $condition ORDER BY folder_name LIMIT 6") as $row) {
        $names[] = pg_style_holder_name($row);
    }

    $page_condition = pg_style_pages_holding_where($id);
    $pages = (int)db_value("SELECT COUNT(*) FROM page WHERE $page_condition");

    foreach ((array)db_items("SELECT page_id AS id, page_name AS name FROM page WHERE $page_condition ORDER BY page_name LIMIT 6") as $row) {
        $names[] = pg_style_holder_name($row);
    }

    return array('names' => array_slice($names, 0, 6), 'folders' => $folders, 'pages' => $pages, 'total' => $folders + $pages);
}

/**
 * A holder's name as the person knows it: unparked when it sits in the bin.
 *
 * @param array $row id, name
 * @return string
 */
function pg_style_holder_name($row)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/explorer/recycle_names.php');

    $name = (string)$row['name'];
    $original = pg_recycle_parked_original($name, $row['id']);

    return ($original !== '') ? $original : $name;
}

/**
 * The style ids posted from the Page Styles list (delete_styles.php): whole
 * numbers above zero, each once, in the order posted. A value that is not a
 * list, and any entry that is a list, null or anything but digits, is left
 * out, so nothing but an integer reaches a query. Pure.
 *
 * @param mixed $posted $_POST['styles']
 * @return int[]
 */
function pg_style_posted_ids($posted)
{
    $ids = array();
    if (!is_array($posted)) return $ids;
    foreach ($posted as $value) {
        if (is_int($value)) {
            $value = (string)$value;
        }
        if (!is_string($value) || !preg_match('/^[0-9]{1,10}$/', $value)) continue;
        $id = (int)$value;
        if ($id > 0 && !in_array($id, $ids, true)) $ids[] = $id;
    }
    return $ids;
}
