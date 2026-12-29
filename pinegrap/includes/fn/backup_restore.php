<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Restoring a database dump (data/backups/<folder>/sql.sql) in steps.
 *
 * The installation screen used to drop the site's tables and then run the
 * whole dump inside one request. A large backup outlives the time limits of
 * the web server and of any proxy in front of it, and a request that was cut
 * short left the site with half of its tables.
 *
 * Here the dump is loaded next to the site instead: every table statement is
 * pointed at pgr_new_<table>, and each step runs statements for a few seconds,
 * stops on a statement boundary and records the byte offset it reached in
 * data/temp/restore.json. The site keeps running on its own tables meanwhile.
 * When the last statement has run, one RENAME TABLE puts every loaded table in
 * place at once and moves the tables it replaces to pgr_old_<table>, which are
 * dropped right after.
 *
 * A connection does not outlive a request, so what a step leaves open is
 * closed at its end and opened again by the next one: the session variables
 * the dump set (SET NAMES, autocommit, unique and foreign key checks) are
 * replayed in order, an open transaction is committed and a LOCK TABLES is
 * released and taken again.
 *
 * A step the server killed is noticed by the next one (the state still says
 * "running"): every pgr_new_ table that is not on the recorded list is dropped,
 * the table that was being loaded is dropped too, and the dump is read again
 * from that table's CREATE TABLE, so no row is inserted twice on either
 * engine. Later steps get half the time.
 *
 * Only statements that cannot reach the site's own tables are run: table
 * statements are renamed, session SETs, LOCK/UNLOCK TABLES, transaction
 * control and plain SELECT/PREPARE/EXECUTE run as they are, USE and
 * CREATE/DROP DATABASE are skipped, and anything else stops the restore with
 * the statement, before the site has changed.
 *
 * A backup can also be an archive (data/backups/<name>.zip, what the automatic
 * backup writes). Its sql.sql, files/ and layouts/ are extracted first, in
 * steps of their own, into data/temp/restore_<id>, and every file is checked
 * against the archive's checksum before anything is loaded, so a damaged
 * archive stops the restore while the site is still untouched. The working
 * folder goes with the restore's record.
 *
 * The files/ and layouts/ of a backup are brought next to the site's before
 * anything is loaded, on the file system of the folder they go to
 * (pg_restore_stage_path()). A disk that runs full stops the restore there;
 * once the tables are swapped the files are only moved, which takes no room.
 * From the swap until they are in place the site answers 503
 * (pg_restore_hold_site()), and its old tables and files go last. A database
 * without a site has nothing to keep: its files are copied straight in place.
 *
 * The tables the backup lacks leave the site at the swap, so a
 * dump that lost its end must not get there. One that surely did (a statement
 * still open at the end of the file, or the software's own heading without
 * its last line) stops the restore; one whose end cannot be known goes on
 * only after the person saw what the backup lacks (pg_restore_report()).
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
 * The prefix of the tables a restore loads into.
 *
 * @return string
 */
function pg_restore_prefix_new()
{
    return 'pgr_new_';
}


/**
 * The prefix the replaced tables carry between the swap and their DROP.
 *
 * @return string
 */
function pg_restore_prefix_old()
{
    return 'pgr_old_';
}


/**
 * Seconds a step runs statements before it hands back to the browser. Far
 * below the 60–100 seconds a web server or proxy gives a request.
 *
 * @return int
 */
function pg_restore_step_seconds()
{
    return 20;
}


/**
 * Where the progress of the restore is kept.
 *
 * @return string
 */
function pg_restore_state_path()
{
    return PG_FUNCTIONS_DIR . '/data/temp/restore.json';
}


/**
 * The dump of a backup folder.
 *
 * @param string $folder
 * @return string
 */
function pg_restore_dump_path($folder)
{
    if (pg_restore_is_baseline($folder)) {
        return PG_FUNCTIONS_DIR . '/includes/install/baseline.sql';
    }

    return PG_FUNCTIONS_DIR . '/data/backups/' . $folder . '/sql.sql';
}


/**
 * The name a restore of the new-site baseline (includes/install/baseline.sql)
 * goes by in its state. A colon never names a folder the installer lists
 * under data/backups, so no backup can be taken for it.
 *
 * @return string
 */
function pg_restore_baseline_name()
{
    return ':baseline';
}


/**
 * Whether a restore's name is the new-site baseline's.
 *
 * @param string $folder
 * @return bool
 */
function pg_restore_is_baseline($folder)
{
    return ($folder === pg_restore_baseline_name());
}


/**
 * Whether a backup is an archive (data/backups/<name>.zip) rather than a
 * folder.
 *
 * @param string $folder the backup's name in data/backups
 * @return bool
 */
function pg_restore_is_archive($folder)
{
    return (is_string($folder) && (strtolower(substr($folder, -4)) === '.zip'));
}


/**
 * The file a restore starts from, which has to stay the same while it runs:
 * the archive itself, or the dump of a folder.
 *
 * @param string $folder
 * @return string
 */
function pg_restore_source_path($folder)
{
    return pg_restore_is_archive($folder) ? PG_FUNCTIONS_DIR . '/data/backups/' . $folder : pg_restore_dump_path($folder);
}


/**
 * Where an archive is extracted while it is restored.
 *
 * @param string $id the restore's id
 * @return string
 */
function pg_restore_work_path($id)
{
    return PG_FUNCTIONS_DIR . '/data/temp/restore_' . $id;
}


/**
 * The folder the restore reads sql.sql from, and the files/ and layouts/ it
 * copies: the backup folder, or the folder an archive was extracted into.
 *
 * @param array $state
 * @return string
 */
function pg_restore_content_path(array $state)
{
    if (!empty($state['archive'])) {
        return pg_restore_work_path($state['id']);
    }

    return PG_FUNCTIONS_DIR . '/data/backups/' . $state['folder'];
}


/**
 * The bytes of the regular files directly in a folder (no subfolders).
 *
 * @param string $path
 * @return float|null null when the folder cannot be read
 */
function pg_restore_folder_bytes($path)
{
    $entries = is_dir($path) ? @scandir($path) : false;

    if ($entries === false) {
        return null;
    }

    $bytes = 0.0;

    foreach ($entries as $entry) {
        if (($entry !== '.') && ($entry !== '..') && is_file($path . '/' . $entry)) {
            $bytes += (float) @filesize($path . '/' . $entry);
        }
    }

    return $bytes;
}


/**
 * Whether two folders are on one file system, where a file moves by its name
 * alone. A server that cannot tell counts as one: rename() copies then.
 *
 * @param string $one
 * @param string $other
 * @return bool
 */
function pg_restore_same_disk($one, $other)
{
    $first = @stat($one);
    $second = @stat($other);

    return !$first || !$second || ($first['dev'] === $second['dev']);
}


/**
 * Where a backup's files/ or layouts/ wait next to the site's: in the
 * restore's working folder, or, when the site's folder is on another file
 * system, in a dotted folder inside it. Beside it <path>.moving and
 * <path>.old are used while they change places.
 *
 * @param string $id     the restore's id
 * @param string $folder files or layouts
 * @param string $target the site's folder
 * @return string
 */
function pg_restore_stage_path($id, $folder, $target)
{
    if (pg_restore_same_disk(PG_FUNCTIONS_DIR . '/data/temp', $target)) {
        return pg_restore_work_path($id) . '/' . $folder;
    }

    return $target . '/.restore_' . $id;
}


/**
 * Closes the site: init.php and router.php answer 503 while the note stands
 * (pg_db_guard_check()).
 *
 * @param string $id the restore's id
 * @return bool
 */
function pg_restore_hold_site($id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/db_guard.php');

    $note = pg_db_guard_restore_note();

    if (is_file($note) || (@file_put_contents($note, $id) === strlen($id))) {
        return true;
    }

    @unlink($note);

    return false;
}


/**
 * Opens the site again.
 */
function pg_restore_release_site()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/db_guard.php');

    @unlink(pg_db_guard_restore_note());
}


/**
 * Whether a restore stopped between its tables and its files.
 *
 * @return bool
 */
function pg_restore_holds_site()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/db_guard.php');

    clearstatcache(true, pg_db_guard_restore_note());

    return is_file(pg_db_guard_restore_note());
}


/**
 * @param float $need  bytes the backup's files take, with the margin
 * @param float $free  bytes there are
 * @param bool  $fresh there is no site to keep, so no other way to offer
 * @return string
 */
function pg_restore_room_error($need, $free, $fresh = false)
{
    $error = lang(array('string' => 'There is not enough free disk space for the files of the backup: {var:1} is needed, {var:2} is free.', 'vars' => array(convert_bytes_to_string($need, 1), convert_bytes_to_string(max(0, $free), 1))));

    return $fresh ? $error : $error . ' ' . lang('Make room, or restore the backup on an empty installation, which does not need the room of a second site.');
}


/**
 * The names of the regular files directly in a folder.
 *
 * @param string $path
 * @return array|null null when it cannot be read
 */
function pg_restore_folder_names($path)
{
    $entries = is_dir($path) ? @scandir($path) : false;

    if ($entries === false) {
        return null;
    }

    $names = array();

    foreach ($entries as $entry) {
        if (($entry !== '.') && ($entry !== '..') && is_file($path . '/' . $entry)) {
            $names[] = $entry;
        }
    }

    return $names;
}


/**
 * Puts a backup's files/ or layouts/ in place of the site's, after the tables
 * are swapped.
 *
 * The site's files are moved to <stage>.old first. The stage is then renamed
 * to <stage>.moving, which says that only the backup's files are still to
 * be moved: a request the server killed goes on at the right half. All of it
 * is renames on one file system. Subfolders are left alone. The old files
 * are deleted by pg_restore_drop_old_files().
 *
 * Without a stage (a database that had no site) the backup's files are copied
 * straight in place.
 *
 * @param string $source the folder in the backup
 * @param string $stage  pg_restore_stage_path()
 * @param string $target the site's folder
 * @param array  $keep   names the site keeps, as the backup's are cut short
 *                       or missing (pg_backup_file_list_kept())
 * @return array error (when nothing could be done), copied (files in place),
 *               failed (names that could not be put in place)
 */
function pg_restore_place_folder($source, $stage, $target, array $keep = array())
{
    $answer = array('error' => '', 'copied' => 0, 'failed' => array());

    $moving = $stage . '.moving';
    $old = $stage . '.old';
    $staged = is_dir($stage) || is_dir($moving);

    if (!is_dir($moving)) {

        $names = pg_restore_folder_names($target);

        if ($names === null) {
            $answer['error'] = lang(array('string' => 'The folder {var:1} could not be read.', 'vars' => array(pg_basename($target))));
            return $answer;
        }

        $moved = !$staged || is_dir($old) || @mkdir($old, 0755);

        foreach (array_diff($names, $keep) as $name) {
            if (!$staged) {
                @unlink($target . '/' . $name);
            } elseif ($moved) {
                $moved = @rename($target . '/' . $name, $old . '/' . $name);
            }
        }

        // No file of the site is replaced before all of them are kept.
        if (!$moved || ($staged && !@rename($stage, $moving))) {
            $answer['error'] = lang('The file could not be written. Check that the disk is not full.');
            return $answer;
        }
    }

    if (!$staged) {

        $answer['failed'] = pg_backup_copy_folder($source, $target, $keep);

    } else {

        foreach (array_diff((array) pg_restore_folder_names($moving), $keep) as $name) {
            if (!@rename($moving . '/' . $name, $target . '/' . $name)) {
                $answer['failed'][] = $name;
            }
        }

        // One that went missing while it waited comes from the backup again.
        foreach (($source !== $stage) ? array_diff((array) pg_restore_folder_names($source), $keep) : array() as $name) {
            if (!in_array($name, $answer['failed'], true) && !file_exists($target . '/' . $name) && !pg_restore_copy_whole($source . '/' . $name, $target . '/' . $name)) {
                $answer['failed'][] = $name;
            }
        }
    }

    $answer['copied'] = count((array) pg_restore_folder_names($target));

    // What the site keeps and the backup lacks must not stand in for a file
    // that is still to come.
    foreach ($keep as $name) {
        if (!is_file(($staged ? $moving : $source) . '/' . $name) && is_file($target . '/' . $name)) {
            $answer['copied']--;
        }
    }

    return $answer;
}


