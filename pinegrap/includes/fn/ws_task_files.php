<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A task's files and its cover. A task keeps no file list of its own: its
 * files are the <#file:ID> tags of its description and notes, which
 * ws_refs already holds under source_type 'task' (description first, then
 * the notes, in the order they were tagged). ws_tasks.cover_file_id names
 * the picture the Board shows on top of the card: a tagged file's id when
 * one was chosen in the task drawer's "Files", 0 for the first tagged
 * picture (else the picture of a tagged product), -1 for no cover at all.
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
 * Whether the database keeps a task's chosen cover yet (2026.11.0,
 * 11.0.309). Without it every task shows its first picture.
 *
 * @return bool
 */
function ws_task_cover_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_tasks', 'cover_file_id');
    }

    return $ready;
}

/**
 * Whether a file is a picture a card can show, by its name. A vector (SVG)
 * is left out: get_file.php hands it out as bytes to be saved. Pure.
 *
 * @param string $name
 * @return bool
 */
function ws_task_file_is_picture($name)
{
    $extension = strtolower((string) pathinfo((string) $name, PATHINFO_EXTENSION));

    return in_array($extension, array('jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'avif'), true);
}

/**
 * The value a "Use as cover" press stores: the pressed file, or -1 (no
 * cover) when the pressed file is the cover shown already. Pure.
 *
 * @param int $pressed the file id pressed
 * @param int $shown   the file id the card shows now, 0 for none
 * @return int
 */
function ws_task_cover_pressed($pressed, $shown)
{
    $pressed = (int) $pressed;

    return (($pressed > 0) && ($pressed === (int) $shown)) ? -1 : $pressed;
}

/**
 * The cover a card shows: the chosen picture when it is still tagged and
 * may be opened, else the first such picture, else a tagged product's
 * picture; none at all when -1 was stored. Pure.
 *
 * @param int     $cover_file_id ws_tasks.cover_file_id
 * @param array[] $files         the task's files in tag order: id, url,
 *                               picture (bool), known (bool)
 * @param string  $product_url   the first tagged product's picture, '' for none
 * @return array|null file_id (0 for a product's picture), url, chosen (bool)
 */
function ws_task_cover_choice($cover_file_id, $files, $product_url = '')
{
    $cover_file_id = (int) $cover_file_id;

    if ($cover_file_id < 0) {
        return null;
    }

    $first = null;

    foreach ((array) $files as $file) {
        if (empty($file['picture']) || empty($file['known']) || ((string) ($file['url'] ?? '') === '')) {
            continue;
        }

        if (((int) $file['id'] === $cover_file_id) && ($cover_file_id > 0)) {
            return array('file_id' => (int) $file['id'], 'url' => (string) $file['url'], 'chosen' => true);
        }

        if ($first === null) {
            $first = array('file_id' => (int) $file['id'], 'url' => (string) $file['url'], 'chosen' => false);
        }
    }

    if ($first !== null) {
        return $first;
    }

    return ((string) $product_url !== '') ? array('file_id' => 0, 'url' => (string) $product_url, 'chosen' => false) : null;
}

/**
 * The files and products the tasks tag, each list in tag order and each id
 * once.
 *
 * @param int[] $task_ids
 * @return array task id => array(file => int[], product => int[])
 */
function ws_task_file_refs_map($task_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $task_ids))));
    $out = array();

    if (empty($ids)) {
        return $out;
    }

    $rows = (array) db_items("SELECT source_id, ref_type, ref_id FROM ws_refs
        WHERE source_type = 'task' AND ref_type IN ('file', 'product') AND source_id IN (" . implode(',', $ids) . ")
        ORDER BY id");

    foreach ($rows as $row) {
        $task_id = (int) $row['source_id'];
        $ref_id = (int) $row['ref_id'];

        if (!isset($out[$task_id])) {
            $out[$task_id] = array('file' => array(), 'product' => array());
        }

        if (!in_array($ref_id, $out[$task_id][$row['ref_type']], true)) {
            $out[$task_id][$row['ref_type']][] = $ref_id;
        }
    }

    return $out;
}

/**
 * How many files each task tags, for the paper clip of a card and a row: a
 * file deleted or put in the Recycle Bin since it was tagged is left out, as
 * ws_task_files_read() leaves it out of the drawer's list.
 *
 * @param int[] $task_ids
 * @return array task id => count
 */
