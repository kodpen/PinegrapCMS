<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The folders the File Manager does not show a person: a folder of a
 * Workspace channel or note is shown to whoever may open its files, whatever
 * their rank. The answer is pg_file_open()'s, asked of a file that would lie
 * in the folder, so there is no second rule here.
 *
 *   pg_folder_hidden($id, $person)       one folder, asked by its number
 *   pg_folders_hidden_ids($person)       all of them, for a list or a query
 *   pg_folders_hidden_sql($col, $person) the same as a condition
 *
 * A folder below one of these is out of sight with it. The folder of a
 * deleted note or conversation and what lies in the Recycle Bin are listed as
 * they were: they have rules of their own (pg_folders_right_refused_ids()).
 *
 * Loaded where a folder is asked about (check_edit_access(), the File
 * Manager, the API's and the assistant's folder reads), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_open.php');

// What was read for these questions: rooms (folder id => true) and refused
// (person => folder id => true). Read again after PG_FOLDER_RIGHTS_SECONDS
// and after ws_person_ask_again(), as the folder rights are.
function &pg_folders_hidden_kept()
{
    static $kept = array('rooms' => null, 'refused' => array(), 'read' => 0, 'asks' => 0);

    $now = microtime(true);
    $asks = (int) ($GLOBALS['ws_person_asks'] ?? 0);

    if ((abs($now - $kept['read']) >= PG_FOLDER_RIGHTS_SECONDS) || ($kept['asks'] !== $asks)) {
        $kept = array('rooms' => null, 'refused' => array(), 'read' => $now, 'asks' => $asks);
    }

    return $kept;
}

/**
 * The folders the Workspace's channels and notes keep their files in.
 *
 * @return array folder id => true
 */
function pg_folder_rooms()
{
    $kept = &pg_folders_hidden_kept();

    if ($kept['rooms'] === null) {
        $kept['rooms'] = array();

        foreach (array('ws_channels', 'ws_notes') as $table) {
            $rows = pg_file_open_rows("SELECT folder_id FROM " . $table . " WHERE folder_id > 0");

            foreach ($rows ? $rows : array() as $row) {
                $kept['rooms'][(int) $row['folder_id']] = true;
            }
        }
    }

    return $kept['rooms'];
}

/**
 * The channels' and notes' folders whose files this person may not open.
 * What the database knows of the person is read once for all of them.
 *
 * @param array|null $person null: the request's own; else id
 * @return array folder id => true
 */
function pg_folder_rooms_refused($person = null)
{
    $rooms = pg_folder_rooms();

    // No room, or nobody to ask about: a request without a signed-in person
    // reaches no folder screen.
    if (!$rooms || (($person === null) && !defined('USER_ID'))) {
        return array();
    }

    $id = ($person === null) ? (int) USER_ID : (int) ($person['id'] ?? 0);
    $kept = &pg_folders_hidden_kept();
    $key = $id . (($person === null) ? ' session' : '') . (empty($GLOBALS['ws_request_carried']) ? '' : ' carried')
        . ' ' . implode(',', array_keys(array_filter((array) ($_SESSION['software']['ws_audit'] ?? array()))));

    if (isset($kept['refused'][$key])) {
        return $kept['refused'][$key];
    }

    $refused = array();
    $files = array();

    foreach (array_keys($rooms) as $folder_id) {
        // No file has a number below zero, so none's own record answers.
        $files[] = array('id' => -$folder_id, 'name' => '', 'folder_id' => $folder_id, 'attachment' => 0, 'copy' => false);
    }

    $memo = null;

    foreach (array_chunk($files, 500) as $some) {
        $ask = pg_file_open_ask($some, $person);

        if ($memo === null) {
            pg_file_open_person_ahead($ask);
        } else {
            $ask->memo = $memo;
        }

        $viewer = pg_file_open_viewer($ask);

        foreach ($some as $file) {
            // A basic user meets only the folders they may edit.
            if (($viewer['role'] >= 3) && !pg_file_open_can_edit($ask, $file['folder_id'])) {
                continue;
            }

            $answer = pg_file_open_answer($file, $ask);

            if (!$answer['open'] && !in_array($answer['reason'], array('left', 'bin'), true)) {
                $refused[$file['folder_id']] = true;
            }
        }

        $memo = $ask->memo;
    }

    return $kept['refused'][$key] = $refused;
}

/**
 * Whether the File Manager keeps a folder from this person: the channel's or
 * the note's folder nearest on the way up, itself included, decides.
 *
 * @param int        $folder_id
 * @param array|null $person
 * @return bool
 */
function pg_folder_hidden($folder_id, $person = null)
{
    $rooms = pg_folder_rooms();
    $current = (int) $folder_id;
    $seen = array();

    while ($rooms && ($current > 0) && !isset($seen[$current])) {
        if (isset($rooms[$current])) {
            return isset(pg_folder_rooms_refused($person)[$current]);
        }

        $seen[$current] = true;
        $current = (int) pg_folder_rights_parent($current);
    }

    return false;
}

/**
 * Every folder pg_folder_hidden() answers yes for.
 *
 * @param array|null $person
 * @return int[]
 */
function pg_folders_hidden_ids($person = null)
{
    $refused = pg_folder_rooms_refused($person);

    return $refused ? pg_folders_hidden_below(pg_folder_access_tree()['rows'], pg_folder_rooms(), $refused) : array();
}

/**
 * The refused rooms' folders and what lies below them, down to a room of its
 * own. Pure.
 *
 * @param array $rows    folder id => folder_parent
 * @param array $rooms   folder id => true
 * @param array $refused folder id => true
 * @return int[]
 */
function pg_folders_hidden_below($rows, $rooms, $refused)
{
    $below = array();

    foreach ($rows as $id => $row) {
        $below[(int) $row['folder_parent']][] = (int) $id;
    }

    $hidden = array_fill_keys(array_keys($refused), true);
    $next = array_keys($refused);

    while ($next) {
        foreach ($below[array_pop($next)] ?? array() as $id) {
            if (!isset($rooms[$id]) && !isset($hidden[$id])) {
                $hidden[$id] = true;
                $next[] = $id;
            }
        }
    }

    return array_keys($hidden);
}

/**
 * A condition that leaves those folders out: '' when there are none.
 *
 * @param string     $column the folder id's column, written in the code
 * @param array|null $person
 * @return string " AND <column> NOT IN (…)"
 */
function pg_folders_hidden_sql($column, $person = null)
{
    $ids = pg_folders_hidden_ids($person);

    return $ids ? ' AND ' . $column . ' NOT IN (' . implode(',', $ids) . ')' : '';
}