/**
 * Copies a file and compares the sizes. A copy that is not whole is deleted.
 *
 * @param string $from
 * @param string $to
 * @return bool
 */
function pg_restore_copy_whole($from, $to)
{
    $copied = @copy($from, $to);

    clearstatcache(true, $to);

    if ($copied && (@filesize($to) === @filesize($from))) {
        return true;
    }

    @unlink($to);

    return false;
}


/**
 * The files of the backup that are nowhere any more: not in the site's
 * folder, not waiting next to it and not in the backup folder. Only then can
 * a restore that stopped between the tables and the files not be finished
 * from what is there, and only then may it be discarded.
 *
 * @param array $state
 * @param array $targets folder => the site's folder
 * @return array folder/name; the bare folder when an archive is gone too and
 *               its names are not known
 */
function pg_restore_lost_files(array $state, array $targets)
{
    $lost = array();
    $names = array('files' => array(), 'layouts' => array());

    if (!empty($state['archive'])) {

        $contents = pg_restore_archive_read(pg_restore_source_path($state['folder']));

        foreach ($contents['entries'] as $entry) {
            if (preg_match('/^(files|layouts)\/(.+)$/s', $entry['name'], $match) === 1) {
                $names[$match[1]][] = $match[2];
            }
        }
    }

    foreach ($targets as $folder => $target) {

        if (!empty($state['placed'][$folder]) || !isset($state['staged'][$folder])) {
            continue;
        }

        $source = pg_restore_content_path($state) . '/' . $folder;
        $stage = pg_restore_stage_path($state['id'], $folder, $target);
        $begun = is_dir($stage . '.moving');

        // Until the move has begun the site's folder holds its own files.
        $places = $begun ? array($target, $stage . '.moving') : array($stage);

        if ($source !== $stage) {
            $places[] = $source;
        }

        $there = array();

        foreach ($places as $place) {
            $there += array_flip((array) pg_restore_folder_names($place));
        }

        foreach ($names[$folder] as $name) {
            if (!isset($there[$name])) {
                $lost[] = $folder . '/' . $name;
            }
        }

        if (!$names[$folder] && (count($there) < (int) $state['staged'][$folder])) {
            $lost[] = $folder;
        }
    }

    // Tables that are gone do not come back by trying again either.
    if (!empty(db::$con) && (pg_restore_count_error($state, pg_restore_tables('')) !== '')) {
        $lost[] = 'sql.sql';
    }

    return $lost;
}


/**
 * Deletes the files of the site before the restore, once the backup's tables
 * and files are both in place.
 *
 * @param string $id
 * @param array  $targets folder => the site's folder
 */
function pg_restore_drop_old_files($id, array $targets)
{
    foreach ($targets as $folder => $target) {
        foreach (array('.old', '.moving') as $end) {

            $path = pg_restore_stage_path($id, $folder, $target) . $end;

            if (is_dir($path)) {
                pg_backup_delete_tree($path);
            }
        }
    }
}


/**
 * Deletes the working folders of restores.
 *
 * @param string $id only this restore's folder; '' for every one
 */
function pg_restore_work_delete($id = '')
{
    // The stages on another file system (pg_restore_stage_path()).
    foreach (array('FILE_DIRECTORY_PATH', 'LAYOUT_DIRECTORY_PATH') as $name) {

        $entries = defined($name) ? @scandir(constant($name)) : false;

        foreach (($entries === false) ? array() : $entries as $entry) {
            if ((preg_match('/^\.restore_([a-f0-9]{16})(\.moving|\.old)?$/', $entry, $match) === 1) && (($id === '') || ($match[1] === $id)) && is_dir(constant($name) . '/' . $entry)) {
                pg_backup_delete_tree(constant($name) . '/' . $entry);
            }
        }
    }

    $temp = PG_FUNCTIONS_DIR . '/data/temp';

    $entries = is_dir($temp) ? @scandir($temp) : false;

    if ($entries === false) {
        return;
    }

    foreach ($entries as $entry) {
        if ((preg_match('/^restore_([a-f0-9]{16})$/', $entry, $match) === 1) && (($id === '') || ($match[1] === $id)) && is_dir($temp . '/' . $entry)) {
            pg_backup_delete_tree($temp . '/' . $entry);
        }
    }
}


/**
 * Where the backup sits in an archive, from its entry names: '' when sql.sql
 * is at the top, which wins over any folder's (an automatic backup may carry
 * a site file named sql.sql under files/); else the first single folder that
 * holds one (its name and a slash); null when there is neither.
 *
 * No file access.
 *
 * @param array $names the archive's entry names, in archive order
 * @return string|null
 */
function pg_restore_archive_root(array $names)
{
    $root = null;

    foreach ($names as $name) {

        $name = str_replace('\\', '/', (string) $name);

        if ($name === 'sql.sql') {
            return '';
        }

        if (($root === null) && (preg_match('/^([^\/]+)\/sql\.sql$/', $name, $match) === 1)) {
            $root = $match[1] . '/';
        }
    }

    return $root;
}


/**
 * What a backup archive holds for a restore.
 *
 * sql.sql sits at the top of the archive (the automatic backup, an archive
 * the Backup Manager downloads) or in one folder (a backup folder zipped by
 * hand), the way the installation screen's upload takes it. The restore
 * extracts sql.sql, the list of the files and the files directly under files/
 * and layouts/ next to it, which is what the installation copies; everything
 * else is left in the archive, and so is a name that could point outside the
 * working folder.
 *
 * @param string $path
 * @return array ok, error, entries (each: index in the archive, name below
 *               the backup, size, crc), size (their uncompressed total) and
 *               folders (files and layouts, when the archive has them)
 */
function pg_restore_archive_read($path)
{
    $answer = array('ok' => false, 'error' => '', 'entries' => array(), 'size' => 0, 'folders' => array());

    if (!class_exists('ZipArchive')) {
        $answer['error'] = lang('Zip support is not available on this server, so the archive cannot be extracted.');
        return $answer;
    }

    $zip = new ZipArchive();

    if (!is_file($path) || (@$zip->open($path) !== true)) {
        $answer['error'] = lang('The archive could not be opened. It might be damaged.');
        return $answer;
    }

    $stats = array();

    for ($index = 0; $index < $zip->numFiles; $index++) {

        $stat = $zip->statIndex($index);

        if ($stat === false) {
            continue;
        }

        $stat['name'] = str_replace('\\', '/', $stat['name']);
        $stats[$index] = $stat;
    }

    $zip->close();

    $root = pg_restore_archive_root(array_column($stats, 'name'));

    if ($root === null) {
        $answer['error'] = lang('The archive has no sql.sql, so it is not the backup of a site.');
        return $answer;
    }

    foreach ($stats as $index => $stat) {

        if (($root !== '') && (strpos($stat['name'], $root) !== 0)) {
            continue;
        }

        $name = (string) substr($stat['name'], strlen($root));

        if (preg_match('/^(files|layouts)\/(.*)$/s', $name, $match) === 1) {

            $answer['folders'][$match[1]] = true;

            // The folder itself, what sits in a folder below it, and a name
            // Windows would read as a device, a stream or another folder.
            if (($match[2] === '') || ($match[2] === '.') || ($match[2] === '..') || (preg_match('/[\x00-\x1f\/\\\\:*?"<>|]/', $match[2]) === 1)) {
                continue;
            }

        } elseif (($name !== 'sql.sql') && ($name !== PG_BACKUP_FILE_LIST)) {
            continue;
        }

        $answer['entries'][] = array('index' => $index, 'name' => $name, 'size' => (float) $stat['size'], 'crc' => (int) $stat['crc']);
        $answer['size'] += (float) $stat['size'];
    }

    $answer['folders'] = array_keys($answer['folders']);
    $answer['ok'] = true;

    return $answer;
}


/**
 * Copies one file of an open archive to disk a megabyte at a time, so a dump
 * of any size is extracted within a few megabytes of memory, and checks it
 * against its size and checksum in the archive. A file that does not come out
 * whole is deleted again.
 *
 * Nothing past the size the archive declares is written: the read stops one
 * byte beyond it. A stream would otherwise inflate an entry that declares a
 * kilobyte to whatever it holds before the sizes are compared, and the disk
 * room the callers make sure of (pg_restore_archive_read(),
 * pg_explorer_archive_size()) is the declared sizes added up.
 *
 * @param ZipArchive $zip
 * @param int        $index the file's index in the archive
 * @param string     $path  where it is written
 * @return string '' when the file is complete, otherwise what went wrong
 */
function pg_restore_archive_copy($zip, $index, $path)
{
    $stat = $zip->statIndex($index);
    $name = ($stat === false) ? '#' . $index : str_replace('\\', '/', $stat['name']);
    $damaged = lang(array('string' => 'The archive is damaged: {var:1} does not match its checksum.', 'vars' => array($name)));

    if ($stat === false) {
        return $damaged;
    }

    $stream = method_exists($zip, 'getStreamIndex') ? $zip->getStreamIndex($index) : $zip->getStream($zip->getNameIndex($index));

    if ($stream === false) {
        return $damaged;
    }

    $handle = @fopen($path, 'wb');

    if ($handle === false) {
        fclose($stream);
        return lang('The file could not be written.');
    }

    $crc = hash_init('crc32b');
    $written = 0;
    $declared = (float) $stat['size'];
    $error = '';

    while (true) {

        $chunk = @stream_get_contents($stream, (int) min(1048576, $declared - $written + 1));

        if (($chunk === false) || ($chunk === '')) {
            break;
        }

        if (fwrite($handle, $chunk) !== strlen($chunk)) {
            $error = lang('The file could not be written.');
            break;
        }

        hash_update($crc, $chunk);
        $written += strlen($chunk);

        // Past the declared size: damaged, which the comparison below says.
        if ($written > $declared) {
            break;
        }
    }

    fclose($stream);

    if (!fclose($handle) && ($error === '')) {
        $error = lang('The file could not be written.');
    }

    if (($error === '') && (((float) $written !== (float) $stat['size']) || (hash_final($crc) !== sprintf('%08x', $stat['crc'] & 0xFFFFFFFF)))) {
        $error = $damaged;
    }

    if ($error !== '') {
        @unlink($path);
    }

    return $error;
}


/**
 * Splits off what a statement starts with: whitespace, plain comments and an
 * executable comment opener (/*!40101 or MariaDB's /*M!100100).
 *
 * @param string $sql
 * @return array position of the first keyword, and whether it sits inside an
 *               executable comment
 */
