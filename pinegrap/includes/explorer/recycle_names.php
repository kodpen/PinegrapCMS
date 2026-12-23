<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Recycle bin names: a binned row is parked under a "pgbin_<id>_<name>" name
 * and gets its own name back on restore, a binned page stops being the home
 * page, and the daily purge of entries past the retention window. Loaded by
 * view_folder_and_files_f.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// ── The bin should not hold a name hostage ──────────────────────────────
//
// Pages and files share one namespace with the web root, and folder names are
// unique across the site, so a row sitting in the bin still answers to its
// name. Upload the same file again and it comes back as index[1].html, and the
// only way to get the plain name back is to empty the bin -- which is not what
// a bin is for, and not what any desktop does.
//
// So a binned row is parked under a name nobody types: "pgbin_<id>_<name>".
// The original travels inside the parked name, so nothing has to be written
// down anywhere else and no column has to be added; the id keeps it unique even
// against a second parked copy of the same name. Restoring strips the prefix
// and asks for the original back. If something has taken it in the meantime,
// get_unique_name() hands back the "[1]" form -- the suffix the rest of the
// software already uses, and the one Windows shows for the same situation.
//
// Only the row that was binned is parked. What lives inside a binned folder
// keeps its name: those rows have no bin record of their own, and renaming a
// whole subtree on the way to the bin would mean hundreds of disk renames on
// an operation that has to be reliable above all.
define('PG_RECYCLE_PARK_PREFIX', 'pgbin_');

// The name a parked row was called before it was parked, or '' when the name
// is not parked (or belongs to some other row, which cannot happen but is not
// worth trusting).
function pg_recycle_parked_original($name, $item_id)
{
    $prefix = PG_RECYCLE_PARK_PREFIX . (int) $item_id . '_';

    if (strpos((string) $name, $prefix) !== 0) {
        return '';
    }

    return (string) substr($name, strlen($prefix));
}

// The refusal for a copy, rename or save of a row that sits in the bin,
// naming it as the operator knows it: its own name, not the parked one.
function pg_recycle_binned_message($name, $item_id)
{
    $original = pg_recycle_parked_original($name, $item_id);

    return lang(array('string' => '{var:1} is in the Recycle Bin. Restore it first.', 'vars' => ($original !== '') ? $original : (string) $name));
}

// The refusal for a page whose submitted forms keep it: named as the
// operator knows it, not by its parked name. The explorer's answer adds,
// once, where the submissions are deleted (pg_explorer_hard_delete_message()).
function pg_recycle_submissions_refusal($name, $page_id, $count)
{
    $original = pg_recycle_parked_original($name, $page_id);

    return lang(array(
        'string' => '{var:1} holds {var:2} submitted form(s) and cannot be deleted.',
        'vars' => array(($original !== '') ? $original : (string) $name, (int) $count)));
}

// A page in the bin is not the home page any more.
//
// The site root is served by any page carrying page_home = 'yes', picked at
// random when there are several (get_page.php), so a binned page that kept
// the flag went on answering the root on some requests - drawn with a design
// that may already have been deleted. The flag leaves with the row, and
// unlike the name it is not handed back on restore: a page coming out of the
// bin is an ordinary page until somebody makes it the home page again. The
// pages it took the flag from are remembered for the bin record written next
// (pg_recycle_keep_home_mark()), so the restore can offer the flag back.
//
// The whole bin is swept rather than the one row: a folder carries its pages
// in with it, and those rows have no bin record of their own. The folder tree
// is read here instead of through pg_recycle_bin_folder_ids(), which caches
// per request and may have been filled before the move that just happened.
function pg_recycle_drop_home()
{
    $bin_id = (int) pg_recycle_bin_folder_id();

    if ($bin_id <= 0) {
        return;
    }

    $children = array();

    foreach ((array) db_items("SELECT folder_id, folder_parent FROM folder") as $row) {
        $children[(int) $row['folder_parent']][] = (int) $row['folder_id'];
    }

    $ids = array($bin_id => true);
    $stack = array($bin_id);

    while ($stack) {
        $folder_id = array_pop($stack);

        if (empty($children[$folder_id])) {
            continue;
        }

        foreach ($children[$folder_id] as $child_id) {
            // A damaged tree that loops back on itself must not spin forever.
            if (isset($ids[$child_id])) {
                continue;
            }

            $ids[$child_id] = true;
            $stack[] = $child_id;
        }
    }

    $in = implode(',', array_keys($ids));

    pg_recycle_home_pending(array_map('intval', (array) db_values("SELECT page_id FROM page WHERE page_home = 'yes' AND page_folder IN (" . $in . ")")));

    // 'no', not '': page_home is ENUM('no','yes') and a strict server rejects
    // a value outside the list.
    db("UPDATE page SET page_home = 'no' WHERE page_home = 'yes' AND page_folder IN (" . $in . ")");
}

