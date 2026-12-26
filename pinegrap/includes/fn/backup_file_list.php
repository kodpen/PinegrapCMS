<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The list of names and sizes in a folder backup. A folder is copied from
 * server to server file by file, and a copy that was cut short looks like a
 * whole one: nothing else in the folder says how many files there were and
 * how long each was. Loaded by the end of a folder backup and by the restore
 * (require_once), not by functions.php.
 *
 *     Pinegrap backup file list 1
 *     1000 files/a.jpg
 *     420 layouts/12.php
 *     End of list: 2 files
 *
 * The number in the first line is the version of the format. The last line
 * holds the count, so a list that was cut short itself is known as such.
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
 * Writes the list of a folder backup, after everything else in it.
 *
 * @param string $folder the backup folder
 * @return bool false when a folder could not be read or the list did not fit;
 *              no half of it is left then
 */
function pg_backup_file_list_write($folder)
{
    $lines = '';
    $count = 0;

    foreach (array('files', 'layouts') as $sub) {

        if (!is_dir($folder . '/' . $sub)) {
            continue;
        }

        $names = pg_restore_folder_names($folder . '/' . $sub);

        if ($names === null) {
            return false;
        }

        foreach ($names as $name) {
            clearstatcache(true, $folder . '/' . $sub . '/' . $name);

            $size = @filesize($folder . '/' . $sub . '/' . $name);

            if ($size === false) {
                return false;
            }

            // A line end in a name would break the list.
            $lines .= sprintf('%.0f', $size) . ' ' . $sub . '/' . str_replace(array('%', "\r", "\n"), array('%25', '%0D', '%0A'), $name) . "\n";
            $count++;
        }
    }

    $text = "Pinegrap backup file list 1\n" . $lines . 'End of list: ' . $count . " files\n";
    $path = $folder . '/' . PG_BACKUP_FILE_LIST;

    if (@file_put_contents($path, $text) === strlen($text)) {
        return true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup_full_disk.php');
    pg_backup_full_disk_look($folder);
    @unlink($path);

    return false;
}


/**
 * The list in a backup folder.
 *
 * Line ends of either kind are read: a copy in text mode changes them. A line
 * without its end is not taken, its name or size may be half of one.
 *
 * @param string $folder
 * @return array|null null for a backup without a list, or with one of a later
 *                    format; else whole (false when the list itself was cut)
 *                    and files (folder/name => size)
 */
function pg_backup_file_list_read($folder)
{
    $path = $folder . '/' . PG_BACKUP_FILE_LIST;

    if (!is_file($path)) {
        return null;
    }

    $list = array('whole' => false, 'files' => array());
    $handle = @fopen($path, 'rb');

    if ($handle === false) {
        return $list;
    }

    $first = rtrim((string) fgets($handle), "\r\n");

    if (preg_match('/^Pinegrap backup file list (\d+)$/', $first, $match) === 1) {
        if ($match[1] !== '1') {
            fclose($handle);
            return null;
        }

        while (($line = fgets($handle)) !== false) {

            if (substr($line, -1) !== "\n") {
                break;
            }

            $line = rtrim($line, "\r\n");

            if (preg_match('/^End of list: (\d+) files$/', $line, $match) === 1) {
                $list['whole'] = ((int) $match[1] === count($list['files']));
                break;
            }

            if (preg_match('/^(\d+) (files|layouts)\/([^\/]+)$/', $line, $match) === 1) {
                $list['files'][$match[2] . '/' . str_replace(array('%0D', '%0A', '%25'), array("\r", "\n", '%'), $match[3])] = (float) $match[1];
            }
        }
    }

    fclose($handle);

    return $list;
}


/**
 * What a backup folder lacks of what its list names.
 *
 * @param string $folder  the folder with the list, files/ and layouts/
 * @param array  $targets folder => the site's folder
 * @return array|null null when nothing is wrong or the backup has no list;
 *                    else cut (whether the list itself is cut) and files:
 *                    folder/name, URL-encoded as a name need not be UTF-8,
 *                    => array(short: in the backup but cut short,
 *                             kept: the site has a file of that name)
 */
function pg_backup_file_list_damage($folder, array $targets)
{
    $list = pg_backup_file_list_read($folder);

    if ($list === null) {
        return null;
    }

    $files = array();

    foreach ($list['files'] as $name => $size) {

        $name = (string) $name;

        list($sub, $file) = explode('/', $name, 2);

        clearstatcache(true, $folder . '/' . $name);

        $there = is_file($folder . '/' . $name);

        if ($there && ((float) @filesize($folder . '/' . $name) >= $size)) {
            continue;
        }

        $files[rawurlencode($name)] = array('short' => $there, 'kept' => isset($targets[$sub]) && is_file($targets[$sub] . '/' . $file));
    }

    return (!$files && $list['whole']) ? null : array('cut' => !$list['whole'], 'files' => $files);
}


/**
 * The files of one folder the site keeps, as the backup's are cut short or
 * missing: for pg_restore_place_folder().
 *
 * @param array|null $damage pg_backup_file_list_damage()
 * @param string     $folder files or layouts
 * @return array names
 */
function pg_backup_file_list_kept($damage, $folder)
{
    $names = array();

    foreach (isset($damage['files']) ? $damage['files'] : array() as $name => $info) {

        list($sub, $file) = explode('/', rawurldecode($name), 2);

        if (($sub === $folder) && $info['kept']) {
            $names[] = $file;
        }
    }

    return $names;
}


/**
 * What was done with the files that did not come whole, for the question
 * before the restore and for its steps and result.
 *
 * @param array|null $damage pg_backup_file_list_damage()
 * @param bool       $done   false before the restore, true after it
 * @return array array(label, names) for each kind there is, plain text
 */
function pg_backup_file_list_lines($damage, $done)
{
    if ($damage === null) {
        return array();
    }

    $lines = array();
    $groups = array('kept' => array(), 'put' => array(), 'gone' => array());
    $package = array();

    foreach ($damage['files'] as $name => $info) {

        $name = rawurldecode($name);

        if (basename($name) === '.htaccess') {
            $package[] = $name;
        }

        $groups[$info['kept'] ? 'kept' : ($info['short'] ? 'put' : 'gone')][] = $name . ($info['short'] ? '' : ' (' . lang('missing') . ')');
    }

    if ($damage['cut']) {
        $lines[] = array(lang('The list of the backup\'s files is cut off, so not all of its files could be checked'), array());
    }

    $labels = array(
        'kept' => $done ? lang('Kept the site\'s own files: the backup\'s are cut short or missing') : lang('The site has these files, and keeps its own:'),
        'put'  => $done ? lang('Put in files that are cut short: the site had none of these names') : lang('The site does not have these. They are put in as they are, cut short:'),
        'gone' => $done ? lang('Files that are missing from the backup and from the site') : lang('Neither the backup nor the site has these:'),
    );

    foreach ($labels as $kind => $label) {
        if ($groups[$kind]) {
            $lines[] = array($label, $groups[$kind]);
        }
    }

    if ($done && $package) {
        $lines[] = array(lang('Files of the software itself: Repair Software brings the right ones'), $package);
    }

    return $lines;
}


/**
 * File names for a sentence: valid UTF-8, the first ones and how many more.
 *
 * @param array $names
 * @param int   $limit
 * @return string plain text
 */
function pg_backup_file_list_names(array $names, $limit)
{
    $text = implode(', ', array_slice($names, 0, $limit));
    $text = function_exists('mb_convert_encoding') ? mb_convert_encoding($text, 'UTF-8', 'UTF-8') : $text;
    $more = count($names) - $limit;

    return ($more > 0) ? lang(array('string' => '{var:1} and {var:2} more', 'vars' => array($text, $more))) : $text;
}