function pg_restore_statement_start($sql)
{
    $length = strlen($sql);
    $position = 0;
    $executable = false;

    while ($position < $length) {

        if (ctype_space($sql[$position])) {
            $position++;
            continue;
        }

        // A line comment ("-- " or "#") runs to the end of its line.
        if (preg_match('/\G(--(\s|$)|#)/', $sql, $match, 0, $position)) {
            $end = strpos($sql, "\n", $position);
            $position = ($end === false) ? $length : $end + 1;
            continue;
        }

        if (substr($sql, $position, 2) !== '/*') {
            break;
        }

        // An executable comment runs on every server from that version on.
        // MariaDB's dump opens with /*M!999999\- enable the sandbox mode */,
        // a version no server reaches: that one is only a comment.
        if (preg_match('/\G\/\*M?!(\d*)\s*/', $sql, $match, 0, $position) && (($match[1] === '') || ((int) $match[1] < 900000))) {
            $position += strlen($match[0]);
            $executable = true;
            break;
        }

        $end = strpos($sql, '*/', $position + 2);

        if ($end === false) {
            $position = $length;
            break;
        }

        $position = $end + 2;
    }

    return array('position' => $position, 'executable' => $executable);
}


/**
 * What a dump statement is, and for a table statement where its table name
 * sits.
 *
 * kind: 'table' (renamed into the restore's tables), 'lock' (LOCK TABLES,
 * renamed and remembered), 'unlock', 'set' (session variable, replayed by the
 * next step), 'transaction', 'plain' (run as it is), 'skip' (not run) or
 * 'other' (not allowed: it could change the site's own tables).
 *
 * @param string $sql one complete statement
 * @return array kind, verb, table, position and length of the table name as
 *               written (backticks included)
 */
function pg_restore_classify($sql)
{
    $result = array('kind' => 'other', 'verb' => '', 'table' => '', 'position' => 0, 'length' => 0);

    $start = pg_restore_statement_start($sql);
    $position = $start['position'];
    $rest = (string) substr($sql, $position);

    // Nothing but comments (and the closing of an executable one).
    if (preg_match('/^(\*\/)?\s*;?\s*$/', $rest)) {
        $result['kind'] = 'skip';
        return $result;
    }

    if (preg_match('/^SET\s/i', $rest)) {
        // Server-wide variables (GTID_PURGED in a dump of a server with GTIDs)
        // and the binary log switch need privileges a site's user does not
        // have, and none of them belongs to the site's data.
        $result['kind'] = preg_match('/@@GLOBAL\.|^SET\s+(GLOBAL|PERSIST)\s|SQL_LOG_BIN/i', $rest) ? 'skip' : 'set';
        return $result;
    }

    if (preg_match('/^UNLOCK\s+TABLES\b/i', $rest)) {
        $result['kind'] = 'unlock';
        return $result;
    }

    if (preg_match('/^(COMMIT|ROLLBACK|BEGIN|START\s+TRANSACTION)\b/i', $rest)) {
        $result['kind'] = 'transaction';
        return $result;
    }

    if (preg_match('/^(SELECT|PREPARE|EXECUTE|DEALLOCATE|DO)\b/i', $rest)) {
        $result['kind'] = 'plain';
        return $result;
    }

    // The restore always loads into the database the site is connected to.
    if (preg_match('/^(USE|CREATE\s+DATABASE|CREATE\s+SCHEMA|DROP\s+DATABASE|DROP\s+SCHEMA)\b/i', $rest)) {
        $result['kind'] = 'skip';
        return $result;
    }

    $verbs = array(
        'lock' => '/^LOCK\s+TABLES?\s+/i',
        'drop' => '/^DROP\s+TABLE(\s+IF\s+EXISTS)?\s+/i',
        'create' => '/^CREATE\s+TABLE(\s+IF\s+NOT\s+EXISTS)?\s+/i',
        'alter' => '/^ALTER\s+TABLE\s+/i',
        'insert' => '/^INSERT(\s+(LOW_PRIORITY|DELAYED|HIGH_PRIORITY))?(\s+IGNORE)?(\s+INTO)?\s+/i',
        'replace' => '/^REPLACE(\s+(LOW_PRIORITY|DELAYED))?(\s+INTO)?\s+/i',
        'truncate' => '/^TRUNCATE(\s+TABLE)?\s+/i',
    );

    foreach ($verbs as $verb => $pattern) {

        if (!preg_match($pattern, $rest, $match)) {
            continue;
        }

        $offset = strlen($match[0]);

        if (preg_match('/\G`((?:[^`]|``)+)`/', $rest, $name, 0, $offset)) {
            $table = str_replace('``', '`', $name[1]);
        } elseif (preg_match('/\G([A-Za-z0-9_$]+)/', $rest, $name, 0, $offset)) {
            $table = $name[1];
        } else {
            return $result;
        }

        $after = ltrim((string) substr($rest, $offset + strlen($name[0])));

        // A name with a database in front of it, or a second table in the
        // same statement, would reach a table this restore does not rename.
        if ((substr($after, 0, 1) === '.') || ((($verb === 'drop') || ($verb === 'truncate')) && (substr($after, 0, 1) === ','))) {
            return $result;
        }

        if (($verb === 'lock') && !preg_match('/^(READ(\s+LOCAL)?|(LOW_PRIORITY\s+)?WRITE)\s*(\*\/\s*)?;?\s*$/i', $after)) {
            return $result;
        }

        $result['kind'] = ($verb === 'lock') ? 'lock' : 'table';
        $result['verb'] = $verb;
        $result['table'] = $table;
        $result['position'] = $position + $offset;
        $result['length'] = strlen($name[0]);

        // A dump taken while another restore was running carries that
        // restore's tables; they are not part of the site.
        if ((strpos($table, pg_restore_prefix_new()) === 0) || (strpos($table, pg_restore_prefix_old()) === 0)) {
            $result['kind'] = 'skip';
        }

        return $result;
    }

    return $result;
}


/**
 * The statement with its table name replaced by the restore's table.
 *
 * @param string $sql
 * @param array  $classified pg_restore_classify() of $sql
 * @param string $prefix
 * @return string
 */
function pg_restore_rename_statement($sql, array $classified, $prefix)
{
    if (($classified['kind'] !== 'table') && ($classified['kind'] !== 'lock')) {
        return $sql;
    }

    return substr($sql, 0, $classified['position'])
        . '`' . str_replace('`', '``', $prefix . $classified['table']) . '`'
        . substr($sql, $classified['position'] + $classified['length']);
}


/**
 * Remembers what the next step has to set up again: session variables in the
 * order they were last set, and the LOCK TABLES that is still held.
 *
 * @param array  $state
 * @param string $kind pg_restore_classify() kind
 * @param string $sql  the statement as it ran
 * @return array
 */
function pg_restore_track(array $state, $kind, $sql)
{
    $sql = trim($sql);

    if ($kind === 'set') {

        $sets = array();

        foreach ((array) $state['sets'] as $set) {
            if ($set !== $sql) {
                $sets[] = $set;
            }
        }

        $sets[] = $sql;

        // A dump sets the same handful of variables over and over, so the
        // list stays short; the cap only guards against an unusual dump.
        $state['sets'] = array_slice($sets, -64);

    } elseif ($kind === 'lock') {

        $state['lock'] = $sql;

    } elseif ($kind === 'unlock') {

        $state['lock'] = '';
    }

    return $state;
}


/**
 * The progress of the restore, or null when none is recorded.
 *
 * @return array|null
 */
function pg_restore_state_read()
{
    $path = pg_restore_state_path();

    if (!is_file($path)) {
        return null;
    }

    $state = json_decode((string) @file_get_contents($path), true);

    if (!is_array($state) || !isset($state['id'], $state['folder'], $state['phase'], $state['offset'])) {
        return null;
    }

    return $state;
}


/**
 * @param array $state
 * @return bool false when it did not fit: what was recorded before stays
 */
function pg_restore_state_write(array $state)
{
    $path = pg_restore_state_path();

    if (!is_dir(dirname($path)) && !@mkdir(dirname($path), 0755, true)) {
        return false;
    }

    $state['updated'] = time();

    $temp = $path . '.' . substr(md5(uniqid('', true)), 0, 8);
    $text = json_encode($state);

    if (@file_put_contents($temp, $text, LOCK_EX) === false) {
        @unlink($temp);

        // Before the swap the restore stops here. Once the backup's tables are
        // in place it has to go on, so a full disk gets the text into the room
        // the record already has.
        return in_array($state['phase'], array('swapped', 'upgrade'), true) && is_file($path) && pg_file_write_in_place($path, $text);
    }

    if (!@rename($temp, $path)) {
        // Windows will not rename over an existing file.
        @unlink($path);

        if (!@rename($temp, $path)) {
            @unlink($temp);
            return false;
        }
    }

    return true;
}


/**
 * What a step says when it cannot record where it stands. It stops before it
 * changes anything then: the next step would start from the old record and
 * load the same rows a second time.
 *
 * @return string
 */
function pg_restore_state_error()
{
    return lang('The progress of the restore could not be stored in data/temp. Check that the disk is not full and that the web server can write to this folder.');
}


/**
 * Whether the database server's error says that its disk is full. MySQL names
 * the table ("The table 'x' is full"), the tablespace it could not write
 * (SDI) or the engine's general error on a rename (168) in place of the disk;
 * MariaDB says "No more room in record file" (135) for a table it cannot
 * make. A hosting account's quota (122) counts as its disk.
 *
 * No database access.
 *
 * @param string $error
 * @return bool
 */
function pg_restore_disk_error($error)
{
    return (preg_match('/No space left|quota exceeded|No more room in record file|Err(code|no): 28\b|disk (is |got )?full|^The table .+ is full|Failed to set SDI|^Error on rename of .+errno: 168\b/i', (string) $error) === 1);
}


/**
 * Forgets the restore, and its working folder.
 */
function pg_restore_state_clear()
{
    $state = pg_restore_state_read();

    if ($state !== null) {
        pg_restore_work_delete($state['id']);
    }

    @unlink(pg_restore_state_path());
}


/**
 * A restore that was started and did not come to its end: its tables are not
 * in place yet, or they are ('swapped') and the backup's files and layouts
 * may not be. A 'swapped' record of a version that did not name those
 * (without 'dump_announced') is left alone: that site has been in use since,
 * and finishing the restore would put the backup's files over its own.
 *
 * @return array|null
 */
function pg_restore_unfinished()
{
    $state = pg_restore_state_read();

    if (($state === null) || !in_array($state['phase'], array('copy', 'extract', 'load', 'loaded', 'swapped'), true)) {
        return null;
    }

    if (($state['phase'] === 'swapped') && !isset($state['dump_announced']) && !pg_restore_holds_site()) {
        return null;
    }

    return $state;
}


/**
 * How far the load has come, 0–100.
 *
 * @param array $state
 * @return int
 */
function pg_restore_percent(array $state)
{
    if (empty($state['size'])) {
        return 0;
    }

    return (int) min(100, floor(($state['offset'] / $state['size']) * 100));
}


/**
 * One line for the screen: "43 % · 412 MB / 950 MB", or that the files are
 * what is left once the tables are in place.
 *
 * @param array $state
 * @return string
 */
function pg_restore_progress_text(array $state)
{
    if ($state['phase'] === 'swapped') {
        $staged = isset($state['staged']) ? (array) $state['staged'] : array();
        $placed = isset($state['placed']) ? (array) $state['placed'] : array();

        return array_diff_key($staged, $placed) ? lang('the database is in place, the files are not') : lang('the database is in place');
    }

    return lang(array(
        'string' => '{var:1} % · {var:2} / {var:3}',
        'vars' => array(
            pg_restore_percent($state),
            convert_bytes_to_string((float) $state['offset'], 1),
            convert_bytes_to_string((float) $state['size'], 1),
        ),
    ));
}


