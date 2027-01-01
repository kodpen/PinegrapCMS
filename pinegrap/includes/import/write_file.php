<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The file writer of a content import: an item of kind file (a WordPress
 * attachment) is fetched from the old site into the file library, in the
 * mapping's file_folder. A body that named the same address before shares
 * the file (includes/import/media.php).
 *
 * The item's data: url, caption.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/import/media.php');

/**
 * Why a file is not fetched (pg_import_refusal()): an address that is none,
 * and in the check a file an earlier import fetched for a body. The run
 * leaves that one to the writer, which first gives the file to the record
 * that waits for it, also when the files are left out: nothing is fetched for
 * it. Whether the address answers, only the run knows.
 *
 * @param array $item
 * @param array $import pg_import_get()
 * @return array{result:string,reason:string}
 */
function pg_import_precheck_file($item, $import = array())
{
    $url = pg_import_media_normal((string) ($item['data']['url'] ?? ''));

    if ($url === '') {
        return array('result' => 'failed', 'reason' => lang('The address is not a web address.'));
    }

    $left_out = pg_import_left_out($import, 'file_folder');
    $known = ($left_out || isset($import['check'])) ? pg_import_media_known(pg_import_related_ids($import), pg_import_media_tries($url)) : null;

    if ($left_out) {
        return array('result' => 'skipped', 'reason' => ($known === null) ? lang('Files are left out of this import.') : '');
    }

    return array('result' => 'skipped', 'reason' => ($known !== null) ? lang('Imported already.') : '');
}

/**
 * Fetches one file item.
 *
 * @param array $item
 * @param array $import pg_import_get()
 * @return array{result:string,id:int,reason:string}
 */
function pg_import_write_file($item, $import)
{
    $data = (array) ($item['data'] ?? array());
    $caption = trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($data['caption'] ?? ''))));

    $related = pg_import_related_ids($import);
    $stored = pg_import_media_fetch($import, $related, (string) ($data['url'] ?? ''), array('description' => $caption));

    if (!$stored['ok']) {
        return pg_import_file_answer($stored, false);
    }

    // A post written before its featured image's attachment gets it now.
    require_once(PG_FUNCTIONS_DIR . '/includes/import/write_record.php');
    pg_import_record_attach_picture($import, $related, (string) ($item['source_key'] ?? ''), $stored['id']);

    $listed_here = (int) db_value("SELECT COUNT(*) FROM import_items
        WHERE import_id = '" . (int) $import['id'] . "' AND kind = 'file' AND item_id = '" . (int) $stored['id'] . "'") > 0;

    return pg_import_file_answer($stored, $listed_here);
}

/**
 * The writer's answer for a fetch: made when this import lists the file
 * (fetched now, or for a body earlier in this run); skipped when an earlier
 * import fetched it, whose undo it stays with: made here, this import's
 * undo would delete a file the earlier import's records show. Pure.
 *
 * @param array $stored      pg_import_media_fetch()
 * @param bool  $listed_here whether an import_items row of this import names the file
 * @return array{result:string,id:int,reason:string}
 */
function pg_import_file_answer($stored, $listed_here)
{
    if (empty($stored['ok'])) {
        return array('result' => 'failed', 'id' => 0, 'reason' => (string) ($stored['reason'] ?? ''));
    }

    if (!$listed_here) {
        return array('result' => 'skipped', 'id' => 0, 'reason' => lang('Imported already.'));
    }

    return array('result' => 'made', 'id' => (int) $stored['id'], 'reason' => '');
}

/**
 * Removes the files of an import that nothing outside it shows; the others
 * stay, and leave the import's rows, so a second undo does not ask again. All
 * else of the import is gone by then (pg_import_undo()). What was asked is
 * acted on at once, whatever the time, so no request works on an older
 * answer; a file the search could not answer for stays too.
 *
 * @param int   $import_id
 * @param int[] $file_ids  the files of some of its rows, each once
 * @param array $report    grows by a Kept line for each that stays
 * @return int the rows removed with their files
 */
function pg_import_undo_files($import_id, $file_ids, &$report)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/explorer/file_in_use.php');

    $ids = array_map('intval', $file_ids);
    $shown = pg_files_in_use((array) db_items("SELECT * FROM files WHERE id IN (" . implode(',', $ids) . ")"));
    $removed = 0;
    $stays = array();

    foreach ($ids as $id) {
        if (!isset($shown[$id])) {
            continue;
        }

        $place = $shown[$id]['place'];
        $why = ($place === null)
            ? lang('It could not be checked whether something on the site shows it, so it stays.')
            : (($place === '') ? lang('Something else on the site shows it, so it stays.') : lang(array('string' => 'Still shown on the site, so it stays: {var:1}', 'vars' => array($place))));
        $report = pg_import_report_add($report, 'kept', array('kind' => 'file', 'title' => $shown[$id]['name']), $why);
        $report = pg_import_report_count($report, ($place === null) ? 'files_unsure' : 'files_in_use');
        $stays[] = $id;
    }

    // The line before the row: a request cut here names a file twice at
    // worst, never not at all.
    if ($stays) {
        pg_import_save($import_id, array('report' => $report));
        db("DELETE FROM import_items WHERE import_id = '" . (int) $import_id . "' AND kind = 'file' AND item_id IN (" . implode(',', $stays) . ")");
    }

    foreach (array_diff($ids, $stays) as $id) {
        pg_import_unwrite_file($id);
        $rows = " FROM import_items WHERE import_id = '" . (int) $import_id . "' AND kind = 'file' AND item_id = '" . $id . "'";
        $removed += (int) db_value("SELECT COUNT(*)" . $rows);
        db("DELETE" . $rows);
    }

    return $removed;
}

/**
 * Removes one fetched file through the files screen's delete path, without
 * asking who shows it (pg_import_undo_files()). A file deleted by hand since
 * is done.
 *
 * @param int $file_id
 */
function pg_import_unwrite_file($file_id)
{
    $file = db_item("SELECT id, name FROM files WHERE id = '" . (int) $file_id . "'");

    if (!is_array($file)) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/explorer/recycle_bin.php');

    pg_delete_file_record($file);
}
