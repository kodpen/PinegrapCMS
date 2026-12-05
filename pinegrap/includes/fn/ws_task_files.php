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
 * file deleted since it was tagged is left out, as ws_task_files_read()
 * leaves it out of the drawer's list.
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

    $existing = array();

    if (!empty($file_ids)) {
        foreach ((array) db_items("SELECT id FROM files WHERE id IN (" . implode(',', $file_ids) . ")") as $row) {
            $existing[] = (int) $row['id'];
        }
    }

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
    $tokens = array();
    $product_ids = array();
    $file_ids = array();

    foreach ((array) $refs as $task_refs) {
        foreach ($task_refs['file'] as $file_id) {
            $tokens[] = array('sigil' => '#', 'type' => 'file', 'id' => $file_id);
            $file_ids[$file_id] = $file_id;
        }

        if (!empty($task_refs['product'])) {
            $product_ids[$task_refs['product'][0]] = $task_refs['product'][0];
        }
    }

    $resolved = empty($tokens) ? array() : ws_refs_resolve($viewer, $tokens);
    $sizes = array();
    $pictures = array();

    if (!empty($file_ids)) {
        foreach ((array) db_items("SELECT id, size FROM files WHERE id IN (" . implode(',', $file_ids) . ")") as $row) {
            $sizes[(int) $row['id']] = (int) $row['size'];
        }
    }

    // A product's main picture, as its own screen shows it.
    if (!empty($product_ids) && defined('ECOMMERCE') && (ECOMMERCE === true)) {
        foreach ((array) db_items("SELECT id, image_name FROM products WHERE id IN (" . implode(',', $product_ids) . ") AND image_name <> ''") as $row) {
            if (ws_task_file_is_picture($row['image_name'])) {
                $pictures[(int) $row['id']] = ws_file_thumb_url(PATH . encode_url_path($row['image_name']));
            }
        }
    }

    $out = array();

    foreach ((array) $refs as $task_id => $task_refs) {
        $files = array();

        foreach ($task_refs['file'] as $file_id) {
            $ref = $resolved['file:' . $file_id] ?? null;

            // A file deleted since it was tagged is no file of the task.
            if (!$ref || !empty($ref['gone']) || !isset($sizes[$file_id])) {
                continue;
            }

            $known = !empty($ref['known']) && ((string) $ref['url'] !== '');
            $picture = $known && ws_task_file_is_picture($ref['label']);

            $files[] = array(
                'id'      => (int) $file_id,
                'name'    => (string) $ref['label'],
                'url'     => $known ? (string) $ref['url'] : '',
                'thumb'   => $picture ? ws_file_thumb_url($ref['url']) : '',
                'picture' => $picture,
                'known'   => $known,
                'size'    => $sizes[$file_id],
            );
        }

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
    $out = array();

    foreach (ws_task_files_read($viewer, ws_task_file_refs_map(array_keys($chosen))) as $task_id => $read) {
        $cover = ws_task_cover_choice($chosen[$task_id] ?? 0, ws_task_files_thumbs($read['files']), $read['product_url']);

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
    $task_id = (int) $task['id'];
    $read = ws_task_files_read($viewer, ws_task_file_refs_map(array($task_id)));
    $read = $read[$task_id] ?? array('files' => array(), 'product_url' => '');
    $stored = (int) ($task['cover_file_id'] ?? 0);
    $cover = ws_task_cover_choice($stored, ws_task_files_thumbs($read['files']), $read['product_url']);
    $shown = $cover ? (int) $cover['file_id'] : 0;

    $files = array_map(function ($file) use ($shown) {
        $file['cover'] = ($shown > 0) && ((int) $file['id'] === $shown);

        return $file;
    }, $read['files']);

    return array('files' => $files, 'cover' => $cover, 'cover_file_id' => $stored);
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

    if (!ws_task_cover_ready()) {
        return array('ok' => false, 'error' => lang('This site cannot keep a cover yet: its database has to be upgraded.'), 'cover_file_id' => 0);
    }

    if (!ws_can_edit_task($viewer, $task)) {
        return array('ok' => false, 'error' => lang('You may not change this task.'), 'cover_file_id' => 0);
    }

    $detail = ws_task_files_detail($viewer, $task);
    $picture = false;

    foreach ($detail['files'] as $file) {
        if (((int) $file['id'] === $file_id) && $file['picture']) {
            $picture = true;
        }
    }

    if (!$picture) {
        return array('ok' => false, 'error' => lang('Only a picture of this task can be its cover.'), 'cover_file_id' => 0);
    }

    $value = ws_task_cover_pressed($file_id, $detail['cover'] ? $detail['cover']['file_id'] : 0);

    db("UPDATE ws_tasks SET cover_file_id = '" . $value . "', updated_at = '" . time() . "' WHERE id = '" . (int) $task['id'] . "'");

    return array('ok' => true, 'error' => '', 'cover_file_id' => $value);
}