// The pages pg_recycle_drop_home() took the home flag from in this request
// and no bin record has kept yet. With $add the ids join the list; with
// $take the list is returned and emptied.
function pg_recycle_home_pending($add = array(), $take = false)
{
    static $pending = array();

    foreach ((array) $add as $page_id) {
        if ((int) $page_id > 0) {
            $pending[(int) $page_id] = true;
        }
    }

    if ($take) {
        $taken = array_keys($pending);
        $pending = array();

        return $taken;
    }

    return array_keys($pending);
}

// A bin record's item_data with the pages that were the home page added
// under 'was_home'; what else the record keeps stays. Pure.
function pg_recycle_home_mark_data($item_data, $page_ids)
{
    $data = json_decode((string) $item_data, true);
    $data = is_array($data) ? $data : array();

    $ids = pg_recycle_home_marks($item_data);

    foreach ((array) $page_ids as $page_id) {
        if (((int) $page_id > 0) && !in_array((int) $page_id, $ids, true)) {
            $ids[] = (int) $page_id;
        }
    }

    $data['was_home'] = $ids;

    return json_encode($data);
}

// The pages a bin record keeps as having been the home page. Pure.
function pg_recycle_home_marks($item_data)
{
    $data = json_decode((string) $item_data, true);

    if (!is_array($data) || !isset($data['was_home']) || !is_array($data['was_home'])) {
        return array();
    }

    $ids = array();

    foreach ($data['was_home'] as $page_id) {
        if (((int) $page_id > 0) && !in_array((int) $page_id, $ids, true)) {
            $ids[] = (int) $page_id;
        }
    }

    return $ids;
}

// Called right after a page's or folder's bin record is written: the pages
// that lost the home flag on the way in are kept in that record, so a
// restore can say the page was the home page and offer it back. Needs the
// item_data column (2026.4.10); before that nothing is kept, as before.
function pg_recycle_keep_home_mark($item_kind, $item_id)
{
    if ((($item_kind !== 'page') && ($item_kind !== 'folder')) || ((int) $item_id <= 0)) {
        return;
    }

    $page_ids = pg_recycle_home_pending(array(), true);

    if (!$page_ids || !function_exists('pg_recycle_style_ready') || !pg_recycle_style_ready()) {
        return;
    }

    $where = "(item_type = '" . e($item_kind) . "') AND (item_id = '" . e((int) $item_id) . "')";
    $kept = db_value("SELECT item_data FROM recycle_bin WHERE " . $where . " LIMIT 1");

    db("UPDATE recycle_bin SET item_data = '" . e(pg_recycle_home_mark_data($kept, $page_ids)) . "' WHERE " . $where);
}