/**
 * Whether a posted restore belongs to the recorded one: same id, same
 * folder, the same file as when it started (the archive, for an archive) and
 * the same database.
 *
 * @param array|null $state
 * @param string     $id
 * @param string     $folder
 * @param string     $database
 * @param string     $host
 * @return bool
 */
function pg_restore_matches($state, $id, $folder, $database, $host)
{
    if (!is_array($state) || ($id === '') || ($state['id'] !== $id) || ($state['folder'] !== $folder)) {
        return false;
    }

    if (($state['database'] !== $database) || ($state['host'] !== $host)) {
        return false;
    }

    // Once the tables are swapped the file no longer matters.
    if (in_array($state['phase'], array('swapped', 'upgrade'), true)) {
        return true;
    }

    $file = pg_restore_source_path($folder);

    clearstatcache(true, $file);

    // A record written before archives could be restored names the dump's
    // size and time only.
    $size = isset($state['source_size']) ? $state['source_size'] : $state['size'];
    $mtime = isset($state['source_mtime']) ? $state['source_mtime'] : $state['mtime'];

    return (is_file($file) && ((float) filesize($file) === (float) $size) && ((int) filemtime($file) === (int) $mtime));
}


/**
 * How long an installation whose site is in place may be continued, in
 * seconds from the last request that wrote its state.
 *
 * @return int
 */
function pg_restore_upgrade_window()
{
    return 3600;
}


/**
 * Whether a posted installation form continues the versions of the
 * installation that put its site in place (phase 'upgrade'): the posted id is
 * the state's and the one this browser's session was given, and the state was
 * written within the window. The installer's lock opens for that request only.
 *
 * @param array|null $state      pg_restore_state_read()
 * @param mixed      $posted_id  the form's restore_id
 * @param mixed      $session_id the id kept in the session
 * @param int        $now
 * @return bool
 */
function pg_restore_upgrade_continues($state, $posted_id, $session_id, $now)
{
    if (!is_array($state) || !isset($state['phase'], $state['id']) || ($state['phase'] !== 'upgrade')) {
        return false;
    }

    if (!is_string($posted_id) || !is_string($session_id) || ($posted_id === '') || (preg_match('/^[a-f0-9]{16}$/', $posted_id) !== 1)) {
        return false;
    }

    if (($state['id'] !== $posted_id) || !hash_equals($session_id, $posted_id)) {
        return false;
    }

    $updated = isset($state['updated']) ? (int) $state['updated'] : 0;

    return ($updated > 0) && (((int) $now - $updated) <= pg_restore_upgrade_window());
}


/**
 * The tables of this database whose name starts with the prefix, without it.
 *
 * @param string $prefix
 * @return array
 */
function pg_restore_tables($prefix)
{
    $tables = array();

    $like = str_replace(array('\\', '_', '%'), array('\\\\', '\\_', '\\%'), $prefix) . '%';

    $result = db_q("SHOW TABLES LIKE ?", array((string) $like));

    if ($result) {
        while ($row = mysqli_fetch_row($result)) {
            $tables[] = substr($row[0], strlen($prefix));
        }
    }

    return $tables;
}


/**
 * Drops the tables with one of the restore's prefixes.
 *
 * It stops at the first table the server cannot drop because its disk is full
 * (MariaDB writes a log entry before it drops) or because the table is held:
 * the others would fail the same way, each after its own wait. What is left
 * goes with the next call.
 *
 * @param array  $prefixes
 * @param string $error set to the server's error when it stopped
 * @return int tables dropped
 */
function pg_restore_drop_prefixed(array $prefixes, &$error = '')
{
    $dropped = 0;
    $error = '';

    @mysqli_query(db::$con, 'SET SESSION lock_wait_timeout = 10');

    foreach ($prefixes as $prefix) {
        foreach (pg_restore_tables($prefix) as $table) {

            if (@mysqli_query(db::$con, 'DROP TABLE IF EXISTS `' . str_replace('`', '``', $prefix . $table) . '`')) {
                $dropped++;
                continue;
            }

            // 1205: the wait for the table's lock ran out.
            if ((mysqli_errno(db::$con) === 1205) || pg_restore_disk_error(mysqli_error(db::$con))) {
                $error = mysqli_error(db::$con);
                break 2;
            }
        }
    }

    @mysqli_query(db::$con, 'SET SESSION lock_wait_timeout = 60');

    return $dropped;
}


/**
 * Drops the tables of an unfinished restore (and the replaced tables a swap
 * did not get to drop).
 *
 * @param string $error as pg_restore_drop_prefixed() sets it
 * @return int tables dropped
 */
function pg_restore_drop_tables(&$error = '')
{
    return pg_restore_drop_prefixed(array(pg_restore_prefix_new(), pg_restore_prefix_old()), $error);
}


/**
 * Forgets an unfinished restore and drops what it loaded. Once the tables
 * are swapped only the leftovers of the swap are dropped.
 *
 * @return int tables dropped
 */
function pg_restore_discard()
{
    $dropped = pg_restore_drop_tables();

    pg_restore_state_clear();

    return $dropped;
}


/**
 * Starts a restore of a backup folder or archive: drops what an earlier
 * restore left behind and records a new one. An archive starts with its
 * extraction, a folder with the copy of its files; size and offset count
 * those bytes until the dump is loaded. The baseline has only its dump.
 *
 * @param string $folder
 * @param string $database
 * @param string $host
 * @param string $id       the id the installation fixed before it began (its
 *                         session holds it); a new one when not 16 hex digits
 * @param bool   $fresh    the database has no site that has to be kept
 * @return array the new state; 'dropped' says how many leftover tables went,
 *               'drop_error' why the rest could not: nothing can be loaded then
 */
function pg_restore_begin($folder, $database, $host, $id = '', $fresh = false)
{
    $dropped = pg_restore_drop_tables($drop_error);

    pg_restore_work_delete();

    $archive = pg_restore_is_archive($folder);

    $file = pg_restore_source_path($folder);

    clearstatcache(true, $file);

    $size = (float) @filesize($file);

    if ($archive) {
        $contents = pg_restore_archive_read($file);
        $size = $contents['size'];
    }

    $phase = $archive ? 'extract' : (pg_restore_is_baseline($folder) ? 'load' : 'copy');

    $state = array(
        'id' => (is_string($id) && (preg_match('/^[a-f0-9]{16}$/', $id) === 1)) ? $id : bin2hex(random_bytes(8)),
        'folder' => $folder,
        'archive' => $archive,
        'source_size' => (float) @filesize($file),
        'source_mtime' => (int) @filemtime($file),
        'size' => $size,
        'mtime' => (int) @filemtime($file),
        'database' => $database,
        'host' => $host,
        'phase' => $phase,
        'fresh' => (bool) $fresh,
        'extract_index' => 0,
        'extract_written' => 0,
        'offset' => 0,
        'statements' => 0,
        'sets' => array(),
        'lock' => '',
        'table' => '',
        'table_offset' => 0,
        'tables' => array(),
        'dump_open' => false,
        'dump_ended' => false,
        'dump_parts' => 0,
        'dump_part_tables' => 0,
        'dump_note' => false,
        'dump_whole' => false,
        'dump_announced' => false,
        'dump_count' => -1,
        'accepted' => false,
        'running' => false,
        'steps' => 0,
        'recovered' => 0,
        'step_seconds' => pg_restore_step_seconds(),
        'started' => time(),
        'updated' => time(),
        'dropped' => $dropped,
        'drop_error' => $drop_error,
    );

    pg_restore_state_write($state);

    return $state;
}


/**
 * Whether a backup was written by a newer version of the software than the
 * one restoring it. The loaded config row carries the version its site ran;
 * the older code has no migration back down and does not know the newer
 * columns, and the installer then finds a database version that is not in its
 * package and offers no upgrade, so such a backup is refused before its
 * tables replace the site's. An empty or missing version is not refused: a
 * dump of a site from before the column held one is restored as before.
 *
 * No database access.
 *
 * @param string|null $backup_version   config.version of the loaded backup
 * @param string      $software_version the version of this software
 * @return bool
 */
function pg_restore_version_newer($backup_version, $software_version)
{
    $backup_version = trim((string) $backup_version);
    $software_version = trim((string) $software_version);

    if (($backup_version === '') || ($software_version === '')) {
        return false;
    }

    return version_compare($backup_version, $software_version, '>');
}


/**
 * The config.version of the tables a restore loaded, before they are put in
 * place. Null when the loaded config table cannot be read or has no row.
 *
 * @return string|null
 */
function pg_restore_loaded_version()
{
    $table = str_replace('`', '``', pg_restore_prefix_new() . 'config');

    $result = @mysqli_query(db::$con, 'SELECT `version` FROM `' . $table . '` LIMIT 1');

    $row = $result ? mysqli_fetch_row($result) : null;

    return $row ? (string) $row[0] : null;
}


/**
 * Whether a backup of this version may hold a question mark where the site
 * had an emoji: up to 2026.4.10 the dump was written over a three-byte
 * connection. No database access.
 *
 * @param string|null $version the backup's config.version
 * @return bool
 */
function pg_restore_may_lack_emoji($version)
{
    return ((string) $version !== '') && version_compare((string) $version, '2026.4.10', '<=');
}


/**
 * A CREATE TABLE without its partitioning, or null when it has none.
 *
 * The visitors table is split into months where the server can partition it
 * (includes/fn/visitor_partitions.php), and a backup carries that in the
 * table's CREATE TABLE: MySQL inside an executable comment, MariaDB as plain
 * text at the end. A server without partitioning refuses the statement; the
 * table is then made unsplit, which the software reads all the same.
 *
 * No database access.
 *
 * @param string $sql one complete statement
 * @return string|null
 */
function pg_restore_without_partitions($sql)
{
    $stripped = preg_replace('/\s*\/\*!50100\s+PARTITION\s+BY\b.*?\*\//is', '', (string) $sql, -1, $count);

    if ($count === 0) {
        $stripped = preg_replace('/(\bENGINE\s*=\s*\w+[^\n]*?)\s+PARTITION\s+BY\s.*?(;?)\s*$/is', '$1$2', (string) $sql, -1, $count);
    }

    return ($count > 0) ? $stripped : null;
}

/**
 * Why a statement cannot be sent: it is longer than the server takes at once.
 *
 * Asked before it is sent. The server answers such a statement by closing the
 * connection, and then neither the loaded tables can be dropped nor the
 * failure logged.
 *
 * No database access.
 *
 * @param int    $length the statement's bytes
 * @param int    $packet the server's max_allowed_packet, 0 when unknown
 * @param string $table
 * @return string '' when it can be sent
 */
function pg_restore_packet_error($length, $packet, $table)
{
    // The command byte goes with the statement, and the server refuses a
    // packet that is as long as its limit.
    if (($packet <= 0) || ($length + 1 < $packet)) {
        return '';
    }

    return lang(array(
        'string' => 'A row of the table {var:1} is too long for this database server: the backup sends {var:2} at once, and the server takes {var:3} at most. Raise max_allowed_packet in the settings of the database server above {var:2}, or ask your hosting provider to do it, then restore the backup again.',
        'vars' => array($table, convert_bytes_to_string($length, 1), convert_bytes_to_string($packet, 1)),
    ));
}

/**
 * Runs one statement of the dump against the restore's tables.
 *
 * @param array  $state            updated: tables, current table, sets, lock
 * @param string $sql
 * @param int    $statement_offset where the statement starts in the file
 * @param int    $packet           the server's max_allowed_packet, 0 when unknown
 * @return true|array true, or the statement and the error
 */
