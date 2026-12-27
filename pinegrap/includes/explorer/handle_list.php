<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The file manager's listing sub-action: one folder's folders, pages and
 * files (the recycle bin's entries with their restore details when the
 * folder is the bin), or the flat Files, Pictures and Pages views across
 * folders. Each handler answers through respond(), which ends the request.
 * Called by pg_explorer_handle() and loaded by view_folder_and_files_f.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The grid or list view the listing is drawn in; anything else is the grid.
function pg_explorer_list_view_type($view_type)
{
    return in_array($view_type, array('grid', 'list'), true) ? $view_type : 'grid';
}

// What the flat view across folders shows. The pictures entry is the same
// flat view narrowed to image types — the list pg_explorer_file_payload()
// treats as images. The pages entry swaps the file list for every page on
// the site instead, and the artifacts entry keeps the files made in the
// Artifact Canvas (while the mark is not there to be read it is Files). The
// Files view is narrowed by a scope; the others carry no narrowing of their
// own here, an artifact's kind being chosen on the screen.
function pg_explorer_list_filter($request)
{
    $images_only = (isset($request['file_filter']) && ($request['file_filter'] == 'images'));
    $pages_only = (isset($request['file_filter']) && ($request['file_filter'] == 'pages'));

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/explorer_artifacts.php');
    $artifacts_only = (isset($request['file_filter']) && ($request['file_filter'] == 'artifacts') && pg_artifacts_ready());

    $scope = (isset($request['file_scope']) && in_array($request['file_scope'], pg_explorer_file_scopes(), true)) ? $request['file_scope'] : '';

    if ($images_only || $pages_only || $artifacts_only) {
        $scope = '';
    }

    return array('images_only' => $images_only, 'pages_only' => $pages_only, 'artifacts_only' => $artifacts_only, 'scope' => $scope);
}

// The restore details of one recycle_bin row: when it was deleted, the days
// it has left before the daily purge removes it, and the folder a restore
// puts it in. That is the folder it came from, or the root, named with the
// reason, when that folder is gone or is in the bin itself (a binned folder is
// named as it was before the bin parked its name). An item out of a folder
// this person does not see ($hidden_ids, pg_explorer_direct_folders_hidden())
// never names the one it came from: a file goes back there, anything else is
// refused by Restore, and the entry says so. Only folders, pages and files go back into a
// folder; other rows name none. $map is pg_explorer_folder_map(); $bin_id is
// 0 when there is no bin.
function pg_explorer_bin_entry($row, $retention_days, $map, $now, $bin_id = 0, $root_id = 0, $hidden_ids = array())
{
    $age_days = (int) floor(($now - (int) $row['deleted_at']) / 86400);
    $origin_id = (int) $row['original_parent_id'];
    $origin_name = '';

    if (in_array(isset($row['item_type']) ? $row['item_type'] : 'folder', array('folder', 'page', 'file'), true)) {

        $target = pg_explorer_restore_target($origin_id, $map, $bin_id, $root_id, $hidden_ids);
        $target_name = isset($map[$target['id']]) ? (string) $map[$target['id']]['folder_name'] : '';

        if (($target['reason'] === 'hidden') && (($row['item_type'] ?? '') === 'file')) {
            $origin_name = lang('A folder you cannot open');
        } elseif ($target['reason'] === 'hidden') {
            $origin_name = lang('Stays in the Recycle Bin: it came from a folder you cannot open.');
        } elseif ($target['reason'] === 'gone') {
            $origin_name = lang(array('string' => '{var:1} (its folder is gone)', 'vars' => array($target_name)));
        } elseif ($target['reason'] === 'binned') {
            $binned_name = pg_explorer_own_name($map[$origin_id]['folder_name'], $origin_id);
            $origin_name = lang(array('string' => '{var:1} (its folder {var:2} is in the recycle bin)', 'vars' => array($target_name, $binned_name)));
        } else {
            $origin_name = $target_name;
        }
    }

    return array(
        'deleted_at' => (int) $row['deleted_at'],
        'days_left' => max(0, $retention_days - $age_days),
        'origin_name' => $origin_name);
}

