<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The file manager's recursive delete pre-flight and its recycle bin
 * sub-actions: move items into the bin, restore them, and delete them for
 * good (bin entries, empty-the-bin, or the fallback when the bin schema is
 * not installed yet). Each handler answers through respond(), which ends the
 * request.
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

// A folder and every folder below it, deepest first, so each one can be
// deleted after its children once it is emptied. $map is
// pg_explorer_folder_map(): folder rows keyed by folder id.
function pg_explorer_subtree_bottom_up($map, $folder_id)
{
    $bottom_up = array();

    $collect = function ($id) use (&$collect, &$bottom_up, $map) {
        foreach ($map as $row) {
            if ((int) $row['folder_parent'] == (int) $id) {
                $collect($row['folder_id']);
            }
        }
        $bottom_up[] = array('id' => (int) $id, 'name' => pg_explorer_own_name($map[$id]['folder_name'], $id));
    };
    $collect($folder_id);

    return $bottom_up;
}

// The answer of a bin action over several items: success when nothing was
// refused, partial when some were refused next to some done, error when
// something was refused and nothing was done.
function pg_explorer_bin_status($done, $errors)
{
    return (count($errors) == 0) ? 'success' : ((($done > 0)) ? 'partial' : 'error');
}

// The ids of the picked folders and of every folder below them. $map is
// pg_explorer_folder_map(). Pure.
function pg_explorer_subtree_ids($map, $folder_ids)
{
    $children = array();

    foreach ($map as $id => $row) {
        $children[(int) $row['folder_parent']][] = (int) $id;
    }

    $left = array_map('intval', (array) $folder_ids);
    $found = array();

    while ($left) {
        $id = array_pop($left);

        if (isset($map[$id]) && !isset($found[$id])) {
            $found[$id] = $id;
            $left = array_merge($left, isset($children[$id]) ? $children[$id] : array());
        }
    }

    return array_values($found);
}

// What the delete window says of the live flows that send a page of the
// selection as an e-mail, '' when none does: the picked pages, and those in
// the picked folders and below them, where this person has the edit right.
// The pages are read in one query, however many there are.
function pg_explorer_delete_mail_flows($items, $user)
{
    $picked = array('page' => array(), 'folder' => array());

    foreach ((array) $items as $item) {
        $kind = (is_array($item) && isset($item['kind']) && is_string($item['kind'])) ? $item['kind'] : '';
        $id = (is_array($item) && isset($item['id']) && is_scalar($item['id'])) ? (int) $item['id'] : 0;

        if (isset($picked[$kind]) && ($id > 0)) {
            $picked[$kind][$id] = $id;
        }
    }

    return pg_explorer_page_mail_flows_text(
        pg_explorer_page_mail_flows($user, pg_explorer_delete_page_ids($picked['page'], $picked['folder'])),
        $picked['folder'] || (count($picked['page']) > 1));
}

// The same for "Empty Recycle Bin": the pages it deletes, picked and in
// picked folders. A record whose page or folder left the bin another way is
// passed over, as the emptying leaves that page alone.
function pg_explorer_bin_mail_flows($user)
{
    $bin_id = pg_recycle_ready() ? (int) pg_recycle_folder_id(false) : 0;

    if ($bin_id <= 0) {
        return '';
    }

    $inside = pg_explorer_subtree_ids(pg_explorer_folder_map(), array($bin_id));
    $picked = array('page' => array(), 'folder' => array());

    foreach ((array) db_items("SELECT item_type, item_id FROM recycle_bin WHERE item_type IN ('page', 'folder')") as $row) {
        $picked[$row['item_type']][] = (int) $row['item_id'];
    }

    return pg_explorer_page_mail_flows_text(
        pg_explorer_page_mail_flows($user, pg_explorer_delete_page_ids($picked['page'], array_intersect($picked['folder'], $inside), $inside)),
        'bin');
}

// The ids of these pages and of those in these folders and below them, where
// this person has the edit right. $inside: only pages in one of these folders.
function pg_explorer_delete_page_ids($pages, $folders, $inside = null)
{
    $folder_ids = $folders ? pg_explorer_subtree_ids(pg_explorer_folder_map(), $folders) : array();
    $where = array();

    if ($pages) {
        $where[] = "page_id IN (" . implode(',', array_map('intval', $pages)) . ")";
    }

    if ($folder_ids) {
        $where[] = "page_folder IN (" . implode(',', $folder_ids) . ")";
    }

    if (!$where) {
        return array();
    }

    $page_ids = array();
    $inside = ($inside === null) ? null : array_flip($inside);

    foreach ((array) db_items("SELECT page_id, page_folder FROM page WHERE " . implode(' OR ', $where)) as $page) {
        if ((($inside === null) || isset($inside[(int) $page['page_folder']])) && pg_page_edit_access($page['page_id'], $page['page_folder'])) {
            $page_ids[] = (int) $page['page_id'];
        }
    }

    return $page_ids;
}