function pg_restore_run_statement(array &$state, $sql, $statement_offset, $packet = 0)
{
    $classified = pg_restore_classify($sql);

    $short = preg_replace('/\s+/', ' ', trim(mb_substr($sql, 0, 160)));

    if ($classified['kind'] === 'skip') {
        return true;
    }

    if ($classified['kind'] === 'other') {
        return array('statement' => $short, 'error' => lang('A restore does not run this statement, because it could change the tables of the site before the backup is in place.'));
    }

    if (($classified['table'] !== '') && (strlen(pg_restore_prefix_new() . $classified['table']) > 64)) {
        return array('statement' => $short, 'error' => lang(array('string' => 'The table name {var:1} is too long to be loaded next to the tables of the site.', 'vars' => array($classified['table']))));
    }

    $run = trim(pg_restore_rename_statement($sql, $classified, pg_restore_prefix_new()));

    $too_long = pg_restore_packet_error(strlen($run), $packet, $classified['table']);

    if ($too_long !== '') {
        return array('statement' => '', 'error' => $too_long);
    }

    if ($classified['verb'] === 'create') {
        $state['table'] = $classified['table'];
        $state['table_offset'] = $statement_offset;
    }

    if (!@mysqli_query(db::$con, $run)) {

        $error = mysqli_error(db::$con);
        $syntax = (mysqli_errno(db::$con) === 1064);

        // A table split into months, on a server that cannot partition it.
        $unsplit = ($classified['verb'] === 'create') ? pg_restore_without_partitions($run) : null;

        if (($unsplit === null) || !@mysqli_query(db::$con, $unsplit)) {
            return array('statement' => $short, 'error' => $error, 'syntax' => $syntax);
        }

        $run = $unsplit;
    }

    if ($classified['verb'] === 'create') {
        if (!in_array($classified['table'], $state['tables'], true)) {
            $state['tables'][] = $classified['table'];
        }

        $state['dump_part_tables'] = (isset($state['dump_part_tables']) ? (int) $state['dump_part_tables'] : 0) + 1;
    } elseif ($classified['verb'] === 'drop') {
        $state['tables'] = array_values(array_diff($state['tables'], array($classified['table'])));
    }

    $state = pg_restore_track($state, $classified['kind'], $run);

    return true;
}


/**
 * The session variables a dump changes, as the connection has them now.
 *
 * @return array name => value ('' when the server could not tell)
 */
function pg_restore_session_save()
{
    $names = array('autocommit', 'sql_mode', 'time_zone', 'character_set_client', 'character_set_results', 'collation_connection', 'unique_checks', 'foreign_key_checks');

    $result = @mysqli_query(db::$con, 'SELECT @@SESSION.' . implode(', @@SESSION.', $names));

    $row = $result ? mysqli_fetch_row($result) : null;

    return $row ? array_combine($names, $row) : array();
}


/**
 * Gives the connection back the session variables it had before the step:
 * what the rest of the request writes (the log line of a failure among it)
 * must not run inside the dump's transaction or with its character set.
 *
 * @param array $saved pg_restore_session_save()
 */
function pg_restore_session_restore(array $saved)
{
    $sets = array();
    $values = array();

    foreach ($saved as $name => $value) {
        // The switches (autocommit, the checks) refuse a quoted '1', so a
        // digit-only value stays bare in the text.
        if ($value === null) {
            $sets[] = $name . ' = NULL';
        } elseif (ctype_digit((string) $value)) {
            $sets[] = $name . ' = ' . $value;
        } else {
            $sets[] = $name . ' = ?';
            $values[] = (string) $value;
        }
    }

    if ($sets) {
        db_q('SET SESSION ' . implode(', ', $sets), $values);
    }
}


/**
 * Puts the database back where the last clean step left it, after a step the
 * server killed: drops the tables the recorded list does not know and the
 * table that was being loaded, and rewinds to that table's CREATE TABLE.
 *
 * @param array $state
 * @return string the table that is loaded again ('' when none)
 */
function pg_restore_recover(array &$state)
{
    foreach (pg_restore_tables(pg_restore_prefix_new()) as $table) {
        if (!in_array($table, $state['tables'], true)) {
            @mysqli_query(db::$con, 'DROP TABLE IF EXISTS `' . str_replace('`', '``', pg_restore_prefix_new() . $table) . '`');
        }
    }

    $table = (string) $state['table'];

    if ($table !== '') {
        @mysqli_query(db::$con, 'DROP TABLE IF EXISTS `' . str_replace('`', '``', pg_restore_prefix_new() . $table) . '`');
        $state['tables'] = array_values(array_diff($state['tables'], array($table)));
        $state['offset'] = (int) $state['table_offset'];
    }

    $state['lock'] = '';
    $state['recovered']++;
    $state['step_seconds'] = max(4, (int) floor($state['step_seconds'] / 2));

    return $table;
}


/**
 * Extracts the archive into the restore's working folder for up to the
 * state's step seconds, from where the last step stopped.
 *
 * A file a step did not finish is written on from the byte the state
 * recorded; the archive is read again up to there (a compressed file cannot
 * be entered half-way), so the checksum covers the whole file and a step the
 * server killed half-way through a write loses nothing. That reading does not
 * count against the step's writing: after it the step still writes for at
 * least half its seconds, so a very large dump keeps moving. Every file is
 * checked against its size and checksum in the archive when it is complete.
 * The site's tables are not touched here.
 *
 * @param array         $state     updated and written; once everything is
 *                                 extracted the phase is 'copy'
 * @param callable|null $heartbeat called with the state about once a second
 * @return array status 'more', 'done' or 'error'; error and statement on
 *               error; recovered: true when the last step was killed
 */
function pg_restore_extract_step(array &$state, $heartbeat = null)
{
    $answer = array('status' => 'error', 'error' => '', 'statement' => $state['folder'], 'recovered' => false);

    $contents = pg_restore_archive_read(pg_restore_source_path($state['folder']));

    if (!$contents['ok']) {
        $answer['error'] = $contents['error'];
        return $answer;
    }

    $work = pg_restore_work_path($state['id']);

    // The whole archive's room is asked for before the first byte, so a full
    // disk does not stop the restore half-way through a file.
    if (((int) $state['extract_index'] === 0) && ((float) $state['extract_written'] === 0.0)) {

        $free = function_exists('disk_free_space') ? @disk_free_space(PG_FUNCTIONS_DIR . '/data') : false;

        if (($free !== false) && ($free < ($contents['size'] + 67108864))) {
            $answer['error'] = lang(array('string' => 'There is not enough free disk space to extract the archive: {var:1} is needed, {var:2} is free.', 'vars' => array(convert_bytes_to_string($contents['size'] + 67108864, 1), convert_bytes_to_string((float) $free, 1))));
            return $answer;
        }
    }

    if (!empty($state['running'])) {
        $answer['recovered'] = true;
        $state['recovered']++;
        $state['step_seconds'] = max(4, (int) floor($state['step_seconds'] / 2));
    }

    $state['running'] = true;
    $state['steps']++;

    if (!pg_restore_state_write($state)) {
        $answer['error'] = pg_restore_state_error();
        return $answer;
    }

    foreach (array_merge(array(''), $contents['folders']) as $folder) {
        if (!is_dir($work . '/' . $folder) && !@mkdir($work . '/' . $folder, 0755, true)) {
            $answer['statement'] = 'data/temp/' . basename($work) . '/' . $folder;
            $answer['error'] = lang('The folder could not be created.');
            return $answer;
        }
    }

    // The working folder is closed to the web like the backups folder is.
    @file_put_contents($work . '/.htaccess', 'deny from all');

    $zip = new ZipArchive();

    if ($zip->open(pg_restore_source_path($state['folder'])) !== true) {
        $answer['error'] = lang('The archive could not be opened. It might be damaged.');
        return $answer;
    }

    $deadline = microtime(true) + (int) $state['step_seconds'];
    $next_beat = microtime(true) + 1;
    $finished = true;
    $count = count($contents['entries']);

    while ((int) $state['extract_index'] < $count) {

        $entry = $contents['entries'][(int) $state['extract_index']];
        $written = (float) $state['extract_written'];
        $damaged = lang(array('string' => 'The archive is damaged: {var:1} does not match its checksum.', 'vars' => array($entry['name'])));

        $answer['statement'] = $state['folder'] . ' › ' . $entry['name'];

        $stream = method_exists($zip, 'getStreamIndex') ? $zip->getStreamIndex($entry['index']) : $zip->getStream($zip->getNameIndex($entry['index']));
        $handle = @fopen($work . '/' . $entry['name'], 'c+b');

        if (($stream === false) || ($handle === false)) {
            if ($stream !== false) {
                fclose($stream);
            }
            $zip->close();
            $answer['error'] = ($stream === false) ? $damaged : lang('The file could not be written. Check that the disk is not full.');
            return $answer;
        }

        $crc = hash_init('crc32b');

        // What an earlier step wrote is read again for the checksum.
        $skip = $written;

        while ($skip > 0) {

            $chunk = @stream_get_contents($stream, (int) min(1048576, $skip));

            if (($chunk === false) || ($chunk === '')) {
                break;
            }

            hash_update($crc, $chunk);
            $skip -= strlen($chunk);
        }

        ftruncate($handle, (int) $written);
        fseek($handle, (int) $written);

        if ($written > 0) {
            $deadline = max($deadline, microtime(true) + max(1, (int) floor($state['step_seconds'] / 2)));
        }

        $stopped = false;

        while ($skip <= 0) {

            // Never more than one byte past the declared size: an entry that
            // inflates further is damaged (the check after the loop), and a
            // stream would read it to its end first.
            $chunk = @stream_get_contents($stream, (int) min(1048576, $entry['size'] - $written + 1));

            if (($chunk === false) || ($chunk === '')) {
                break;
            }

            if (@fwrite($handle, $chunk) !== strlen($chunk)) {
                fclose($stream);
                fclose($handle);
                $zip->close();
                $answer['error'] = lang('The file could not be written. Check that the disk is not full.');
                return $answer;
            }

            hash_update($crc, $chunk);
            $written += strlen($chunk);
            $state['offset'] += strlen($chunk);

            if ($written > $entry['size']) {
                break;
            }

            $now = microtime(true);

            if (($heartbeat !== null) && ($now >= $next_beat)) {
                call_user_func($heartbeat, $state);
                $next_beat = $now + 1;
            }

            if (($now >= $deadline) && ($written < $entry['size'])) {
                $stopped = true;
                break;
            }
        }

        fclose($stream);
        fclose($handle);

        if ($stopped) {
            $state['extract_written'] = $written;
            $finished = false;
            break;
        }

        if (($skip > 0) || ($written !== $entry['size']) || (hash_final($crc) !== sprintf('%08x', $entry['crc'] & 0xFFFFFFFF))) {
            $zip->close();
            $answer['error'] = $damaged;
            return $answer;
        }

        $state['extract_index']++;
        $state['extract_written'] = 0;

        if (microtime(true) >= $deadline) {
            $finished = ((int) $state['extract_index'] >= $count);
            break;
        }
    }

    $zip->close();

    if ($finished) {
        clearstatcache(true, $work . '/sql.sql');

        $state['phase'] = 'copy';
        $state['offset'] = 0;
        $state['size'] = (float) @filesize($work . '/sql.sql');
        $state['extracted'] = $count;
    }

    $state['running'] = false;
    pg_restore_state_write($state);

    $answer['status'] = $finished ? 'done' : 'more';
    $answer['statement'] = '';

    return $answer;
}