// $files (rows of pg_explorer_file_payload()) with those of a deleted note or
// conversation closed to somebody who may not open them, who neither moves,
// renames nor deletes them. Only the files in such a folder are asked.
function pg_explorer_left_files_closed($files, $user)
{
    $folders = array_flip(pg_folders_left_ids(array_unique(array_column($files, 'folder_id'))));
    $asked = array_filter($files, function ($file) use ($folders) {
        return isset($folders[(int) $file['folder_id']]);
    });
    $refused = $asked ? array_flip(pg_files_refused_ids(array_column($asked, 'id'), $user, array('left'))) : array();

    foreach ($files as $index => $file) {
        if (isset($refused[(int) $file['id']])) {
            $files[$index] = array_merge(pg_explorer_bin_closed_file($file), array('can_edit' => false));
        }
    }

    return $files;
}

// A file's row for somebody who may not open the file: its name, size and
// dates, nothing of what is in it.
function pg_explorer_bin_closed_file($payload)
{
    return array_merge($payload, array(
        'closed' => true,
        'is_image' => false,
        'video_frame' => false,
        'length_label' => '',
        'length_spoken' => '',
        'video_width' => 0,
        'video_height' => 0,
        'image_width' => 0,
        'image_height' => 0,
        'description' => '',
        'pptx_canvas' => false,
        'artifact' => '',
        'artifact_versions' => 0));
}

// The visits of a listing's pages (rows of pg_explorer_page_payload() read
// without them). A short listing is given its figures here. In a longer one
// every page says it waits for them, and the screen asks for the pages it
// draws (pg_explorer_handle_page_visits()): summing the visits of every page
// takes longer than the rest of the answer.
function pg_explorer_pages_visited($pages)
{
    if (count($pages) > 200) {
        foreach ($pages as $index => $page) {
            $pages[$index]['visits_wait'] = true;
        }

        return $pages;
    }

    $views = pg_seo_traffic_views('page', array_column($pages, 'id'));

    foreach ($pages as $index => $page) {
        $pages[$index]['views'] = isset($views[$page['id']]) ? $views[$page['id']] : 0;
        $pages[$index]['impact'] = pg_seo_impact_value(empty($page['seo']['scored']) ? null : $page['seo']['score'], $pages[$index]['views']);
    }

    return $pages;
}

