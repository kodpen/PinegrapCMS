<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Why a backup could not be written: the full disk, or the files that did not
 * copy. Loaded by the writers and the screens of a backup once something has
 * failed (require_once), not by functions.php.
 *
 *     pg_backup_full_disk_look($folder);   // the writer, before it removes its half-made file
 *     ... the half-made file is removed ...
 *     $text = pg_backup_full_disk_text(pg_backup_needed_bytes(), lang('…'));   // '' for another reason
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
 * Looks whether a write that just failed ran out of disk space, and remembers
 * it for pg_backup_full_disk_text(). Called before the half-written file is
 * removed: that gives the space back. A short write names no reason, so a
 * small file is written as a trial; it also meets a quota
 * disk_free_space() does not see. What PHP said last counts too: an archive
 * that did not fit has removed its own file already. An error of the
 * database server does not count, its disk may be another one.
 *
 * @param string $folder  the folder the failed write was for
 * @param string $another a second one, when the work uses two
 * @return void
 */
function pg_backup_full_disk_look($folder, $another = '')
{
    $last = error_get_last();

    foreach (array($folder, $another) as $path) {

        if (($path === '') || !is_dir($path)) {
            continue;
        }

        $trial = $path . '/.room_' . bin2hex(random_bytes(6));
        $handle = @fopen($trial, 'xb');

        // A folder that takes no file at all is another fault.
        if ($handle === false) {
            continue;
        }

        $taken = (@fwrite($handle, str_repeat('0', 65536)) === 65536);
        $taken = @fclose($handle) && $taken;
        @unlink($trial);

        if (!$taken) {
            pg_backup_full_disk_found(array($path, 'No space left on device'));
            return;
        }
    }

    if ($last && (pg_disk_full_message($folder, 0, $last['message'], false) !== '')) {
        pg_backup_full_disk_found(array($folder, $last['message']));
    }
}

/**
 * What pg_backup_full_disk_look() found.
 *
 * @param array|null $set array(folder, reason) to remember, array() to forget;
 *                        null only reads
 * @return array array() when no write ran out of space
 */
function pg_backup_full_disk_found($set = null)
{
    static $found = array();

    if ($set !== null) {
        $found = $set;
    }

    return $found;
}

/**
 * What to say of a backup that ran out of disk space, '' when it failed for
 * another reason. Asked once the half-made files are gone, so the free space
 * it names is what the next try has. Forgets the full disk.
 *
 * @param float|int $needed bytes the work may need at most
 * @param string    $result what became of the backup, a translated sentence
 * @return string plain text
 */
function pg_backup_full_disk_text($needed, $result)
{
    $found = pg_backup_full_disk_found();

    if (!$found) {
        return '';
    }

    pg_backup_full_disk_found(array());
    list($folder, $reason) = $found;

    // The folder itself may have been the half-made one.
    while (!is_dir($folder) && (dirname($folder) !== $folder)) {
        $folder = dirname($folder);
    }

    clearstatcache();

    return $result . ' ' . pg_disk_full_message($folder, $needed, $reason);
}

/**
 * How many bytes a backup may need on the disk while it is written: the dump,
 * and beside it the larger of its second copy (pg_backup_dump_database()) and
 * the site's files and layouts.
 *
 * A dump not written yet counts as twice the tables' rows. The page an InnoDB
 * table takes while it is empty is left out: hundreds of small tables would
 * add megabytes no dump holds.
 *
 * @param float|int|null $dump       bytes of the dump, null when not known
 * @param bool           $with_files whether the site's files and layouts go in
 * @return float
 */
function pg_backup_needed_bytes($dump = null, $with_files = true)
{
    if ($dump === null) {
        $table_bytes = array();

        foreach (db_items("SELECT TABLE_NAME AS name, DATA_LENGTH - IF(ENGINE = 'InnoDB', LEAST(DATA_LENGTH, 16384), 0) AS bytes FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()") as $row) {
            $table_bytes[(string) $row['name']] = (float) $row['bytes'];
        }

        $dump = 2 * pg_backup_estimate_bytes($table_bytes);
    }

    $files = $with_files ? (float) folderSize(FILE_DIRECTORY_PATH) + (float) folderSize(LAYOUT_DIRECTORY_PATH) : 0.0;

    return (float) $dump + max((float) $dump, $files);
}

/**
 * How many bytes a backup before an update may need: the dump twice, its parts
 * and the archive made of them being on the disk together, and the files it
 * saves as they are, unpacked.
 *
 * @param array $sources the files, below the web root
 * @return float
 */
function pg_update_backup_needed_bytes(array $sources)
{
    $needed = pg_backup_needed_bytes(null, false);

    foreach ($sources as $source) {
        $needed += (float) @filesize(dirname(PG_FUNCTIONS_DIR) . '/' . $source);
    }

    return $needed;
}

/**
 * The answer of a backup before an update that could not be written, once its
 * half-made files are gone.
 *
 * @param array  $result  pg_update_backup_create()'s
 * @param array  $sources the files it saves, below the web root
 * @param string $error   the reason when the disk is not full
 * @return array the result; 'disk_full' says whether the error is the full disk
 */
function pg_update_backup_failed(array $result, array $sources, $error)
{
    $full = pg_backup_full_disk_found()
        ? pg_backup_full_disk_text(pg_update_backup_needed_bytes($sources), lang('Nothing half-made was kept.'))
        : '';

    $result['error'] = ($full !== '') ? $full : (string) $error;
    $result['disk_full'] = ($full !== '');

    return $result;
}

/**
 * The message a backup gives when files could not be copied.
 *
 * Names the count and the first few files, so the person can see whether
 * it is one broken file or the disk running out.
 *
 * @param array $failed names returned by pg_backup_copy_folder()
 * @param int $shown how many names to list
 * @param bool $kept an earlier backup of this name is still there
 * @return string
 */
function pg_backup_copy_failure_message(array $failed, $shown = 3, $kept = false)
{
    $names = implode(', ', array_slice($failed, 0, $shown));

    if (count($failed) > $shown) {
        $names .= ', ...';
    }

    if ($kept) {
        return lang(array('string' => '{var:1} files could not be copied into the new backup ({var:2}). The earlier backup was kept. Free some disk space and try again.', 'vars' => array(count($failed), $names)));
    }

    return lang(array('string' => '{var:1} files could not be copied into the backup ({var:2}), so it was removed. Free some disk space and try again.', 'vars' => array(count($failed), $names)));
}
