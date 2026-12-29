<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
// Duplicates a folder and the pages directly inside it. Files and sub-folders
// are not copied; the File Manager's plain Duplicate copies the whole tree.

// The find and replace rows of the duplicate screen as keyword pairs: empty
// when the Find & Replace switch is off, else every row whose Find is filled
// (rows 1 to 10, in order).
function pg_duplicate_folder_keywords($fields) {

    $fields = is_array($fields) ? $fields : array();

    if ((string) ($fields['find_and_replace_check'] ?? '') !== '1') {
        return array();
    }

    $keywords = array();

    for ($number = 1; $number <= 10; $number++) {
        $find = $fields['find_' . $number] ?? '';
        if (!is_scalar($find) || (string) $find === '') {
            continue;
        }
        $replace = $fields['replace_' . $number] ?? '';
        $keywords[] = array(
            'find' => (string) $find,
            'replace' => is_scalar($replace) ? (string) $replace : '');
    }

    return $keywords;
}

// Why a folder may not be duplicated: 'root' for the root folder, 'bin' for
// the Recycle Bin and every folder inside it (a copy of the bin would be an
// ordinary folder that puts its binned pages back on the site), else ''.
// $bin_ids is pg_recycle_bin_folder_ids(). Pure.
function pg_duplicate_folder_refusal($folder, $bin_ids) {

    if ((int) ($folder['parent'] ?? 0) === 0) {
        return 'root';
    }

    if (in_array((int) ($folder['id'] ?? 0), array_map('intval', (array) $bin_ids), true)) {
        return 'bin';
    }

    return '';
}

// The copy's name before get_unique_name(): the Find & Replace rows applied,
// trimmed and cut to the column (pg_name_max_length()). A longer name was cut
// by the column after the unique check and could come out as the name of
// another folder. '' when nothing is left. Pure.
function pg_duplicate_folder_name($name, $keywords) {

    require_once(dirname(__FILE__) . '/find_replace.php');

    $name = find_replace(array(
        'content' => (string) $name,
        'keywords' => is_array($keywords) ? $keywords : array()));

    return mb_substr(trim((string) $name), 0, pg_name_max_length());
}

function duplicate_folder($request) {

    $folder = db_item(
        "SELECT
            folder_id AS id,
            folder_name AS name,
            folder_parent AS parent,
            folder_level AS level,
            folder_style AS style,
            mobile_style_id AS mobile_style_id,
            folder_order,
            folder_access_control_type AS access_control_type,
            folder_archived AS archived
        FROM folder
        WHERE folder_id = '" . e($request['folder']['id']) . "'");

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_hidden.php');

    if (!$folder || pg_folder_hidden($folder['id'])) {
        return error_response(lang('Sorry, the folder could not be found.'));
    }

    $refusal = pg_duplicate_folder_refusal($folder, pg_recycle_bin_folder_ids());

    if ($refusal === 'root') {
        return error_response(lang('Sorry, you may not duplicate the root folder.'));
    }

    if ($refusal === 'bin') {
        return error_response(lang('Sorry, the folder could not be found.'));
    }

    $new_folder = $folder;

    $new_folder['name'] = pg_duplicate_folder_name($folder['name'], $request['find_replace_keywords']);

    if ($new_folder['name'] == '') {
        $new_folder['name'] = lang('no name');
    }

    $new_folder['name'] = get_unique_name(array(
        'name' => $new_folder['name'],
        'type' => 'folder'));

    // Create new folder.
    db(
        "INSERT INTO folder (
            folder_name,
            folder_parent,
            folder_level,
            folder_style,
            mobile_style_id,
            folder_order,
            folder_access_control_type,
            folder_archived,
            folder_user,
            folder_timestamp)
        VALUES (
            '" . e($new_folder['name']) . "',
            '" . e($new_folder['parent']) . "',
            '" . e($new_folder['level']) . "',
            '" . e($new_folder['style']) . "',
            '" . e($new_folder['mobile_style_id']) . "',
            '" . e($new_folder['folder_order']) . "',
            '" . e($new_folder['access_control_type']) . "',
            '" . e($new_folder['archived']) . "',
            '" . e(USER_ID) . "',
            UNIX_TIMESTAMP())");

    $new_folder['id'] = mysqli_insert_id(db::$con);
    pg_audit_record('create', 'folder', (int) $new_folder['id']);
    pg_audit_copied('folder', (int) $new_folder['id'], (int) $folder['id']);

    log_activity(lang('Folder was duplicated') . ' (' . $folder['name'] . ' -> ' . $new_folder['name'] . ').');

    // Get all pages in old folder in order to duplicate them and place duplicates in new folder.
    $pages = db_items(
        "SELECT page_id AS id FROM page WHERE page_folder = '" . e($folder['id']) . "'");

    $pages_copied = 0;
    // original page id => its copy's
    $copies = array();
    // Why a page was left out, a sentence each: a draft is not copied, nor a
    // page of a folder in the Workspace's.
    $skipped = array();

    if ($pages) {

        require_once(dirname(__FILE__) . '/duplicate_page_f.php');

        foreach ($pages as $page) {
            $response = duplicate_page(array(
                'page' => $page,
                'folder' => $new_folder,
                'find_replace_keywords' => $request['find_replace_keywords']));
            if (($response['status'] ?? '') !== 'error') {
                $pages_copied++;
                $copies[(int) $page['id']] = (int) $response['page']['id'];
            } else {
                $skipped[] = (string) ($response['message'] ?? '');
            }
        }

        pg_page_copy_relink($copies, array((int) $folder['id'] => (int) $new_folder['id']));
    }

    return array(
        'status' => 'success',
        'folder' => $new_folder,
        'pages_copied' => $pages_copied,
        'skipped' => array_values(array_unique($skipped)));
}