/**
 * Brings the backup's files/ and layouts/ next to the site's
 * (pg_restore_stage_path()) for up to the state's step seconds, and counts
 * them. An archive extracted on the same file system has them there. A file
 * that is there in its full size is not copied again, so a step goes on from
 * where the last one stopped or was killed. The site is not touched here.
 *
 * Over a database without a site nothing is copied yet, only the room is
 * asked for: the files go straight in place later.
 *
 * @param array         $state     updated and written; once everything is
 *                                 there the phase is 'load', size and offset
 *                                 count the dump, and 'staged' says how many
 *                                 files each folder has
 * @param array         $targets   folder => the site's folder
 * @param callable|null $heartbeat called with the state about once a second
 * @param float|null    $free      free bytes on every disk; null measures
 * @return array status 'more', 'done' or 'error'; error and statement on error
 */
function pg_restore_copy_step(array &$state, array $targets, $heartbeat = null, $free = null)
{
    $answer = array('status' => 'error', 'error' => '', 'statement' => '');

    $content = pg_restore_content_path($state);
    $fresh = !empty($state['fresh']);
    $files = array();
    $stages = array();
    $staged = array();
    $disks = array();
    $size = 0.0;
    $done = 0.0;

    foreach ($targets as $folder => $target) {

        $source = $content . '/' . $folder;

        if (!is_dir($source)) {
            continue;
        }

        $names = pg_restore_folder_names($source);
        $have = pg_restore_folder_bytes($target);

        if (($names === null) || ($have === null)) {
            $answer['error'] = lang(array('string' => 'The folder {var:1} could not be read.', 'vars' => array($folder)));
            return $answer;
        }

        $staged[$folder] = count($names);
        $stage = pg_restore_stage_path($state['id'], $folder, $target);

        // Where the site's files will wait: made now, while there is room.
        if (!$fresh) {
            $stages[] = $stage . '.old';
        }

        if ($stage === $source) {
            continue;
        }

        $parent = $fresh ? $target : dirname($stage);
        $need = 0.0;

        foreach ($names as $name) {

            $bytes = (float) @filesize($source . '/' . $name);
            $size += $bytes;

            if (!$fresh && is_file($stage . '/' . $name) && ((float) @filesize($stage . '/' . $name) === $bytes)) {
                $done += $bytes;
                continue;
            }

            $need += $bytes;

            if (!$fresh) {
                $files[] = array($source . '/' . $name, $stage . '/' . $name, $bytes, $folder . '/' . $name);
            }
        }

        if (!$fresh) {
            $stages[] = $stage;
        }

        // Folders on one disk share its room. Files left in the folders of a
        // database without a site are replaced, so they count as room.
        $stat = @stat(is_dir($parent) ? $parent : dirname($parent));
        $disk = $stat ? (string) $stat['dev'] : '';

        if (!isset($disks[$disk])) {
            $disks[$disk] = array('path' => is_dir($parent) ? $parent : dirname($parent), 'need' => 0.0, 'have' => 0.0);
        }

        $disks[$disk]['need'] += $need;
        $disks[$disk]['have'] += $fresh ? $have : 0.0;
    }

    // The room of everything that is left is asked for before the next byte.
    foreach ($disks as $disk) {

        $room = $free;

        if ($room === null) {
            $room = function_exists('disk_free_space') ? @disk_free_space($disk['path']) : false;
        }

        if (($room !== false) && (((float) $room + $disk['have']) < ($disk['need'] + 16777216))) {
            $answer['error'] = pg_restore_room_error($disk['need'] + 16777216, (float) $room + $disk['have'], $fresh);
            return $answer;
        }
    }

    $state['size'] = $size;
    $state['offset'] = $done;
    $state['staged'] = $staged;
    $state['steps']++;

    if (!pg_restore_state_write($state)) {
        $answer['error'] = pg_restore_state_error();
        return $answer;
    }

    foreach ($stages as $stage) {
        if (!is_dir($stage) && !@mkdir($stage, 0755, true)) {
            $answer['statement'] = $stage;
            $answer['error'] = lang('The folder could not be created.');
            return $answer;
        }
    }

    // The working folder is closed to the web like the backups folder is.
    if (is_dir(pg_restore_work_path($state['id']))) {
        @file_put_contents(pg_restore_work_path($state['id']) . '/.htaccess', 'deny from all');
    }

    $deadline = microtime(true) + (int) $state['step_seconds'];
    $next_beat = microtime(true) + 1;

    foreach ($files as $file) {

        list($from, $to, $bytes, $name) = $file;

        $now = microtime(true);

        if ($now >= $deadline) {
            pg_restore_state_write($state);
            $answer['status'] = 'more';
            return $answer;
        }

        if (($heartbeat !== null) && ($now >= $next_beat)) {
            call_user_func($heartbeat, $state);
            $next_beat = $now + 1;
        }

        if (!pg_restore_copy_whole($from, $to)) {
            $answer['statement'] = $state['folder'] . '/' . $name;
            $answer['error'] = is_readable($from) ? lang('The file could not be written. Check that the disk is not full.') : lang('The file could not be opened.');
            return $answer;
        }

        $state['offset'] += $bytes;
    }

    $dump = $content . '/sql.sql';

    clearstatcache(true, $dump);

    $state['phase'] = 'load';
    $state['offset'] = 0;
    $state['size'] = (float) @filesize($dump);
    pg_restore_state_write($state);

    $answer['status'] = 'done';

    return $answer;
}


/**
 * Loads the dump for up to the state's step seconds, from where the last step
 * stopped.
 *
 * The caller holds the restore lock (pg_restore_lock()).
 *
 * @param array         $state     updated and written
 * @param callable|null $heartbeat called with the state about once a second
 * @return array status 'more', 'done' or 'error'; error and statement on
 *               error; recovered: the table a killed step made load again
 */
function pg_restore_step(array &$state, $heartbeat = null)
{
    $answer = array('status' => 'error', 'error' => '', 'statement' => '', 'recovered' => null);

    // The baseline is one file with no files/ or layouts/ beside it.
    $dump = pg_restore_is_baseline($state['folder']) ? pg_restore_dump_path($state['folder']) : pg_restore_content_path($state) . '/sql.sql';

    $handle = @fopen($dump, 'rb');

    if ($handle === false) {
        $answer['statement'] = pg_restore_is_baseline($state['folder']) ? 'includes/install/baseline.sql' : $state['folder'] . '/sql.sql';
        $answer['error'] = lang('The file could not be opened.');
        return $answer;
    }

    // A backup of the software that lost its end is known before the first
    // table is loaded.
    if (((int) $state['offset'] === 0) && pg_restore_dump_cut($dump)) {
        fclose($handle);
        $answer['error'] = pg_restore_cut_error($dump);
        return $answer;
    }

    if (!empty($state['running'])) {
        $answer['recovered'] = pg_restore_recover($state);
    }

    // This record says a step is at work. A step whose own end cannot be
    // recorded is then loaded again as a killed one is (pg_restore_recover()).
    $state['running'] = true;
    $state['steps']++;

    if (!pg_restore_state_write($state)) {
        fclose($handle);
        $answer['error'] = pg_restore_state_error();
        return $answer;
    }

    if (fseek($handle, (int) $state['offset']) !== 0) {
        fclose($handle);
        $answer['error'] = lang('The file could not be opened.');
        return $answer;
    }

    $session = pg_restore_session_save();

    // What the dump set before this step, in the order it was set.
    foreach ((array) $state['sets'] as $set) {
        @mysqli_query(db::$con, $set);
    }

    if (($state['lock'] !== '') && !@mysqli_query(db::$con, $state['lock'])) {
        fclose($handle);
        $answer['statement'] = $state['lock'];
        $answer['error'] = mysqli_error(db::$con);
        pg_restore_session_restore($session);
        return $answer;
    }

    $packet = @mysqli_query(db::$con, 'SELECT @@max_allowed_packet');
    $packet = $packet ? (int) mysqli_fetch_row($packet)[0] : 0;

    $deadline = microtime(true) + (int) $state['step_seconds'];
    $next_beat = microtime(true) + 1;
    $statement_offset = (int) $state['offset'];
    $query = '';
    $finished = true;

    while (($line = fgets($handle)) !== false) {

        $trimmed = trim($line);

        if (($trimmed === '') || (substr($trimmed, 0, 2) === '--') || (substr($trimmed, 0, 1) === '#')) {
            if ($query === '') {
                $statement_offset = ftell($handle);
                $state = pg_restore_dump_line($state, $trimmed);
            }
            continue;
        }

        $query .= $line;

        if (!preg_match('/;\s*$/', $line)) {
            continue;
        }

        $result = pg_restore_run_statement($state, $query, $statement_offset, $packet);

        if ($result !== true) {
            // Cut inside a text right behind a semicolon, the last line reads
            // as a finished statement: the server is the one to refuse it.
            $cut = !empty($result['syntax']) && (trim((string) stream_get_contents($handle, 4096)) === '');
            fclose($handle);
            @mysqli_query(db::$con, 'ROLLBACK');
            @mysqli_query(db::$con, 'UNLOCK TABLES');
            pg_restore_session_restore($session);
            $answer['statement'] = $cut ? '' : $result['statement'];
            $answer['error'] = $cut ? pg_restore_cut_error($dump) : $result['error'];
            return $answer;
        }

        $query = '';
        $state = pg_restore_dump_line($state, '');
        $state['statements']++;
        $state['offset'] = ftell($handle);
        $statement_offset = $state['offset'];

        $now = microtime(true);

        if (($heartbeat !== null) && ($now >= $next_beat)) {
            call_user_func($heartbeat, $state);
            $next_beat = $now + 1;
        }

        if ($now >= $deadline) {
            $finished = false;
            break;
        }
    }

    fclose($handle);

    // A transaction does not outlive the connection: what this step inserted
    // is committed now, and the next step opens its own.
    @mysqli_query(db::$con, 'COMMIT');

    if ($state['lock'] !== '') {
        @mysqli_query(db::$con, 'UNLOCK TABLES');
    }

    // Dumps written by mysqldump.php switch autocommit off for every table
    // and never back on; the rest of the request writes too.
    pg_restore_session_restore($session);

    if ($finished) {

        $end = pg_restore_dump_end($state, $query);

        if ($end === 'cut') {
            $answer['error'] = pg_restore_cut_error($dump);
            return $answer;
        }

        // The file has its two ends and lost something between them.
        if (!empty($state['dump_announced']) && (count($state['tables']) < (int) $state['dump_count'])) {
            $answer['error'] = lang(array('string' => 'The database file of the backup (sql.sql) says that it holds {var:1} tables, and only {var:2} were found in it. Copy the backup to this server again, or choose another one.', 'vars' => array((int) $state['dump_count'], count($state['tables']))));
            return $answer;
        }

        $state['dump_whole'] = ($end === 'whole');
        $state['phase'] = 'loaded';
        $state['lock'] = '';
    }

    $state['running'] = false;
    pg_restore_state_write($state);

    $answer['status'] = $finished ? 'done' : 'more';

    return $answer;
}


/**
 * Takes the restore's lock for this database, waiting for it up to $wait
 * seconds (0: not at all).
 *
 * @param string $database
 * @param int    $wait
 * @return bool
 */
function pg_restore_lock($database, $wait = 0)
{
    $result = db_q("SELECT GET_LOCK(?, ?)", array('pg_restore_' . md5($database), (string) max(0, (int) $wait)));

    if (!$result) {
        return false;
    }

    $row = mysqli_fetch_row($result);

    return ($row && ((string) $row[0] === '1'));
}


