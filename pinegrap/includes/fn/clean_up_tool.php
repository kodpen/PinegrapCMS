<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Clean Up in place, in Site Settings > Maintenance scan: what the tool
 * deletes, read from the disk when a person opens the list, the list's
 * markup (one function for both doors: the Clean Up line of the Tools row
 * and the Problems row's "retired items" line), and the delete itself, run
 * by api.php clean_up_run and by Fix the selected.
 *
 * What may be deleted is not decided here: the retired places are
 * pg_clean_up_file_list(), the data/temp sweep leaves pg_clean_up_temp_keep(),
 * and each path goes through pg_clean_up_delete_path() (includes/fn/files.php).
 *
 * pg_clean_up_list_answer(), pg_clean_up_list_html(), pg_clean_up_run_answer()
 * and pg_clean_up_open_button() are pure but for lang() and h().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// What a running job touched in the last day is never listed: the backup
// module drops its own leftovers after a day too (pg_backup_run_open()), but goes on with an
// unfinished backup for a week, so those parts are never listed.
if (!defined('PG_CLEAN_UP_KEEP_SECONDS')) {
    define('PG_CLEAN_UP_KEEP_SECONDS', 86400);
}

// A folder's row, opened, names this many of the files it holds, then
// "and N more": the key still covers every one of them.
if (!defined('PG_CLEAN_UP_FOLDER_SHOWN')) {
    define('PG_CLEAN_UP_FOLDER_SHOWN', 50);
}

/**
 * Everything the tool would delete now. Paths are relative to the software
 * folder: the retired places that exist, every name in data/temp but the
 * kept ones, and the files in the file library's folder that have no files
 * row (left there by FTP or an unpacked archive). The expired payment state
 * rows are counted while e-commerce is on.
 *
 * Everything the software drops in data/temp is a cache or a scratch file
 * written again when it is needed, so the sweep reads the directory instead
 * of naming its files; .htaccess keeps the directory unreachable from the
 * web, and the records nothing writes again as the same file are kept by
 * pg_clean_up_temp_keep() with the reason for each.
 *
 * A folder is deleted whole, so its item carries the files it holds
 * (pg_clean_up_folder_files()): its row shows them and the list key covers
 * them, so a file a site put inside never goes unseen.
 *
 * @return array items (list of path, folder, orphan, and files for a
 *               folder), records (int, or null with e-commerce off)
 */
function pg_clean_up_read()
{
    $root = rtrim(PG_FUNCTIONS_DIR, '/\\') . '/';
    $since = time() - PG_CLEAN_UP_KEEP_SECONDS;
    $items = array();

    // Orphans first, as the old screen listed them. A failed query ends the
    // request (pg_db_run()), so an unread files table never makes every
    // file of the library an orphan.
    foreach (pg_clean_up_orphans(db_values("SELECT name FROM files"), FILE_DIRECTORY_PATH, $since) as $orphan) {
        $items[] = array('path' => 'data/files/' . $orphan, 'folder' => false, 'orphan' => true);
    }

    foreach (pg_clean_up_file_list() as $place) {
        if (file_exists($root . $place)) {
            $folder = is_dir($root . $place) && !is_link($root . $place);
            $item = array('path' => $place, 'folder' => $folder, 'orphan' => false);

            if ($folder) {
                $item['files'] = pg_clean_up_folder_files($root, $place);
            }

            $items[] = $item;
        }
    }

    $items = array_merge($items, pg_clean_up_temp_items($root, $since));

    $records = null;

    if (defined('ECOMMERCE') && (ECOMMERCE === true)) {
        $records = (int) db_value("SELECT COUNT(*) FROM iyzipay_3ds_state WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)");
    }

    return array('items' => $items, 'records' => $records);
}

/**
 * Whether a path, or for a folder anything in it, was written at or after
 * $since: a job still running (a restore extracting, a backup writing its
 * dump, an import, a staged update, a file written whole through its .tmp)
 * keeps touching its files, while a folder's own time changes only when an
 * entry is added or removed directly in it. A link is judged by itself and
 * never followed.
 *
 * @param string $path
 * @param int    $since a Unix time
 * @return bool
 */
function pg_clean_up_touched_since($path, $since)
{
    $stat = @lstat($path);

    if (($stat === false) || ((int) $stat['mtime'] >= (int) $since)) {
        // A path that cannot be read is kept as well.
        return true;
    }

    if (is_link($path) || !is_dir($path)) {
        return false;
    }

    $entries = @scandir($path);

    if ($entries === false) {
        return true;
    }

    foreach (array_diff($entries, array('.', '..')) as $entry) {
        if (pg_clean_up_touched_since($path . '/' . $entry, $since)) {
            return true;
        }
    }

    return false;
}

/**
 * The files in the file library's folder that no files row names, left by
 * FTP or an unpacked archive. Only files: a folder there is no library file.
 * A row names a file in any case, since a case-insensitive disk (Windows,
 * macOS) serves the row's name from it. A file written since $since is
 * kept: an upload whose row is not written yet, or the .tmp work file of an
 * image save or a picture translation still running.
 *
 * @param string[] $known the names of the files rows
 * @param string   $directory the file library's folder
 * @param int      $since a Unix time
 * @return string[] names
 */
function pg_clean_up_orphans(array $known, $directory, $since)
{
    $lower = function ($name) {
        return function_exists('mb_strtolower') ? mb_strtolower((string) $name, 'UTF-8') : strtolower((string) $name);
    };
    $named = array_flip(array_map($lower, $known));
    $orphans = array();

    foreach ((array) glob(rtrim((string) $directory, '/\\') . '/*.*') as $path) {
        $name = basename($path);

        if (is_dir($path) || isset($named[$lower($name)]) || pg_clean_up_touched_since($path, $since)) {
            continue;
        }

        $orphans[] = $name;
    }

    return $orphans;
}

/**
 * The names in data/temp the sweep lists: everything but
 * pg_clean_up_temp_keep() and what a running job touched since $since
 * (pg_clean_up_touched_since()).
 *
 * @param string $root  the software folder, with its trailing slash
 * @param int    $since a Unix time
 * @return array[] items (path, folder, orphan, files for a folder)
 */
function pg_clean_up_temp_items($root, $since)
{
    $temp = 'data/temp';
    $items = array();

    if (!is_dir($root . $temp)) {
        return $items;
    }

    foreach (array_diff((array) @scandir($root . $temp), pg_clean_up_temp_keep()) as $name) {
        $path = $root . $temp . '/' . $name;

        // The parts of an automatic backup the next run goes on with.
        if (preg_match('/^auto_backup_\d{14}_[0-9a-f]{8}$/', $name) && !pg_clean_up_touched_since($path, $since) && pg_clean_up_touched_since($path, time() - PG_BACKUP_PARTS_AGE)) {
            continue;
        }

        if (!pg_clean_up_touched_since($path, $since)) {
            $folder = is_dir($path) && !is_link($path);
            $item = array('path' => $temp . '/' . $name, 'folder' => $folder, 'orphan' => false);

            if ($folder) {
                $item['files'] = pg_clean_up_folder_files($root, $temp . '/' . $name);
            }

            $items[] = $item;
        }
    }

    return $items;
}

/**
 * Every file inside a folder the tool deletes whole, at any depth, sorted:
 * paths relative to the software folder. A link is one entry that goes and
 * is never followed into what it names; a folder is walked, not listed, so
 * an empty one adds nothing. A sub-folder that cannot be read adds nothing
 * either: the delete then fails on it and names the folder.
 *
 * @param string $root the software folder, with its trailing slash
 * @param string $path the folder, relative to $root
 * @return string[]
 */
function pg_clean_up_folder_files($root, $path)
{
    $files = array();
    $entries = @scandir($root . $path);

    if ($entries === false) {
        return $files;
    }

    foreach (array_diff($entries, array('.', '..')) as $entry) {
        $inside = $path . '/' . $entry;

        if (!is_link($root . $inside) && is_dir($root . $inside)) {
            $files = array_merge($files, pg_clean_up_folder_files($root, $inside));
        } else {
            $files[] = $inside;
        }
    }

    sort($files, SORT_STRING);

    return $files;
}

/**
 * The key of a list: the paths it names and the files inside each folder,
 * in any order. The list's button carries the key of what the person saw,
 * and the delete runs only while the list read again has the same key, so
 * a file that entered a folder after the list was shown stops it too.
 *
 * @param array[] $items pg_clean_up_read() items
 * @return string
 */
function pg_clean_up_list_key(array $items)
{
    $paths = array();

    foreach ($items as $item) {
        $paths[] = (string) $item['path'];

        foreach (isset($item['files']) ? (array) $item['files'] : array() as $file) {
            // A path inside is marked apart, so it never reads as a row.
            $paths[] = (string) $item['path'] . "\0" . (string) $file;
        }
    }

    sort($paths, SORT_STRING);

    return sha1(implode("\n", $paths));
}

/**
 * The answer of api.php clean_up_list, from what pg_clean_up_read() found:
 * the counts and the list's markup.
 *
 * @param array $read pg_clean_up_read()
 * @return array status, folders, files, inside (files inside the folders),
 *               records, count, empty, html
 */
function pg_clean_up_list_answer(array $read)
{
    $folders = 0;
    $files = 0;
    $inside = 0;

    foreach ($read['items'] as $item) {
        if (!empty($item['folder'])) {
            $folders++;
            $inside += isset($item['files']) ? count((array) $item['files']) : 0;
        } else {
            $files++;
        }
    }

    $records = ($read['records'] === null) ? null : max(0, (int) $read['records']);
    $count = $folders + $files + ($records ? 1 : 0);

    $answer = array(
        'status'  => 'success',
        'folders' => $folders,
        'files'   => $files,
        'inside'  => $inside,
        'records' => $records,
        'count'   => $count,
        'empty'   => ($count === 0),
    );
    $answer['html'] = pg_clean_up_list_html($read['items'], $answer);

    return $answer;
}

/**
 * The list opened under a door: "To be deleted" with the count, the items
 * one a row (pg_clean_up_list_row(), which prints the name as text) in a box
 * that scrolls past about ten rows, then the counts with "cannot be undone"
 * on the left and the danger button on the right, which asks first with the
 * count. Empty: "Nothing to clean up." Copied from the Design examples'
 * inner card and its list rows.
 *
 * @param array[] $items  pg_clean_up_read() items
 * @param array   $counts folders, files, records, count
 * @return string HTML
 */
function pg_clean_up_list_html(array $items, array $counts)
{
    if ((int) $counts['count'] === 0) {
        return '
                <div class="pg-card-inner mt-3" data-pg-clean-up-list>
                    <div class="pg-card-inner-row pg-text-2">' . h(lang('Nothing to clean up.')) . '</div>
                    <div class="pg-card-inner-row d-block pg-text-2" data-pg-clean-up-said role="status" hidden></div>
                </div>';
    }

    $rows = '';

    foreach ($items as $item) {
        $rows .= !empty($item['folder'])
            ? pg_clean_up_folder_row((string) $item['path'], isset($item['files']) ? (array) $item['files'] : array())
            : pg_clean_up_list_row('insert_drive_file', (string) $item['path']);
    }

    if (!empty($counts['records'])) {
        $rows .= pg_clean_up_list_row('storage', 'iyzipay_3ds_state — ' . lang(array('string' => '{var:1} expired payment records', 'vars' => (int) $counts['records'])));
    }

    $parts = array();

    if ((int) $counts['files'] > 0) {
        $parts[] = ((int) $counts['files'] === 1) ? lang('1 file') : lang(array('string' => '{var:1} files', 'vars' => pg_format_number((int) $counts['files'], 0)));
    }

    if ((int) $counts['folders'] > 0) {
        $parts[] = ((int) $counts['folders'] === 1) ? lang('1 folder') : lang(array('string' => '{var:1} folders', 'vars' => pg_format_number((int) $counts['folders'], 0)));
    }

    if (!empty($counts['inside'])) {
        $parts[] = ((int) $counts['inside'] === 1) ? lang('1 file inside the folders') : lang(array('string' => '{var:1} files inside the folders', 'vars' => pg_format_number((int) $counts['inside'], 0)));
    }

    if (!empty($counts['records'])) {
        $parts[] = lang(array('string' => '{var:1} expired payment records', 'vars' => pg_format_number((int) $counts['records'], 0)));
    }

    $count = (int) $counts['count'];
    $label = ($count === 1) ? lang('Delete 1 item') : lang(array('string' => 'Delete {var:1} items', 'vars' => pg_format_number($count, 0)));
    $confirm = lang(array('string' => 'Permanently delete everything listed ({var:1})? This cannot be undone.', 'vars' => $count));

    return '
                <div class="pg-card-inner mt-3" data-pg-clean-up-list>
                    <div class="pg-card-inner-row justify-content-between"><span class="pg-field-label">' . h(lang('To be deleted')) . '</span><span class="pg-text-meta">' . h(implode(', ', $parts)) . '</span></div>
                    <div class="pg-card-inner-row d-block">
                        <div class="pg-clean-up-box">
                            <ul class="list-group bg-reset font-monospace text-break mb-0">' . $rows . '
                            </ul>
                        </div>
                    </div>
                    <div class="pg-card-inner-row flex-wrap justify-content-between">
                        <span class="pg-text-meta">' . h(implode(', ', $parts) . ' · ' . lang('cannot be undone')) . '</span>
                        <button type="button" class="pg-button pg-button-danger pg-button-sm no-submit" data-pg-clean-up-run data-pg-clean-up-key="' . h(pg_clean_up_list_key($items)) . '" data-confirm-content="' . h($confirm) . '"><i class="bi bi-trash3" aria-hidden="true"></i><span class="pg-btn-label">' . h($label) . '</span></button>
                    </div>
                    <div class="pg-card-inner-row d-block pg-text-2" data-pg-clean-up-said role="status" hidden></div>
                </div>';
}

/**
 * A folder's row: its path and how many files it holds ("folder, 14
 * files"). One with files is a folded sub-row (pg_sub_fold()) that opens on
 * their paths, the first PG_CLEAN_UP_FOLDER_SHOWN, then "and N more". Every
 * one is shown, none is ticked: the folder is deleted whole. Paths print as
 * text.
 *
 * @param string   $path  the folder, relative to the software folder
 * @param string[] $files pg_clean_up_folder_files()
 * @return string HTML
 */
function pg_clean_up_folder_row($path, array $files)
{
    $count = count($files);

    if ($count === 0) {
        $state = lang('folder, no files');
    } elseif ($count === 1) {
        $state = lang('folder, 1 file');
    } else {
        $state = lang(array('string' => 'folder, {var:1} files', 'vars' => pg_format_number($count, 0)));
    }

    if ($count === 0) {
        return '<li class="list-group-item bg-reset border-0 fg-danger"><span class="material-icons me-5">folder</span>'
            . '<span>' . h($path) . '<span class="pg-clean-up-state">' . h($state) . '</span></span></li>';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/sub_fold.php');

    $inner = '';

    foreach (array_slice($files, 0, PG_CLEAN_UP_FOLDER_SHOWN) as $file) {
        $inner .= '<li>' . h((string) $file) . '</li>';
    }

    if ($count > PG_CLEAN_UP_FOLDER_SHOWN) {
        $inner .= '<li class="pg-text-meta">' . h(lang(array('string' => 'and {var:1} more', 'vars' => pg_format_number($count - PG_CLEAN_UP_FOLDER_SHOWN, 0)))) . '</li>';
    }

    return '<li class="list-group-item bg-reset border-0 fg-danger"><span class="material-icons me-5">folder</span>'
        . pg_sub_fold($path, $state, '<ul class="pg-clean-up-inside">' . $inner . '</ul>')
        . '</li>';
}

/**
 * What Fix the selected's confirm says of one retired place: a file "is
 * deleted"; a folder also says how many files it holds, since the confirm
 * shows no list.
 *
 * @param string   $place relative to the software folder
 * @param int|null $files the files a folder holds, null for a file
 * @return string
 */
function pg_clean_up_deleted_text($place, $files)
{
    if ($files === null) {
        return lang(array('string' => '{var:1} is deleted', 'vars' => $place));
    }

    if ((int) $files === 0) {
        return lang(array('string' => '{var:1} is deleted, an empty folder', 'vars' => $place));
    }

    if ((int) $files === 1) {
        return lang(array('string' => '{var:1} is deleted with the 1 file it holds', 'vars' => $place));
    }

    return lang(array('string' => '{var:1} is deleted with the {var:2} files it holds', 'vars' => array($place, pg_format_number((int) $files, 0))));
}

/**
 * The button that opens the list under its door, with the box it fills. The
 * list is read on the click, never with the pane: the walk of the software
 * folder can be long. The words the client swaps sit on the button.
 *
 * @param string $box  the id of the box under the door
 * @param string $list '' for Clean Up, or another list opened the same way,
 *                     answered by api.php <list>_list (signature_left)
 * @return string HTML
 */
function pg_clean_up_open_button($box, $list = '')
{
    return '<button type="button" class="pg-button pg-button-quiet pg-button-sm no-submit" data-pg-clean-up-open="' . h($box) . '" aria-expanded="false" aria-controls="' . h($box) . '"'
        . (($list !== '') ? ' data-pg-list-action="' . h($list) . '_list"' : '')
        . ' data-pg-open-label="' . h(lang('Show the list')) . '" data-pg-close-label="' . h(lang('Hide the list')) . '"'
        . ' data-pg-reading="' . h(lang('Reading the files')) . '" data-pg-read-failed="' . h(lang('The files could not be read.')) . '" data-pg-try-again="' . h(lang('Try again')) . '">'
        . '<span class="pg-btn-label">' . h(lang('Show the list')) . '</span><i class="bi bi-chevron-down" aria-hidden="true"></i></button>';
}

/**
 * The box a door's list opens in, empty until the click.
 *
 * @param string $box  its id
 * @param string $list as pg_clean_up_open_button()'s
 * @return string HTML
 */
function pg_clean_up_box_html($box, $list = '')
{
    return '
                <div id="' . h($box) . '" data-pg-clean-up-box' . (($list !== '') ? '="' . h($list) . '"' : '') . ' hidden></div>';
}

/**
 * Delete what pg_clean_up_read() lists. With $key (the list's button sends
 * the key of the list the person saw) nothing is deleted when the list read
 * now differs: changed is set and the caller shows the new list. A path
 * still there afterwards (no right, held open) is named in failed and never
 * counted or logged as deleted; so is a failed delete of the expired payment
 * records. A Figma import's work file left in data/temp is stopped first,
 * as "Stop" in the New design window stops it: the pictures it fetched and
 * the shared rows it made go with it.
 *
 * @param string|null $key pg_clean_up_list_key() of the list shown, null
 *                         for Fix the selected, which shows none
 * @return array folders, files (payment records counted with the files),
 *               deleted (names), failed (names), changed (bool)
 */
function pg_clean_up_delete($key = null)
{
    $read = pg_clean_up_read();
    $root = rtrim(PG_FUNCTIONS_DIR, '/\\') . '/';
    $result = array('folders' => 0, 'files' => 0, 'deleted' => array(), 'failed' => array(), 'changed' => false);

    if (($key !== null) && !hash_equals(pg_clean_up_list_key($read['items']), (string) $key)) {
        $result['changed'] = true;

        return $result;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/figma_start.php');

    foreach ($read['items'] as $item) {
        $path = $root . $item['path'];

        if ((dirname($item['path']) === 'data/temp') && pg_figma_is_work_file(basename($item['path']))) {
            pg_figma_import_stop_path($path);

            if (!file_exists($path)) {
                $result['files']++;
                $result['deleted'][] = $item['path'];
                continue;
            }
        }

        // Read again right before: a concurrent request may have taken it.
        if (!file_exists($path) && !is_link($path)) {
            continue;
        }

        if (!pg_clean_up_delete_path($path)) {
            $result['failed'][] = $item['path'];
        } else {
            $result[$item['folder'] ? 'folders' : 'files']++;
            $result['deleted'][] = $item['path'];
        }
    }

    if ($read['records'] !== null) {
        $records = (db_q("DELETE FROM iyzipay_3ds_state WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)") === false) ? -1 : (int) mysqli_affected_rows(db::$con);

        if ($records < 0) {
            $result['failed'][] = 'iyzipay_3ds_state';
        } elseif ($records > 0) {
            $result['files'] += $records;
            $result['deleted'][] = 'iyzipay_3ds_state (' . lang(array('string' => '{var:1} expired payment records', 'vars' => $records)) . ')';
        }
    }

    if ($result['deleted']) {
        log_activity(pg_clean_up_count_text('{var:1}{suffix:1}{var:2}{var:3}{suffix:2} that deleted with clean up tool. [{var:4}]', $result['folders'], $result['files'], array(implode(', ', $result['deleted']))), $_SESSION['sessionusername'] ?? '');
    }

    if ($result['failed']) {
        log_activity(lang(array('string' => 'The clean up tool could not delete: {var:1}', 'vars' => implode(', ', $result['failed']))), $_SESSION['sessionusername'] ?? '');
    }

    return $result;
}

/**
 * What a delete says: the counts sentence, or "Nothing to clean up." when
 * the list had emptied (a second tab, another run); and a warning naming
 * each path that stays. A list that changed since it was shown says so.
 *
 * @param array $result pg_clean_up_delete()
 * @return array ok (nothing stays), message, warning ('' for none)
 */
function pg_clean_up_run_answer(array $result)
{
    if (!empty($result['changed'])) {
        return array('ok' => false, 'message' => lang('The list changed since it was shown, so nothing was deleted. Check the list below and delete again.'), 'warning' => '');
    }

    $message = pg_clean_up_count_text('{var:1}{suffix:1}{var:2}{var:3}{suffix:2} that deleted.', $result['folders'], $result['files']);
    $warning = '';

    if ($result['failed']) {
        $warning = lang(array('string' => 'These could not be deleted (the web server may not remove them, or they are in use): {var:1}', 'vars' => implode(', ', $result['failed'])));
    }

    if (($message === '') && ($warning === '')) {
        $message = lang('Nothing to clean up.');
    }

    return array('ok' => !$result['failed'], 'message' => trim($message), 'warning' => $warning);
}