function ws_task_files_count_map($task_ids)
{
    $refs = ws_task_file_refs_map($task_ids);
    $file_ids = array();

    foreach ($refs as $task_refs) {
        foreach ($task_refs['file'] as $file_id) {
            $file_ids[$file_id] = $file_id;
        }
    }

    $existing = array_keys(ws_task_files_alive(ws_task_files_rows($file_ids), ws_task_files_bin_folders()));

    return ws_task_files_count_existing($refs, $existing);
}

/**
 * The clip's count of each task from its file refs and the file ids that
 * still have a row in files; a task left with none is left out.
 *
 * @param array $refs     ws_task_file_refs_map()
 * @param int[] $existing
 * @return array task id => count
 */
function ws_task_files_count_existing($refs, $existing)
{
    $alive = array_flip(array_map('intval', (array) $existing));
    $out = array();

    foreach ((array) $refs as $task_id => $task_refs) {
        $count = 0;

        foreach ((array) ($task_refs['file'] ?? array()) as $file_id) {
            if (isset($alive[(int) $file_id])) {
                $count++;
            }
        }

        if ($count > 0) {
            $out[$task_id] = $count;
        }
    }

    return $out;
}

/**
 * The files rows of these ids: id, size, folder, timestamp.
 *
 * @param int[] $file_ids
 * @return array[]
 */
function ws_task_files_rows($file_ids)
{
    $file_ids = array_values(array_unique(array_filter(array_map('intval', (array) $file_ids))));

    if (empty($file_ids)) {
        return array();
    }

    return (array) db_items("SELECT id, size, folder, timestamp FROM files WHERE id IN (" . implode(',', $file_ids) . ")");
}

/**
 * The Recycle Bin's folder and every folder inside it; none before the bin
 * exists.
 *
 * @return int[]
 */
function ws_task_files_bin_folders()
{
    return function_exists('pg_recycle_bin_folder_ids') ? array_map('intval', (array) pg_recycle_bin_folder_ids()) : array();
}

/**
 * The files still the task's: a row that exists and does not sit in the
 * Recycle Bin. A binned file keeps its row under a parked "pgbin_" name, so
 * without this it stayed listed and stayed the cover; restored, it is back.
 * Pure.
 *
 * @param array[] $rows        ws_task_files_rows()
 * @param int[]   $bin_folders ws_task_files_bin_folders()
 * @return array file id => size
 */
function ws_task_files_alive($rows, $bin_folders)
{
    $bin = array_flip(array_map('intval', (array) $bin_folders));
    $out = array();

    foreach ((array) $rows as $row) {
        if (!isset($bin[(int) ($row['folder'] ?? 0)])) {
            $out[(int) $row['id']] = (int) $row['size'];
        }
    }

    return $out;
}

/**
 * When each file was last written: a picture's address carries it, since a
 * canvas is tagged while blank and drawn over the same name later. Pure.
 *
 * @param array[] $rows ws_task_files_rows()
 * @return array file id => files.timestamp
 */
function ws_task_files_stamps($rows)
{
    $out = array();

    foreach ((array) $rows as $row) {
        $out[(int) $row['id']] = (int) ($row['timestamp'] ?? 0);
    }

    return $out;
}

/**
 * A file's picture was drawn over its blank stand-in: the tasks that tag it
 * count as changed, so an open Board and the conversations' task cards fetch
 * the new address with the update they already ask for. Moved by at least one:
 * ws_channel_board_stamp() reads the newest updated_at, and the file may have
 * been tagged within the same second. A task in the bin is on no Board and
 * stays as it is.
 *
 * @param int $file_id
 */