// Reports what deleting a folder together with its contents would remove,
// and what blocks it. The deletion itself goes through the recycle bin
// (explorer_recycle_delete) or its hard delete (explorer_hard_delete); a page
// holding submitted forms is refused there too (recycle_bin.php). For a
// selection (items), or for all that the Recycle Bin holds (all), it answers
// the flows that mail its pages, nothing else.
function pg_explorer_handle_delete_check($type, $request, $user)
{
    if (!empty($request['all'])) {
        respond(array(
            'status' => 'success',
            'request' => $type,
            'mail_flows' => pg_explorer_bin_mail_flows($user)));
    }

    if (isset($request['items'])) {
        respond(array(
            'status' => 'success',
            'request' => $type,
            'mail_flows' => pg_explorer_delete_mail_flows($request['items'], $user)));
    }

    $folder_id = (int) (isset($request['item_folder_id']) ? $request['item_folder_id'] : 0);

    $map = pg_explorer_folder_map();

    if (($folder_id <= 0) || (isset($map[$folder_id]) == false)) {
        respond(array(
            'status' => 'error',
            'request' => $type,
            'missing' => true,
            'message' => lang('Sorry, the folder could not be found.')));
    }

    $folder = $map[$folder_id];

    if ((int) $folder['folder_parent'] == 0) {
        respond(array('status' => 'error', 'message' => lang('The root folder cannot be moved.')));
    }

    if (check_edit_access($folder_id) == false) {
        log_activity(lang('access denied because user does not have access to modify folder'), $_SESSION['sessionusername']);
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    // Collect the subtree deepest-first, so folders can be deleted
    // child before parent once they are emptied.
    $bottom_up = pg_explorer_subtree_bottom_up($map, $folder_id);

    $folder_ids = array();
    foreach ($bottom_up as $entry) {
        $folder_ids[] = (int) $entry['id'];
    }
    $sql_ids = implode(',', $folder_ids);

    $pages = db_items(
        "SELECT page_id, page_name, page_type
        FROM page
        WHERE page_folder IN (" . $sql_ids . ")");
    $pages = $pages ? $pages : array();

    $files = db_items(
        "SELECT id, name, design
        FROM files
        WHERE folder IN (" . $sql_ids . ")");
    $files = $files ? $files : array();

    $blockers = array();

    // A basic user needs the delete-pages right when pages are involved.
    if ((count($pages) > 0) && ($user['role'] == 3) && ($user['delete_pages'] == false)) {
        $blockers[] = lang('You do not have access to delete pages.');
    }

    // Pages that have submitted forms, a classic custom form or a designed
    // page's Form widget, are refused by the page delete handler; surface
    // them before anything is touched.
    $form_page_ids = array();
    foreach ($pages as $page) {
        $form_page_ids[] = (int) $page['page_id'];
    }

    if (count($form_page_ids) > 0) {
        $blocked_page_ids = db_values(
            "SELECT DISTINCT page_id
            FROM forms
            WHERE page_id IN (" . implode(',', $form_page_ids) . ")");

        if ($blocked_page_ids) {
            $blocked_names = array();
            foreach ($pages as $page) {
                if (in_array($page['page_id'], $blocked_page_ids)) {
                    $blocked_names[] = $page['page_name'];
                }
            }
            $blockers[] = lang(array(
                'string' => 'These pages contain submitted forms and cannot be deleted: {var:1}',
                'vars' => implode(', ', $blocked_names)));
        }
    }

    // Design files fall under the designer rule.
    if ($user['role'] > 1) {
        foreach ($files as $file) {
            if ($file['design'] == 1) {
                $blockers[] = lang('Design files in this folder can only be deleted by a designer or administrator.');
                break;
            }
        }
    }

    // The site's live theme keeps its folder.
    $live_theme_refusal = pg_recycle_live_theme_folder_refusal(
        pg_explorer_own_name($folder['folder_name'], $folder_id),
        pg_recycle_live_themes_in($folder_ids));

    if ($live_theme_refusal !== '') {
        $blockers[] = $live_theme_refusal;
    }

    // Neither is a folder the Workspace keeps files in, or one that holds it.
    $workspace_refusal = pg_recycle_workspace_refusal($folder_id);

    if ($workspace_refusal !== '') {
        $blockers[] = $workspace_refusal;
    }

    $page_ids = array();
    foreach ($pages as $page) {
        $page_ids[] = (int) $page['page_id'];
    }

    $file_ids = array();
    foreach ($files as $file) {
        $file_ids[] = (int) $file['id'];
    }

    // Form upload and signature fields keep their folder id after the folder
    // is binned or deleted. Their later uploads then go elsewhere
    // (pg_cf_upload_folder()), those of the external API into a folder no
    // file list shows, so the confirmation says how many fields upload into the
    // subtree.
    $upload_fields = (int) db_value(
        "SELECT COUNT(*)
        FROM form_fields
        WHERE (upload_folder_id IN (" . $sql_ids . ")) AND (type IN ('file upload', 'signature'))");

    // The confirmation shows this name and asks for it to be typed, so a
    // binned folder answers its own name, not the parked one.
    respond(array(
        'status' => 'success',
        'request' => $type,
        'folder' => array(
            'id' => $folder_id,
            'name' => pg_explorer_own_name($folder['folder_name'], $folder_id),
            'parent_id' => (int) $folder['folder_parent']),
        'folders_bottom_up' => $bottom_up,
        'page_ids' => $page_ids,
        'file_ids' => $file_ids,
        'counts' => array(
            'folders' => count($folder_ids) - 1,
            'pages' => count($page_ids),
            'files' => count($file_ids)),
        'upload_fields' => $upload_fields,
        'mail_flows' => pg_explorer_page_mail_flows_text(pg_explorer_page_mail_flows($user, $page_ids), true),
        'blockers' => $blockers));
}

// Why this person may not send a folder to the bin, '' when they may. The
// folder takes its subtree along: a basic user without the right to delete
// pages carries no page in, and only a designer or an administrator carries
// a design file in, the rules a page or a design file binned on its own
// meets. The counts are the subtree's pages and design files.
function pg_explorer_folder_bin_refusal($user, $subtree_pages, $subtree_design_files)
{
    if (((int) $user['role'] == 3) && empty($user['delete_pages']) && ((int) $subtree_pages > 0)) {
        return lang('You do not have access to delete pages.');
    }

    if (((int) $user['role'] > 1) && ((int) $subtree_design_files > 0)) {
        return lang('Design files in this folder can only be deleted by a designer or administrator.');
    }

    return '';
}

// Moves files, pages and folders into the recycle bin, each with a restore
// record and its name parked.
function pg_explorer_handle_recycle_delete($type, $request, $user)
{
    if (pg_recycle_ready() == false) {
        respond(array('status' => 'error', 'message' => lang('Invalid request.')));
    }

    $items = isset($request['items']) ? $request['items'] : array();

    if ((is_array($items) == false) || (count($items) == 0)) {
        respond(array('status' => 'error', 'message' => lang('Invalid request.')));
    }

    $bin_id = pg_recycle_folder_id(true);
    $bin_level = (int) db_value("SELECT folder_level FROM folder WHERE folder_id = '" . e($bin_id) . "'");
    $binned = 0;
    // What went, for the screen's undo, and how many were not there any
    // more: deleted, or put in the bin, by somebody else meanwhile.
    $binned_items = array();
    $gone = 0;
    $errors = array();
    $live_theme_refused = false;
    $held = pg_explorer_refused_files($items, $user, true);

    foreach ($items as $item) {

        $item_kind = isset($item['kind']) ? $item['kind'] : '';
        $item_id = (int) (isset($item['id']) ? $item['id'] : 0);

        if ($item_id <= 0) {
            continue;
        }

        $original_parent_id = 0;

        // Files and pages are recorded in the audit trail once the
        // row has its bin folder and its parked name.

        $audit_table = ($item_kind === 'file') ? 'files' : (($item_kind === 'page') ? 'page' : '');
        $audit_before = ($audit_table !== '') ? pg_audit_fetch($audit_table, $item_id) : array();

        switch ($item_kind) {

            case 'file':

                $file = db_item("SELECT id, name, folder, design, activated_desktop_theme, activated_mobile_theme FROM files WHERE id = '" . e($item_id) . "'");

                if (!$file || pg_recycle_is_inside($file['folder']) || pg_folder_hidden($file['folder'])) {
                    $gone++;
                    break;
                }

                if (
                    (check_edit_access($file['folder']) == false)
                    || (($file['design'] == 1) && ($user['role'] > 1))
                ) {
                    $errors[] = lang(array('string' => 'Access denied for {var:1}.', 'vars' => pg_explorer_own_name($file['name'], $item_id)));
                    break;
                }

                // Closed by the folder it lies in, it would open in another.
                if (in_array((int) $file['id'], $held, true)) {
                    $errors[] = pg_file_held_message(pg_explorer_own_name($file['name'], $item_id));
                    break;
                }

                // Refused on its own; the rest of the selection still goes.
                $live_theme_refusal = pg_recycle_live_theme_refusal($file);

                if ($live_theme_refusal !== '') {
                    $errors[] = $live_theme_refusal;
                    $live_theme_refused = true;
                    break;
                }

                $original_parent_id = (int) $file['folder'];

                pg_cloudflare_note_files(array($item_id));

                db(
                    "UPDATE files SET
                        folder = '" . e($bin_id) . "',
                        timestamp = UNIX_TIMESTAMP(),
                        user = '" . e($user['id']) . "'
                    WHERE id = '" . e($item_id) . "'");

                $binned++;
                $binned_items[] = array('kind' => $item_kind, 'id' => $item_id);
                break;

            case 'page':

                $page = db_item("SELECT page_id, page_name, page_folder FROM page WHERE page_id = '" . e($item_id) . "'");

                if (!$page || pg_recycle_is_inside($page['page_folder'])) {
                    $gone++;
                    break;
                }

                if (pg_page_edit_access($page['page_id'], $page['page_folder']) == false) {
                    $errors[] = lang(array('string' => 'Access denied for {var:1}.', 'vars' => pg_explorer_own_name($page['page_name'], $item_id)));
                    break;
                }

                // Sending a page to the bin is deleting it as far as
                // the operator is concerned; the basic user needs the
                // same right the pages screen demands.
                if (($user['role'] == 3) && ($user['delete_pages'] == false)) {
                    $errors[] = lang('You do not have access to delete pages.');
                    break;
                }

                // A variant draft of an open experiment stays until it ends.
                $variant_hold = pg_experiment_variant_hold_message($item_id, $page['page_name']);

                if ($variant_hold !== '') {
                    $errors[] = $variant_hold;
                    break;
                }

                $original_parent_id = (int) $page['page_folder'];

                db(
                    "UPDATE page SET
                        page_folder = '" . e($bin_id) . "',
                        page_timestamp = UNIX_TIMESTAMP(),
                        page_user = '" . e($user['id']) . "'
                    WHERE page_id = '" . e($item_id) . "'");

                $binned++;
                $binned_items[] = array('kind' => $item_kind, 'id' => $item_id);
                break;

            case 'folder':

                $folder = db_item("SELECT folder_id, folder_name, folder_parent FROM folder WHERE folder_id = '" . e($item_id) . "'");

                if (!$folder || (($item_id != $bin_id) && pg_recycle_is_inside($item_id)) || pg_folder_hidden($item_id)) {
                    $gone++;
                    break;
                }

                if (
                    ((int) $folder['folder_parent'] == 0)
                    || ($item_id == $bin_id)
                    || (check_edit_access($item_id) == false)
                ) {
                    $errors[] = lang(array('string' => 'Access denied for {var:1}.', 'vars' => pg_explorer_own_name($folder['folder_name'], $item_id)));
                    break;
                }

                // A folder carries its whole subtree into the bin, and the
                // daily purge deletes it later for the software, so what
                // its pages and design files need is asked here.
                $subtree_ids = array();

                foreach (pg_explorer_subtree_bottom_up(pg_explorer_folder_map(), $item_id) as $subtree_entry) {
                    $subtree_ids[] = (int) $subtree_entry['id'];
                }

                if ((int) $user['role'] > 1) {

                    $subtree_sql = implode(',', $subtree_ids);

                    $folder_refusal = pg_explorer_folder_bin_refusal(
                        $user,
                        (int) db_value("SELECT COUNT(*) FROM page WHERE page_folder IN (" . $subtree_sql . ")"),
                        (int) db_value("SELECT COUNT(*) FROM files WHERE (folder IN (" . $subtree_sql . ")) AND (design = '1')"));

                    if ($folder_refusal !== '') {
                        $errors[] = $folder_refusal;
                        break;
                    }
                }

                // The live theme does not leave with its folder either.
                $live_theme_refusal = pg_recycle_live_theme_folder_refusal(
                    pg_explorer_own_name($folder['folder_name'], $item_id),
                    pg_recycle_live_themes_in($subtree_ids));

                if ($live_theme_refusal !== '') {
                    $errors[] = $live_theme_refusal;
                    $live_theme_refused = true;
                    break;
                }

                // Nor a folder the Workspace keeps files in.
                $workspace_refusal = pg_recycle_workspace_refusal($item_id);

                if ($workspace_refusal !== '') {
                    $errors[] = $workspace_refusal;
                    break;
                }

                $original_parent_id = (int) $folder['folder_parent'];

                pg_cloudflare_note_files(array(), array($item_id));

                $audit_before = pg_audit_fetch('folder', $item_id);
                db(
                    "UPDATE folder SET
                        folder_parent = '" . e($bin_id) . "',
                        folder_level = '" . e($bin_level + 1) . "',
                        folder_timestamp = UNIX_TIMESTAMP(),
                        folder_user = '" . e($user['id']) . "'
                    WHERE folder_id = '" . e($item_id) . "'");
                pg_audit_record('recycle', 'folder', $item_id, $audit_before);

                pg_explorer_change_level($item_id, $bin_level + 1);

                $binned++;
                $binned_items[] = array('kind' => $item_kind, 'id' => $item_id);
                break;

            default:
                continue 2;
        }

        if ($original_parent_id > 0) {

            // The name goes out of circulation with the row, so the
            // same file can be uploaded again without coming back as
            // "index[1].html" while the old one waits in the bin.
            pg_recycle_park_name($item_kind, $item_id, $user);

            // One restore record per top-level item; a second delete
            // of the same item replaces the old record.
            db("DELETE FROM recycle_bin WHERE (item_type = '" . e($item_kind) . "') AND (item_id = '" . e($item_id) . "')");

            db(
                "INSERT INTO recycle_bin (
                    item_type,
                    item_id,
                    original_parent_id,
                    deleted_at,
                    deleted_by)
                VALUES (
                    '" . e($item_kind) . "',
                    '" . e($item_id) . "',
                    '" . e($original_parent_id) . "',
                    UNIX_TIMESTAMP(),
                    '" . e($user['id']) . "')");

            // A page that was the home page, or a folder holding it.
            pg_recycle_keep_home_mark($item_kind, $item_id);

            if ($audit_table !== '') {
                pg_audit_record('recycle', $audit_table, $item_id, $audit_before);
            }
        }
    }

    if ($gone > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');
        $errors[] = pg_bulk_result_gone_sentence($gone);
    }

    if ($binned > 0) {
        log_activity(lang(array('string' => '{var:1} item(s) moved to the Recycle Bin', 'vars' => $binned)), $_SESSION['sessionusername']);
    }

    respond(array(
        'status' => pg_explorer_bin_status($binned, $errors),
        'request' => $type,
        'binned' => $binned,
        'binned_items' => $binned_items,
        'gone' => $gone,
        'errors' => $errors,
        'live_theme_url' => pg_recycle_live_theme_url($live_theme_refused, $user),
        'message' => (count($errors) > 0)
            ? implode(' ', $errors)
            : lang(array('string' => '{var:1} item(s) moved to the Recycle Bin', 'vars' => $binned))));
}

// Where a restored folder, page or file goes: the folder it came from, or
// the root when that folder is gone or is itself in the bin by now. The
// reason is '' for the folder it came from, 'gone' or 'binned' for the root.
// $map is pg_explorer_folder_map(); $bin_id is 0 when there is no bin.
// $hidden_ids are folders that exist but this person does not see (a direct
// message's folder, left out of $map): reason 'hidden' and no folder, as the
// root would open the item to everybody.
function pg_explorer_restore_target($original_parent_id, $map, $bin_id, $root_id, $hidden_ids = array())
{
    $target_id = (int) $original_parent_id;

    if (($target_id > 0) && in_array($target_id, array_map('intval', (array) $hidden_ids), true)) {
        return array('id' => 0, 'reason' => 'hidden');
    }

    if (($target_id <= 0) || (isset($map[$target_id]) == false)) {
        return array('id' => (int) $root_id, 'reason' => 'gone');
    }

    $bin_id = (int) $bin_id;
    $current = $target_id;
    $guard = array();

    while (($bin_id > 0) && ($current > 0) && isset($map[$current]) && (isset($guard[$current]) == false)) {
        $guard[$current] = true;

        if ($current == $bin_id) {
            return array('id' => (int) $root_id, 'reason' => 'binned');
        }

        $current = (int) $map[$current]['folder_parent'];
    }

    return array('id' => $target_id, 'reason' => '');
}

// The files, and the folders with files in them, among these items that lie in
// the bin and that this person may not open (pg_file_open()), for a restore
// and a move out of it. Asked once for the whole selection.
//
// Returns kind => item id => the reason: pg_file_open()'s, 'bin' for a folder
// that holds a file whose place is gone, else its first refused file's.
function pg_explorer_bin_unread($items, $user, $map)
{
    $files = array();
    $folders = array();

    foreach ((array) $items as $item) {
        $id = is_array($item) ? (int) ($item['id'] ?? 0) : 0;

        if (($id > 0) && (($item['kind'] ?? '') === 'file')) {
            $files[] = $id;
        } elseif (($id > 0) && (($item['kind'] ?? '') === 'folder') && pg_recycle_is_inside($id)) {
            foreach (isset($map[$id]) ? pg_explorer_subtree_bottom_up($map, $id) : array() as $below) {
                $folders[(int) $below['id']][] = $id;
            }
        }
    }

    // Which chosen folders a file lies under; none for a file chosen itself.
    $under = array();

    if ($folders) {
        foreach ((array) db_items("SELECT id, folder FROM files WHERE folder IN (" . implode(',', array_keys($folders)) . ")") as $row) {
            $under[(int) $row['id']] = $folders[(int) $row['folder']] ?? array();
        }
    }

    $unread = array('file' => array(), 'folder' => array());

    foreach (pg_files_refusals(array_merge($files, array_keys($under)), $user) as $id => $reason) {
        if (in_array($id, $files, true)) {
            $unread['file'][$id] = $reason;
        }

        foreach ($under[$id] ?? array() as $folder_id) {
            if (!isset($unread['folder'][$folder_id]) || ($reason === 'bin')) {
                $unread['folder'][$folder_id] = $reason;
            }
        }
    }

    // A folder a deleted note or conversation left behind, emptied since,
    // still speaks for its files that were thrown away one by one.
    $chosen = $folders ? array_unique(array_merge(...array_values($folders))) : array();

    foreach (pg_folders_right_refused_ids($chosen, $user) as $folder_id) {
        $unread['folder'] += array($folder_id => 'left');
    }

    return $unread;
}

// Why an item stays in the bin for somebody who may not open it, or a file in
// it, '' when it may leave: it goes back only where it came from
// ($same_place), and not even there when that place is gone, as nothing would
// say any more who may open it. $reason is pg_explorer_bin_unread()'s, ''
// for whoever may open it. Pure.
function pg_explorer_bin_unread_refusal($kind, $name, $reason, $same_place)
{
    if (((string) $reason === '') || ($same_place && ($reason !== 'bin'))) {
        return '';
    }

    if ($kind === 'folder') {
        return ($reason === 'bin')
            ? lang(array('string' => '{var:1} stays in the Recycle Bin: the place it came from is gone, and only somebody who may open the files in it can restore it.', 'vars' => array((string) $name)))
            : lang(array('string' => '{var:1} stays in the Recycle Bin: it holds files you may not open, so it can go back only where it came from.', 'vars' => array((string) $name)));
    }

    return ($reason === 'bin')
        ? lang(array('string' => '{var:1} stays in the Recycle Bin: the place it came from is gone, and only somebody who may open it can restore it.', 'vars' => array((string) $name)))
        : lang(array('string' => '{var:1} stays in the Recycle Bin: you may not open it, so it can go back only where it came from.', 'vars' => array((string) $name)));
}

// The sentence that tells the operator an item did not come back as it
// went: put in the root folder (reason 'gone' or 'binned' from
// pg_explorer_restore_target()), or given a new name because its own was
// taken meanwhile. Plain text: the toast sets it with textContent.
function pg_explorer_restore_notes($name, $reason, $new_name = '')
{
    $notes = array();
    $name = (string) $name;
    $new_name = (string) $new_name;

    if (($new_name !== '') && ($new_name !== $name)) {
        $notes[] = lang(array('string' => '{var:1} came back as {var:2} because its name was taken.', 'vars' => array($name, $new_name)));
        $name = $new_name;
    }

    if ($reason === 'gone') {
        $notes[] = lang(array('string' => '{var:1} went to the root folder because its folder is gone.', 'vars' => array($name)));
    } elseif ($reason === 'binned') {
        $notes[] = lang(array('string' => '{var:1} went to the root folder because its folder is in the Recycle Bin.', 'vars' => array($name)));
    }

    return $notes;
}

// The note for a page restored while its style stays in the bin; none when
// no style was left behind.
function pg_explorer_restore_style_note($page_name, $style_name)
{
    if ((string) $style_name === '') {
        return array();
    }

    return array(lang(array('string' => 'The page {var:1} came back without its style {var:2}, which stays in the Recycle Bin until a designer restores it.', 'vars' => array($page_name, $style_name))));
}

// The restore's answer: the count, or the refusals when there are any, with
// the notes of what came back changed after either.
function pg_explorer_restore_message($restored, $errors, $notes)
{
    $message = (count($errors) > 0)
        ? implode(' ', $errors)
        : lang(array('string' => '{var:1} item(s) were restored from the Recycle Bin.', 'vars' => $restored));

    if (count($notes) > 0) {
        $message = rtrim($message, '.') . '. ' . implode(' ', $notes);
    }

    return $message;
}

// The items of one restore in the order they go back: an item comes after
// the folder it came from when that folder, or one above it, is in the same
// restore, so it finds its own folder out of the bin whatever order the items
// were sent in. The rest keep their order. $origins: kind => item id => the
// folder its bin record names; $map: the folder map. Pure.
function pg_explorer_restore_order($items, $origins, $map)
{
    $items = array_values((array) $items);
    $folder_index = array();

    foreach ($items as $index => $item) {
        if (is_array($item) && (($item['kind'] ?? '') === 'folder')) {
            $folder_id = (int) ($item['id'] ?? 0);

            if (!isset($folder_index[$folder_id])) {
                $folder_index[$folder_id] = $index;
            }
        }
    }

    $ordered = array();

    foreach ($items as $index => $item) {

        $kind = (is_array($item) && is_string($item['kind'] ?? null)) ? $item['kind'] : '';
        $item_id = is_array($item) ? (int) ($item['id'] ?? 0) : 0;
        $place = (int) ($origins[$kind][$item_id] ?? 0);

        // From the item up; a folder met twice ends the climb.
        $chain = array($index);
        $seen = ($kind === 'folder') ? array($item_id => true) : array();

        while (($place > 0) && !isset($seen[$place])) {
            $seen[$place] = true;

            if (isset($folder_index[$place])) {
                $chain[] = $folder_index[$place];
                $place = (int) ($origins['folder'][$place] ?? ($map[$place]['folder_parent'] ?? 0));
            } else {
                $place = (int) ($map[$place]['folder_parent'] ?? 0);
            }
        }

        foreach (array_reverse($chain) as $chain_index) {
            if (!isset($ordered[$chain_index])) {
                $ordered[$chain_index] = $items[$chain_index];
            }
        }
    }

    return array_values($ordered);
}

// The folders the bin records of these items name, as
// pg_explorer_restore_order() takes them.
function pg_explorer_restore_origins($items)
{
    $ids = array('folder' => array(), 'page' => array(), 'file' => array());

    foreach ((array) $items as $item) {
        $kind = (is_array($item) && is_string($item['kind'] ?? null)) ? $item['kind'] : '';

        if (isset($ids[$kind])) {
            $ids[$kind][] = (int) ($item['id'] ?? 0);
        }
    }

    $origins = array();

    foreach ($ids as $kind => $kind_ids) {
        if (!$kind_ids) {
            continue;
        }

        $rows = (array) db_items(
            "SELECT item_id, original_parent_id
            FROM recycle_bin
            WHERE (item_type = '" . e($kind) . "') AND (item_id IN (" . implode(',', array_unique($kind_ids)) . "))");

        foreach ($rows as $row) {
            $origins[$kind][(int) $row['item_id']] = (int) $row['original_parent_id'];
        }
    }

    return $origins;
}

// Puts items back from the recycle bin: to the folder they came from, or to
// the root when that one is gone or is in the bin itself.
function pg_explorer_handle_recycle_restore($type, $request, $user)
{
    if (pg_recycle_ready() == false) {
        respond(array('status' => 'error', 'message' => lang('Invalid request.')));
    }

    $items = isset($request['items']) ? $request['items'] : array();

    if ((is_array($items) == false) || (count($items) == 0)) {
        respond(array('status' => 'error', 'message' => lang('Invalid request.')));
    }

    $root_id = pg_explorer_root_folder_id();
    $restored = 0;
    // What came back, for the screen's undo.
    $restored_items = array();
    $errors = array();

    // What came back changed: put in the root, renamed, or a page whose
    // style stays in the bin. Each is said in the answer.
    $notes = array();

    // Pages the bin record kept as the home page, and the folders holding
    // the names a restored folder could not get back.
    $home_marks = array();
    $name_holders = array();

    // Asked of what was picked, before anything moves: an item another one
    // brings back with it is not missing.
    $gone = pg_explorer_bin_gone_count($items);

    // A page style comes back with the pages that went into the bin
    // with it. They are added to this restore right behind it, so they
    // travel the same path as any other page and are counted with the
    // rest; one restored already, or selected as well, is simply not
    // found a second time. Its template's folders go before the pages,
    // so each page finds the folder it came from.
    $restore_items = array();

    foreach ($items as $item) {

        $restore_items[] = $item;

        if ((is_array($item)) && (isset($item['kind'])) && ($item['kind'] === 'style') && ((int) $user['role'] <= 1)) {
            foreach (pg_recycle_style_folders(isset($item['id']) ? (int) $item['id'] : 0) as $style_folder_id) {
                $restore_items[] = array('kind' => 'folder', 'id' => $style_folder_id);
            }

            foreach (pg_recycle_style_pages(isset($item['id']) ? (int) $item['id'] : 0) as $style_page_id) {
                $restore_items[] = array('kind' => 'page', 'id' => $style_page_id);
            }
        }
    }

    // The folders as this restore leaves them: a folder put back earlier in
    // the same restore is where the pages after it go, not the root
    // (pg_explorer_folder_map() is read once a request).
    $folder_map = pg_explorer_folder_map();

    $restore_items = pg_explorer_restore_order($restore_items, pg_explorer_restore_origins($restore_items), $folder_map);

    // Asked before anything moves: a file put back is judged where it lies.
    $unread = pg_explorer_bin_unread($restore_items, $user, $folder_map);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    foreach ($restore_items as $item) {

        // Set only for a page whose style stays in the bin; every other
        // item must not read the previous page's value.
        $page_style_left_name = '';

        $item_kind = isset($item['kind']) ? $item['kind'] : '';
        $item_id = (int) (isset($item['id']) ? $item['id'] : 0);

        if (($item_id <= 0) || (in_array($item_kind, pg_recycle_item_types(), true) == false)) {
            continue;
        }

        // A style has no folder to go back to: its rows are written
        // back from its record.
        if ($item_kind == 'style') {

            if (pg_recycle_style_record($item_id) === null) {
                continue;
            }

            $restored_style = pg_recycle_restore_style($item_id, $user);

            if ($restored_style['status'] != 'success') {
                $errors[] = $restored_style['message'];
                continue;
            }

            $notes = array_merge($notes, pg_explorer_restore_notes($restored_style['original_name'], '', $restored_style['name']));

            if ($restored_style['components'] > 0) {
                $notes[] = lang(array('string' => '{var:1} came back with the {var:2} component(s) its template made.', 'vars' => array($restored_style['name'], $restored_style['components'])));
            }

            $restored++;
            $restored_items[] = array('kind' => $item_kind, 'id' => $item_id);
            continue;
        }

        $entry = db_item(
            "SELECT id, original_parent_id" . (pg_recycle_style_ready() ? ", item_data" : "") . "
            FROM recycle_bin
            WHERE (item_type = '" . e($item_kind) . "') AND (item_id = '" . e($item_id) . "')");

        if (!$entry) {
            $nested_name = in_array($item_kind, array('folder', 'page', 'file'), true) ? pg_recycle_display_name($item_kind, $item_id) : '';

            // A row inside a binned folder has no record of its own: the
            // folder that went in comes back with it.
            if (($nested_name !== '') && pg_recycle_entry_in_bin($item_kind, $item_id, $folder_map)) {
                $errors[] = lang(array('string' => '{var:1} is inside a folder in the Recycle Bin. Restore that folder, or drag it out to a folder.', 'vars' => array($nested_name)));
            }

            continue;
        }

        // Its row left the bin another way: moving it now would take a live
        // page or file out of the folder it was put in. Only the record goes.
        if (!pg_recycle_entry_in_bin($item_kind, $item_id, $folder_map)) {
            db("DELETE FROM recycle_bin WHERE id = '" . e($entry['id']) . "'");
            continue;
        }

        // A short link comes back by clearing its flag; there is no
        // folder to put it back into. Everything below this point is
        // about moving a row between folders, which is why it takes
        // its own way out here.
        if ($item_kind == 'short_link') {

            $restore_short_link = pg_short_link_by_id($user, $item_id, true);

            if (!$restore_short_link) {
                $errors[] = lang('Access denied');
                continue;
            }

            // The address may have been taken while it sat here. It is
            // renamed rather than refused -- a restore that fails on a
            // name leaves the operator with no way to get it back.
            $restore_short_link_name = $restore_short_link['name'];

            if (check_name_availability(array(
                    'name' => $restore_short_link_name,
                    'ignore_item_id' => $restore_short_link['id'],
                    'ignore_item_type' => 'short_link')) == false) {

                $restore_short_link_name = pg_short_link_free_name($restore_short_link['name']);

                if ($restore_short_link_name == '') {
                    $errors[] = lang('The name that you entered is already in use, so please enter a different name.');
                    continue;
                }
            }

            // Links saved while it sat here were checked without it,
            // so coming back it could close a loop or a chain too long
            // with them. Such a link stays in the bin and the reason
            // is reported.
            $restore_short_link_check = pg_short_link_redirect_columns(array(
                'id' => (int) $restore_short_link['id'],
                'name' => $restore_short_link_name,
                'destination_type' => $restore_short_link['destination_type'],
                'url' => $restore_short_link['url']), null, (int) ($restore_short_link['redirect_code'] ?? 0));

            if ($restore_short_link_check['problem'] !== null) {
                $errors[] = lang(array('string' => 'The short link {var:1} stays in the Recycle Bin: {var:2}', 'vars' => array($restore_short_link['name'], $restore_short_link_check['problem']['message'])));
                continue;
            }

            $audit_before = pg_audit_fetch('short_links', $restore_short_link['id']);
            db(
                "UPDATE short_links
                SET recycled = '0',
                    name = '" . e($restore_short_link_name) . "'
                WHERE id = '" . e($restore_short_link['id']) . "'");
            pg_audit_record('restore', 'short_links', (int) $restore_short_link['id'], $audit_before);

            db("DELETE FROM recycle_bin WHERE id = '" . e($entry['id']) . "'");

            log_activity(lang(array('string' => 'The short link, {var:1}, was restored.', 'vars' => $restore_short_link_name)), $_SESSION['sessionusername']);

            $notes = array_merge($notes, pg_explorer_restore_notes($restore_short_link['name'], '', $restore_short_link_name));

            $restored++;
            $restored_items[] = array('kind' => $item_kind, 'id' => $item_id);
            continue;
        }

        // Back to where it came from; to the root when that place is
        // gone or is itself in the bin by now.
        $target = pg_explorer_restore_target($entry['original_parent_id'], $folder_map, pg_recycle_folder_id(false), $root_id, pg_folders_hidden_ids());
        $target_id = $target['id'];

        // It came from a folder this person is not shown: a file goes back
        // there, where whoever may open that folder's files opens it;
        // anything else stays in the bin for them.
        if (($target['reason'] === 'hidden') && ($item_kind === 'file')) {
            $target_id = (int) $entry['original_parent_id'];
        } elseif ($target['reason'] === 'hidden') {
            $errors[] = lang(array('string' => '{var:1} stays in the Recycle Bin: it came from a folder you cannot open.', 'vars' => array(pg_recycle_display_name($item_kind, $item_id))));
            continue;
        }

        $unread_refusal = pg_explorer_bin_unread_refusal(
            $item_kind,
            pg_recycle_display_name($item_kind, $item_id),
            $unread[$item_kind][$item_id] ?? '',
            in_array($target['reason'], array('', 'hidden'), true));

        if ($unread_refusal !== '') {
            $errors[] = $unread_refusal;
            continue;
        }

        $may_put = ($target['reason'] === 'hidden') ? pg_folder_edit_right($target_id, $user['id'], $user['role']) : check_edit_access($target_id);

        if ($may_put == false) {
            $errors[] = lang('You do not have access to move items to the folder that you selected.');
            continue;
        }

        $audit_table = ($item_kind === 'file') ? 'files' : (($item_kind === 'page') ? 'page' : '');
        $audit_before = ($audit_table !== '') ? pg_audit_fetch($audit_table, $item_id) : array();

        switch ($item_kind) {

            case 'file':

                $design = (int) db_value("SELECT design FROM files WHERE id = '" . e($item_id) . "'");

                if (($design == 1) && ($user['role'] > 1)) {
                    $errors[] = lang(array('string' => '{var:1} is a design file: only a designer or an administrator can restore it.', 'vars' => array(pg_recycle_display_name('file', $item_id))));
                    continue 2;
                }

                pg_cloudflare_note_files(array($item_id));
                db("UPDATE files SET folder = '" . e($target_id) . "', timestamp = UNIX_TIMESTAMP(), user = '" . e($user['id']) . "' WHERE id = '" . e($item_id) . "'");

                // Its languages' pictures, left where it was, join it.
                pg_picture_tr_follow(array($item_id));
                break;

            case 'page':
                db("UPDATE page SET page_folder = '" . e($target_id) . "', page_timestamp = UNIX_TIMESTAMP(), page_user = '" . e($user['id']) . "' WHERE page_id = '" . e($item_id) . "'");

                // A page whose design is still in the bin would come
                // back with nothing to draw it; the design comes back
                // with it (without its other pages). Somebody who may
                // not restore a design gets the page alone.
                $page_style_in_bin = pg_recycle_style_of_page($item_id);

                if (($page_style_in_bin > 0) && ((int) $user['role'] <= 1)) {

                    $page_style = pg_recycle_restore_style($page_style_in_bin, $user);

                    if ($page_style['status'] == 'success') {
                        $notes = array_merge($notes, pg_explorer_restore_notes($page_style['original_name'], '', $page_style['name']));
                    } else {
                        $page_style_left_name = pg_recycle_style_left_name($page_style_in_bin);
                    }

                } elseif ($page_style_in_bin > 0) {
                    $page_style_left_name = pg_recycle_style_left_name($page_style_in_bin);
                }
                break;

            case 'folder':
                $target_level = (int) db_value("SELECT folder_level FROM folder WHERE folder_id = '" . e($target_id) . "'");
                pg_cloudflare_note_files(array(), array($item_id));
                $audit_before = pg_audit_fetch('folder', $item_id);
                db("UPDATE folder SET folder_parent = '" . e($target_id) . "', folder_level = '" . e($target_level + 1) . "', folder_timestamp = UNIX_TIMESTAMP(), folder_user = '" . e($user['id']) . "' WHERE folder_id = '" . e($item_id) . "'");
                pg_audit_record('restore', 'folder', $item_id, $audit_before);
                pg_explorer_change_level($item_id, $target_level + 1);

                if (isset($folder_map[$item_id])) {
                    $folder_map[$item_id]['folder_parent'] = (int) $target_id;
                }
                break;
        }

        // Its own name back, or the next free "[1]" form of it if
        // something has taken it while it was away.
        $released = pg_recycle_release_name($item_kind, $item_id, $user);
        $item_name = pg_recycle_display_name($item_kind, $item_id);

        $notes = array_merge($notes, pg_explorer_restore_notes(
            ($released['from'] ?? '') !== '' ? $released['from'] : $item_name,
            $target['reason'],
            $released['to'] ?? ''));

        $notes = array_merge($notes, pg_explorer_restore_style_note($item_name, $page_style_left_name));

        // The binned styles its pages were built on come back with a folder.
        if ($item_kind === 'folder') {
            $notes = array_merge($notes, pg_recycle_bring_styles('folder', $item_id, $user));
        }

        // A folder given a "[1]" name: which folder holds its own name, so
        // the operator can find it (it may be archived or out of sight).
        if (($item_kind === 'folder') && (($released['from'] ?? '') !== '') && ($released['from'] !== ($released['to'] ?? ''))) {
            $holder = pg_explorer_name_holder((string) $released['from'], $item_id);

            if ($holder) {
                $notes[] = pg_explorer_restore_holder_note($released['from'], $holder);
                $name_holders[] = $holder;
            }
        }

        // The pages that were the home page when they went in.
        $home_marks = array_merge($home_marks, pg_recycle_home_marks($entry['item_data'] ?? ''));

        db("DELETE FROM recycle_bin WHERE id = '" . e($entry['id']) . "'");

        if ($audit_table !== '') {
            pg_audit_record('restore', $audit_table, $item_id, $audit_before);
        }

        $restored++;
        $restored_items[] = array('kind' => $item_kind, 'id' => $item_id);
    }

    if ($gone > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');
        $errors[] = pg_bulk_result_gone_sentence($gone);
    }

    if ($restored > 0) {
        log_activity(lang(array('string' => '{var:1} item(s) were restored from the Recycle Bin.', 'vars' => $restored)), $_SESSION['sessionusername']);
    }

    // A page that was the home page comes back as an ordinary page: the
    // answer says so and offers the flag back; nothing moves until the
    // operator presses it (explorer_make_home).
    $home_offer = pg_explorer_restore_home_offer($home_marks, $user);

    if ($home_offer) {
        $notes[] = pg_explorer_restore_home_note($home_offer);
    }

    respond(array(
        'status' => pg_explorer_bin_status($restored, $errors),
        'request' => $type,
        'restored' => $restored,
        'restored_items' => $restored_items,
        'gone' => $gone,
        'errors' => $errors,
        'home_offer' => $home_offer ? array('id' => $home_offer['id'], 'name' => $home_offer['name']) : null,
        'name_holders' => $name_holders,
        'message' => pg_explorer_restore_message($restored, $errors, $notes)));
}

// The folder that holds a name a restored folder wanted: its id, its path
// from the top and whether the File Manager shows it (an archived folder
// is out of sight). null when none holds it, or a folder this person is not
// shown does (pg_folder_hidden()).
function pg_explorer_name_holder($name, $except_id)
{
    $row = db_item(
        "SELECT folder_id FROM folder
        WHERE (folder_name = '" . e($name) . "') AND (folder_id <> '" . e((int) $except_id) . "')
        ORDER BY folder_id
        LIMIT 1");

    if (!$row || pg_folder_hidden($row['folder_id'])) {
        return null;
    }

    $all = array();

    foreach ((array) db_items("SELECT folder_id, folder_name, folder_parent, folder_archived FROM folder") as $folder) {
        $all[(int) $folder['folder_id']] = $folder;
    }

    $holder_id = (int) $row['folder_id'];
    $visible = isset(pg_explorer_folder_map()[$holder_id]) && check_edit_access($holder_id);

    return pg_explorer_holder_entry($all, $holder_id, pg_explorer_root_folder_id(), $visible);
}

// The holder's entry from the whole folder table: its path below the root
// folder (names joined with " / "), archived when it or a folder above it
// is. A binned folder on the path stands there under its own name. Pure.
function pg_explorer_holder_entry($all, $holder_id, $root_id, $visible)
{
    $holder_id = (int) $holder_id;

    if (!isset($all[$holder_id])) {
        return null;
    }

    $names = array();
    $archived = false;
    $current = $holder_id;
    $guard = array();

    while (($current > 0) && isset($all[$current]) && !isset($guard[$current])) {
        $guard[$current] = true;

        if (!empty($all[$current]['folder_archived'])) {
            $archived = true;
        }

        if ($current == (int) $root_id) {
            break;
        }

        array_unshift($names, pg_explorer_own_name($all[$current]['folder_name'], $current));
        $current = (int) $all[$current]['folder_parent'];
    }

    return array(
        'id' => $holder_id,
        'path' => implode(' / ', $names),
        'archived' => $archived,
        'visible' => (bool) $visible);
}

// The note naming the folder that holds a restored folder's name. Plain
// text, like the other notes.
function pg_explorer_restore_holder_note($name, $holder)
{
    if ($holder['archived']) {
        return lang(array('string' => 'The name {var:1} is held by the archived folder {var:2}.', 'vars' => array((string) $name, $holder['path'])));
    }

    if (!$holder['visible']) {
        return lang(array('string' => 'The name {var:1} is held by the folder {var:2}, which you cannot open in the File Manager.', 'vars' => array((string) $name, $holder['path'])));
    }

    return lang(array('string' => 'The name {var:1} is held by the folder {var:2}.', 'vars' => array((string) $name, $holder['path'])));
}

// Of the pages a restore's bin records kept as the home page, the one to
// offer the flag back to: out of the bin and the Drafts folder, not the
// home page now, and only to somebody who may set the home page. Returns
// array('id', 'name', 'current') or null.
function pg_explorer_restore_home_offer($page_ids, $user)
{
    if (!$page_ids || ((int) $user['role'] >= 3)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_home.php');

    $ids = implode(',', array_map('intval', $page_ids));
    $pages = (array) db_items("SELECT page_id, page_name, page_folder, page_home FROM page WHERE page_id IN (" . $ids . ") ORDER BY page_id");
    $current = db_item("SELECT page_id, page_name FROM page WHERE page_home = 'yes' ORDER BY page_id LIMIT 1");

    return pg_explorer_pick_home_offer($pages, $current ? $current : null, pg_page_home_off_site_folder_ids());
}

// The pure part of pg_explorer_restore_home_offer(): the first page still
// off the home flag that may take it, with the current home page's name
// ('' when the site has none).
function pg_explorer_pick_home_offer($pages, $current, $off_site_ids)
{
    foreach ((array) $pages as $page) {
        if ((string) $page['page_home'] === 'yes') {
            return null;
        }

        if (!pg_page_home_claimable($page['page_folder'], $off_site_ids)) {
            continue;
        }

        return array(
            'id' => (int) $page['page_id'],
            'name' => (string) $page['page_name'],
            'current' => $current ? (string) $current['page_name'] : '');
    }

    return null;
}

// The sentence for the offer: which page was the home page and which one
// is now. Plain text.
function pg_explorer_restore_home_note($offer)
{
    if ($offer['current'] === '') {
        return lang(array('string' => '{var:1} was the home page; the site has no home page now.', 'vars' => array($offer['name'])));
    }

    return lang(array('string' => '{var:1} was the home page; the home page now is {var:2}.', 'vars' => array($offer['name'], $offer['current'])));
}

// Makes a page the home page again from the offer a restore made. The
// flag moves from the current home page only on this request.
function pg_explorer_handle_make_home($type, $request, $user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_home.php');

    $page_id = (int) ($request['page_id'] ?? 0);
    $page = ($page_id > 0) ? db_item("SELECT page_id, page_name, page_folder FROM page WHERE page_id = '" . e($page_id) . "'") : null;

    if (!$page) {
        respond(array('status' => 'error', 'message' => lang('Invalid request.')));
    }

    if (((int) $user['role'] >= 3) || (check_edit_access($page['page_folder']) == false)) {
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    if (!pg_page_home_claimable($page['page_folder'], pg_page_home_off_site_folder_ids())) {
        respond(array('status' => 'error', 'message' => lang(array('string' => '{var:1} cannot be the home page while it is in the Drafts folder or the Recycle Bin.', 'vars' => array(pg_explorer_own_name($page['page_name'], $page_id))))));
    }

    $audit_before = pg_audit_fetch('page', $page_id);

    pg_page_home_claim($page_id);

    pg_audit_record('update', 'page', $page_id, $audit_before);

    log_activity(lang(array('string' => 'page ({var:1}) was made the home page', 'vars' => array($page['page_name']))), $_SESSION['sessionusername']);

    respond(array(
        'status' => 'success',
        'request' => $type,
        'message' => lang(array('string' => '{var:1} is the home page again.', 'vars' => array($page['page_name'])))));
}

// Whether a picked folder, page or file lies in the bin: the folder holding it
// is the bin or below it. The bin's own folder does not, nor does anything
// while there is no bin folder yet. A short link and a page style carry their
// own flag, which their permanent delete reads.
function pg_explorer_lies_in_bin($item_kind, $item_id)
{
    $places = array(
        'folder' => "SELECT folder_parent FROM folder WHERE folder_id = '",
        'page' => "SELECT page_folder FROM page WHERE page_id = '",
        'file' => "SELECT folder FROM files WHERE id = '");

    if (isset($places[$item_kind]) == false) {
        return true;
    }

    return pg_recycle_is_inside((int) db_value($places[$item_kind] . e((int) $item_id) . "'"));
}

// How many of the items picked in the bin are not there any more: restored,
// or deleted for good, by somebody else meanwhile.
function pg_explorer_bin_gone_count($items)
{
    $gone = 0;

    foreach ((array) $items as $item) {
        $kind = is_array($item) ? ($item['kind'] ?? '') : '';
        $id = is_array($item) ? (int) ($item['id'] ?? 0) : 0;

        if (($id <= 0) || !in_array($kind, pg_recycle_item_types(), true)) {
            continue;
        }

        if ($kind === 'style') {
            $there = (pg_recycle_style_record($id) !== null);
        } elseif ($kind === 'short_link') {
            $there = ((int) db_value("SELECT id FROM recycle_bin WHERE (item_type = 'short_link') AND (item_id = '" . e($id) . "')") > 0);
        } else {
            $there = pg_explorer_lies_in_bin($kind, $id);
        }

        $gone += $there ? 0 : 1;
    }

    return $gone;
}

// Deletes bin entries for good; all:true empties the bin, and without the
// bin schema this is the only delete there is.
function pg_explorer_handle_hard_delete($type, $request, $user)
{
    $items = isset($request['items']) ? $request['items'] : array();

    // all:true empties the recycle bin.
    $empty_bin = isset($request['all']) && ($request['all'] == true) && pg_recycle_ready();

    if ($empty_bin) {
        $items = array();
        // Only what this bin holds: the store's rows live in the
        // same table and are emptied from its own screen.
        $rows = db_items("SELECT id, item_type, item_id FROM recycle_bin WHERE item_type IN (" . pg_recycle_item_types_sql($user) . ")");

        if ($rows) {
            foreach ($rows as $row) {

                // A row that left the bin another way keeps living; only
                // its stale record goes.
                if (!pg_recycle_entry_in_bin($row['item_type'], $row['item_id'])) {
                    db("DELETE FROM recycle_bin WHERE id = '" . e($row['id']) . "'");
                    continue;
                }

                $items[] = array('kind' => $row['item_type'], 'id' => $row['item_id']);
            }
        }
    }

    if ((is_array($items) == false) || (count($items) == 0)) {
        respond(array('status' => 'error', 'message' => lang('Invalid request.')));
    }

    $deleted = 0;
    // How many of the items picked were not in the bin any more: deleted, or
    // restored, by somebody else meanwhile.
    $gone = 0;
    $errors = array();
    // Pages refused for their submitted forms: the explorer offers the Forms
    // screen, where those submissions are deleted.
    $forms_page_ids = array();
    $live_theme_refused = false;

    foreach ($items as $item) {

        $item_kind = isset($item['kind']) ? $item['kind'] : '';
        $item_id = (int) (isset($item['id']) ? $item['id'] : 0);

        if (($item_id <= 0) || (in_array($item_kind, pg_recycle_item_types(), true) == false)) {
            continue;
        }

        // Picked in the bin and restored since, or never binned at all: the
        // item is live and stays.
        if (!$empty_bin && pg_recycle_ready() && !pg_explorer_lies_in_bin($item_kind, $item_id)) {
            $gone++;
            continue;
        }

        $result = pg_recycle_hard_delete_item($item_kind, $item_id, $user);

        if (!empty($result['gone'])) {
            $gone++;
        } elseif ($result['status'] == 'success') {
            $deleted++;
        } else {
            // A folder partly deleted counts what went out of it.
            if ($result['status'] == 'partial') {
                $deleted += (int) $result['removed'];
            }

            $errors[] = $result['message'];
        }

        if (!empty($result['live_theme_refused'])) {
            $live_theme_refused = true;
        }

        if (isset($result['forms_page_id'])) {
            $forms_page_ids[] = (int) $result['forms_page_id'];
        }

        if (isset($result['forms_page_ids'])) {
            $forms_page_ids = array_merge($forms_page_ids, $result['forms_page_ids']);
        }
    }

    // Emptying the bin picks no rows, so none of them can be missing.
    if (($gone > 0) && !$empty_bin) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');
        $errors[] = pg_bulk_result_gone_sentence($gone);
    }

    if ($deleted > 0) {
        log_activity(lang(array('string' => '{var:1} item(s) were permanently deleted', 'vars' => $deleted)), $_SESSION['sessionusername']);
    }

    // Where the refused pages' submissions are listed, for Open Forms.
    $forms_url = '';

    if ($forms_page_ids) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_visitor.php');
        $forms_url = pg_form_pages_list_url($forms_page_ids, pg_form_oldest_change(time()), time());
    }

    respond(array(
        'status' => pg_explorer_bin_status($deleted, $errors),
        'request' => $type,
        'deleted' => $deleted,
        'gone' => $gone,
        'errors' => array_values(array_unique($errors)),
        'forms_page_ids' => array_values(array_unique($forms_page_ids)),
        'forms_url' => $forms_url,
        'live_theme_url' => pg_recycle_live_theme_url($live_theme_refused, $user),
        'message' => pg_explorer_hard_delete_message($deleted, $errors, count($forms_page_ids) > 0)));
}

// The answer of a permanent delete: how many items went, then what was
// refused. A folder partly refused is not reported as nothing deleted; pages
// refused for their submitted forms are followed, once, by where those are
// deleted.
function pg_explorer_hard_delete_message($deleted, $errors, $forms_refused = false)
{
    $errors = array_values(array_unique($errors));
    $done = lang(array('string' => '{var:1} item(s) were permanently deleted', 'vars' => (int) $deleted));

    if (count($errors) == 0) {
        return $done;
    }

    return (((int) $deleted > 0) ? $done . '. ' : '') . implode(' ', $errors)
        . ($forms_refused ? ' ' . lang('Delete their submitted forms on the Forms screen first.') : '');
}
