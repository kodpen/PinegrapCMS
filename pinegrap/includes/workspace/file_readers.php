<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - which files of the site a reader opens by their number: a tag,
 * a record an assistant or an application reads, a proposed change, its card
 * and its undo. pg_file_open() (includes/fn/file_open.php) is the one answer
 * and nothing here decides beside it; an answer that others read as well is
 * given the files of the place it is written in.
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

/**
 * The files of these a reader opens.
 *
 * @param array   $viewer id (0 or none for a guest), answers_in, both
 * @param array[] $rows   files rows: id, name, folder, attachment
 * @return array file id => true
 */
function ws_files_opened($viewer, $rows)
{
    $answers = pg_files_open($rows, array('id' => (int) ($viewer['id'] ?? 0)));
    $rows = array_values(array_filter((array) $rows, function ($row) use ($answers) {
        return !empty($answers[(int) $row['id']]['open']);
    }));
    $opened = array_fill_keys(array_map('intval', array_column($rows, 'id')), true);
    $second = $viewer['both'] ?? null;
    $shared = ws_viewer_answers_others($viewer);

    if (!$opened || (!$second && !$shared)) {
        return $opened;
    }

    $places = pg_files_places($rows);
    $folders = array_column($rows, 'folder', 'id');
    $theirs = $second ? ws_files_opened($second['viewer'], $rows) : array();

    $told = array();

    foreach (array_keys($opened) as $id) {
        $place = $places[$id] ?? null;

        // Asked once a place, however many of its files are on the page. A
        // file in the bin has its folder there and its place where it was.
        $of = $folders[$id] . ' ' . ($place ? $place['channel'] . ' ' . $place['note'] : '');

        if ($shared && !isset($told[$of])) {
            $told[$of] = (!$place || ws_file_place_told($viewer, $place)) && ws_file_told_to_others($viewer, $folders[$id], $place);
        }

        if (($second && !isset($theirs[$id]) && (!$place || ($place['channel'] <= 0) || ($place['channel'] !== $second['channel'])))
            || ($shared && !$told[$of])) {
            unset($opened[$id]);
        }
    }

    return $opened;
}

/**
 * Whether an answer others read may tell of a file of a conversation or a
 * note: as it may of the channel's messages (ws_answer_draws_on()) and of the
 * note itself (ws_note_assistant_reached()).
 *
 * @param array $viewer
 * @param array $place  pg_files_places(): channel, note
 * @return bool
 */
function ws_file_place_told($viewer, $place)
{
    $told = function ($channel_id) use ($viewer) {
        $channel = ws_channels_by_ids(array($channel_id))[(int) $channel_id] ?? null;

        return is_array($channel) && ws_answer_draws_on($viewer['answers_in'], $channel);
    };

    if ($place['channel'] > 0) {
        return $told($place['channel']);
    }

    $note = ($place['note'] > 0) ? ws_note_for($viewer, $place['note'], 'view') : null;

    return $note && ws_note_assistant_reached($viewer, $note, $told);
}

/**
 * The narrower right an answer others read goes by, beside pg_file_open():
 * a file the person may edit, one of a public folder, or one of the
 * conversation the answer is written in. What a person may only view is told
 * in their own talk, where nobody else reads it.
 *
 * @param array      $viewer
 * @param int        $folder_id
 * @param array|null $place     pg_files_places(), null for a file of the site
 * @return bool
 */
function ws_file_told_to_others($viewer, $folder_id, $place)
{
    if ($place && ($place['channel'] > 0) && in_array($place['channel'], array((int) $viewer['answers_in']['channel'], (int) $viewer['answers_in']['told']), true)) {
        return true;
    }

    return ws_viewer_folder_open($viewer, $folder_id) || (get_access_control_type($folder_id) === 'public');
}

/**
 * The files with these numbers a reader opens. A number no file has is not in
 * the answer, as one of a file closed to them is not.
 *
 * @param array $viewer
 * @param int[] $ids
 * @return int[]
 */
function ws_file_ids_opened($viewer, $ids)
{
    return array_keys(ws_files_opened($viewer, ws_file_rows($ids)));
}

/**
 * Whether each of these people opens every one of the files.
 *
 * @param array[] $people viewers
 * @param int[]   $ids
 * @return bool false for no file and for nobody
 */
function ws_files_open_to_all($people, $ids)
{
    $rows = ws_file_rows($ids);

    if (!$rows || !$people || (count($rows) !== count(array_unique(array_map('intval', $ids))))) {
        return false;
    }

    if (count($people) === 1) {
        return count(ws_files_opened(reset($people), $rows)) === count($rows);
    }

    foreach (pg_files_open_by($rows, array_column($people, 'id')) as $answers) {
        if (in_array(false, array_column($answers, 'open'), true)) {
            return false;
        }
    }

    return true;
}

/**
 * What pg_file_open() is given of these files.
 *
 * @param int[] $ids
 * @return array[]
 */
function ws_file_rows($ids)
{
    $ids = array_unique(array_map('intval', (array) $ids));

    return $ids ? (array) db_items("SELECT id, name, folder, attachment FROM files WHERE id IN (" . implode(',', $ids) . ")") : array();
}