/**
 * Whether the dump of a backup the software wrote has lost its end: its note
 * announces the closing line (pg_backup_dump_closing()) and the line is not
 * there. Older versions announce nothing, but every one of them writes with
 * the same library, which opens a dump with its name and writes
 * "-- Dump completed" after everything else: the first without the second is
 * a file that was not written or copied to its end either. Reads the two ends
 * of the file only, so it can be asked before anything is loaded.
 *
 * @param string $path sql.sql
 * @return bool false also for another program's dump, whose end says nothing
 */
function pg_restore_dump_cut($path)
{
    $handle = @fopen($path, 'rb');

    if ($handle === false) {
        return false;
    }

    $head = (string) fread($handle, 4096);
    $size = (int) @filesize($path);

    fseek($handle, max(0, $size - 65536));

    $tail = (string) stream_get_contents($handle);

    fclose($handle);

    if (preg_match('/^-- This file ends with a line that says how many tables/m', $head) === 1) {
        return (preg_match('/^-- Pinegrap database backup ends: \d+ tables\s*\z/m', $tail) !== 1);
    }

    return (preg_match('/^-- mysqldump-php\s/m', $head) === 1) && (preg_match('/^-- Dump completed/m', $tail) !== 1);
}


/**
 * Why the list of backups does not offer a folder.
 *
 * @param string $path the backup's folder
 * @return string
 */
function pg_restore_folder_problem($path)
{
    if (!is_file($path . '/sql.sql')) {
        return lang('no database file');
    }

    if (!pg_backup_folder_complete($path)) {
        return lang('the backup was not finished');
    }

    return pg_restore_dump_cut($path . '/sql.sql') ? pg_restore_cut_error($path . '/sql.sql') : '';
}


/**
 * What the screen says about a dump that was cut off: what is wrong, and
 * what to do.
 *
 * @param string $path sql.sql
 * @return string
 */
function pg_restore_cut_error($path)
{
    clearstatcache(true, $path);

    return lang(array('string' => 'The database file of the backup (sql.sql) is cut off: its end is missing, so tables and rows are missing too. Copy the backup to this server again and compare the size of sql.sql with the original before you restore it. The file here has {var:1} bytes.', 'vars' => array(number_format((float) @filesize($path), 0, '.', ' '))));
}


/**
 * Follows a dump's headings and last lines while it is loaded. The backup an
 * update takes joins one dump a table, each with its own heading and last
 * line, so the end of the file is judged by the last of them.
 *
 * No database access.
 *
 * @param array  $state
 * @param string $line a comment line between two statements, trimmed; '' for
 *                     a statement that has run
 * @return array
 */
function pg_restore_dump_line(array $state, $line)
{
    if ($line === '') {
        $state['dump_ended'] = false;
        $state['dump_count'] = -1;
    } elseif (preg_match('/^-- Pinegrap database backup ends: (\d+) tables$/', $line, $matches) === 1) {
        $state['dump_count'] = (int) $matches[1];
    } elseif (strpos($line, '-- This file ends with a line that says how many tables') === 0) {
        $state['dump_announced'] = true;
    } elseif (strpos($line, '-- mysqldump-php ') === 0) {
        $state['dump_open'] = true;
        $state['dump_ended'] = false;
        $state['dump_parts'] = (isset($state['dump_parts']) ? (int) $state['dump_parts'] : 0) + 1;
        $state['dump_part_tables'] = 0;
    } elseif (strpos($line, '-- Pinegrap database backup') === 0) {
        $state['dump_note'] = true;
    } elseif (strpos($line, '-- Dump completed') === 0) {
        $state['dump_open'] = false;
        $state['dump_ended'] = true;
    }

    return $state;
}


/**
 * What the end of a dump says once all of it has been read.
 *
 * No database access.
 *
 * @param array  $state pg_restore_dump_line()
 * @param string $rest  what was read after the last complete statement
 * @return string 'cut' (the last statement is not finished, or a last line
 *                the start of the file promises is missing), 'whole' (it is
 *                there) or 'unknown'
 */
function pg_restore_dump_end(array $state, $rest)
{
    if (trim($rest) !== '') {

        $classified = pg_restore_classify($rest);

        if ($classified['kind'] !== 'skip') {
            return 'cut';
        }
    }

    if (!empty($state['dump_announced'])) {
        return (isset($state['dump_count']) && ((int) $state['dump_count'] >= 0)) ? 'whole' : 'cut';
    }

    if (!empty($state['dump_open'])) {
        return 'cut';
    }

    // The joined dump of an update ends with a part of its own that has no
    // table. Ending with a table's part, it may have lost the ones behind it.
    if (!empty($state['dump_note']) && isset($state['dump_parts']) && ((int) $state['dump_parts'] > 1) && !empty($state['dump_part_tables'])) {
        return 'unknown';
    }

    return !empty($state['dump_ended']) ? 'whole' : 'unknown';
}


/**
 * The tables without which no page of the site and no screen of the panel
 * opens: init.php, the menus, the page's style and its regions read them.
 * Found by taking the tables away one at a time. Every version since 2017 has
 * them, and no upgrade makes them.
 *
 * @return array
 */
function pg_restore_core_tables()
{
    return array('config', 'user', 'page', 'folder', 'style', 'files', 'pregion', 'cregion', 'auto_dialogs', 'countries', 'currencies');
}


/**
 * Why the loaded tables are not a site's, or '' when they are: a restore
 * never puts tables in place that the software cannot start from, whatever is
 * known about the end of the dump.
 *
 * No database access.
 *
 * @param array $loaded the tables the backup brought
 * @param bool  $settings whether the loaded config table has its row
 * @return string names every table that is missing
 */
function pg_restore_core_error(array $loaded, $settings = true)
{
    $missing = array_values(array_diff(pg_restore_core_tables(), $loaded));

    if (!$settings && !in_array('config', $missing, true)) {
        array_unshift($missing, 'config');
    }

    return $missing
        ? lang(array('string' => 'The backup does not bring what a site needs to start. Missing or empty: {var:1}. Copy the backup to this server again, or choose another one.', 'vars' => array(implode(', ', $missing))))
        : '';
}


/**
 * What is still missing once the loaded tables are in place, or '' when the
 * database holds all of them: the restore is called complete only then. What
 * the person agreed to lose is not missing (pg_restore_fill_missing()).
 *
 * No database access.
 *
 * @param array $state   phase 'swapped'
 * @param array $present the tables of the database
 * @return string
 */
function pg_restore_count_error(array $state, array $present)
{
    $expected = isset($state['swapped_tables']) ? (array) $state['swapped_tables'] : array();
    $missing = array_values(array_diff($expected, $present));
    $short = !empty($state['dump_announced']) && (count($expected) < (int) $state['dump_count']);

    if (!$missing && !$short) {
        return '';
    }

    return lang(array('string' => 'The restore is not complete: the backup holds {var:1} tables, and the database has {var:2} of them. Restore the backup again.', 'vars' => array(max(count($expected), $short ? (int) $state['dump_count'] : 0), count($expected) - count($missing))));
}


/**
 * The tables the versions after $version create, read from their migration
 * files. A backup of that version rightly lacks them, and the upgrade that
 * follows the restore makes them.
 *
 * No database access.
 *
 * @param string $version the version the backup was taken with
 * @return array table names
 */
function pg_restore_newer_tables($version)
{
    $texts = array();

    foreach ((array) glob(PG_FUNCTIONS_DIR . '/includes/migrations/*.php') as $path) {

        $name = basename((string) $path, '.php');

        if (preg_match('/^\d/', $name) === 1) {
            $texts[] = array($name, (string) @file_get_contents($path));
        } elseif ($name === 'legacy') {
            // One file for every version before 2024, a function each.
            $parts = preg_split('/^function upgrade_to_(\w+)\(/m', (string) @file_get_contents($path), -1, PREG_SPLIT_DELIM_CAPTURE);

            for ($i = 1; $i < count($parts); $i += 2) {
                $texts[] = array(str_replace('_', '.', $parts[$i]), $parts[$i + 1]);
            }
        }
    }

    $tables = array();

    foreach ($texts as $text) {

        if (!pg_restore_version_newer($text[0], $version)) {
            continue;
        }

        preg_match_all('/CREATE TABLE(?:\s+IF NOT EXISTS)?\s+`?(\w+)|install_create_table\(\s*\'(\w+)\'|install_rename_table\(\s*\'\w+\',\s*\'(\w+)\'/', $text[1], $matches);

        $tables = array_merge($tables, $matches[1], $matches[2], $matches[3]);
    }

    return array_values(array_unique(array_filter($tables)));
}


/**
 * The rows of a table, counted up to 100,001: the biggest tables of a site
 * would take minutes to count, and the screen only says how much is at stake.
 *
 * @param string $table
 * @return int 0 also when the table cannot be read
 */
function pg_restore_count_rows($table)
{
    $result = @mysqli_query(db::$con, 'SELECT COUNT(*) FROM (SELECT 1 FROM `' . str_replace('`', '``', $table) . '` LIMIT 100001) AS counted');

    $row = $result ? mysqli_fetch_row($result) : null;

    return $row ? (int) $row[0] : 0;
}


/**
 * The files the site has and the backup names in its database, but does not
 * bring in its folder: a folder that was only partly copied. The restore
 * would delete them. A file that was cut short is found by the backup's list
 * of names and sizes, when it has one (pg_backup_file_list_damage()).
 *
 * No database access.
 *
 * @param array  $names  the names the backup's database holds
 * @param string $source the backup's folder
 * @param string $target the site's folder
 * @return array names; empty when the backup has no such folder, as the
 *               site's files are kept then
 */
function pg_restore_files_missing(array $names, $source, $target)
{
    $missing = array();

    if (!is_dir($source)) {
        return $missing;
    }

    foreach ($names as $name) {
        $name = (string) $name;

        if (($name !== '') && (strpbrk($name, "/\\\0") === false) && is_file($target . '/' . $name) && !is_file($source . '/' . $name)) {
            $missing[] = $name;
        }
    }

    return $missing;
}


/**
 * The first column of a query over the loaded tables; empty when an older
 * backup does not have the table or the column.
 *
 * @param string $sql
 * @return array
 */
function pg_restore_loaded_column($sql)
{
    $values = array();
    $result = @mysqli_query(db::$con, $sql);

    while ($result && ($row = mysqli_fetch_row($result))) {
        $values[] = (string) $row[0];
    }

    return $values;
}


/**
 * What the person has to see before the loaded tables replace the site's:
 * null when nothing has to be asked, as for every whole backup of the
 * software. Asked when the end of the dump could not be known, when the
 * backup's folder lacks files its own database names, and when files are
 * shorter than the backup's list says, are missing, or the list is cut.
 *
 * @param array  $state         phase 'loaded'
 * @param array  $system_tables every table the software creates
 * @param mixed  $accepted      the id of the restore the person went on with
 * @param string $files_path    the site's files
 * @param string $layouts_path  the site's layouts
 * @return array|null folder, bytes (of sql.sql), whole, version, lost and
 *               newer (table => rows of the site's tables the backup lacks:
 *               the ones it should have, and the ones a later version made),
 *               last (table, rows in the backup and on the site), files,
 *               damage (pg_backup_file_list_damage()) and site (whether the
 *               database holds a site)
 */