// The visits and the impact of some pages, for a listing whose pages wait for
// them: page_visits holds the ids of the pages drawn, 500 at most, or is
// 'all' for a listing sorted by impact. The answer is one array of ids and
// two of figures in the same order. A page without visits is left out, and so
// is one in a folder this person does not see.
function pg_explorer_handle_page_visits($type, $request, $folders_that_user_has_access_to)
{
    pg_explorer_release_session();
    require_once(PG_FUNCTIONS_DIR . '/seo.php');

    $all = ($request['page_visits'] === 'all');
    $ids = $all ? array() : array_slice(array_values(array_unique(array_filter(array_map('intval', array_filter((array) $request['page_visits'], 'is_scalar'))))), 0, 500);
    $answer = array('status' => 'success', 'request' => $type, 'ids' => array(), 'impact' => array(), 'views' => array());

    if (!pg_seo_traffic_ready() || (!$all && !$ids)) {
        respond($answer);
    }

    $views = $all ? array() : pg_seo_traffic_views('page', $ids);

    // Sorted by impact, the visits of every page are read through once.
    $rows = db_items(
        "SELECT page.page_id, page.page_folder, page.seo_score, page.seo_flags, page.seo_checked_at" . ($all ? ", seo_traffic.views" : "") . "
        FROM page
        " . ($all ? pg_seo_traffic_join('page', 'page.page_id', true) . " WHERE seo_traffic.views > 0" : "WHERE page.page_id IN (" . implode(',', $ids) . ")"));

    $map = pg_explorer_folder_map();
    $judged = pg_page_draft_judged_folders();

    foreach (($rows ? $rows : array()) as $row) {
        $seen = (int) ($all ? $row['views'] : ($views[(int) $row['page_id']] ?? 0));

        if (($seen < 1) || !isset($map[(int) $row['page_folder']]) || !pg_explorer_folder_visible($judged[(int) $row['page_id']] ?? $row['page_folder'], $folders_that_user_has_access_to)) {
            continue;
        }

        $answer['ids'][] = (int) $row['page_id'];
        $answer['impact'][] = pg_seo_impact_value(pg_seo_row_scored($row) ? $row['seo_score'] : null, $seen);
        $answer['views'][] = $seen;
    }

    respond($answer);
}

// The flat all-files view: every file in every visible, unarchived folder
// outside the recycle bin, folder shown per row. The browse position in the
// session stays untouched.
function pg_explorer_handle_list_all_files($type, $request, $user, $folders_that_user_has_access_to)
{
    $filter = pg_explorer_list_filter($request);
    $images_only = $filter['images_only'];
    $pages_only = $filter['pages_only'];
    $artifacts_only = $filter['artifacts_only'];
    $scope = $filter['scope'];

    $archived_only = ($scope == 'archived');

    if (isset($request['view_type']) && in_array($request['view_type'], array('grid', 'list'), true)) {
        $_SESSION['software']['explorer']['folder']['view_type'] = $request['view_type'];
    }

    $view_type = pg_explorer_list_view_type($_SESSION['software']['explorer']['folder']['view_type'] ?? 'grid');

    // The view is the last thing this request writes to the session.
    pg_explorer_release_session();

    $map = pg_explorer_folder_map();
    $bin_id = pg_recycle_folder_id(false);

    // Folders whose files stay out of this view: the bin subtree,
    // and the workspace's folder (the files of its channels and
    // notes, includes/workspace/files.php), which staff open
    // folder by folder instead.
    $excluded = array();
    $workspace_id = 0;

    if ((int) db_value("SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'config' AND COLUMN_NAME = 'ws_folder_id'") > 0) {
        $workspace_id = (int) db_value("SELECT ws_folder_id FROM config");
    }

    if (($bin_id > 0) || ($workspace_id > 0)) {
        foreach ($map as $row) {
            if ((($bin_id > 0) && pg_explorer_is_self_or_descendant($bin_id, $row['folder_id']))
                || (($workspace_id > 0) && pg_explorer_is_self_or_descendant($workspace_id, $row['folder_id']))) {
                $excluded[] = (int) $row['folder_id'];
            }
        }
    }

    $files = array();
    $all_pages = array();
    $packed = !empty($request['rows_packed']);

    pg_picture_load();

    if ($pages_only) {

        require_once(PG_FUNCTIONS_DIR . '/seo.php');
        $visits_apart = $packed && pg_seo_traffic_ready();

        $rows = db_items(
            "SELECT
                page.page_id,
                page.page_name,
                page.page_folder,
                page.page_style,
                " . (pg_multi_page_design_ready() ? "(page.page_tree_json IS NOT NULL AND page.page_tree_json <> '') AS has_tree," : "'0' AS has_tree,") . "
                page.mobile_style_id,
                page.page_home,
                page.page_type,
                page.page_timestamp,
                page.seo_score,
                page.seo_analysis_current,
                page.sitemap,
                page.page_search,
                page.comments,
                " . (pg_seo_schema_ready() ? "page.seo_flags, page.seo_checked_at," : "'0' AS seo_flags, '0' AS seo_checked_at,") . "
                " . ($visits_apart ? "NULL AS seo_impact, '0' AS seo_views" : pg_seo_impact_select('page.seo_score', 'page.seo_checked_at')) . ",
                style.style_name,
                folder.folder_archived,
                user.user_username AS user_username
            FROM page
            LEFT JOIN style ON page.page_style = style.style_id
            LEFT JOIN folder ON page.page_folder = folder.folder_id
            LEFT JOIN user ON page.page_user = user.user_id
            " . ($visits_apart ? '' : pg_seo_traffic_join('page', 'page.page_id')) . "
            WHERE folder.folder_archived = '0'"
            . ((count($excluded) > 0) ? " AND page.page_folder NOT IN (" . implode(',', $excluded) . ")" : "")
            . " ORDER BY page.page_name");

        if ($rows) {
            // A draft is judged by the folder it is published to.
            $judged = pg_page_draft_judged_folders();

            foreach ($rows as $row) {
                if (pg_explorer_folder_visible($judged[(int) $row['page_id']] ?? $row['page_folder'], $folders_that_user_has_access_to)) {
                    $all_pages[] = pg_explorer_page_payload($row, $user);
                }
            }
        }

        if ($visits_apart) {
            $all_pages = pg_explorer_pages_visited($all_pages);
        }

    } else {

        $rows = db_items(
            "SELECT
                files.id,
                files.name,
                files.folder,
                files.description,
                files.type,
                files.size,
                files.design,
                files.activated_desktop_theme,
                files.activated_mobile_theme,
                files.optimized,
                files.attachment,
                files.image_width,
                files.image_height,
                files.timestamp,
                folder.folder_archived,
                user.user_username AS user_username
            FROM files
            LEFT JOIN folder ON files.folder = folder.folder_id
            LEFT JOIN user ON files.user = user.user_id
            WHERE folder.folder_archived = '" . ($archived_only ? '1' : '0') . "'"
            . ((count($excluded) > 0) ? " AND files.folder NOT IN (" . implode(',', $excluded) . ")" : "")
            . ($images_only ? " AND LOWER(files.type) IN ('" . implode("', '", pg_explorer_image_types()) . "')" : "")
            . (($scope == 'media') ? " AND LOWER(files.type) IN ('" . implode("', '", pg_explorer_media_types()) . "')" : "")
            . (($scope == 'documents') ? " AND LOWER(files.type) NOT IN ('" . implode("', '", array_merge(pg_explorer_image_types(), pg_explorer_media_types())) . "')" : "")
            . (($scope == 'attachments') ? " AND files.attachment = '1'" : "")
            // A language's picture of a Design Canvas file is listed nowhere.
            . pg_picture_tr_hidden_sql('files.id')
            . ($artifacts_only ? " AND " . pg_artifacts_where_sql('files.id') : "")
            . " ORDER BY files.name");

        // An access rule is inherited down the folder tree, so it
        // is read off the resolved folder rather than the row.
        $access_scope = in_array($scope, array('public', 'guest', 'registration', 'membership', 'private'), true) ? $scope : '';

        if ($rows) {
            foreach ($rows as $row) {
                if (pg_explorer_folder_visible($row['folder'], $folders_that_user_has_access_to)) {

                    if (($access_scope != '') && (get_access_control_type($row['folder']) != $access_scope)) {
                        continue;
                    }

                    $payload = pg_explorer_file_payload($row, $user);
                    $payload['live_theme'] = pg_explorer_live_theme_label($row);
                    $files[] = $payload;
                }
            }
        }
    }

    $recycle = array(
        'available' => pg_recycle_ready(),
        'folder_id' => pg_recycle_folder_id(false),
        'retention_days' => pg_recycle_ready() ? pg_recycle_retention_days() : 0,
        'inside' => false,
        'count' => pg_recycle_ready() ? pg_recycle_count($user) : 0);

    // The upload travels inside a json request, so the form settings do not apply to it.
    $upload_limits = pg_upload_limits();
    $upload_max_bytes = pg_explorer_upload_max_bytes($upload_limits['json_max']);

    respond(array(
        'status' => 'success',
        'request' => $type,
        'mode' => 'all_files',
        'view_type' => $view_type,
        'scope' => $scope,
        'current' => array(
            'id' => 0,
            'name' => $pages_only ? lang('Pages') : ($images_only ? lang('Pictures') : ($artifacts_only ? lang('Artifacts') : (($scope != '') ? pg_explorer_file_scope_label($scope) : lang('Files')))),
            'is_root' => true,
            'own_access_control_type' => '',
            'access_control_type' => 'public',
            'archived' => false,
            'can_edit' => false),
        'breadcrumb' => array(),
        'recycle' => $recycle,
        'bin_entries' => array(),
        'folders' => array(),
        'pages' => $packed ? pg_explorer_rows_packed($all_pages) : $all_pages,
        'files' => $packed ? pg_explorer_rows_packed($files) : $files,
        // How many of each kind, for the chips over the Artifacts view.
        'artifact_counts' => $artifacts_only ? pg_artifact_counts(array_column($files, 'artifact')) : null,
        'capabilities' => array(
            'role' => (int) $user['role'],
            'is_manager' => ($user['role'] <= 2),
            'is_designer' => ($user['role'] <= 1),
            'can_create_pages' => (($user['role'] < 3) || ($user['create_pages'] == true)),
            'can_delete_pages' => (($user['role'] < 3) || ($user['delete_pages'] == true)),
            'upload_max_bytes' => $upload_max_bytes,
            'upload_max_label' => convert_bytes_to_string($upload_max_bytes, 'floor'),
            'resize_trigger' => (int) pg_image_settings()['file_resize_trigger'],
            'resize_target' => (int) pg_image_settings()['file_max_dimension'],
            // The upload rule's lists, so the upload window can say
            // no to "shell.php" while it can still be taken out of
            // the list. The rule is the server's; this is a copy.
            'blocked_names' => pg_blocked_upload_names(),
            'blocked_extensions' => pg_blocked_upload_extensions(),
            // Where a file created from one of the views across folders lands.
            // The top folder is the one every page and folder can reach.
            'show_product_images' => (bool) ECOMMERCE_SHOW_PRODUCT_IMAGES,
            'root_folder_id' => (int) pg_explorer_root_folder_id()),
        'disk_usage' => convert_bytes_to_string(pg_files_disk_usage(), 2)));
}

// One folder's folders, pages and files, the folder's summary for the
// header and the breadcrumb, and the recycle bin's summary; inside the bin,
// the restore details of its entries and the short links and page styles
// that wait there without a folder.
function pg_explorer_handle_list($type, $request, $user, $folders_that_user_has_access_to)
{
    if (isset($request['page_visits'])) {
        pg_explorer_handle_page_visits($type, $request, $folders_that_user_has_access_to);
    }

    // Opportunistic daily purge of expired recycle bin entries.
    pg_recycle_purge_if_due($user);

    // The flat views across folders answer on their own.
    if (isset($request['view_mode']) && ($request['view_mode'] == 'all_files')) {
        pg_explorer_handle_list_all_files($type, $request, $user, $folders_that_user_has_access_to);
    }

    $folder_id = pg_explorer_resolve_folder(
        isset($request['folder_id']) ? $request['folder_id'] : ($_SESSION['software']['explorer']['folder']['folder_id'] ?? ''),
        $user,
        $folders_that_user_has_access_to);

    // Remember position and view so the screen reopens where it was.
    $_SESSION['software']['explorer']['folder']['folder_id'] = $folder_id;

    if (isset($request['view_type']) && in_array($request['view_type'], array('grid', 'list'), true)) {
        $_SESSION['software']['explorer']['folder']['view_type'] = $request['view_type'];
    }

    $view_type = pg_explorer_list_view_type($_SESSION['software']['explorer']['folder']['view_type'] ?? 'grid');

    // Position and view are recorded; the rest of this request only reads.
    pg_explorer_release_session();

    $map = pg_explorer_folder_map();
    $counts = pg_explorer_folder_counts();

    $folders = array();

    foreach (pg_explorer_child_folders($folder_id, $user, $folders_that_user_has_access_to) as $row) {
        $folders[] = pg_explorer_folder_payload($row, $counts, $user, $folders_that_user_has_access_to);
    }

    $pages = array();
    $files = array();
    $packed = !empty($request['rows_packed']);
    $current_visible = (($folder_id > 0) && pg_explorer_folder_visible($folder_id, $folders_that_user_has_access_to));

    pg_picture_load();

    if ($current_visible) {

        require_once(PG_FUNCTIONS_DIR . '/seo.php');
        $visits_apart = $packed && pg_seo_traffic_ready();

        $rows = db_items(
            "SELECT
                page.page_id,
                page.page_name,
                page.page_folder,
                page.page_style,
                " . (pg_multi_page_design_ready() ? "(page.page_tree_json IS NOT NULL AND page.page_tree_json <> '') AS has_tree," : "'0' AS has_tree,") . "
                page.mobile_style_id,
                page.page_home,
                page.page_type,
                page.page_timestamp,
                page.seo_score,
                page.seo_analysis_current,
                page.sitemap,
                page.page_search,
                page.comments,
                " . (pg_seo_schema_ready() ? "page.seo_flags, page.seo_checked_at," : "'0' AS seo_flags, '0' AS seo_checked_at,") . "
                " . ($visits_apart ? "NULL AS seo_impact, '0' AS seo_views" : pg_seo_impact_select('page.seo_score', 'page.seo_checked_at')) . ",
                style.style_name,
                folder.folder_archived,
                user.user_username AS user_username
            FROM page
            LEFT JOIN style ON page.page_style = style.style_id
            LEFT JOIN folder ON page.page_folder = folder.folder_id
            LEFT JOIN user ON page.page_user = user.user_id
            " . ($visits_apart ? '' : pg_seo_traffic_join('page', 'page.page_id')) . "
            WHERE page.page_folder = '" . e($folder_id) . "'
            ORDER BY page.page_name");

        if ($rows) {
            // The Drafts folder lists the drafts of folders this person edits.
            $judged = pg_page_is_draft($folder_id) ? pg_page_draft_judged_folders() : array();

            foreach ($rows as $row) {
                if (pg_explorer_folder_visible($judged[(int) $row['page_id']] ?? $row['page_folder'], $folders_that_user_has_access_to)) {
                    $pages[] = pg_explorer_page_payload($row, $user);
                }
            }
        }

        if ($visits_apart) {
            $pages = pg_explorer_pages_visited($pages);
        }

        $rows = db_items(
            "SELECT
                files.id,
                files.name,
                files.folder,
                files.description,
                files.type,
                files.size,
                files.design,
                files.activated_desktop_theme,
                files.activated_mobile_theme,
                files.optimized,
                files.attachment,
                files.image_width,
                files.image_height,
                files.timestamp,
                folder.folder_archived,
                user.user_username AS user_username
            FROM files
            LEFT JOIN folder ON files.folder = folder.folder_id
            LEFT JOIN user ON files.user = user.user_id
            WHERE files.folder = '" . e($folder_id) . "'"
            . pg_picture_tr_hidden_sql('files.id') . "
            ORDER BY files.name");

        if ($rows) {
            foreach ($rows as $row) {
                $payload = pg_explorer_file_payload($row, $user);
                $payload['live_theme'] = pg_explorer_live_theme_label($row);
                $files[] = $payload;
            }
        }
    }

    // Current folder summary for the header, the breadcrumb and the
    // paste/upload permission checks on the client.
    if (($folder_id > 0) && isset($map[$folder_id])) {
        $current = array(
            'id' => $folder_id,
            'name' => pg_explorer_own_name($map[$folder_id]['folder_name'], $folder_id),
            'is_root' => ((int) $map[$folder_id]['folder_parent'] == 0),
            'own_access_control_type' => (string) $map[$folder_id]['folder_access_control_type'],
            'access_control_type' => get_access_control_type($folder_id),
            'archived' => ($map[$folder_id]['folder_archived'] == '1'),
            'can_edit' => check_edit_access($folder_id));
    } else {
        $current = array(
            'id' => 0,
            'name' => lang('My Folders'),
            'is_root' => true,
            'own_access_control_type' => '',
            'access_control_type' => 'public',
            'archived' => false,
            'can_edit' => false);
    }

    // The upload travels inside a json request, so the form settings do not apply to it.
    $upload_limits = pg_upload_limits();

    $upload_max_bytes = pg_explorer_upload_max_bytes($upload_limits['json_max']);

    // Recycle bin summary for the toolbar, plus restore metadata for
    // the items of this listing when the listing IS the bin.
    $recycle = array(
        'available' => pg_recycle_ready(),
        'folder_id' => pg_recycle_folder_id(false),
        'retention_days' => pg_recycle_ready() ? pg_recycle_retention_days() : 0,
        'inside' => false,
        'count' => 0);

    if ($recycle['available']) {
        $recycle['inside'] = (($folder_id > 0) && pg_recycle_is_inside($folder_id));

        // Opening the bin clears the records whose item another path
        // deleted for good, so what it counts is what it lists.
        if ($recycle['inside']) {
            pg_recycle_drop_orphans();
        }

        $recycle['count'] = pg_recycle_count($user);
    }

    $bin_entries = array();

    if (!$recycle['inside']) {
        $files = pg_explorer_left_files_closed($files, $user);
    }

    if ($recycle['available'] && $recycle['inside']) {
        $map_for_names = pg_explorer_folder_map();
        $rows = db_items(
            "SELECT
                recycle_bin.item_type,
                recycle_bin.item_id,
                recycle_bin.original_parent_id,
                recycle_bin.deleted_at,
                user.user_username AS deleted_username
            FROM recycle_bin
            LEFT JOIN user ON recycle_bin.deleted_by = user.user_id");

        if ($rows) {
            $hidden_ids = pg_explorer_direct_folders_hidden();

            foreach ($rows as $row) {
                $bin_entry = pg_explorer_bin_entry($row, $recycle['retention_days'], $map_for_names, time(), $recycle['folder_id'], pg_explorer_root_folder_id(), $hidden_ids);
                // When and by whom, for the details panel; the name is empty
                // when the account is gone.
                $bin_entry['deleted_exact'] = pg_explorer_exact_time($row['deleted_at']);
                $bin_entry['deleted_by'] = pg_explorer_editor_name((string) $row['deleted_username']);
                $bin_entries[$row['item_type'] . ':' . $row['item_id']] = $bin_entry;
            }
        }

        // A file this person may not open is listed by its name alone, with no
        // picture, player or text, and says why it cannot be restored.
        $refusals = pg_files_refusals(array_column($files, 'id'), $user);

        foreach ($files as $index => $file) {
            if (isset($refusals[$file['id']])) {
                $files[$index] = pg_explorer_bin_closed_file($file);

                if (($refusals[$file['id']] === 'bin') && isset($bin_entries['file:' . $file['id']])) {
                    $bin_entries['file:' . $file['id']]['origin_name'] = lang('Stays in the Recycle Bin: the place it came from is gone, and only somebody who may open it can restore it.');
                }
            }
        }

        // A parked row is listed under the name it will get back, not
        // under the parking name. The parking name is machinery; the
        // operator is looking for the thing they deleted.
        $unpark = function (&$rows_to_fix) {

            foreach ($rows_to_fix as &$row_to_fix) {
                $row_to_fix['name'] = pg_explorer_own_name($row_to_fix['name'], $row_to_fix['id']);
            }

            unset($row_to_fix);
        };

        $unpark($folders);
        $unpark($pages);
        $unpark($files);

        // Short links have no folder, so nothing moved them in here --
        // they carry a flag instead. They are listed with the rest all
        // the same: one bin is one bin, and an operator emptying it
        // expects everything they deleted to be in it.
        foreach (pg_short_link_visible_rows($user, true) as $binned_short_link) {
            $files[] = pg_short_link_item($binned_short_link);
        }

        // Page styles have no folder either; their rows wait in their
        // restore records.
        foreach (pg_recycle_style_items($user) as $binned_style) {
            $files[] = $binned_style;
        }
    }

    respond(array(
        'status' => 'success',
        'request' => $type,
        'view_type' => $view_type,
        'current' => $current,
        'breadcrumb' => pg_explorer_breadcrumb($folder_id, $folders_that_user_has_access_to),
        'recycle' => $recycle,
        'bin_entries' => $bin_entries,
        'folders' => $folders,
        'pages' => $packed ? pg_explorer_rows_packed($pages) : $pages,
        'files' => $packed ? pg_explorer_rows_packed($files) : $files,
        'capabilities' => array(
            'role' => (int) $user['role'],
            'is_manager' => ($user['role'] <= 2),
            'is_designer' => ($user['role'] <= 1),
            'can_create_pages' => (($user['role'] < 3) || ($user['create_pages'] == true)),
            'can_delete_pages' => (($user['role'] < 3) || ($user['delete_pages'] == true)),
            'upload_max_bytes' => $upload_max_bytes,
            'upload_max_label' => convert_bytes_to_string($upload_max_bytes, 'floor'),
            'resize_trigger' => (int) pg_image_settings()['file_resize_trigger'],
            'resize_target' => (int) pg_image_settings()['file_max_dimension'],
            // The upload rule's lists, so the upload window can say no
            // to "shell.php" while it can still be taken out of the
            // list. The rule is the server's; this is a copy.
            'blocked_names' => pg_blocked_upload_names(),
            'blocked_extensions' => pg_blocked_upload_extensions(),
            'show_product_images' => (bool) ECOMMERCE_SHOW_PRODUCT_IMAGES,
            'root_folder_id' => (int) pg_explorer_root_folder_id()),
        'disk_usage' => convert_bytes_to_string(pg_files_disk_usage(), 2)));
}