function ws_task_files_drawn($file_id)
{
    db_q("UPDATE ws_refs r JOIN ws_tasks t ON t.id = r.source_id SET t.updated_at = GREATEST(?, t.updated_at + 1)
        WHERE r.ref_type = 'file' AND r.ref_id = ? AND r.source_type = 'task' AND " . ws_task_live_sql('t'), array(time(), (int) $file_id));
}

/**
 * The name each file was sent with into a channel, the first message's,
 * from rows in message order: the channel's message and its Files tab show
 * that name, while the stored one may carry a "[1]" suffix. Pure.
 *
 * @param array[] $rows file_id, file_name
 * @return array file id => name
 */
function ws_task_file_sent_names($rows)
{
    $out = array();

    foreach ((array) $rows as $row) {
        $file_id = (int) ($row['file_id'] ?? 0);
        $name = trim((string) ($row['file_name'] ?? ''));

        if (($file_id > 0) && ($name !== '') && !isset($out[$file_id])) {
            $out[$file_id] = $name;
        }
    }

    return $out;
}

/**
 * One task's files as the drawer lists them, in tag order. A file gone or
 * binned is left out; a file the reader may open is named as it was sent,
 * one the reader may not open keeps its plain label. Pure.
 *
 * @param int[] $file_ids   the task's file tags in order
 * @param array $resolved   ws_refs_resolve() of the file tags
 * @param array $alive      ws_task_files_alive()
 * @param array $sent_names ws_task_file_sent_names()
 * @param array $stamps     ws_task_files_stamps()
 * @return array[] id, name, url, thumb, picture, known, size
 */
function ws_task_files_list($file_ids, $resolved, $alive, $sent_names, $stamps = array())
{
    $files = array();

    foreach ((array) $file_ids as $file_id) {
        $file_id = (int) $file_id;
        $ref = $resolved['file:' . $file_id] ?? null;

        if (!$ref || !empty($ref['gone']) || !isset($alive[$file_id])) {
            continue;
        }

        $known = !empty($ref['known']) && ((string) $ref['url'] !== '');
        $picture = $known && ws_task_file_is_picture($ref['label']);
        $name = ($known && isset($sent_names[$file_id])) ? (string) $sent_names[$file_id] : (string) $ref['label'];
        $url = $known ? (string) $ref['url'] : '';

        if ($picture) {
            $url = pg_file_stamped_address('', $url, $stamps[$file_id] ?? 0);
        }

        $files[] = array(
            'id'      => $file_id,
            'name'    => $name,
            'url'     => $url,
            'thumb'   => $picture ? ws_file_thumb_url($url) : '',
            'picture' => $picture,
            'known'   => $known,
            'size'    => (int) $alive[$file_id],
        );
    }

    return $files;
}

/**
 * The tasks' files as this reader sees them, and the first tagged product's
 * picture of each: one query per kind however many tasks.
 *
 * @param array $viewer
 * @param array $refs   ws_task_file_refs_map()
 * @return array task id => array(files => array[] (id, name, url, thumb,
 *               picture, known, size), product_url => string)
 */
function ws_task_files_read($viewer, $refs)
{
    $product_ids = array();
    $file_ids = array();

    foreach ((array) $refs as $task_refs) {
        foreach ($task_refs['file'] as $file_id) {
            $file_ids[$file_id] = $file_id;
        }

        if (!empty($task_refs['product'])) {
            $product_ids[$task_refs['product'][0]] = $task_refs['product'][0];
        }
    }

    $resolved = ws_task_files_resolve($viewer, $file_ids);
    $rows = ws_task_files_rows($file_ids);
    $alive = ws_task_files_alive($rows, ws_task_files_bin_folders());
    $stamps = ws_task_files_stamps($rows);
    $sent_names = array();
    $pictures = array();

    if (!empty($alive)) {
        $sent_names = ws_task_file_sent_names(db_items("SELECT file_id, file_name FROM ws_messages
            WHERE file_id IN (" . implode(',', array_keys($alive)) . ") AND deleted_at = 0 ORDER BY id"));
    }

    // A product's main picture, as its own screen shows it.
    if (!empty($product_ids) && defined('ECOMMERCE') && (ECOMMERCE === true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');

        foreach (pg_product_rows_pictures_shown((array) db_items("SELECT id, image_name FROM products WHERE id IN (" . implode(',', $product_ids) . ") AND image_name <> ''")) as $row) {
            if (ws_task_file_is_picture($row['image_name'])) {
                $pictures[(int) $row['id']] = ws_file_thumb_url(pg_file_page_address($row['image_name']));
            }
        }
    }

    $out = array();

    foreach ((array) $refs as $task_id => $task_refs) {
        $files = ws_task_files_list($task_refs['file'], $resolved, $alive, $sent_names, $stamps);
        $product = $task_refs['product'][0] ?? 0;

        $out[$task_id] = array('files' => $files, 'product_url' => (string) ($pictures[$product] ?? ''));
    }

    return $out;
}

/**
 * The cover of each task card on a board, from the cards themselves.
 *
 * @param array   $viewer
 * @param array[] $tasks  id, cover_file_id
 * @return array task id => ws_task_cover_choice() with url the picture's
 *               card-sized copy
 */
function ws_task_covers_map($viewer, $tasks)
{
    $chosen = array();

    foreach ((array) $tasks as $task) {
        $chosen[(int) $task['id']] = (int) ($task['cover_file_id'] ?? 0);
    }

    $chosen = array_filter($chosen, function ($value) { return $value >= 0; });

    return ws_task_covers_from_read($chosen, ws_task_files_read($viewer, ws_task_file_refs_map(array_keys($chosen))));
}

/**
 * The covers of tasks from their files as one reader sees them: a task whose
 * pictures the reader may not open has none. Pure.
 *
 * @param int[]   $chosen task id => cover_file_id (0 the first picture)
 * @param array[] $read   ws_task_files_read() for that reader
 * @return array task id => ws_task_cover_choice() with url the picture's
 *               card-sized copy
 */
function ws_task_covers_from_read($chosen, $read)
{
    $out = array();

    foreach ((array) $read as $task_id => $task_read) {
        $cover = ws_task_cover_choice($chosen[$task_id] ?? 0, ws_task_files_thumbs($task_read['files']), $task_read['product_url']);

        if ($cover) {
            $out[$task_id] = $cover;
        }
    }

    return $out;
}

/**
 * Files as ws_task_cover_choice() reads them, each with its card-sized copy
 * for the url. Pure.
 *
 * @param array[] $files ws_task_files_read() files
 * @return array[]
 */
function ws_task_files_thumbs($files)
{
    return array_map(function ($file) {
        $file['url'] = ($file['thumb'] !== '') ? $file['thumb'] : $file['url'];

        return $file;
    }, (array) $files);
}

/**
 * The files of tasks as a reader's tags: resolved as every tag is.
 *
 * @param array $viewer
 * @param int[] $file_ids
 * @return array ws_refs_resolve()
 */
function ws_task_files_resolve($viewer, $file_ids)
{
    $file_ids = array_values(array_unique(array_filter(array_map('intval', (array) $file_ids))));

    if (empty($file_ids)) {
        return array();
    }

    $resolved = ws_refs_resolve($viewer, array_map(function ($id) {
        return array('sigil' => '#', 'type' => 'file', 'id' => $id);
    }, $file_ids));

    // An application is told a file's name with the scope that reads files.
    return isset($viewer['record_scopes']) ? ws_change_scoped_refs($resolved, $viewer['record_scopes']) : $resolved;
}

/**
 * The task drawer's "Files": the tagged files as this reader sees them, the
 * cover shown, and the value stored.
 *
 * @param array $viewer
 * @param array $task
 * @return array files (id, name, url, thumb, picture, known, size, cover),
 *               cover (ws_task_cover_choice()), cover_file_id
 */
function ws_task_files_detail($viewer, $task)
{
    return ws_task_files_details($viewer, array($task))[(int) $task['id']];
}

/**
 * ws_task_files_detail() of several tasks, their files read together.
 *
 * @param array   $viewer
 * @param array[] $tasks
 * @return array task id => files, cover, cover_file_id
 */
function ws_task_files_details($viewer, $tasks)
{
    $read = ws_task_files_read($viewer, ws_task_file_refs_map(array_column($tasks, 'id')));
    $out = array();

    foreach ($tasks as $task) {
        $of_task = $read[(int) $task['id']] ?? array('files' => array(), 'product_url' => '');
        $stored = (int) ($task['cover_file_id'] ?? 0);
        $cover = ws_task_cover_choice($stored, ws_task_files_thumbs($of_task['files']), $of_task['product_url']);
        $shown = $cover ? (int) $cover['file_id'] : 0;

        $out[(int) $task['id']] = array(
            'files' => array_map(function ($file) use ($shown) {
                $file['cover'] = ($shown > 0) && ((int) $file['id'] === $shown);

                return $file;
            }, $of_task['files']),
            'cover'         => $cover,
            'cover_file_id' => $stored,
        );
    }

    return $out;
}

/**
 * The checks of a cover choice, shared by the drawer's "Use as cover" and
 * POST /workspace/tasks/{id}/cover: the site keeps covers, the person may
 * change the task, and a file id names a picture the task tags.
 *
 * @param array $viewer
 * @param array $task
 * @param int   $file_id a tagged picture, 0 the first picture, -1 none
 * @return array ok, error, forbidden (the person may not change it), detail
 *               (ws_task_files_detail())
 */
function ws_task_cover_check($viewer, $task, $file_id)
{
    $file_id = (int) $file_id;

    if (!ws_task_cover_ready()) {
        return array('ok' => false, 'error' => lang('This site cannot keep a cover yet: its database has to be upgraded.'), 'forbidden' => false, 'detail' => null);
    }

    if (!ws_can_edit_task($viewer, $task)) {
        return array('ok' => false, 'error' => lang('You may not change this task.'), 'forbidden' => true, 'detail' => null);
    }

    $detail = ws_task_files_detail($viewer, $task);

    if ($file_id > 0) {
        $picture = false;

        foreach ($detail['files'] as $file) {
            if (((int) $file['id'] === $file_id) && $file['picture']) {
                $picture = true;
            }
        }

        if (!$picture) {
            return array('ok' => false, 'error' => lang('Only a picture of this task can be its cover.'), 'forbidden' => false, 'detail' => $detail);
        }
    } elseif ($file_id < -1) {
        return array('ok' => false, 'error' => lang('Only a picture of this task can be its cover.'), 'forbidden' => false, 'detail' => $detail);
    }

    return array('ok' => true, 'error' => '', 'forbidden' => false, 'detail' => $detail);
}

/**
 * Stores a task's cover choice and announces it (workspace.task.updated,
 * changed cover). Call ws_task_cover_check() first.
 *
 * @param array $task
 * @param int   $value a tagged picture, 0 the first picture, -1 none
 */
function ws_task_cover_write($task, $value)
{
    db("UPDATE ws_tasks SET cover_file_id = '" . (int) $value . "', updated_at = '" . time() . "' WHERE id = '" . (int) $task['id'] . "'");

    if (function_exists('ws_task_updated_announce')) {
        ws_task_updated_announce($task['id'], array('cover'));
    }
}

/**
 * Sets the cover of a task from the drawer's "Use as cover": the pressed
 * file, or none when it was the cover shown. Only a picture the task tags
 * may be chosen.
 *
 * @param array $viewer
 * @param array $task
 * @param int   $file_id the file pressed
 * @return array ok, error, cover_file_id
 */
function ws_task_cover_set($viewer, $task, $file_id)
{
    $file_id = (int) $file_id;

    // The drawer presses a picture; "no picture" is the second press.
    $check = ws_task_cover_check($viewer, $task, max(1, $file_id));

    if (!$check['ok']) {
        return array('ok' => false, 'error' => $check['error'], 'cover_file_id' => 0);
    }

    $value = ws_task_cover_pressed($file_id, $check['detail']['cover'] ? $check['detail']['cover']['file_id'] : 0);
    ws_task_cover_write($task, $value);

    return array('ok' => true, 'error' => '', 'cover_file_id' => $value);
}

/**
 * Stores a cover choice as it is given: a tagged picture, 0 (the first
 * picture) or -1 (none). The Board's "Undo" after a file dropped on a card
 * puts back the value the task held with it.
 *
 * @param array $viewer
 * @param array $task
 * @param int   $value
 * @return array ok, error, cover_file_id
 */
function ws_task_cover_restore($viewer, $task, $value)
{
    $value = (int) $value;
    $check = ws_task_cover_check($viewer, $task, $value);

    if (!$check['ok']) {
        return array('ok' => false, 'error' => $check['error'], 'cover_file_id' => 0);
    }

    ws_task_cover_write($task, $value);

    return array('ok' => true, 'error' => '', 'cover_file_id' => $value);
}

/**
 * The line a delete confirmation adds when tasks tag the message's file: a
 * delete for everyone takes only the message, the tasks keep the file, its
 * tag and their cover. Pure.
 *
 * @param string[] $numbers the numbers of the tasks the deleter may see ("T-12")
 * @param int      $hidden  how many other tasks tag the file
 * @return string '' when no task tags it
 */
function ws_task_files_kept_line($numbers, $hidden)
{
    $numbers = array_values(array_unique(array_filter(array_map('strval', (array) $numbers), 'strlen')));

    if (count($numbers) === 1) {
        return lang(array('string' => 'The task {var:1} keeps this file.', 'vars' => $numbers[0]));
    }

    if ($numbers) {
        return lang(array('string' => 'The tasks {var:1} keep this file.', 'vars' => implode(', ', $numbers)));
    }

    return ((int) $hidden > 0) ? lang('A task keeps this file.') : '';
}

/**
 * The tasks that tag the file of a message, or of a group's files when the
 * message heads one, as the delete confirmation names them
 * (ws_task_files_kept_line()): a task the person may not see is counted,
 * not named.
 *
 * @param array $viewer
 * @param array $message the ws_messages row
 * @return string
 */
function ws_task_files_kept_by($viewer, $message)
{
    $file_ids = array((int) ($message['file_id'] ?? 0));

    if (((int) ($message['file_group'] ?? 0) === (int) ($message['id'] ?? 0)) && function_exists('ws_file_group_ids')) {
        $members = ws_file_group_ids((int) $message['id']);

        if ($members) {
            $file_ids = array_merge($file_ids, array_map('intval', (array) db_values("SELECT file_id FROM ws_messages
                WHERE id IN (" . implode(',', array_map('intval', $members)) . ")")));
        }
    }

    $file_ids = array_values(array_unique(array_filter($file_ids)));

    if (!$file_ids) {
        return '';
    }

    $task_ids = array_map('intval', (array) db_values("SELECT DISTINCT source_id FROM ws_refs
        WHERE source_type = 'task' AND ref_type = 'file' AND ref_id IN (" . implode(',', $file_ids) . ")
        ORDER BY source_id"));
    $numbers = array();
    $hidden = 0;

    foreach ($task_ids as $task_id) {
        $task = ws_task($task_id);

        if (!$task) {
            continue;
        }

        if (ws_can_see_task($viewer, $task)) {
            $numbers[] = ws_task_number($task_id);
        } else {
            $hidden++;
        }
    }

    return ws_task_files_kept_line($numbers, $hidden);
}

/**
 * The message that carries each file and that the reader may open: the
 * first one written, not deleted, in a channel the reader reads.
 *
 * @param array $viewer
 * @param int[] $file_ids
 * @return array file id => message id
 */
function ws_task_files_messages($viewer, $file_ids)
{
    $file_ids = array_values(array_unique(array_filter(array_map('intval', (array) $file_ids))));

    if (empty($file_ids)) {
        return array();
    }

    $rows = (array) db_items("SELECT id, channel_id, file_id FROM ws_messages
        WHERE file_id IN (" . implode(',', $file_ids) . ") AND deleted_at = 0 ORDER BY id");
    $readable = ws_channels_readable($viewer, array_column($rows, 'channel_id'));

    // A message of an earlier version of a conversation is kept as it was.
    if (function_exists('ws_message_in_past')) {
        $rows = array_values(array_filter($rows, function ($row) { return !ws_message_in_past($row); }));
    }

    return ws_task_files_messages_pick($rows, array_keys(array_filter($readable)));
}

/**
 * The first message of each file in a channel the reader reads. Pure.
 *
 * @param array[] $rows     id, channel_id, file_id in the order written
 * @param int[]   $channels the channels the reader reads
 * @return array file id => message id
 */
function ws_task_files_messages_pick($rows, $channels)
{
    $channels = array_flip(array_map('intval', (array) $channels));
    $out = array();

    foreach ((array) $rows as $row) {
        $file_id = (int) $row['file_id'];

        if (($file_id > 0) && !isset($out[$file_id]) && isset($channels[(int) $row['channel_id']])) {
            $out[$file_id] = (int) $row['id'];
        }
    }

    return $out;
}

/**
 * A task's description with a file's tag put at its end, on a line of its
 * own, as the drawer's "Add a file" saves it. Pure.
 *
 * @param string $description
 * @param int    $file_id
 * @return string
 */
function ws_task_file_tagged($description, $file_id)
{
    $text = rtrim((string) $description);

    return $text . (($text !== '') ? "\n" : '') . '<#file:' . (int) $file_id . '>';
}

/**
 * A task's description with the tags of several new files at its end, each
 * on a line of its own; a file it tags already is not tagged again. Pure.
 *
 * @param string $description
 * @param int[]  $file_ids
 * @return string
 */
function ws_task_files_tagged($description, $file_ids)
{
    $text = (string) $description;

    foreach (array_unique(array_map('intval', (array) $file_ids)) as $file_id) {
        if (($file_id > 0) && (strpos($text, '<#file:' . $file_id . '>') === false)) {
            $text = ws_task_file_tagged($text, $file_id);
        }
    }

    return $text;
}

/**
 * A task's records as its form sends them, without the files whose tags
 * were taken out of the description; a file a note tags stays. Pure.
 *
 * @param string[] $refs   tokens ("<#file:12>")
 * @param int[]    $out    the files taken out
 * @param string[] $bodies the task's notes
 * @return string[]
 */
function ws_task_refs_without_files($refs, $out, $bodies)
{
    $gone = array();

    foreach ((array) $out as $file_id) {
        $token = '<#file:' . (int) $file_id . '>';

        if (strpos(implode("\n", (array) $bodies), $token) === false) {
            $gone[] = $token;
        }
    }

    return array_values(array_diff((array) $refs, $gone));
}

/**
 * Whether the tags of so many more files fit into a task's description (at
 * most 8000 characters), measured with the longest id a tag can carry. Pure.
 *
 * @param string $description
 * @param int    $count
 * @return bool
 */
function ws_task_files_fit($description, $count)
{
    return mb_strlen((string) $description) + (max(1, (int) $count) * mb_strlen("\n<#file:2147483647>")) <= 8000;
}

/**
 * Why a file sent for a task (task_id beside ws_attach or ws_library_attach,
 * task_files: the files of the same drop sent before it) could not be added
 * to it: asked before the file is posted in the channel.
 *
 * @param array $viewer
 * @param array $request
 * @return string '' when it may be, or when it is sent for no task
 */
function ws_task_file_send_refusal($viewer, $request)
{
    if ((int) ($request['task_id'] ?? 0) <= 0) {
        return '';
    }

    $task = ws_task((int) $request['task_id']);

    if (!$task || !ws_can_see_task($viewer, $task)) {
        return lang('That task could not be found.');
    }

    if (!ws_can_edit_task($viewer, $task)) {
        return lang('You cannot change this task.');
    }

    return ws_task_files_fit($task['description'], (int) ($request['task_files'] ?? 0) + 1) ? '' : lang('The description is full: the file\'s tag does not fit.');
}

/**
 * A file of the site the person may open, read to be posted again: its name
 * and bytes. A file in the Recycle Bin is not one.
 *
 * @param array $viewer
 * @param int   $file_id
 * @return array ok, error, name, binary
 */
function ws_task_file_source($viewer, $file_id)
{
    $file_id = (int) $file_id;
    $missing = array('ok' => false, 'error' => lang('That file could not be found.'), 'name' => '', 'binary' => false);
    $alive = ($file_id > 0) ? ws_task_files_alive(ws_task_files_rows(array($file_id)), ws_task_files_bin_folders()) : array();

    if (!isset($alive[$file_id])) {
        return $missing;
    }

    // Opened as a tag of it would be: ws_refs_resolve() decides.
    $resolved = ws_refs_resolve($viewer, array(array('sigil' => '#', 'type' => 'file', 'id' => $file_id)));
    $ref = $resolved['file:' . $file_id] ?? null;

    if (!is_array($ref) || empty($ref['known']) || ((string) $ref['url'] === '')) {
        return $missing;
    }

    $name = (string) $ref['label'];
    $path = pg_file_reader_path(basename($name));
    $size = ($path !== '') ? @filesize($path) : false;

    if ($size === false) {
        return array('ok' => false, 'error' => lang('The file could not be read.'), 'name' => '', 'binary' => false);
    }

    if ($size > ws_upload_max_bytes()) {
        return array('ok' => false, 'error' => lang(array('string' => 'The file is larger than {var:1} MB.', 'vars' => (int) floor(ws_upload_max_bytes() / 1048576))), 'name' => '', 'binary' => false);
    }

    return array('ok' => true, 'error' => '', 'name' => $name, 'binary' => @file_get_contents($path));
}

/**
 * Whether a file may be added to a task now, as the drawer's "Add a file"
 * adds it: posted in the task's channel with the task's tag for words, then
 * tagged at the end of its description; chosen as its cover when asked.
 * Nothing is kept, so the API's dry run meets the same refusals.
 *
 * @param array $viewer
 * @param array $task
 * @param array $file    name, bytes and field (an upload), file_id (a file of
 *                       the site the person may open), or name and kept (the
 *                       id of a file its caller checked and stored)
 * @param bool  $cover   choose it as the cover too
 * @param array $options app_id, via_client_id, as for ws_message_send();
 *                       words, said beside the task's tag
 * @return array ok, error, field, forbidden, channel, name, binary
 */
function ws_task_file_add_check($viewer, $task, $file, $cover, $options = array())
{
    $fail = function ($error, $field, $forbidden = false) {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'forbidden' => $forbidden, 'channel' => null, 'name' => '', 'binary' => false);
    };

    if (!ws_can_edit_task($viewer, $task)) {
        return $fail(lang('You cannot change this task.'), '', true);
    }

    // The file shows in the task's channel, as the drawer's does.
    $channel = ((int) $task['channel_id'] > 0) ? ws_channel($task['channel_id']) : null;

    if (!is_array($channel)) {
        return $fail(lang('A file is added to a task of a channel: this task stands in none.'), 'id');
    }

    if (!ws_can_post_channel($viewer, $channel)) {
        return $fail(lang('You cannot post in that channel.'), '', true);
    }

    $kept = (int) ($file['kept'] ?? 0);

    if (isset($file['file_id'])) {
        $field = 'file_id';
        $source = ws_task_file_source($viewer, $file['file_id']);

        if (!$source['ok']) {
            return $fail($source['error'], $field);
        }

        $name = $source['name'];
        $binary = $source['binary'];
    } else {
        $field = (string) ($file['field'] ?? 'file');
        $name = (string) ($file['name'] ?? '');
        $binary = $file['bytes'] ?? false;
    }

    $upload = ($kept > 0) ? array('ok' => true) : ws_upload_check($viewer, $channel, $name, $binary);

    if (!$upload['ok']) {
        return $fail($upload['error'], $field);
    }

    $message = ws_message_send_check($viewer, $channel, ws_task_file_words($task, $options), array_merge((array) $options, array('file_id' => PHP_INT_MAX)));

    if (!$message['ok']) {
        return $fail($message['error'], $field);
    }

    // Measured with the longest id a tag can carry.
    if (mb_strlen(ws_task_file_tagged($task['description'], 2147483647)) > 8000) {
        return $fail(lang('The description is full: the file\'s tag does not fit.'), $field);
    }

    if ($cover && (!ws_task_cover_ready() || !ws_task_file_is_picture($name))) {
        return $fail(ws_task_cover_ready() ? lang('Only a picture of this task can be its cover.') : lang('This site cannot keep a cover yet: its database has to be upgraded.'), 'cover');
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'forbidden' => false, 'channel' => $channel, 'name' => $name, 'binary' => $binary);
}

/**
 * What the channel's message with a task's file says: the task's tag, then
 * the words given beside it. Pure.
 *
 * @param array $task
 * @param array $options words
 * @return string
 */
function ws_task_file_words($task, $options)
{
    return trim('<#task:' . (int) $task['id'] . '> ' . trim((string) ($options['words'] ?? '')));
}

/**
 * Tags a file at the end of a task's description, as it is stored now. Two
 * files that arrive together wait for each other, so neither tag is lost.
 *
 * @param array $viewer
 * @param int   $task_id
 * @param int   $file_id
 * @param int   $app_id
 * @return array ws_task_update()
 */
function ws_task_file_tag($viewer, $task_id, $file_id, $app_id = 0)
{
    $lock = 'pg_ws_task_file_' . (int) $task_id;

    db_value("SELECT GET_LOCK('" . e($lock) . "', 10)");

    try {
        $now = ws_task($task_id);

        return $now ? ws_task_update($viewer, $now, array('description' => ws_task_file_tagged($now['description'], $file_id)), (int) $app_id)
            : array('ok' => false, 'error' => lang('That task could not be found.'));
    } finally {
        db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");
    }
}

/**
 * Adds a file to a task as ws_task_file_add_check() says: the file posted
 * in its channel, its tag at the end of the description (the ticks keep
 * their items), the cover chosen when asked.
 *
 * @param array $viewer
 * @param array $task
 * @param array $file    as for ws_task_file_add_check()
 * @param bool  $cover
 * @param array $options as for ws_task_file_add_check()
 * @return array ok, error, field, forbidden, file_id, message_id
 */
function ws_task_file_add($viewer, $task, $file, $cover, $options = array())
{
    $check = ws_task_file_add_check($viewer, $task, $file, $cover, $options);

    if (!$check['ok']) {
        return array('ok' => false, 'error' => $check['error'], 'field' => $check['field'], 'forbidden' => $check['forbidden'], 'file_id' => 0, 'message_id' => 0);
    }

    $words = ws_task_file_words($task, $options);
    $kept = (int) ($file['kept'] ?? 0);
    $sent = ($kept > 0)
        ? array('file_id' => $kept) + ws_message_send($viewer, $check['channel'], $words, array('file_id' => $kept, 'file_name' => $check['name']) + (array) $options)
        : ws_message_send_file_bytes($viewer, $check['channel'], $words, $check['name'], $check['binary'], (array) $options);

    if (!$sent['ok']) {
        return array('ok' => false, 'error' => (string) $sent['error'], 'field' => (string) ($file['field'] ?? (isset($file['file_id']) ? 'file_id' : 'file')), 'forbidden' => false, 'file_id' => 0, 'message_id' => 0);
    }

    $file_id = (int) $sent['file_id'];
    $saved = ws_task_file_tag($viewer, (int) $task['id'], $file_id, (int) ($options['app_id'] ?? 0));

    // The file stays posted in the channel when the task could not take it.
    if (!$saved['ok']) {
        return array('ok' => false, 'error' => (string) $saved['error'], 'field' => 'id', 'forbidden' => false, 'file_id' => $file_id, 'message_id' => (int) $sent['message_id']);
    }

    if ($cover) {
        $now = ws_task($task['id']);

        if (ws_task_cover_check($viewer, $now, $file_id)['ok'] && ((int) ($now['cover_file_id'] ?? 0) !== $file_id)) {
            ws_task_cover_write($now, $file_id);
        }
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'forbidden' => false, 'file_id' => $file_id, 'message_id' => (int) $sent['message_id']);
}