// Park the name of a row on its way into the bin. Best effort by design: if the
// disk rename fails the row keeps the name it had, which is the state the whole
// screen worked in before this existed.
function pg_recycle_park_name($item_kind, $item_id, $user)
{
    $item_id = (int) $item_id;

    if ($item_id <= 0) {
        return;
    }

    // Every way into the bin parks the name, so this is also where a binned
    // page - or a binned folder's pages - stops being the home page.
    if (($item_kind == 'page') || ($item_kind == 'folder')) {
        pg_recycle_drop_home();
    }

    $prefix = PG_RECYCLE_PARK_PREFIX . $item_id . '_';

    // A parked name that does not fit gets cut short, and a cut short name
    // cannot be handed back. Those rows keep the name they had -- which is
    // exactly how the bin behaved before any of this, so nothing is lost.
    $limit = ($item_kind == 'folder') ? 200 : 100;

    if ($item_kind == 'folder') {

        $folder = db_item("SELECT folder_id, folder_name FROM folder WHERE folder_id = '" . e($item_id) . "'");

        if ((!$folder) || (pg_recycle_parked_original($folder['folder_name'], $item_id) != '')) {
            return;
        }

        if (mb_strlen($prefix . $folder['folder_name']) > $limit) {
            return;
        }

        db(
            "UPDATE folder SET folder_name = '" . e($prefix . $folder['folder_name']) . "'
            WHERE folder_id = '" . e($item_id) . "'");

        return;
    }

    if ($item_kind == 'page') {

        $page = db_item("SELECT page_id, page_name FROM page WHERE page_id = '" . e($item_id) . "'");

        if ((!$page) || (pg_recycle_parked_original($page['page_name'], $item_id) != '')) {
            return;
        }

        if (mb_strlen($prefix . $page['page_name']) > $limit) {
            return;
        }

        db(
            "UPDATE page SET page_name = '" . e($prefix . $page['page_name']) . "'
            WHERE page_id = '" . e($item_id) . "'");

        return;
    }

    if ($item_kind == 'file') {

        $file = db_item("SELECT id, name FROM files WHERE id = '" . e($item_id) . "'");

        if ((!$file) || (pg_recycle_parked_original($file['name'], $item_id) != '')) {
            return;
        }

        if (mb_strlen($prefix . $file['name']) > $limit) {
            return;
        }

        // The record's name is the address, so the disk file moves first and
        // the row is only updated if it did.
        $parked = $prefix . $file['name'];
        $old_path = FILE_DIRECTORY_PATH . '/' . $file['name'];
        $new_path = FILE_DIRECTORY_PATH . '/' . $parked;

        if ((file_exists($old_path) == true) && (@rename($old_path, $new_path) == false)) {
            return;
        }

        db("UPDATE files SET name = '" . e($parked) . "' WHERE id = '" . e($item_id) . "'");
    }
}

// The name a restored file gets: its own while that is free, as it was. Names
// stored before new ones were kept to plain characters ("Rapor Şubat.pdf")
// are the addresses pages link to, so only a file that needs another name is
// given one in today's form. $unique is get_unique_name() for a file.
function pg_recycle_restored_file_name($original, $unique)
{
    $name = $unique($original);

    return ($name === $original) ? $name : $unique(prepare_file_name($original));
}

// Give a restored row its name back, or the next free "[1]" form of it.
// Returns array('from' => the name it went in with, 'to' => the name it got),
// or array() when the row was not parked and nothing was written; 'from' and
// 'to' differ when its own name was taken while it sat in the bin.
function pg_recycle_release_name($item_kind, $item_id, $user)
{
    $item_id = (int) $item_id;

    if ($item_id <= 0) {
        return array();
    }

    if ($item_kind == 'folder') {

        $folder = db_item("SELECT folder_id, folder_name FROM folder WHERE folder_id = '" . e($item_id) . "'");

        if (!$folder) {
            return array();
        }

        $original = pg_recycle_parked_original($folder['folder_name'], $item_id);

        if ($original == '') {
            return array();
        }

        $name = get_unique_name(array('name' => $original, 'type' => 'folder'));

        db("UPDATE folder SET folder_name = '" . e($name) . "' WHERE folder_id = '" . e($item_id) . "'");

        return array('from' => $original, 'to' => $name);
    }

    if ($item_kind == 'page') {

        $page = db_item("SELECT page_id, page_name FROM page WHERE page_id = '" . e($item_id) . "'");

        if (!$page) {
            return array();
        }

        $original = pg_recycle_parked_original($page['page_name'], $item_id);

        if ($original == '') {
            return array();
        }

        $name = get_unique_name(array('name' => $original, 'type' => 'page'));

        db("UPDATE page SET page_name = '" . e($name) . "' WHERE page_id = '" . e($item_id) . "'");

        return array('from' => $original, 'to' => $name);
    }

    if ($item_kind == 'file') {

        $file = db_item("SELECT id, name FROM files WHERE id = '" . e($item_id) . "'");

        if (!$file) {
            return array();
        }

        $original = pg_recycle_parked_original($file['name'], $item_id);

        if ($original == '') {
            return array();
        }

        $name = pg_recycle_restored_file_name($original, function ($wanted) {
            return get_unique_name(array('name' => $wanted, 'type' => 'file'));
        });

        $old_path = FILE_DIRECTORY_PATH . '/' . $file['name'];
        $new_path = FILE_DIRECTORY_PATH . '/' . $name;

        if ((file_exists($old_path) == true) && (@rename($old_path, $new_path) == false)) {
            return array();
        }

        $extension = mb_strtolower(pathinfo($name, PATHINFO_EXTENSION));

        db("UPDATE files SET name = '" . e($name) . "', type = '" . e($extension) . "' WHERE id = '" . e($item_id) . "'");

        return array('from' => $original, 'to' => $name);
    }

    return array();
}

// The name a folder, page or file is shown under: its own, unparked when it
// is still parked; '' when the row is gone.
function pg_recycle_display_name($item_kind, $item_id)
{
    $columns = array(
        'folder' => array('folder', 'folder_name', 'folder_id'),
        'page' => array('page', 'page_name', 'page_id'),
        'file' => array('files', 'name', 'id'));

    if (isset($columns[$item_kind]) == false) {
        return '';
    }

    list($table, $name_column, $id_column) = $columns[$item_kind];

    $name = (string) db_value("SELECT " . $name_column . " FROM " . $table . " WHERE " . $id_column . " = '" . e((int) $item_id) . "'");
    $original = pg_recycle_parked_original($name, $item_id);

    return ($original !== '') ? $original : $name;
}

// Whether a folder (the place of a page or file, or a binned folder itself)
// is in the bin: the bin or anywhere below it. A folder missing from $rows,
// or no bin, answers true: the delete or restore reports a gone row itself.
// $rows are folder rows keyed by id with folder_parent. Pure.
function pg_recycle_place_in_bin($rows, $place_id, $bin_id)
{
    if (((int) $bin_id <= 0) || !isset($rows[(int) $place_id])) {
        return true;
    }

    return pg_folder_in_bin_chain($rows, (int) $place_id, (int) $bin_id);
}

// Whether the folder, page or file a bin record names is still in the bin.
// A row can leave it by a way that keeps the record (Edit Page's Folder
// field saves a binned page into a live folder); emptying the bin, the daily
// purge and a restore must then leave that row alone, or a live page or file
// is deleted or moved. Short links carry their own flag and a style has no
// row outside its record, so those answer true. $map is
// pg_explorer_folder_map() or a restore's copy of it.
function pg_recycle_entry_in_bin($item_kind, $item_id, $map = null)
{
    $item_id = (int) $item_id;

    if ($item_kind === 'folder') {
        $place = $item_id;
    } elseif ($item_kind === 'page') {
        $place = db_value("SELECT page_folder FROM page WHERE page_id = '" . e($item_id) . "'");
    } elseif ($item_kind === 'file') {
        $place = db_value("SELECT folder FROM files WHERE id = '" . e($item_id) . "'");
    } else {
        return true;
    }

    if (($place === null) || ($place === false)) {
        return true;
    }

    return pg_recycle_place_in_bin(($map === null) ? pg_explorer_folder_map() : $map, (int) $place, pg_recycle_folder_id(false));
}

// The user the daily purge deletes as:the visitor's id with the
// administrator role. The purge is the software's own work, run on whoever's
// explorer visit came first; with that visitor's rights a folder-rights user
// claimed the day and deleted nothing (the bin folder is not theirs), and a
// manager left design files and page styles at the head of the queue, where
// they blocked every younger entry for good.
function pg_recycle_purge_user($user)
{
    $purge_user = is_array($user) ? $user : array();
    $purge_user['id'] = isset($purge_user['id']) ? (int) $purge_user['id'] : 0;
    $purge_user['role'] = 0;

    return $purge_user;
}

// The entries a purge run deleted, oldest first: $delete is tried on each
// until $cap of them were deleted, so one it refuses is passed, not waited
// on. Pure but for $delete.
function pg_recycle_purge_batch($entries, $delete, $cap)
{
    $done = array();

    foreach ((array) $entries as $entry) {
        if (count($done) >= (int) $cap) {
            break;
        }

        if ($delete($entry)) {
            $done[] = (int) $entry['id'];
        }
    }

    return $done;
}

// Purge bin entries older than the retention window. Claimed once a day by
// whichever explorer visit comes first; capped per run so a big bin never
// stalls the screen that triggered it.
function pg_recycle_purge_if_due($user)
{
    if (pg_recycle_ready() == false) {
        return;
    }

    $last = (int) db_value("SELECT recycle_last_purge FROM config");

    if ((time() - $last) < 86400) {
        return;
    }

    // Claim the run before doing the work, so two overlapping requests do
    // not both purge.
    db("UPDATE config SET recycle_last_purge = '" . e(time()) . "'");

    $cutoff = time() - (pg_recycle_retention_days() * 86400);

    // Read past the head of the queue: an entry the delete refuses (a page
    // holding submitted forms) stays, and thirty of them read as the whole
    // run kept every younger entry in the bin for good.
    $entries = db_items(
        "SELECT id, item_type, item_id
        FROM recycle_bin
        WHERE deleted_at < '" . e($cutoff) . "'
        ORDER BY deleted_at, id
        LIMIT 300");

    if (!$entries) {
        return;
    }

    $purge_user = pg_recycle_purge_user($user);

    // The purge is the software's own work, run on whoever's visit came first;
    // the audit trail records its deletes as a job's, not as that person's.
    $was_job = pg_audit_as_job(true);

    try {
        $purged = count(pg_recycle_purge_batch($entries, function ($entry) use ($purge_user) {

            // Its row left the bin another way: the record goes, the row stays.
            if (!pg_recycle_entry_in_bin($entry['item_type'], $entry['item_id'])) {
                db("DELETE FROM recycle_bin WHERE id = '" . e($entry['id']) . "'");
                return false;
            }

            $result = pg_recycle_hard_delete_item($entry['item_type'], $entry['item_id'], $purge_user);

            if ($result['status'] != 'success') {
                return false;
            }

            db("DELETE FROM recycle_bin WHERE id = '" . e($entry['id']) . "'");

            return true;
        }, 30));
    } finally {
        pg_audit_as_job($was_job);
    }

    if ($purged > 0) {
        log_activity(lang(array('string' => '{var:1} item(s) were purged from the recycle bin', 'vars' => $purged)), $_SESSION['sessionusername']);
    }
}
