<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The file manager's paste, delete and design flag sub-actions. Each
 * handler answers through respond(), which ends the request.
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

// The design flag a request asks for: '1' only for an exact "1", '0' for
// anything else, a missing value included.
function pg_explorer_files_design_flag($request)
{
    return ((isset($request['design']) ? (string) $request['design'] : '') == '1') ? '1' : '0';
}

// Paste: a copy of each file, folder (the whole subtree) and page into the
// target folder.
function pg_explorer_handle_paste($type, $request, $user)
{
    $target_id = (int) (isset($request['target_folder_id']) ? $request['target_folder_id'] : 0);
    $items = isset($request['items']) ? $request['items'] : array();

    if (($target_id <= 0) || (is_array($items) == false) || (count($items) == 0)) {
        respond(array('status' => 'error', 'message' => lang('Invalid request.')));
    }

    if ((check_edit_access($target_id) == false) || pg_recycle_is_inside($target_id)) {
        respond(array('status' => 'error', 'message' => lang('You do not have access to move items to the folder that you selected.')));
    }

    $target_folder = db_item("SELECT folder_id AS id, folder_name AS name FROM folder WHERE folder_id = '" . e($target_id) . "'");

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_version_rows.php');

    $copied = 0;
    $errors = array();
    $created = array();
    // What was copied: 'page' and 'folder', original id => copy's id.
    $copies = array('page' => array(), 'folder' => array());
    // Items whose copy took another name than the original: [old, new].
    $renamed = array();
    // Folders this person is not shown: neither one nor a file in it is
    // copied when named by id.
    $hidden_folders = pg_folders_hidden_ids();
    // A copy belongs to nothing the original belonged to, so it is made only
    // for who may open the original (pg_file_open()): the files chosen are
    // asked about together, a folder's where it is copied.
    $refused = pg_explorer_refused_files($items, $user);
    $left_out = array();
    $left_out_inside = 0;

    foreach ($items as $item) {

        $item_kind = isset($item['kind']) ? $item['kind'] : '';
        $item_id = (int) (isset($item['id']) ? $item['id'] : 0);

        if ($item_id <= 0) {
            continue;
        }

        switch ($item_kind) {

            case 'file':

                $file = db_item(
                    "SELECT id, name, folder, description, design, attachment, optimized, image_width, image_height, optimization_percent
                    FROM files
                    WHERE id = '" . e($item_id) . "'");

                if (!$file || in_array((int) $file['folder'], $hidden_folders, true)) {
                    $errors[] = lang('Sorry, the file could not be found.');
                    break;
                }

                // A copy of a binned file would carry its parked
                // "pgbin_<id>_" name onto the site.
                if (pg_recycle_is_inside((int) $file['folder'])) {
                    $errors[] = pg_recycle_binned_message($file['name'], $file['id']);
                    break;
                }

                // A copy of the signing key would carry another name,
                // and get_file.php serves it under that name.
                if (
                    (check_edit_access($file['folder']) == false)
                    || (($file['design'] == 1) && ($user['role'] > 1))
                    || pg_file_withheld($file['name'])
                ) {
                    $errors[] = lang(array('string' => 'Access denied for {var:1}.', 'vars' => $file['name']));
                    break;
                }

                if (in_array((int) $file['id'], $refused, true)) {
                    $left_out[] = $file['name'];
                    break;
                }

                // A stored file is copied from its cached copy; the copy is
                // a new local file the move job sends on.
                $source_path = pg_file_reader_path($file['name']);

                if (($source_path === '') || (file_exists($source_path) == false)) {
                    $errors[] = lang(array('string' => 'The file does not exist on the file system ({var:1}).', 'vars' => $file['name']));
                    break;
                }

                // A submitted form's upload stays one in the copy
                // (pg_explorer_copy_folder() does the same).
                $new_name = get_unique_name(array('name' => prepare_file_name($file['name']), 'type' => 'file'));
                $new_path = FILE_DIRECTORY_PATH . '/' . $new_name;

                if (!pg_file_copy_new($source_path, $new_path)) {
                    $errors[] = lang(array('string' => 'The file could not be copied ({var:1}).', 'vars' => $file['name']));
                    break;
                }

                $file_extension = mb_strtolower(pathinfo($new_name, PATHINFO_EXTENSION));

                $measured = function ($value) {
                    return (($value !== null) && ($value !== '')) ? (int) $value : null;
                };

                $new_id = pg_file_record_new($new_path, $new_name, $file_extension, array(
                    'folder'               => (int) $target_id,
                    'description'          => (string) $file['description'],
                    'size'                 => (int) filesize($new_path),
                    'design'               => (string) $file['design'],
                    'attachment'           => (int) $file['attachment'],
                    'optimized'            => (string) $file['optimized'],
                    'image_width'          => $measured($file['image_width']),
                    'image_height'         => $measured($file['image_height']),
                    'optimization_percent' => $measured($file['optimization_percent']),
                    'user'                 => (int) $user['id']));

                if (!$new_id) {
                    $errors[] = lang(array('string' => 'The file could not be copied ({var:1}).', 'vars' => $file['name']));
                    break;
                }

                $created[] = array('kind' => 'file', 'id' => $new_id, 'name' => $new_name);
                if ($new_name !== $file['name']) {
                    $renamed[] = array($file['name'], $new_name);
                }

                pg_audit_record('create', 'files', $created[count($created) - 1]['id']);
                pg_file_versions_copy((int) $file['id'], (int) $new_id, $new_path, (int) $user['id']);

                log_activity(lang(array('string' => '{var:1} ({var:2}) was duplicated', 'vars' => array(lang('file'), $file['name']))), $_SESSION['sessionusername']);

                $copied++;
                break;

            case 'folder':

                // A folder copy is the whole subtree. Pasting one
                // into itself (or into something it contains) would
                // be a copy with no end, so that is refused rather
                // than depth-capped.
                if (pg_explorer_is_self_or_descendant($item_id, $target_id)) {
                    $errors[] = lang('Sorry, a folder cannot be copied into itself.');
                    break;
                }

                if (pg_recycle_is_inside($item_id) || in_array($item_id, $hidden_folders, true)) {
                    $errors[] = lang('Sorry, the folder could not be found.');
                    break;
                }

                $created_before = count($created);
                $copied += pg_explorer_copy_folder($item_id, $target_id, $user, $errors, $created, 0, $copies, $left_out_inside);

                // The copied folder is the first row the copy added.
                if (isset($created[$created_before]) && ($created[$created_before]['kind'] === 'folder')) {
                    $old_folder_name = (string) db_value("SELECT folder_name FROM folder WHERE folder_id = '" . e($item_id) . "'");
                    $new_folder_name = (string) db_value("SELECT folder_name FROM folder WHERE folder_id = '" . e($created[$created_before]['id']) . "'");
                    $created[$created_before]['name'] = $new_folder_name;
                    if ($new_folder_name !== $old_folder_name) {
                        $renamed[] = array($old_folder_name, $new_folder_name);
                    }
                }
                break;

            case 'page':

                $page = db_item("SELECT page_id AS id, page_name AS name, page_folder AS folder FROM page WHERE page_id = '" . e($item_id) . "'");

                if (!$page) {
                    $errors[] = lang('Sorry, the page could not be found.');
                    break;
                }

                if (pg_recycle_is_inside((int) $page['folder'])) {
                    $errors[] = pg_recycle_binned_message($page['name'], $page['id']);
                    break;
                }

                // duplicate_page() refuses a missing page creation right or
                // source folder access with an HTML page and exit, which
                // would end this JSON answer half way, so both are checked
                // here and the page is skipped by name.
                if (!pg_explorer_can_copy_pages($user) || (pg_page_edit_access($page['id'], $page['folder']) == false)) {
                    $errors[] = lang(array('string' => 'Access denied for {var:1}.', 'vars' => $page['name']));
                    break;
                }

                $refusal = pg_explorer_copy_page_refusal($page['folder'], $target_id, pg_page_draft_folder_id(false), pg_page_folder_in_workspace($target_id));

                if ($refusal !== '') {
                    $errors[] = pg_explorer_page_refusal_message($refusal, $page['name']);
                    break;
                }

                // duplicate_page() carries the full copy: settings,
                // regions and layout file.
                require_once(PG_FUNCTIONS_DIR . '/duplicate_page_f.php');

                $response = duplicate_page(array(
                    'page' => array('id' => $item_id),
                    'folder' => $target_folder,
                    'find_replace_keywords' => ''));

                if (isset($response['status']) && ($response['status'] == 'success')) {
                    $copied++;

                    if (isset($response['page']['id'])) {
                        $copies['page'][(int) $item_id] = (int) $response['page']['id'];
                        $new_page_name = (string) ($response['page']['name'] ?? '');
                        $created[] = array('kind' => 'page', 'id' => (int) $response['page']['id'], 'name' => $new_page_name);
                        if (($new_page_name !== '') && ($new_page_name !== $page['name'])) {
                            $renamed[] = array($page['name'], $new_page_name);
                        }
                    }
                } else {
                    $errors[] = isset($response['message']) ? $response['message'] : lang('Sorry, the page could not be found.');
                }
                break;
        }
    }

    if ($copies['page']) {
        pg_page_copy_relink($copies['page'], $copies['folder']);
    }

    // The Workspace's sentence names no page: said once for all of them.
    $errors = array_values(array_unique($errors));

    $left_out_count = count($left_out) + $left_out_inside;

    if ($left_out_count > 0) {
        $errors[] = pg_files_left_out_message($left_out_count, $left_out ? $left_out[0] : '');
    }

    respond(array(
        'status' => (count($errors) == 0) ? 'success' : ((($copied > 0)) ? 'partial' : 'error'),
        'request' => $type,
        'copied' => $copied,
        'created' => $created,
        'errors' => $errors,
        'renamed' => $renamed,
        'message' => pg_explorer_paste_message($copied, $renamed, !empty($request['duplicate']), $errors)));
}

// Delete a set of files outright, with their theme css rules and preview
// styles.
function pg_explorer_handle_delete_files($type, $request, $user)
{
    $ids = isset($request['file_ids']) ? $request['file_ids'] : array();

    if ((is_array($ids) == false) || (count($ids) == 0)) {
        respond(array('status' => 'error', 'message' => lang('Invalid request.')));
    }

    $deleted = 0;
    $errors = array();

    pg_picture_load();

    foreach ($ids as $file_id) {

        $file_id = (int) $file_id;

        $file = db_item("SELECT id, name, folder, design, activated_desktop_theme, activated_mobile_theme FROM files WHERE id = '" . e($file_id) . "'");

        if (!$file || pg_folder_hidden($file['folder'])) {
            continue;
        }

        if (
            (check_edit_access($file['folder']) == false)
            || (($file['design'] == 1) && ($user['role'] > 1))
        ) {
            log_activity(lang('access denied to delete files because user does not have access to file'), $_SESSION['sessionusername']);
            $errors[] = lang(array('string' => 'Access denied for {var:1}.', 'vars' => $file['name']));
            continue;
        }

        $live_theme_refusal = pg_recycle_live_theme_refusal($file);

        if ($live_theme_refusal !== '') {
            $errors[] = $live_theme_refusal;
            continue;
        }

        $audit_before = pg_audit_fetch('files', $file_id);

        pg_cloudflare_note_files(array($file_id));
        db("DELETE FROM files WHERE id = '" . e($file_id) . "'");
        pg_file_versions_delete_file($file_id);

        pg_audit_record('delete', 'files', (int) $file_id, $audit_before);

        // A file can carry theme css rules and preview styles; those
        // rows die with it, the same way the files screen deletes.
        db("DELETE FROM system_theme_css_rules WHERE file_id = '" . e($file_id) . "'");
        db("DELETE FROM preview_styles WHERE theme_id = '" . e($file_id) . "'");

        @unlink(FILE_DIRECTORY_PATH . '/' . $file['name']);
        pg_image_derivative_forget(array($file_id));

        $deleted++;
    }

    if ($deleted > 0) {
        log_activity(lang(array('string' => '{var:1} file(s) were deleted', 'vars' => $deleted)), $_SESSION['sessionusername']);
    }

    respond(array(
        'status' => (count($errors) == 0) ? 'success' : ((($deleted > 0)) ? 'partial' : 'error'),
        'request' => $type,
        'deleted' => $deleted,
        'errors' => $errors,
        'message' => (count($errors) > 0)
            ? implode(' ', $errors)
            : lang(array('string' => '{var:1} file(s) were deleted', 'vars' => $deleted))));
}

// Design files are the theme's own assets: everybody sees them, only
// designers may touch them. The flag itself is therefore a designer
// decision, which is the rule edit_files.php applies too.
function pg_explorer_handle_files_design($type, $request, $user)
{
    if ($user['role'] > 1) {
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    $items = isset($request['items']) ? $request['items'] : array();
    $design = pg_explorer_files_design_flag($request);

    if ((is_array($items) == false) || (count($items) == 0)) {
        respond(array('status' => 'error', 'message' => lang('Invalid request.')));
    }

    $allowed = array();
    $errors = array();

    foreach ($items as $item) {

        $item_id = (int) (isset($item['id']) ? $item['id'] : 0);

        if ($item_id <= 0) {
            continue;
        }

        $file = db_item("SELECT id, name, folder FROM files WHERE id = '" . e($item_id) . "'");

        if (!$file || pg_folder_hidden($file['folder'])) {
            continue;
        }

        if (check_edit_access($file['folder']) == false) {
            $errors[] = lang(array('string' => 'Access denied for {var:1}.', 'vars' => $file['name']));
            continue;
        }

        $allowed[] = (int) $file['id'];
    }

    if (count($allowed) > 0) {
        $audit_before = pg_audit_fetch_many('files', $allowed);

        db(
            "UPDATE files
            SET
                design = '" . e($design) . "',
                timestamp = UNIX_TIMESTAMP(),
                user = '" . USER_ID . "'
            WHERE id IN (" . implode(',', $allowed) . ")");

        pg_audit_record_many('update', 'files', $audit_before);

        // Stored files just marked as design files have to be on the disk.
        if ($design === '1') {
            pg_file_storage_bring_home($allowed);
        }

        log_activity(((count($allowed) == 1) ? lang(array('string' => '{var:1} file was updated', 'vars' => 1)) : lang(array('string' => '{var:1} files were updated', 'vars' => count($allowed)))), $_SESSION['sessionusername']);
    }

    respond(array(
        'status' => (count($errors) == 0) ? 'success' : ((count($allowed) > 0) ? 'partial' : 'error'),
        'request' => $type,
        'updated' => count($allowed),
        'errors' => $errors,
        'message' => (count($errors) > 0)
            ? implode(' ', $errors)
            : ((count($allowed) == 1) ? lang(array('string' => '{var:1} file was updated', 'vars' => 1)) : lang(array('string' => '{var:1} files were updated', 'vars' => count($allowed))))));
}