function pg_restore_report(array &$state, array $system_tables, $accepted, $files_path, $layouts_path)
{
    if (is_string($accepted) && ($accepted !== '') && ($accepted === $state['id'])) {
        $state['accepted'] = true;
    }

    if (($state['phase'] !== 'loaded') || pg_restore_is_baseline($state['folder'])) {
        return null;
    }

    $content = pg_restore_content_path($state);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup_file_list.php');

    // Kept with the restore: once the files are placed, neither side is as it was.
    $state['damage'] = pg_backup_file_list_damage($content, array('files' => $files_path, 'layouts' => $layouts_path));

    if (!empty($state['accepted'])) {
        return null;
    }

    $live = pg_restore_tables('');
    $site = (bool) array_intersect(array('config', 'user', 'page'), $live);

    // An empty database has nothing to lose.
    if (!$site && ($state['damage'] === null)) {
        return null;
    }

    $new = pg_restore_prefix_new();
    $loaded = pg_restore_tables($new);

    // The swap refuses these, or only has its last part left to do.
    if (pg_restore_core_error($loaded, pg_restore_count_rows($new . 'config') > 0) !== '') {
        return null;
    }

    // What the list names stays on the site; only the rest would be deleted.
    $files = !$site ? array() : array_merge(
        array_diff(pg_restore_files_missing(pg_restore_loaded_column('SELECT name FROM `' . $new . 'files`'), $content . '/files', $files_path), pg_backup_file_list_kept($state['damage'], 'files')),
        array_diff(pg_restore_files_missing(pg_restore_loaded_column("SELECT CONCAT(page_id, '.php') FROM `" . $new . 'page` WHERE layout_modified = 1'), $content . '/layouts', $layouts_path), pg_backup_file_list_kept($state['damage'], 'layouts'))
    );

    if (!empty($state['dump_whole']) && !$files && ($state['damage'] === null)) {
        return null;
    }

    $report = array(
        'folder' => $state['folder'],
        'bytes' => (float) @filesize($content . '/sql.sql'),
        'whole' => !empty($state['dump_whole']) || !$site,
        'version' => (string) pg_restore_loaded_version(),
        'lost' => array(),
        'newer' => array(),
        'last' => null,
        'files' => $files,
        'damage' => $state['damage'],
        'site' => $site,
    );

    if ($report['whole']) {
        return $report;
    }

    $missing = pg_restore_missing_tables($live, $loaded, $system_tables, $report['version']);

    foreach ($missing as $kind => $tables) {
        foreach ($tables as $table) {
            $report[$kind][$table] = pg_restore_count_rows($table);
        }
        arsort($report[$kind]);
    }

    if ($state['tables']) {
        $table = end($state['tables']);
        $report['last'] = array('table' => $table, 'rows' => pg_restore_count_rows($new . $table), 'site' => in_array($table, $live, true) ? pg_restore_count_rows($table) : 0);
    }

    return $report;
}


/**
 * The software's tables the site has and the backup does not.
 *
 * No database access.
 *
 * @param array  $live          the site's tables
 * @param array  $loaded        the backup's tables
 * @param array  $system_tables every table the software creates
 * @param string $version       the version the backup was taken with
 * @return array lost (tables that version already had) and newer
 */
function pg_restore_missing_tables(array $live, array $loaded, array $system_tables, $version)
{
    $missing = array_values(array_diff(array_intersect($system_tables, $live), $loaded));
    $newer = $missing ? pg_restore_newer_tables($version) : array();

    return array(
        'lost' => array_values(array_diff($missing, $newer)),
        'newer' => array_values(array_intersect($missing, $newer)),
    );
}


/**
 * Makes the tables an accepted backup lacks, empty and in the site's own
 * form, among the loaded ones. No upgrade creates a table of the backup's
 * own version, and the site answers "Query failed" without it. The tables of
 * later versions are left to the upgrade, which also fills them.
 *
 * @param array $state         'fill_error' says why a table could not be made;
 *                             pg_restore_swap() then leaves the site as it is
 * @param array $system_tables every table the software creates
 * @return int tables made
 */
function pg_restore_fill_missing(array &$state, array $system_tables)
{
    $state['fill_error'] = '';

    if (($state['phase'] !== 'loaded') || empty($state['accepted']) || !empty($state['dump_whole'])) {
        return 0;
    }

    $made = 0;
    $new = pg_restore_prefix_new();
    $loaded = pg_restore_tables($new);

    // Nothing loaded: the rename went through and was not recorded.
    $missing = $loaded ? pg_restore_missing_tables(pg_restore_tables(''), $loaded, $system_tables, (string) pg_restore_loaded_version()) : array('lost' => array());

    foreach ($missing['lost'] as $table) {
        $quoted = str_replace('`', '``', $table);

        if (@mysqli_query(db::$con, 'CREATE TABLE IF NOT EXISTS `' . $new . $quoted . '` LIKE `' . $quoted . '`')) {
            $made++;
        } else {
            $state['fill_error'] = $table . ': ' . mysqli_error(db::$con);
        }
    }

    return $made;
}


/**
 * Whether the database lacks a table the installation screen reads before a
 * backup can be chosen. Without the table of users nobody can sign in, and
 * the screen asks for the database's own password instead.
 *
 * @param string $table
 * @return bool false also when the database cannot answer
 */
function pg_restore_table_missing($table)
{
    if (empty(db::$con)) {
        return false;
    }

    $result = db_q('SHOW TABLES LIKE ?', array((string) $table));

    return $result && (mysqli_num_rows($result) === 0);
}


/**
 * Whether what was typed is the database user and password data/config.php
 * holds, which only the owner of the server can read. An empty password
 * proves nothing and never opens the screen.
 *
 * No database access.
 *
 * @param mixed  $username
 * @param mixed  $password
 * @param string $config_username
 * @param string $config_password
 * @return bool
 */
function pg_restore_owner_proved($username, $password, $config_username, $config_password)
{
    if (!is_string($username) || !is_string($password) || ((string) $config_username === '') || ((string) $config_password === '')) {
        return false;
    }

    $name = hash_equals((string) $config_username, $username);

    return hash_equals((string) $config_password, $password) && $name;
}


/**
 * Puts the loaded tables in place of the site's in one RENAME TABLE. The
 * tables they replace, and the software's tables the backup does not have
 * (the upgrade that follows creates those again), move aside to pgr_old_ in
 * the same statement; pg_restore_drop_prefixed() drops them. The site is
 * closed before it (pg_restore_hold_site()) and stays so until its files are
 * in place too; a rename that fails opens it again.
 *
 * @param array $state         set to 'swapped' once the rename is through
 * @param array $system_tables every table the software creates
 * @return array ok, error, retry (the rename failed and can be tried again),
 *               tables (loaded)
 */
function pg_restore_swap(array &$state, array $system_tables)
{
    $answer = array('ok' => false, 'error' => '', 'retry' => false, 'tables' => 0);

    $new = pg_restore_prefix_new();
    $old = pg_restore_prefix_old();

    if ($state['phase'] === 'loaded') {

        $loaded = pg_restore_tables($new);

        // The rename went through and could not be recorded afterwards: the
        // tables the record names are in place, and only the rest is left.
        $renamed = !$loaded && !empty($state['swap_tables']);

        if ($renamed) {
            $loaded = (array) $state['swap_tables'];
        }

        // Without these tables neither the site nor the installation screen
        // would start.
        $answer['error'] = pg_restore_core_error($loaded, $renamed || (pg_restore_count_rows($new . 'config') > 0));

        if ($answer['error'] !== '') {
            return $answer;
        }

        if (!empty($state['fill_error'])) {
            $answer['error'] = $state['fill_error'];
            $answer['retry'] = true;
            return $answer;
        }

        $live = array();

        $result = mysqli_query(db::$con, 'SHOW TABLES');

        while ($result && ($row = mysqli_fetch_row($result))) {
            $live[$row[0]] = true;
        }

        if (!$renamed) {

            $state['swap_tables'] = $loaded;

            if (!pg_restore_state_write($state)) {
                $answer['error'] = pg_restore_state_error();
                $answer['retry'] = true;
                return $answer;
            }

            pg_restore_drop_prefixed(array($old));

            $renames = array();

            foreach ($system_tables as $table) {
                if (isset($live[$table]) && !in_array($table, $loaded, true)) {
                    $renames[] = '`' . str_replace('`', '``', $table) . '` TO `' . str_replace('`', '``', $old . $table) . '`';
                }
            }

            foreach ($loaded as $table) {
                $quoted = str_replace('`', '``', $table);

                if (isset($live[$table])) {
                    $renames[] = '`' . $quoted . '` TO `' . str_replace('`', '``', $old . $table) . '`';
                }

                $renames[] = '`' . str_replace('`', '``', $new . $table) . '` TO `' . $quoted . '`';
            }

            // The rename waits for every query of the site that holds one of
            // these tables; a query that does not let go stops it with an error
            // instead of leaving the site waiting behind it.
            @mysqli_query(db::$con, 'SET SESSION lock_wait_timeout = 60');

            // RENAME TABLE renames all of them or none, so a failure leaves the
            // site as it was and the loaded tables ready for another try.
            $held = pg_restore_holds_site();

            if (empty($state['fresh']) && !pg_restore_hold_site($state['id'])) {
                $answer['error'] = pg_restore_state_error();
                $answer['retry'] = true;
                return $answer;
            }

            if (!mysqli_query(db::$con, 'RENAME TABLE ' . implode(', ', $renames))) {
                $answer['error'] = mysqli_error(db::$con);
                $answer['retry'] = true;

                if (!$held) {
                    pg_restore_release_site();
                }

                return $answer;
            }
        }

        $state['phase'] = 'swapped';
        $state['swapped_tables'] = $loaded;
        unset($state['swap_tables']);
        pg_restore_state_write($state);
    }

    $answer['ok'] = true;
    $answer['tables'] = isset($state['swapped_tables']) ? count($state['swapped_tables']) : 0;

    return $answer;
}


/**
 * How long a request that continues an installation waits for the restore's
 * lock, in seconds: the request before it, cut off for the browser by the
 * web server, may still be at work (PHP goes on with it), and the wait stays
 * well inside the time a web server gives a request.
 *
 * @return int
 */
function pg_restore_continuation_wait()
{
    return 20;
}


/**
 * What an installation request does once it has asked for the restore's
 * lock. Pure.
 *
 * @param bool $continued   it was posted to continue the recorded installation
 * @param bool $locked      it holds the lock
 * @param bool $matches_now the state read again under the lock is still that
 *                          installation's
 * @return string 'go'; 'busy' (another window restores into this database);
 *                'again' (a continuation found the request before it still at
 *                work: the screen posts once more); 'ended' (that request
 *                ended the installation while this one waited: no new
 *                installation is started over it)
 */
function pg_restore_continuation_step($continued, $locked, $matches_now)
{
    if (!$locked) {
        return $continued ? 'again' : 'busy';
    }

    return ($continued && !$matches_now) ? 'ended' : 'go';
}


/**
 * Whether the installer's lock turned away a post that continues an
 * installation (the form with the id of an installation or restore, no other
 * action of the screen): the session that held the id is gone, or the window
 * is over. That post runs in the screen's hidden frame, where the lock
 * screen would be read as a cut request and posted again. Pure.
 *
 * @param array $post
 * @param bool  $locked the installer's lock holds for this request
 * @return bool
 */
function pg_restore_continuation_refused(array $post, $locked)
{
    if (!$locked || !isset($post['submit'], $post['restore_id']) || isset($post['install_action'])) {
        return false;
    }

    return is_string($post['restore_id']) && (preg_match('/^[a-f0-9]{16}$/', $post['restore_id']) === 1);
}
