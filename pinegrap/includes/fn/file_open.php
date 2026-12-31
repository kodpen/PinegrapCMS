<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * May this person open this file? The one answer, for everybody who hands a
 * file's bytes or words on: get_file.php, which serves a file at its address,
 * and the doors that copy, pack, move or send one (the File Manager, the
 * Artifact Canvas, the Workspace, the assistant's tools).
 *
 *   pg_file_open($file, $person)       one file, with why it is refused
 *   pg_files_open($files, $person)     many: what the database knows of them
 *                                      is read for all at once, never a file
 *                                      at a time
 *   pg_files_open_by($files, $ids)     many files, several people
 *   pg_files_places($files)            whose conversation or note they are
 *   pg_files_refused_ids($ids, $person), pg_file_refused($id, $person)
 *                                      the doors' question
 *
 * $person null is the request's own visitor, looked up only when a file asks
 * for one, so a public file is served without reading who asks. Otherwise an
 * array with id: that account, as the database holds it now. What a session
 * alone can hold (the cart, an order just placed, a volunteer's signed link,
 * a channel opened for inspection) counts only for the session's own person.
 *
 * A file in the Recycle Bin keeps the rule of the place it came from: the
 * question is asked of that place, found through recycle_bin, not of the
 * bin's own folder (pg_file_open_bin_place()).
 *
 * A file whose note or conversation was deleted opens for the note's author
 * and a role-0 administrator alone (pg_file_open_left()).
 *
 * CONTRACT: get_file.php never loads functions.php, so nothing here may need
 * it. What is used: db_item(), db_items(), db_value() and escape(), which
 * both sides define, includes/authentication.php, and the files loaded below
 * where they are needed. A table or a column of a later version is asked with
 * a query of its own that may fail; nothing is of that kind then. The tables
 * of comments and submitted forms are in every version: a file whose question
 * of them failed is refused.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The end date of the view right a deleted note's author keeps on its folder:
// it never comes, and no other writer gives it (pg_folder_right_end()), so it
// tells the author.
if (!defined('PG_FILE_AUTHOR_KEPT')) {
    define('PG_FILE_AUTHOR_KEPT', '9999-12-31');
}

/**
 * Whether a person may open a file.
 *
 * @param array      $file   files row: id, name, folder_id (or folder),
 *                           attachment
 * @param array|null $person null: the request's visitor; else id
 * @return array open       bool
 *               reason     '' when open, else what refused it: withheld, erp,
 *                          workspace, note, note_lock, chat, product_form,
 *                          order_proof, volunteer, private_ended, private, guest,
 *                          registration, membership, membership_none,
 *                          membership_ended, attachment, left (the note or
 *                          the conversation it belonged to was deleted) or
 *                          bin (in the Recycle Bin, and the place it came
 *                          from is gone) or source (a picture's copy in a
 *                          language, whose source is gone)
 *               doors      what the file belongs to beside its folder: erp,
 *                          workspace, chat, product_form, order_proof,
 *                          volunteer
 *               access     the folder's access control type, 'public' where
 *                          the folder was not asked
 *               designed   a page of the visual editor opened it
 *               signed_in  null when nobody had to be asked
 *               upload     a form's, a comment's or an order's upload, or a
 *                          language's copy of one: no shared cache keeps it
 */
function pg_file_open($file, $person = null)
{
    return pg_file_open_answer($file, pg_file_open_ask(array($file), $person));
}

/**
 * pg_file_open() for many files of one person.
 *
 * @param array      $files  files rows, as pg_file_open() takes one
 * @param array|null $person
 * @return array file id => pg_file_open()'s answer
 */
function pg_files_open($files, $person = null)
{
    $answers = array();

    // A few hundred at a time, so a folder of thousands makes no query too
    // long for the server.
    foreach (array_chunk(array_values((array) $files), 500) as $some) {
        $ask = pg_file_open_ask($some, $person);

        foreach ($some as $file) {
            $answers[(int) $file['id']] = pg_file_open_answer($file, $ask);
        }
    }

    return $answers;
}

/**
 * pg_files_open() for several people: what the database knows of the files is
 * read once, whoever asks.
 *
 * @param array $files
 * @param int[] $user_ids
 * @return array user id => file id => pg_file_open()'s answer
 */
function pg_files_open_by($files, $user_ids)
{
    $answers = array();

    foreach (array_chunk(array_values((array) $files), 500) as $some) {
        $ask = pg_file_open_ask($some, null);

        foreach (array_unique(array_map('intval', (array) $user_ids)) as $user_id) {
            $ask->person = array('id' => $user_id);
            $ask->viewer = null;
            $ask->memo = array();
            unset($ask->sources);

            foreach ($some as $file) {
                $answers[$user_id][(int) $file['id']] = pg_file_open_answer($file, $ask);
            }
        }
    }

    return $answers;
}

/**
 * The files among these ids a person may not open. A file that is not there
 * is one nobody opens.
 *
 * @param int[]      $ids
 * @param array|null $person
 * @param string[]   $reasons only what was refused for one of these; empty: any
 * @return int[]
 */
function pg_files_refused_ids($ids, $person = null, $reasons = array())
{
    $refusals = pg_files_refusals($ids, $person);

    return array_keys($reasons ? array_intersect($refusals, $reasons) : $refusals);
}

/**
 * Why each of these files is closed to a person: pg_file_open()'s reason, or
 * missing for a file that is not there. An open file is not in the answer.
 *
 * @param int[]      $ids
 * @param array|null $person
 * @return array file id => reason
 */
function pg_files_refusals($ids, $person = null)
{
    $wanted = array();

    foreach ((array) $ids as $id) {
        if ((int) $id > 0) {
            $wanted[(int) $id] = (int) $id;
        }
    }

    $refused = array();

    foreach (array_chunk($wanted, 500) as $some) {
        $rows = db_items("SELECT id, name, folder AS folder_id, attachment FROM files WHERE id IN (" . implode(',', $some) . ")");
        $answers = pg_files_open(is_array($rows) ? $rows : array(), $person);

        foreach ($some as $id) {
            $answer = $answers[$id] ?? array('open' => false, 'reason' => 'missing');

            if (!$answer['open']) {
                $refused[$id] = $answer['reason'];
            }
        }
    }

    return $refused;
}

/**
 * Whether a person may not open this one file.
 *
 * @param int        $id
 * @param array|null $person
 * @return bool
 */
function pg_file_refused($id, $person = null)
{
    return ((int) $id <= 0) || (pg_files_refused_ids(array((int) $id), $person) !== array());
}

/**
 * The files among these ids a person may not open because of the place they
 * lie in: a channel's or a note's folder, or an old name that ties one to its
 * channel. What refuses them does not go along when they are moved or
 * renamed, so a door that does either asks this first. Any other file keeps
 * its rule wherever it lies.
 *
 * @param int[]      $ids
 * @param array|null $person
 * @return int[]
 */
function pg_files_held_ids($ids, $person = null)
{
    return pg_files_refused_ids($ids, $person, array('erp', 'workspace', 'note', 'note_lock', 'left', 'bin'));
}

/**
 * The folders among these that belonged to a deleted note or conversation:
 * nothing in them is public, whatever access they were given since.
 *
 * @param int[] $folder_ids
 * @return int[]
 */
function pg_folders_left_ids($folder_ids)
{
    $ask = new stdClass();
    $ask->facts = array();
    $ask->files = array_map(function ($id) {
        return array('id' => 0, 'name' => '', 'folder_id' => (int) $id);
    }, array_values((array) $folder_ids));

    return array_keys(pg_file_open_facts($ask, 'left'));
}

/**
 * Whether a folder belonged to a deleted note or conversation and this person
 * may not open its files. Only the folder's place tells such a file, one in
 * the Recycle Bin too, so a door that moves a folder asks this first, whether
 * a file still lies in it or not.
 *
 * @param int        $folder_id
 * @param array|null $person
 * @return bool
 */
function pg_folder_left_refused($folder_id, $person = null)
{
    return pg_folders_right_refused_ids(array((int) $folder_id), $person) !== array();
}

/**
 * The folders among these that belonged to a deleted note or conversation,
 * in the Recycle Bin too, and whose files this person may not open. A right
 * on such a folder is given, changed or taken only by who may open its files,
 * so a door that writes folder rights asks this first and leaves these as
 * they are. Asked of a file that would lie in the folder: a folder emptied
 * since still speaks for its files in the bin.
 *
 * @param int[]      $folder_ids
 * @param array|null $person null: the request's visitor; array('id' => 0):
 *                           nobody, for a right no person gives
 * @return int[]
 */
function pg_folders_right_refused_ids($folder_ids, $person = null)
{
    $files = array();

    foreach ((array) $folder_ids as $id) {
        if ((int) $id > 0) {
            // No file has a number below zero, so none's own record answers.
            $files[(int) $id] = array('id' => -(int) $id, 'name' => '', 'folder_id' => (int) $id, 'attachment' => 0);
        }
    }

    if (!$files) {
        return array();
    }

    $left = array_flip(pg_folders_left_ids(array_keys($files)));

    foreach (pg_file_open_binned($files) as $id => $bin) {
        if (isset($bin['author'])) {
            $left[-$id] = true;
        }
    }

    $refused = array();

    foreach (pg_files_open(array_intersect_key($files, $left), $person) as $id => $answer) {
        if (!$answer['open']) {
            $refused[] = -$id;
        }
    }

    return $refused;
}

/**
 * The end date a typed folder right is stored with. Every door that takes one
 * from a person passes it through here. The last day a date column holds is
 * the mark of a deleted note's author (PG_FILE_AUTHOR_KEPT), so it is not
 * taken as an end, and neither is a later day, which the column would keep as
 * no end at all. A row that has the mark already may be saved unchanged. Pure.
 *
 * @param mixed  $end    the date as sent, Y-m-d
 * @param string $stored the end date the person's row on the folder has now
 * @return string|null Y-m-d; '' when it is no date; null when it is refused
 */
function pg_folder_right_end($end, $stored = '')
{
    $parts = explode('-', is_scalar($end) ? trim((string) $end) : '');

    if ((count($parts) !== 3) || (count(array_filter($parts, 'is_numeric')) !== 3)
        || !checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])) {
        return '';
    }

    // Written anew: the column reads '9999-012-31' as the same day.
    $end = sprintf('%04d-%02d-%02d', $parts[0], $parts[1], $parts[2]);

    if (((int) $parts[0] > 9999) || (($end === PG_FILE_AUTHOR_KEPT) && ((string) $stored !== PG_FILE_AUTHOR_KEPT))) {
        return null;
    }

    return $end;
}

/**
 * The conversation or the note each of these files belongs to, asked for
 * nobody: who opens it is pg_file_open()'s. A file of the site is not in the
 * answer.
 *
 * @param array $files  files rows, as pg_file_open() takes one
 * @param bool  $copies a language's copy lies where its source does
 * @return array file id => channel (0 for none), note (0 for none); both 0
 *               for a chat's file and one whose place is gone
 */
function pg_files_places($files, $copies = true)
{
    $places = array();

    foreach (array_chunk(array_values((array) $files), 500) as $some) {
        $ask = pg_file_open_ask($some, array('id' => 0));
        $sources = $copies ? array_filter(pg_file_open_facts($ask, 'sources')) : array();
        $of_source = $sources ? pg_files_places(array_values($sources), false) : array();

        foreach ($ask->files as $file) {
            $id = (int) $file['id'];
            $folder = pg_file_open_folder($file);
            $bin = $ask->binned[$id] ?? null;
            $room = pg_file_open_room($ask, $file);
            $channel = pg_file_open_facts($ask, 'channels')[$room] ?? pg_file_open_facts($ask, 'channel_names')[$id] ?? null;
            $note = pg_file_open_facts($ask, 'notes')[$room] ?? null;

            if (isset($sources[$id])) {
                $places += array_filter(array($id => $of_source[(int) $sources[$id]['id']] ?? null));
            } elseif ($channel || $note) {
                $places[$id] = array('channel' => (int) ($channel['channel_id'] ?? 0), 'note' => $channel ? 0 : (int) $note['id']);
            } elseif (isset(pg_file_open_facts($ask, 'chat')[$id]) || isset(pg_file_open_facts($ask, 'left')[$folder]) || ($bin && !$bin['known'])) {
                $places[$id] = array('channel' => 0, 'note' => 0);
            }
        }
    }

    return $places;
}

/**
 * The files among these rows that belong to something beside their folder (an
 * ERP document, a conversation's or a note's file, a chat's, a form's or
 * a comment's upload), whoever asks: the site search's index holds none of
 * them. A folder below
 * a conversation's or a note's and opened to visitors keeps its files there.
 *
 * @param array $files files rows: id, name, folder_id (or folder), attachment
 * @return array file id => true
 */
function pg_files_beyond_folder($files)
{
    $beyond = array();

    foreach (array_chunk(array_values((array) $files), 500) as $some) {
        $ask = pg_file_open_ask($some, array('id' => 0));

        foreach ($ask->files as $file) {
            $id = (int) $file['id'];
            $folder = pg_file_open_folder($file);
            $room = pg_file_open_room($ask, $file);

            if (((int) $file['attachment'] === 1)
                || (mb_strtolower((string) $file['name']) === 'dkim.key')
                || isset(pg_file_open_facts($ask, 'erp')[$id])
                || (($room > 0) && (($room === $folder) || (get_access_control_type($folder) !== 'public')))
                || isset(pg_file_open_facts($ask, 'left')[$folder])
                || isset(pg_file_open_facts($ask, 'channel_names')[$id])
                || isset(pg_file_open_facts($ask, 'chat')[$id])) {
                $beyond[$id] = true;
            }
        }
    }

    return $beyond;
}

// What one question about some files shares: the files, who asks, and what
// was read for both.
function pg_file_open_ask($files, $person)
{
    $ask = new stdClass();
    $ask->files = array_values((array) $files);
    $ask->person = $person;
    $ask->viewer = null;
    $ask->facts = array();
    $ask->ways = array();
    $ask->memo = array();
    $ask->joint = array();
    $ask->binned = pg_file_open_binned($ask->files);

    foreach ($ask->files as $index => $file) {
        if (isset($ask->binned[(int) $file['id']])) {
            $ask->files[$index] = pg_file_open_as_before($file, $ask->binned[(int) $file['id']]);
        }
    }

    return $ask;
}

// A binned file's row as it was before the bin: its own name and its place.
function pg_file_open_as_before($file, $bin)
{
    $prefix = 'pgbin_' . (int) $file['id'] . '_';
    $file['name'] = (strpos((string) $file['name'], $prefix) === 0) ? (string) substr($file['name'], strlen($prefix)) : (string) $file['name'];
    $file['folder_id'] = $bin['place'];

    return $file;
}

/**
 * Where the files among these that lie in the Recycle Bin came from. Two
 * queries for all of them, none when no file lies there.
 *
 * @param array $files
 * @return array file id => pg_file_open_bin_place()
 */
function pg_file_open_binned($files)
{
    $in_bin = array();
    $tree = null;

    foreach ($files as $file) {
        $folder = pg_file_open_folder($file);

        if ($folder > 0) {
            $tree = $tree ?? pg_folder_access_tree();

            if (pg_folder_in_bin_chain($tree['rows'], $folder, $tree['bin'])) {
                $in_bin[(int) $file['id']] = $folder;
            }
        }
    }

    if (!$in_bin) {
        return array();
    }

    // A folder's record speaks for every file in it.
    $records = array('file' => array(), 'folder' => array());
    $rows = pg_file_open_rows("SELECT item_type, item_id, original_parent_id FROM recycle_bin
        WHERE item_type = 'folder' OR (item_type = 'file' AND item_id IN (" . implode(',', array_keys($in_bin)) . ")) ORDER BY id");

    foreach ($rows ? $rows : array() as $row) {
        $records[$row['item_type']][(int) $row['item_id']] = $row;
    }

    $roots = pg_file_open_roots();
    $places = array();
    $owned = array();

    foreach ($in_bin as $id => $folder) {
        $places[$id] = pg_file_open_bin_place($tree['rows'], $tree['bin'], $folder, $records['file'][$id] ?? null, $records['folder'], $roots);

        if ($places[$id]['owned'] > 0) {
            $owned[$places[$id]['owned']] = $places[$id]['owned_in'];
        }
    }

    // The conversation or the note may be deleted meanwhile: its folder
    // stands, but nothing says any more who read it.
    $left = pg_file_open_left($owned);

    foreach ($places as $id => $place) {
        if (isset($left[$place['owned']])) {
            $places[$id]['known'] = false;
            $places[$id]['author'] = $left[$place['owned']];
        }
    }

    return $places;
}

// The folders the Workspace keeps a conversation's or a note's folder in.
function pg_file_open_roots()
{
    $config = function_exists('waf_config_row') ? waf_config_row() : null;
    $config = is_array($config) ? $config : db_item("SELECT * FROM config LIMIT 1");

    return array_filter(array('workspace' => (int) ($config['ws_folder_id'] ?? 0), 'notes' => (int) ($config['ws_notes_folder_id'] ?? 0)));
}

/**
 * The folder on the way up from a folder, itself included, that lies right in
 * one of the Workspace's own folders: a conversation's or a note's. Pure.
 *
 * @param array $rows   folder id => folder_parent
 * @param int   $folder
 * @param int[] $roots  pg_file_open_roots()
 * @return int 0 when there is none
 */
function pg_file_open_owned($rows, $folder, $roots)
{
    $current = (int) $folder;
    $seen = array();

    while (isset($rows[$current]) && !isset($seen[$current])) {
        $seen[$current] = true;
        $parent = (int) $rows[$current]['folder_parent'];

        if (in_array($parent, $roots, true) && !in_array($current, $roots, true)) {
            return $current;
        }

        $current = $parent;
    }

    return 0;
}

/**
 * The folders among these whose conversation or note was deleted, each with
 * the note's author: who holds the right ws_note_folder_keep_author() left
 * there. 0 where the author cannot be told, which is every folder outside the
 * notes' one: a conversation has no author, so no right there names one,
 * whatever its end date.
 *
 * @param array $owned pg_file_open_owned()'s folders, each with the folder of
 *                     the Workspace it lies in
 * @return array folder id => user id
 */
function pg_file_open_left($owned)
{
    if (!$owned) {
        return array();
    }

    $left = array_fill_keys(array_map('intval', array_keys($owned)), 0);

    foreach (array('ws_channels', 'ws_notes') as $table) {
        $rows = $left ? pg_file_open_rows("SELECT folder_id FROM " . $table . " WHERE folder_id IN (" . implode(',', array_keys($left)) . ")") : array();
        $left = array_diff_key($left, array_flip(array_map('intval', array_column($rows ? $rows : array(), 'folder_id'))));
    }

    $notes = pg_file_open_roots()['notes'] ?? 0;
    $of_notes = array_filter(array_keys($left), function ($id) use ($owned, $notes) {
        return ($notes > 0) && ((int) $owned[$id] === $notes);
    });

    $rows = $of_notes ? pg_file_open_rows("SELECT aclfolder_folder, aclfolder_user FROM aclfolder
        WHERE aclfolder_folder IN (" . implode(',', $of_notes) . ") AND aclfolder_rights > 0
            AND expiration_date = '" . PG_FILE_AUTHOR_KEPT . "'") : array();
    $authors = array();

    foreach ($rows ? $rows : array() as $row) {
        $authors[(int) $row['aclfolder_folder']][(int) $row['aclfolder_user']] = (int) $row['aclfolder_user'];
    }

    // A note has one author: where two people hold the mark, neither is told.
    foreach ($authors as $id => $people) {
        $left[$id] = (count($people) === 1) ? reset($people) : 0;
    }

    return $left;
}

/**
 * The place a file in the Recycle Bin came from. Thrown away on its own, its
 * record names the folder; thrown away inside a folder, it is still in that
 * folder, whose record names the parent. A folder on the way up that is in
 * the bin by now is followed the same way. Pure.
 *
 * @param array      $rows    folder id => folder_parent (pg_folder_access_tree())
 * @param int        $bin_id
 * @param int        $folder  the folder the file lies in
 * @param array|null $record  the file's own bin record
 * @param array      $folders folder id => that folder's bin record
 * @param int[]      $roots   the folders holding conversations' and notes' folders
 * @return array place       folder id, 0 when none can be told
 *               known       the way up from it is whole
 *               chain       the place and the folders above it
 *               owned       the folder on the way that is a conversation's or
 *                           a note's, 0 when there is none
 *               owned_in    the folder of the Workspace that one lies in
 */
function pg_file_open_bin_place($rows, $bin_id, $folder, $record, $folders, $roots = array())
{
    $answer = array('place' => 0, 'known' => false, 'chain' => array(), 'owned' => 0, 'owned_in' => 0);
    $bin_id = (int) $bin_id;
    $current = (int) $folder;

    if ($current === $bin_id) {
        $current = (int) ($record['original_parent_id'] ?? 0);

        if (($current === $bin_id) || !isset($rows[$current])) {
            return $answer;
        }
    }

    $answer['place'] = $current;

    while (isset($rows[$current]) && !in_array($current, $answer['chain'], true)) {
        $answer['chain'][] = $current;
        $parent = (int) $rows[$current]['folder_parent'];

        if ($parent === $bin_id) {
            $parent = (int) ($folders[$current]['original_parent_id'] ?? 0);

            if (($parent <= 0) || ($parent === $bin_id)) {
                return $answer;
            }
        }

        if (in_array($parent, $roots, true) && !in_array($current, $roots, true)) {
            $answer['owned'] = $current;
            $answer['owned_in'] = $parent;
        }

        if ($parent === 0) {
            $answer['known'] = true;

            return $answer;
        }

        $current = $parent;
    }

    return $answer;
}

// Whether the person may edit the place a binned file came from, or a folder
// above it: the walk of pg_folder_edit_right() on the way it had then.
function pg_file_open_can_edit_place($ask, $bin)
{
    $viewer = pg_file_open_viewer($ask);

    if (!$viewer['signed_in'] || ($viewer['role'] < 3)) {
        return $viewer['signed_in'];
    }

    $folders = pg_file_open_memo($ask, 'edits', function () use ($viewer) {
        $rows = pg_file_open_rows("SELECT aclfolder_folder FROM aclfolder WHERE aclfolder_user = '" . $viewer['id'] . "' AND aclfolder_rights = 2");

        return array_map('intval', array_column($rows ? $rows : array(), 'aclfolder_folder'));
    });

    return array_intersect($bin['chain'], $folders) !== array();
}

function pg_file_open_folder($file)
{
    return (int) ($file['folder_id'] ?? $file['folder'] ?? 0);
}

/**
 * A file's folder and the folders above it, the nearest first; for a file in
 * the Recycle Bin those of the place it came from. The folder tree is read
 * once a request, so this asks the database nothing.
 *
 * @param stdClass $ask
 * @param array    $file one of the question's, as pg_file_open_ask() keeps it
 * @return int[]
 */
function pg_file_open_way_up($ask, $file)
{
    $current = pg_file_open_folder($file);

    if (isset($ask->binned[(int) $file['id']])) {
        return $ask->binned[(int) $file['id']]['chain'];
    }

    if (isset($ask->ways[$current])) {
        return $ask->ways[$current];
    }

    $rows = ($current > 0) ? pg_folder_access_tree()['rows'] : array();
    $way = array();

    for ($id = $current; ($id > 0) && !isset($way[$id]); $id = (int) ($rows[$id]['folder_parent'] ?? 0)) {
        $way[$id] = $id;
    }

    return $ask->ways[$current] = array_values($way);
}

/**
 * The channel's or the note's folder a file lies in or below: the nearest on
 * the way up. The rule of a room holds for the folders below its folder too.
 *
 * @param stdClass $ask
 * @param array    $file
 * @return int 0 when there is none
 */
function pg_file_open_room($ask, $file)
{
    foreach (pg_file_open_way_up($ask, $file) as $folder) {
        if (isset(pg_file_open_facts($ask, 'channels')[$folder]) || isset(pg_file_open_facts($ask, 'notes')[$folder])) {
            return $folder;
        }
    }

    return 0;
}

// Rows of a query that may name a table or a column this database does not
// have yet; false then.
function pg_file_open_rows($query)
{
    $result = @mysqli_query(db::$con, $query);

    if ($result === false) {
        return false;
    }

    $rows = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }

    return $rows;
}

// Something about the person kept for the question's other files.
function pg_file_open_memo($ask, $key, $read)
{
    if (!array_key_exists($key, $ask->memo)) {
        $ask->memo[$key] = $read();
    }

    return $ask->memo[$key];
}

/**
 * What a query knows of one record, one form or one page. The first time one
 * is asked about, every other the question's files may ask about is read with
 * it, 500 at a time. What depends on the person says so in $key.
 *
 * @param stdClass $ask
 * @param string   $key    what is asked
 * @param int      $id
 * @param callable $others the ids to read with it, id => id
 * @param callable $read   ids => what is known by id; no array when it failed
 * @return mixed null when nothing is known of $id, false when the query failed
 */
function pg_file_open_joint($ask, $key, $id, $others, $read)
{
    $id = (int) $id;

    if (!isset($ask->joint[$key]) || !array_key_exists($id, $ask->joint[$key])) {
        $known = $ask->joint[$key] ?? array();

        foreach (array_chunk(array_diff_key(array($id => $id) + $others(), $known), 500) as $some) {
            $rows = $read($some);

            foreach ($some as $one) {
                $known[$one] = is_array($rows) ? ($rows[$one] ?? null) : false;
            }
        }

        $ask->joint[$key] = $known;
    }

    return $ask->joint[$key][$id];
}

// The records the question's files came with: those of the comments, and
// those of the submitted forms once they were read.
function pg_file_open_record_ids($ask)
{
    $ids = array();

    foreach (pg_file_open_facts($ask, 'comments') ?: array() as $comments) {
        foreach ($comments as $comment) {
            if ($comment['item_type'] == 'submitted_form') {
                $ids[(int) $comment['item_id']] = (int) $comment['item_id'];
            }
        }
    }

    foreach (($ask->facts['submitted'] ?? array()) ?: array() as $submitted_form) {
        $ids[(int) $submitted_form['id']] = (int) $submitted_form['id'];
    }

    unset($ids[0]);

    return $ids;
}

/**
 * Who asks.
 *
 * @param stdClass $ask
 * @return array signed_in, id, role, row (pg_load_user_row()), session (the
 *               request's own person), member, person (pg_folder_view_access())
 */
function pg_file_open_viewer($ask)
{
    if ($ask->viewer !== null) {
        return $ask->viewer;
    }

    $session = ($ask->person === null);

    if ($session && !defined('USER_LOGGED_IN') && function_exists('initialize_user')) {
        initialize_user();
    }

    $session_id = (defined('USER_LOGGED_IN') && (USER_LOGGED_IN == true)) ? (int) USER_ID : 0;
    $id = $session ? $session_id : (int) ($ask->person['id'] ?? 0);
    $session = $session || (($id > 0) && ($id === $session_id));
    $row = ($id > 0) ? pg_load_user_row($id) : null;
    $row = (is_array($row) && isset($row['id'])) ? $row : null;
    $role = $row ? (int) $row['role'] : 3;
    $member = false;

    if ($row && ((string) $row['member_id'] !== '')) {
        if (function_exists('initialize_timezone')) {
            initialize_timezone();
        }

        $member = in_array((string) $row['expiration_date'], array('', '0000-00-00'), true) || ($row['expiration_date'] >= date('Y-m-d'));
    }

    return $ask->viewer = array(
        'signed_in' => ($row !== null),
        'id' => $row ? $id : 0,
        'role' => $role,
        'row' => $row,
        'session' => $session,
        'member' => $member,
        'person' => array(
            'signed_in' => ($row !== null),
            'id' => $row ? $id : 0,
            'role' => $role,
            'member' => $member,
            'guest' => $session && (($_SESSION['software']['guest'] ?? false) == true)));
}

function pg_file_open_can_edit($ask, $folder_id)
{
    return pg_file_open_memo($ask, 'edit ' . $folder_id, function () use ($ask, $folder_id) {
        $viewer = pg_file_open_viewer($ask);

        return $viewer['signed_in'] && pg_folder_edit_right($folder_id, $viewer['id'], $viewer['role']);
    });
}

function pg_file_open_can_view($ask, $folder_id)
{
    return pg_file_open_memo($ask, 'view ' . $folder_id, function () use ($ask, $folder_id) {
        return pg_folder_view_access($folder_id, pg_file_open_viewer($ask)['person']);
    });
}

// Whether the person is in the Workspace's team.
function pg_file_open_team($ask)
{
    return pg_file_open_memo($ask, 'team', function () use ($ask) {
        $viewer = pg_file_open_viewer($ask);

        if (!$viewer['signed_in']) {
            return false;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/workspace_file_gate.php');
        $profile = pg_file_open_rows("SELECT excluded FROM ws_profiles WHERE user_id = '" . $viewer['id'] . "'");

        return pg_ws_file_team($viewer['role'], $profile && ((int) $profile[0]['excluded'] === 1), !empty($viewer['row']['manage_workspace']));
    });
}

function pg_file_open_in_channel($ask, $channel_id)
{
    return pg_file_open_memo($ask, 'channel ' . (int) $channel_id, function () use ($ask, $channel_id) {
        $viewer = pg_file_open_viewer($ask);

        return $viewer['signed_in'] && (bool) pg_file_open_rows("SELECT 1 FROM ws_channel_members
            WHERE channel_id = '" . (int) $channel_id . "' AND user_id = '" . $viewer['id'] . "' LIMIT 1");
    });
}

// Whether a note is shared with the person or in a channel they are in.
function pg_file_open_note_shared($ask, $note_id)
{
    return pg_file_open_memo($ask, 'shared ' . (int) $note_id, function () use ($ask, $note_id) {
        return (bool) pg_file_open_rows(pg_file_open_shared_sql(pg_file_open_viewer($ask)['id']) . " AND s.note_id = '" . (int) $note_id . "' LIMIT 1");
    });
}

function pg_file_open_shared_sql($user_id)
{
    return "SELECT s.note_id FROM ws_note_shares s
        LEFT JOIN ws_channel_members m ON m.channel_id = s.channel_id AND s.channel_id > 0 AND m.user_id = '" . (int) $user_id . "'
        WHERE (s.user_id = '" . (int) $user_id . "' OR m.user_id IS NOT NULL)";
}

// What the answers ask of the person for each channel and each note, read
// ahead for a question about hundreds of their folders: the channels the
// person is in, the notes shared with them and whether they have a notes lock.
function pg_file_open_person_ahead($ask)
{
    $viewer = pg_file_open_viewer($ask);

    if (!$viewer['signed_in']) {
        return;
    }

    foreach (array(
        'channel' => array('ws_channels', "SELECT channel_id AS id FROM ws_channel_members WHERE user_id = '" . $viewer['id'] . "'"),
        'shared' => array('ws_notes', pg_file_open_shared_sql($viewer['id']))) as $key => $read) {
        $all = pg_file_open_rows("SELECT id FROM " . $read[0]);
        $own = pg_file_open_rows($read[1]);

        foreach (is_array($all) && is_array($own) ? $all : array() as $row) {
            $ask->memo[$key . ' ' . (int) $row['id']] = false;
        }

        foreach ($own ? $own : array() as $row) {
            $ask->memo[$key . ' ' . (int) reset($row)] = true;
        }
    }

    $rows = pg_file_open_rows("SELECT folder_id FROM ws_notes WHERE folder_id > 0 AND EXISTS (SELECT 1 FROM ws_note_locks WHERE user_id = '" . $viewer['id'] . "')");

    $ask->memo['locked'] = array();

    if ($rows) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

        $folders = array_map('intval', array_column($rows, 'folder_id'));
        $ask->memo['locked'] = array_flip(ws_note_lock_folders_closed($folders, $viewer['id']));
    }
}

// Whether staff opened a channel for inspection, and no member of staff is in
// it: staff do not inspect each other's private channels. A step of an
// assistant's request or a flow's run (ws_request_carry()) has no inspection,
// whoever's browser carries it.
function pg_file_open_inspects($ask, $channel_id)
{
    $viewer = pg_file_open_viewer($ask);

    if (!empty($GLOBALS['ws_request_carried']) || !$viewer['session'] || ($viewer['role'] >= 3) || !pg_file_open_team($ask) || empty($_SESSION['software']['ws_audit'][(int) $channel_id])) {
        return false;
    }

    return pg_file_open_memo($ask, 'inspects ' . (int) $channel_id, function () use ($channel_id) {
        return pg_file_open_rows("SELECT 1 FROM ws_channel_members m
            JOIN user u ON u.user_id = m.user_id
            WHERE m.channel_id = '" . (int) $channel_id . "' AND u.user_role < 3 LIMIT 1") === array();
    });
}

/**
 * What the database knows of the question's files, read once a kind for all
 * of them and only when a file first asks.
 *
 *   erp            file id => true: a document the ERP module keeps
 *   channels       folder id => channel_id, kind: whose folder it is, of the
 *                  files' folders and those above them (notes and note_locks
 *                  too)
 *   channel_names  file id => channel_id, kind, deleted_at: an attachment
 *                  from before the channels had folders
 *   notes          folder id => id, user_id, owner_channel_id
 *   left           folder id => the author's user id or 0: in the folder of a
 *                  deleted note or conversation (pg_file_open_left())
 *   note_locks     folder id => true: a note's, on a site with a notes lock
 *   chat           file id => the chat conversations carrying it
 *   product_form   file id => pg_pfu_files_lines()
 *   order_proof    file id => pg_order_proof_file_rows()
 *   volunteer      file id => the volunteer documents holding it
 *   sources        file id => the files row of the picture it shows in
 *                  another language of the site, null when that is gone
 *   comments       file id => the comments it came with, each with its page's
 *                  folder, type and comments setting
 *   submitted      file id => the submitted form it came with, and its field;
 *                  not asked of a comment's file
 *
 * @param stdClass $ask
 * @param string   $kind
 * @return array|false false when the query of comments or submitted failed
 */
function pg_file_open_facts($ask, $kind)
{
    if (isset($ask->facts[$kind])) {
        return $ask->facts[$kind];
    }

    $ids = array();
    $folders = array();
    $erp_ids = array();
    $channel_ids = array();
    $attachment_ids = array();

    foreach ($ask->files as $file) {
        $id = (int) $file['id'];
        $folder = pg_file_open_folder($file);
        $ids[$id] = $id;

        if ($folder > 0) {
            $folders[$folder] = $folder;
        } elseif (preg_match('/^ws-[0-9]+-[0-9]+-[0-9a-f]+\./i', (string) $file['name'])) {
            $channel_ids[$id] = $id;
        }

        // Every ERP document is named "erp-..." (includes/erp/archive.php).
        if (strncasecmp((string) $file['name'], 'erp-', 4) === 0) {
            $erp_ids[$id] = $id;
        }

        if ((int) ($file['attachment'] ?? 0) === 1) {
            $attachment_ids[$id] = $id;
        }
    }

    // Whose folder it is, is asked of the folders above as well.
    if (in_array($kind, array('channels', 'notes', 'note_locks'), true)) {
        foreach ($ask->files as $file) {
            foreach (pg_file_open_way_up($ask, $file) as $folder) {
                $folders[$folder] = $folder;
            }
        }
    }

    $facts = array();

    switch ($kind) {
        case 'erp':
            $rows = $erp_ids ? pg_file_open_rows("SELECT id FROM files WHERE id IN (" . implode(',', $erp_ids) . ") AND erp_doc_type != ''") : array();

            foreach ($rows ? $rows : array() as $row) {
                $facts[(int) $row['id']] = true;
            }

            break;

        case 'channels':
            // A channel's own folder; the folder of a channel's own note,
            // read by whoever reads the channel; and a person's note shared
            // in a public channel, read by the team. The first that names a
            // folder counts.
            foreach (array(
                "SELECT folder_id, id AS channel_id, kind FROM ws_channels WHERE folder_id IN (%s) ORDER BY id",
                "SELECT n.folder_id, c.id AS channel_id, c.kind FROM ws_notes n
                    INNER JOIN ws_channels c ON c.id = n.owner_channel_id
                    WHERE n.folder_id IN (%s) AND n.owner_channel_id > 0 ORDER BY n.id",
                "SELECT n.folder_id, c.id AS channel_id, c.kind FROM ws_notes n
                    INNER JOIN ws_note_shares s ON s.note_id = n.id AND s.channel_id > 0
                    INNER JOIN ws_channels c ON c.id = s.channel_id AND c.kind = 'public'
                    WHERE n.folder_id IN (%s) ORDER BY n.id") as $query) {
                $left = array_diff($folders, array_keys($facts));
                $rows = $left ? pg_file_open_rows(sprintf($query, implode(',', $left))) : array();

                foreach ($rows ? $rows : array() as $row) {
                    $facts += array((int) $row['folder_id'] => $row);
                }
            }

            break;

        case 'channel_names':
            $rows = $channel_ids ? pg_file_open_rows("SELECT f.id AS file_id, m.channel_id, m.deleted_at, c.kind
                FROM files f
                LEFT JOIN ws_messages m ON m.file_id = f.id
                LEFT JOIN ws_channels c ON c.id = m.channel_id
                WHERE f.id IN (" . implode(',', $channel_ids) . ")
                ORDER BY m.id") : array();

            foreach ($rows ? $rows : array() as $row) {
                $facts += array((int) $row['file_id'] => $row);
            }

            break;

        case 'notes':
            // Before the channel notes step there is no owner_channel_id.
            foreach (array('owner_channel_id', '0 AS owner_channel_id') as $owner) {
                $rows = $folders ? pg_file_open_rows("SELECT id, folder_id, user_id, " . $owner . " FROM ws_notes
                    WHERE folder_id IN (" . implode(',', $folders) . ") ORDER BY id") : array();

                if ($rows !== false) {
                    break;
                }
            }

            foreach ($rows ? $rows : array() as $row) {
                $facts += array((int) $row['folder_id'] => $row);
            }

            break;

        case 'left':
            $roots = $folders ? pg_file_open_roots() : array();
            $rows = $roots ? pg_folder_access_tree()['rows'] : array();
            $owned = array();

            foreach ($roots ? $folders : array() as $folder) {
                $at = pg_file_open_owned($rows, $folder, $roots);

                // A folder made by hand beside the conversations' and opened
                // to visitors is the site's own; none is in the notes' folder.
                $own = (string) ($rows[$at]['folder_access_control_type'] ?? '');

                if (($at > 0) && (in_array($own, array('', 'private'), true) || ((int) $rows[$at]['folder_parent'] === ($roots['notes'] ?? 0)))) {
                    $owned[$folder] = $at;
                }
            }

            $left = pg_file_open_left(array_map(function ($row) {
                return (int) $row['folder_parent'];
            }, array_intersect_key($rows, array_flip($owned))));

            foreach ($owned as $folder => $at) {
                if (isset($left[$at])) {
                    $facts[$folder] = $left[$at];
                }
            }

            break;

        case 'note_locks':
            $rows = $folders ? pg_file_open_rows("SELECT n.folder_id FROM ws_notes n
                WHERE n.folder_id IN (" . implode(',', $folders) . ") AND EXISTS (SELECT 1 FROM ws_note_locks l LIMIT 1)") : array();

            foreach ($rows ? $rows : array() as $row) {
                $facts[(int) $row['folder_id']] = true;
            }

            break;

        case 'chat':
            $rows = $ids ? pg_file_open_rows("SELECT m.attachment_file_id AS file_id, c.id, c.channel, c.initiator_user_id, c.target_user_id
                FROM chat_messages m
                INNER JOIN chat_conversations c ON c.id = m.conversation_id
                WHERE m.attachment_file_id IN (" . implode(',', $ids) . ") AND m.attachment_file_id > 0") : array();

            foreach ($rows ? $rows : array() as $row) {
                $facts[(int) $row['file_id']][] = $row;
            }

            break;

        case 'product_form':
            if ($attachment_ids) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
                $facts = pg_pfu_files_lines($attachment_ids);
            }

            break;

        case 'order_proof':
            if ($attachment_ids) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs_buyer.php');
                $facts = pg_order_proof_file_rows($attachment_ids, 'pg_file_open_rows');
            }

            break;

        case 'volunteer':
            $rows = $attachment_ids ? pg_file_open_rows("SELECT d.file_id, d.volunteer_id, v.contact_id, v.link_issued_at, v.link_hash, v.state, p.coordinators
                FROM volunteer_documents d
                INNER JOIN volunteers v ON v.id = d.volunteer_id
                LEFT JOIN volunteer_programmes p ON p.id = v.programme_id
                WHERE d.file_id IN (" . implode(',', $attachment_ids) . ") AND d.file_id > 0") : array();

            foreach ($rows ? $rows : array() as $row) {
                $facts[(int) $row['file_id']][] = $row;
            }

            break;

        case 'sources':
            // get_file.php has read with the file whether it is a copy.
            foreach ($ask->files as $file) {
                if (isset($file['copy']) && !$file['copy']) {
                    unset($ids[(int) $file['id']]);
                }
            }

            $rows = $ids ? pg_file_open_rows("SELECT ft.picture_file_id AS copy_id, f.id, f.name, f.folder AS folder_id, f.attachment
                FROM file_translation ft
                LEFT JOIN files f ON f.id = ft.file_id
                WHERE ft.picture_file_id IN (" . implode(',', $ids) . ")") : array();

            foreach ($rows ? $rows : array() as $row) {
                $facts[(int) $row['copy_id']] = ($row['id'] === null) ? null : $row;
            }

            break;

        case 'comments':
            $rows = $attachment_ids ? pg_file_open_rows("SELECT
                    comments.file_id,
                    comments.page_id,
                    comments.item_id,
                    comments.item_type,
                    comments.published,
                    page.page_folder AS folder_id,
                    page.page_type AS page_type,
                    page.comments AS page_comments
                FROM comments
                LEFT JOIN page ON comments.page_id = page.page_id
                WHERE comments.file_id IN (" . implode(',', $attachment_ids) . ")") : array();

            if ($rows === false) {
                $facts = false;
                break;
            }

            foreach ($rows as $row) {
                $facts[(int) $row['file_id']][] = $row;
            }

            break;

        case 'submitted':
            $attachment_ids = array_diff_key($attachment_ids, pg_file_open_facts($ask, 'comments') ?: array());
            $rows = $attachment_ids ? pg_file_open_rows("SELECT
                    form_data.file_id,
                    page.page_id AS custom_form_page_id,
                    page.page_folder AS custom_form_folder_id,
                    form_fields.name AS attachment_field_name,
                    form_fields.rss_field AS attachment_field_rss_field,
                    form_fields.office_use_only AS attachment_field_office_use_only,
                    forms.id,
                    forms.complete,
                    forms.reference_code,
                    forms.user_id AS submitter_user_id,
                    forms.form_editor_user_id
                FROM form_data
                LEFT JOIN forms ON form_data.form_id = forms.id
                LEFT JOIN page ON forms.page_id = page.page_id
                LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
                WHERE form_data.file_id IN (" . implode(',', $attachment_ids) . ")
                ORDER BY form_data.id ASC") : array();

            if ($rows === false) {
                $facts = false;
                break;
            }

            // One submitted form alone holds an upload.
            foreach ($rows as $row) {
                $facts += array((int) $row['file_id'] => $row);
            }

            break;
    }

    return $ask->facts[$kind] = $facts;
}

/**
 * The answer for a picture's copy in a language of the site: that of the
 * picture it was drawn from, asked now. Null for any other file.
 *
 * @param int      $id
 * @param stdClass $ask pg_file_open_ask()
 * @return array|null pg_file_open_answer()'s
 */
function pg_file_open_source_answer($id, $ask)
{
    $sources = isset($ask->source) ? array() : pg_file_open_facts($ask, 'sources');

    if (!array_key_exists($id, $sources)) {
        return null;
    }

    if ($sources[$id] === null) {
        return array('open' => false, 'reason' => 'source', 'doors' => array(), 'access' => 'private', 'designed' => false,
            'signed_in' => pg_file_open_viewer($ask)['signed_in'], 'upload' => false);
    }

    if (!isset($ask->sources)) {
        $ask->sources = pg_file_open_ask(array_values(array_filter($sources)), $ask->person);
        // A source is asked as a file of its own, never as a copy again.
        $ask->sources->source = true;
        $ask->sources->viewer = $ask->viewer;
        $ask->sources->memo = $ask->memo;
    }

    return pg_file_open_answer($sources[$id], $ask->sources);
}

/**
 * pg_file_open()'s answer for one of the question's files.
 *
 * @param array    $file
 * @param stdClass $ask  pg_file_open_ask()
 * @return array
 */
function pg_file_open_answer($file, $ask)
{
    $id = (int) $file['id'];
    $bin = $ask->binned[$id] ?? null;
    $file = $bin ? pg_file_open_as_before($file, $bin) : $file;
    $folder = pg_file_open_folder($file);
    $attachment = ((int) ($file['attachment'] ?? 0) === 1);
    $answer = array('open' => false, 'reason' => '', 'doors' => array(), 'access' => 'public', 'designed' => false, 'signed_in' => null, 'upload' => $attachment);
    $refuse = function ($reason) use (&$answer, $ask) {
        $answer['reason'] = $reason;
        $answer['signed_in'] = ($reason === 'withheld') ? null : pg_file_open_viewer($ask)['signed_in'];

        return $answer;
    };

    // The DKIM signing key lives in the file directory so the mailer can read
    // it, and older installations registered it in a public folder. It never
    // leaves the server, whatever folder its record sits in.
    if (mb_strtolower((string) $file['name']) === 'dkim.key') {
        return $refuse('withheld');
    }

    // A picture's copy in another language has no rule of its own.
    $of_source = pg_file_open_source_answer($id, $ask);

    if ($of_source !== null) {
        return $of_source;
    }

    // A document the ERP keeps (an issued invoice, a delivery note, an
    // e-document, a reconciliation letter) sits in the file directory with no
    // folder, and a file with no folder is otherwise public. It is personal
    // data: only a signed-in user with the ERP right opens it.
    $erp = isset(pg_file_open_facts($ask, 'erp')[$id]);

    if ($erp) {
        $answer['doors'][] = 'erp';
        $viewer = pg_file_open_viewer($ask);

        if (!$viewer['signed_in'] || (($viewer['role'] >= 3) && empty($viewer['row']['manage_erp']))) {
            return $refuse('erp');
        }
    }

    // A file posted into a Workspace channel. It sits in the channel's folder
    // under the private "Workspace" folder, and the folder's own private
    // access decides (staff, and the channel's basic-user members, who are
    // given it); what that cannot say is that anyone in the team may open the
    // files of a public channel, so that is allowed here. The same goes for
    // the folder of a personal note that is shared in a public channel. An
    // attachment from before, with no folder and named
    // "ws-<channel>-<time>-<random>", opens for the channel's readers only,
    // and for nobody once its message was deleted.
    // A folder made below such a folder is under the same rule.
    $workspace = false;
    $room = $erp ? 0 : pg_file_open_room($ask, $file);

    if (!$erp) {
        $channel = pg_file_open_facts($ask, 'channels')[$room] ?? null;
        $old = pg_file_open_facts($ask, 'channel_names')[$id] ?? null;

        if ($channel) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/workspace_file_gate.php');
            $viewer = pg_file_open_viewer($ask);
            $public = ((string) $channel['kind'] === 'public');

            // A channel's readers open its file. Anyone else is left to the
            // folder's private access, which staff pass for every folder:
            // they are refused. Membership is asked out of the team too: a
            // user whose Workspace right was taken keeps the folder right.
            $team = pg_file_open_team($ask);
            $in = !$public && pg_file_open_in_channel($ask, $channel['channel_id']);
            $verdict = pg_ws_channel_file_verdict((string) $channel['kind'], $viewer['role'], $team, $in,
                !$public && !$in && pg_file_open_inspects($ask, $channel['channel_id']));

            if ($verdict === 'refuse') {
                return $refuse('workspace');
            }

            $workspace = ($verdict === 'open');
        } elseif ($old) {
            if (!pg_file_open_team($ask) || ((string) $old['kind'] === '') || ((int) $old['deleted_at'] !== 0)
                || (($old['kind'] !== 'public') && !pg_file_open_in_channel($ask, $old['channel_id']) && !pg_file_open_inspects($ask, $old['channel_id']))) {
                return $refuse('workspace');
            }

            $workspace = true;
        }

        if ($workspace) {
            $answer['doors'][] = 'workspace';
        }
    }

    // A file of a note's folder that no public channel opened to the team:
    // the folder's private access follows the note's readers (notes.php), but
    // staff pass every private folder, and a note gives them nothing by rank.
    // Staff get it only while they read the note: its owner, a person it is
    // shared with, a member of a channel it is shared in, or for a channel's
    // own note a member of that channel. Out of the team nobody reads a note.
    $note_reader = false;
    $note = (!$erp && !$workspace) ? (pg_file_open_facts($ask, 'notes')[$room] ?? null) : null;

    if ($note && pg_file_open_viewer($ask)['signed_in']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/workspace_file_gate.php');
        $viewer = pg_file_open_viewer($ask);
        $reader = pg_file_open_memo($ask, 'note ' . (int) $note['id'], function () use ($ask, $note, $viewer) {
            if ((int) $note['owner_channel_id'] > 0) {
                return pg_file_open_in_channel($ask, $note['owner_channel_id']);
            }

            return ((int) $note['user_id'] === $viewer['id']) || pg_file_open_note_shared($ask, $note['id']);
        });

        $refused = (pg_ws_note_file_verdict($viewer['role'], $reader, pg_file_open_team($ask)) === 'refuse');

        if ($refused) {
            return $refuse('note');
        }

        $note_reader = $reader;
    }

    // A file of a note behind its reader's closed notes lock stays closed,
    // whatever the folder allows (includes/workspace/note_lock.php). Only a
    // file in or below a note's folder loads the Workspace.
    if (isset(pg_file_open_facts($ask, 'note_locks')[$room]) && pg_file_open_viewer($ask)['signed_in']) {
        $closed = pg_file_open_memo($ask, 'lock ' . $room, function () use ($ask, $room) {
            if (isset($ask->memo['locked'])) {
                return isset($ask->memo['locked'][$room]);
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

            return ws_note_lock_folder_closed($room, pg_file_open_viewer($ask)['id']);
        });

        if ($closed) {
            return $refuse('note_lock');
        }
    }

    // The note or the conversation was deleted: what let its readers in is
    // gone, and the folder's own access, which staff pass, is wider than it
    // was. The note's author keeps the file while in the team; else it is a
    // role-0 administrator's alone.
    $left = $erp ? null : ($bin ? ($bin['author'] ?? null) : (pg_file_open_facts($ask, 'left')[$folder] ?? null));

    if ($left !== null) {
        $viewer = pg_file_open_viewer($ask);

        if (!$viewer['signed_in'] || (($viewer['role'] !== 0) && (($left !== $viewer['id']) || !pg_file_open_team($ask)))) {
            return $refuse($bin ? 'bin' : 'left');
        }

        $answer['access'] = 'private';
    }

    // A file a chat message carries opens only for a side of that
    // conversation or a role-0 administrator, whatever its folder allows: a
    // chat may carry personal data. A visitor's side of a site chat is the
    // session it was started in until an account takes it over.
    $chat = !$erp ? (pg_file_open_facts($ask, 'chat')[$id] ?? array()) : array();

    if ($chat) {
        $answer['doors'][] = 'chat';
        $viewer = pg_file_open_viewer($ask);

        if (!pg_chat_attachment_access_verdict($viewer['id'], $viewer['role'], $chat,
            $viewer['session'] ? (int) ($_SESSION['chat']['site_conversation_id'] ?? 0) : 0)) {
            return $refuse('chat');
        }
    }

    // A file a shopper uploaded with a product form answer (form_data.form_id
    // is 0, the answer belongs to a cart line) opens for the visitor whose
    // cart holds the line or who has just placed its order (the receipt page
    // links it), the signed-in buyer of the order, and staff who manage
    // orders, whatever its folder allows. Decided before the folder's own
    // check and the submitted-form check, neither of which knows a cart line.
    $plain_attachment = $attachment && !$erp && !$workspace && !$chat;
    $lines = $plain_attachment ? (pg_file_open_facts($ask, 'product_form')[$id] ?? array()) : array();

    if ($lines) {
        $answer['doors'][] = 'product_form';
        $viewer = pg_file_open_viewer($ask);

        if (!pg_pfu_access_verdict($lines, pg_pfu_viewer(
            $viewer['row'],
            $viewer['session'] ? (int) ($_SESSION['ecommerce']['order_id'] ?? 0) : 0,
            $viewer['session'] ? (int) ($_SESSION['ecommerce']['completed_order_id'] ?? 0) : 0))) {
            return $refuse('product_form');
        }
    }

    // The file of an order line's proof opens for who may open the order and
    // for the holder of the line's signed link, whatever its folder allows.
    $proofs = ($plain_attachment && !$lines) ? (pg_file_open_facts($ask, 'order_proof')[$id] ?? array()) : array();

    if ($proofs) {
        $answer['doors'][] = 'order_proof';
        $viewer = pg_file_open_viewer($ask);

        if (!pg_order_proof_file_verdict($proofs,
            pg_pfu_viewer($viewer['row'], 0, $viewer['session'] ? (int) ($_SESSION['ecommerce']['completed_order_id'] ?? 0) : 0),
            $viewer['session'] ? ($_SESSION['software']['order_proof_links'] ?? array()) : array(), pg_encryption_key_own())) {
            return $refuse('order_proof');
        }
    }

    // A volunteer document's file opens only for roles 0 to 2, the
    // coordinators of the volunteer's programme, the volunteer signed in and
    // the volunteer whose signed link opened this session, whatever its
    // folder allows.
    $holders = ($plain_attachment && !$lines && !$proofs) ? (pg_file_open_facts($ask, 'volunteer')[$id] ?? array()) : array();

    if ($holders) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_shifts.php');
        $answer['doors'][] = 'volunteer';
        $viewer = pg_file_open_viewer($ask);
        $rows = array();

        // A signed link holds only while it is the volunteer's live link: a
        // new "Send sign-up link" ends what the old one opened.
        foreach ($holders as $holder) {
            $rows[] = array('id' => $holder['volunteer_id'], 'link_issued_at' => $holder['link_issued_at'], 'link_hash' => $holder['link_hash'], 'state' => $holder['state']);
        }

        if (!pg_volunteer_document_access_verdict($holders, array(
            'user_id' => $viewer['id'],
            'role' => $viewer['role'],
            'contact_id' => $viewer['signed_in'] ? (int) $viewer['row']['contact_id'] : 0,
            'link_volunteer_ids' => pg_volunteer_session_live_ids($viewer['session'] ? ($_SESSION['volunteer']['links'] ?? array()) : array(), $rows)))) {
            return $refuse('volunteer');
        }
    }

    // An ERP document or a Workspace file has no folder to ask or was decided
    // above, as a product form's, a proof's and a volunteer's file were.
    $decided = $erp || $workspace || ($left !== null) || $lines || $proofs || $holders;
    $own_record = false;

    if (!$decided && $bin) {
        // Offline for visitors whatever the place was, so a view right opens
        // nothing: who edits the place, who reads the note, who sent the file
        // with a record of theirs. Who deleted it gains nothing by that.
        $answer['access'] = 'private';
        $viewer = pg_file_open_viewer($ask);

        if (!$bin['known'] && !$note_reader && !($viewer['signed_in'] && ($viewer['role'] === 0))) {
            return $refuse('bin');
        }

        if ($bin['known'] && !$note_reader && !pg_file_open_can_edit_place($ask, $bin)) {
            $own_record = pg_file_open_own_record($ask, $id);

            if (!$own_record) {
                return $refuse('private');
            }
        }
    } elseif (!$decided) {
        $answer['access'] = get_access_control_type($file['folder_id'] ?? $file['folder'] ?? 0);
        $reason = pg_file_open_folder_refusal($ask, $id, $file['folder_id'] ?? $file['folder'] ?? 0, $answer['access'], $own_record);

        if ($reason !== '') {
            return $refuse($reason);
        }
    }

    // A comment's or a submitted form's upload: whoever may edit its folder,
    // the sender the folder check just let through, and a visitor a page
    // shows it to.
    if ($attachment && !$lines && !$proofs && !$holders) {
        $answer['signed_in'] = pg_file_open_viewer($ask)['signed_in'];

        if (!$own_record
            && !($bin ? pg_file_open_can_edit_place($ask, $bin) : pg_file_open_can_edit($ask, $file['folder_id'] ?? $file['folder'] ?? 0))
            && !pg_file_open_attachment_shown($ask, $id, $answer['designed'])
            && !pg_file_open_own_record($ask, $id)) {
            return $refuse('attachment');
        }
    }

    $answer['open'] = true;

    return $answer;
}

// Whether the person sent this file with a record of theirs that a page shows
// them (pg_record_file_own_access()). Asked only where the file would
// otherwise be refused, so the rule is loaded only there; pages are judged as
// the request's own person sees them.
function pg_file_open_own_record($ask, $file_id)
{
    $viewer = pg_file_open_viewer($ask);

    if (!$viewer['signed_in'] || !$viewer['session']) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/record_files.php');

    return pg_record_file_own_access($file_id, $viewer['id'], array_column($ask->files, 'id'));
}

/**
 * Why the folder's own access refuses a file, '' when it does not.
 *
 * @param stdClass $ask
 * @param int      $file_id
 * @param int      $folder_id
 * @param string   $type       get_access_control_type()
 * @param bool     $own_record set when a private folder let the file through
 *                             because the visitor sent it with their record
 * @return string
 */
function pg_file_open_folder_refusal($ask, $file_id, $folder_id, $type, &$own_record)
{
    if (!in_array($type, array('private', 'guest', 'registration', 'membership'), true)) {
        return '';
    }

    $viewer = pg_file_open_viewer($ask);

    if ($type === 'guest') {
        return ($viewer['signed_in'] || ($viewer['session'] && (($_SESSION['software']['guest'] ?? false) === true))) ? '' : 'guest';
    }

    if (!$viewer['signed_in']) {
        return $type;
    }

    if ($type === 'private') {
        $access = pg_file_open_memo($ask, 'private ' . $folder_id, function () use ($folder_id, $viewer) {
            return pg_folder_private_access($folder_id, $viewer['id'], $viewer['role']);
        });

        if (!$access['expired'] && $access['access']) {
            return '';
        }

        // The user who sent the file with a record of theirs opens it where a
        // page shows them that record.
        $own_record = pg_file_open_own_record($ask, $file_id);

        return $own_record ? '' : ($access['expired'] ? 'private_ended' : 'private');
    }

    // Whoever may edit a member folder needs no membership.
    if (($type === 'membership') && !$viewer['member'] && !pg_file_open_can_edit($ask, $folder_id)) {
        return ((string) $viewer['row']['member_id'] === '') ? 'membership_none' : 'membership_ended';
    }

    return '';
}

// Whether the person is the one a submitted form's record belongs to: the
// address its contact field holds is theirs and proven.
function pg_file_open_record_address($ask, $viewer, $form_id)
{
    $address = pg_file_open_joint($ask, 'address', $form_id, function () use ($ask) {
        return pg_file_open_record_ids($ask);
    }, function ($ids) {
        $rows = pg_file_open_rows(
            "SELECT form_data.form_id, form_data.data
            FROM form_data
            LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
            WHERE
                (form_data.form_id IN (" . implode(',', $ids) . "))
                AND (form_fields.contact_field = 'email_address')
            ORDER BY form_data.id ASC");

        // The first of a record counts.
        return is_array($rows) ? array_column(array_reverse($rows), 'data', 'form_id') : false;
    });

    return is_string($address)
        && pg_email_address_matches(pg_proven_email_address($viewer['id'], $viewer['row']['email_address']), $address);
}

// Whether the person watches a record on a page.
function pg_file_open_record_watched($ask, $viewer, $page_id, $form_id)
{
    // The lookup of a watcher by the account's address.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pasted_address.php');

    return pg_file_open_joint($ask, 'watched ' . $viewer['id'] . ' ' . (int) $page_id, $form_id, function () use ($ask) {
        return pg_file_open_record_ids($ask);
    }, function ($ids) use ($viewer, $page_id) {
        $rows = pg_file_open_rows(
            "SELECT DISTINCT item_id
            FROM watchers
            WHERE
                (
                    (user_id = '" . $viewer['id'] . "')
                    OR ((" . pg_email_address_sql('email_address', pg_proven_email_address($viewer['id'], $viewer['row']['email_address'])) . ") AND (email_address != ''))
                )
                AND (page_id = '" . (int) $page_id . "')
                AND (item_id IN (" . implode(',', $ids) . "))
                AND (item_type = 'submitted_form')");

        return is_array($rows) ? array_fill_keys(array_column($rows, 'item_id'), true) : false;
    }) === true;
}

/**
 * The live classic form item view of a page: layout, submitter_security,
 * submitted_form_editable_by_registered_user and the page's folder_id, null
 * when that is gone.
 *
 * @param stdClass $ask
 * @param int      $page_id
 * @param callable $others the other pages asked about, id => id
 * @return array|null|false null when the page has none, false when the query failed
 */
function pg_file_open_item_view($ask, $page_id, $others)
{
    return pg_file_open_joint($ask, 'item view', $page_id, $others, function ($ids) {
        $rows = pg_file_open_rows(
            "SELECT
                form_item_view_pages.page_id,
                form_item_view_pages.layout,
                form_item_view_pages.submitter_security,
                form_item_view_pages.submitted_form_editable_by_registered_user,
                page.page_folder AS folder_id
            FROM form_item_view_pages
            LEFT JOIN page ON form_item_view_pages.page_id = page.page_id
            WHERE
                (form_item_view_pages.page_id IN (" . implode(',', $ids) . "))
                AND (form_item_view_pages.collection = 'a')
            ORDER BY form_item_view_pages.id DESC");

        // The first of a page counts.
        return is_array($rows) ? array_column($rows, null, 'page_id') : false;
    });
}

// Whether a page's record view lets a record through for a reader
// (pg_record_file_page_view_records()): true, null when not, false when it
// could not be asked.
function pg_file_open_page_shows($ask, $view, $page_id, $form_id, $reader)
{
    return pg_file_open_joint($ask, 'shows ' . (int) $page_id . "\n" . implode("\n", $reader), $form_id, function () use ($ask) {
        return pg_file_open_record_ids($ask);
    }, function ($ids) use ($view, $page_id, $reader) {
        return pg_record_file_page_view_records($view, $page_id, $ids, $reader);
    });
}

/**
 * Whether a page shows a comment's or a submitted form's upload to the
 * person: the comment it came with, or the record it belongs to.
 *
 * @param stdClass $ask
 * @param int      $file_id
 * @param bool     $designed set when a page of the visual editor shows it
 * @return bool
 */
function pg_file_open_attachment_shown($ask, $file_id, &$designed)
{
    $viewer = pg_file_open_viewer($ask);

    // An attachment can belong to several comments when a page is duplicated;
    // one the person may see is enough.
    $comments = pg_file_open_facts($ask, 'comments');

    // Whether it is a comment's could not be read.
    if ($comments === false) {
        return false;
    }

    if (isset($comments[(int) $file_id])) {
        foreach ($comments[(int) $file_id] as $comment) {
            if (pg_file_open_comment_shown($ask, $viewer, $comment)) {
                return true;
            }
        }

        return false;
    }

    // Unlike comment attachments, a submitted form's belongs to one record.
    $submitted = pg_file_open_facts($ask, 'submitted');

    if (empty($submitted[(int) $file_id])) {
        return false;
    }

    $submitted_form = $submitted[(int) $file_id];

    // Whoever may edit the submitted form, on the forms screens.
    if ($viewer['signed_in'] && (($viewer['role'] < 3) || ($viewer['row']['manage_forms'] == 'yes'))
        && pg_file_open_can_edit($ask, $submitted_form['custom_form_folder_id'])) {
        return true;
    }

    // Every form list view that might show the attachment.
    $form_list_views = pg_file_open_joint($ask, 'lists', $submitted_form['custom_form_page_id'], function () use ($submitted) {
        $forms = array_map('intval', array_column($submitted, 'custom_form_page_id'));

        return array_combine($forms, $forms);
    }, function ($ids) {
        $rows = pg_file_open_rows(
            "SELECT
                form_list_view_pages.custom_form_page_id,
                page.page_id,
                form_list_view_pages.layout,
                form_list_view_pages.form_item_view_page_id,
                form_list_view_pages.viewer_filter,
                form_list_view_pages.viewer_filter_submitter,
                form_list_view_pages.viewer_filter_watcher,
                form_list_view_pages.viewer_filter_editor,
                page.page_folder AS folder_id
            FROM page
            LEFT JOIN form_list_view_pages ON page.page_id = form_list_view_pages.page_id
            WHERE
                (page.page_type = 'form list view')
                AND (form_list_view_pages.custom_form_page_id IN (" . implode(',', $ids) . "))");

        if (!is_array($rows)) {
            return false;
        }

        $lists = array();

        foreach ($rows as $row) {
            $lists[(int) $row['custom_form_page_id']][] = $row;
        }

        return $lists;
    });

    foreach ($form_list_views ? $form_list_views : array() as $form_list_view) {
        if (pg_file_open_list_shows($ask, $viewer, $form_list_view, $submitted_form)) {
            return true;
        }
    }

    // A page built in the visual editor shows a record through a form widget,
    // which the classic pages above know nothing of: a public record view or
    // list printing this field, on a page the visitor may view, for a record
    // its filters let through. Pages are judged as the request's own person
    // sees them.
    if (!$viewer['session']) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/record_files.php');

    return $designed = pg_record_file_designed_access(
        $submitted_form['custom_form_page_id'],
        $submitted_form['id'],
        $submitted_form['attachment_field_name'],
        false,
        false,
        pg_file_open_record_ids($ask));
}

// Whether the person sees one comment an attachment came with: its editor, or
// a reader of the page while the comments are on and this one is published. On
// a record it is seen by whoever the page shows the record.
function pg_file_open_comment_shown($ask, $viewer, $comment)
{
    if (pg_file_open_can_edit($ask, $comment['folder_id'])) {
        return true;
    }

    if (($comment['page_comments'] != 1) || ($comment['published'] != 1) || !pg_file_open_can_view($ask, $comment['folder_id'])) {
        return false;
    }

    if ($comment['item_type'] != 'submitted_form') {
        return true;
    }

    return pg_file_open_memo($ask, 'record ' . (int) $comment['page_id'] . ' ' . (int) $comment['item_id'], function () use ($ask, $viewer, $comment) {
        return pg_file_open_comment_record_shown($ask, $viewer, $comment)
            || pg_file_open_comment_record_moved($ask, $viewer, $comment);
    });
}

// The record a comment is about: null when it is gone, false when the query
// failed.
function pg_file_open_comment_record($ask, $form_id)
{
    return pg_file_open_joint($ask, 'record', $form_id, function () use ($ask) {
        return pg_file_open_record_ids($ask);
    }, function ($ids) {
        $rows = pg_file_open_rows(
            "SELECT
                forms.id,
                forms.page_id AS custom_form_page_id,
                forms.complete,
                forms.reference_code,
                forms.form_editor_user_id,
                forms.user_id AS submitter_user_id,
                page.page_folder AS custom_form_folder_id
            FROM forms
            LEFT JOIN page ON forms.page_id = page.page_id
            WHERE forms.id IN (" . implode(',', $ids) . ")");

        return is_array($rows) ? array_column($rows, null, 'id') : false;
    });
}

/**
 * Whether the page a comment stands on shows the person the record the
 * comment is about: a classic form item view by its submitter security, any
 * other page by its record view (pg_sw_record_comment_context() draws the
 * comments by the same: the access setting, then the filters). A record that
 * is gone, or that the page does not show, has no reader here.
 *
 * The person is $viewer, whoever's request it is; a record sent in this
 * browser session counts for the session's own person.
 *
 * @param stdClass $ask
 * @param array    $viewer  pg_file_open_viewer()
 * @param array    $comment page_id, page_type, item_id
 * @return bool
 */
function pg_file_open_comment_record_shown($ask, $viewer, $comment)
{
    $classic = ($comment['page_type'] == 'form item view');

    if ($classic) {
        $form_item_view = pg_file_open_item_view($ask, $comment['page_id'], function () use ($ask) {
            $pages = array();

            foreach (pg_file_open_facts($ask, 'comments') ?: array() as $comments) {
                foreach ($comments as $one) {
                    if ($one['page_type'] == 'form item view') {
                        $pages[(int) $one['page_id']] = (int) $one['page_id'];
                    }
                }
            }

            return $pages;
        });

        if (!is_array($form_item_view)) {
            return $form_item_view !== false;
        }
    }

    $submitted_form = pg_file_open_comment_record($ask, $comment['item_id']);

    if ($submitted_form === false) {
        return false;
    }

    if ($classic && ($form_item_view['submitter_security'] != 1)) {
        return !is_array($submitted_form) || empty($submitted_form['id'])
            || pg_file_open_classic_shown($ask, $viewer, $form_item_view, $submitted_form);
    }

    if (!is_array($submitted_form) || empty($submitted_form['id'])) {
        return false;
    }

    // The record's own staff read its messages whatever the page shows.
    if ($viewer['signed_in']
        && (($viewer['id'] == $submitted_form['form_editor_user_id'])
            || (isset($submitted_form['custom_form_folder_id']) && pg_file_open_can_edit($ask, $submitted_form['custom_form_folder_id'])))) {
        return true;
    }

    if ($classic) {
        return pg_file_open_record_own($ask, $viewer, $submitted_form, $comment['page_id']);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/record_files.php');

    $view = pg_file_open_memo($ask, 'record view ' . (int) $comment['page_id'], function () use ($comment) {
        return pg_record_file_page_view($comment['page_id']);
    });

    if (($view === null) || (pg_record_file_page_view_form($view) !== (int) $submitted_form['custom_form_page_id'])) {
        return false;
    }

    $access = pg_record_file_page_view_access($view);

    if ((($access === 'logged_in') && !$viewer['signed_in'])
        || (($access === 'submitter_only') && !pg_file_open_record_own($ask, $viewer, $submitted_form, $comment['page_id']))) {
        return false;
    }

    return pg_file_open_page_shows($ask, $view, $comment['page_id'], $submitted_form['id'], array(
        'username' => $viewer['signed_in'] ? (string) $viewer['row']['username'] : '',
        'email_address' => $viewer['signed_in'] ? (string) pg_proven_email_address($viewer['id'], $viewer['row']['email_address']) : '')) === true;
}

/**
 * Whether the comment is read on another page: the page it was written on no
 * longer shows its record, and one the person may open does, which shows the
 * comment beside its own (includes/fn/comment_record_threads.php; asked here
 * without functions.php). The caller has asked that the person may open the
 * page it was written on. A page of the reader's own records, or with a
 * filter on the person reading, stays closed.
 *
 * @param stdClass $ask
 * @param array    $viewer
 * @param array    $comment page_id, page_type, item_id
 * @return bool
 */
function pg_file_open_comment_record_moved($ask, $viewer, $comment)
{
    if (!$viewer['session'] || ($comment['page_type'] == 'form item view')) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/record_files.php');

    $view_of = function ($page_id) use ($ask) {
        return pg_file_open_memo($ask, 'record view ' . (int) $page_id, function () use ($page_id) {
            return pg_record_file_page_view($page_id);
        });
    };
    $left = $view_of($comment['page_id']);

    if (($left === null)
        || !pg_file_open_memo($ask, 'record refuses ' . (int) $comment['page_id'], function () use ($left) {
            return pg_record_file_page_view_refuses($left);
        })
        || (pg_file_open_page_shows($ask, $left, $comment['page_id'], $comment['item_id'], array('username' => '', 'email_address' => '')) !== null)
        || ((pg_record_file_page_view_access($left) === 'logged_in') && !$viewer['signed_in'])
        || !pg_file_open_comment_record($ask, $comment['item_id'])) {
        return false;
    }

    $person = array(
        'username' => $viewer['signed_in'] ? (string) $viewer['row']['username'] : '',
        'email_address' => $viewer['signed_in'] ? (string) pg_proven_email_address($viewer['id'], $viewer['row']['email_address']) : '');

    $form_page_id = pg_record_file_page_view_form($left);
    $pages = pg_file_open_memo($ask, 'record pages ' . $form_page_id, function () use ($form_page_id) {
        return pg_record_file_view_pages($form_page_id);
    });

    $views = array();

    foreach (array_diff_key($pages, array((int) $comment['page_id'] => true)) as $page_id => $viewable) {
        $view = $view_of($page_id);

        if (($view !== null) && (pg_record_file_page_view_form($view) === $form_page_id)) {
            $access = pg_record_file_page_view_access($view);
            $views[$page_id] = array($view, $viewable && !pg_record_file_view_compares_reader($view)
                && (($access === 'public') || (($access === 'logged_in') && $viewer['signed_in'])));
        }
    }

    foreach ($views as $page_id => list($view, $opens)) {
        if ($opens && pg_record_file_view_filters_records($view)
            && (pg_file_open_page_shows($ask, $view, $page_id, $comment['item_id'], $person) === true)) {
            return true;
        }
    }

    // A page without filters of its own takes the comment only as the one page
    // that shows the record (pg_comment_record_takes()).
    $shown = array();

    foreach ($views as $page_id => list($view, $opens)) {
        $shows = pg_file_open_page_shows($ask, $view, $page_id, $comment['item_id'], $person);

        if ($shows === true) {
            $shown[] = $opens;
        }

        // Shown by another too, or by one that could not be asked.
        if (($shows === false) || (count($shown) > 1)) {
            return false;
        }
    }

    return $shown === array(true);
}

// Whether a record is the person's: sent in this browser session, or by their
// account, or with their proven address, or watched by them on the page.
function pg_file_open_record_own($ask, $viewer, $submitted_form, $page_id)
{
    $sent = $viewer['session'] ? ($_SESSION['software']['submitted_form_reference_codes'] ?? null) : null;

    if (is_array($sent) && in_array((string) $submitted_form['reference_code'], $sent, true)) {
        return true;
    }

    return $viewer['signed_in']
        && (($viewer['id'] == $submitted_form['submitter_user_id'])
            || pg_file_open_record_address($ask, $viewer, $submitted_form['id'])
            || pg_file_open_record_watched($ask, $viewer, $page_id, $submitted_form['id']));
}

// Whether a classic form item view without submitter security shows the record
// to the person (pg_classic_record_shown()).
function pg_file_open_classic_shown($ask, $viewer, $form_item_view, $submitted_form)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_record_shown.php');

    $sent = $viewer['session'] ? ($_SESSION['software']['submitted_form_reference_codes'] ?? null) : null;

    return pg_classic_record_shown($form_item_view['submitter_security'], $submitted_form['complete'], array(
        'sent_here'           => is_array($sent) && in_array((string) $submitted_form['reference_code'], $sent, true),
        'user_id'             => $viewer['signed_in'] ? $viewer['id'] : 0,
        'submitter_id'        => $submitted_form['submitter_user_id'],
        'form_editor_user_id' => $submitted_form['form_editor_user_id'],
        'staff'               => $viewer['signed_in'] && (($viewer['role'] < 3)
            || (($viewer['row']['manage_forms'] == 'yes') && isset($submitted_form['custom_form_folder_id'])
                && pg_file_open_can_edit($ask, $submitted_form['custom_form_folder_id']))),
        'members_edit'        => ($form_item_view['submitted_form_editable_by_registered_user'] == 1)));
}

// Whether a classic form list view, or the item view it names, shows the
// record's attachment to the person.
function pg_file_open_list_shows($ask, $viewer, $form_list_view, $submitted_form)
{
    // The form's RSS media field counts as printed by every view of the
    // record: the software publishes that field's address as the record's
    // picture (og:image, the feed's enclosure) wherever the record is shown,
    // unless the field is for office use only.
    require_once(PG_FUNCTIONS_DIR . '/includes/record_files.php');
    $media = pg_record_file_media_open($submitted_form['attachment_field_rss_field'], $submitted_form['attachment_field_office_use_only']);
    $prints = function ($layout) use ($media, $submitted_form) {
        return $media || (preg_match('/\^\^' . preg_quote((string) $submitted_form['attachment_field_name'], '/') . '\^\^/i', (string) $layout) != 0);
    };

    // Whether the list prints the attachment on a page the visitor may view,
    // and whether its viewer filter lets the visitor in.
    $list_prints = $prints($form_list_view['layout']) && pg_file_open_can_view($ask, $form_list_view['folder_id']);
    $list_viewer = false;

    if ($list_prints) {
        if ($form_list_view['viewer_filter'] != 1) {
            $list_viewer = true;
        } elseif ($viewer['signed_in']) {
            $list_viewer = (($form_list_view['viewer_filter_editor'] == 1) && ($viewer['id'] == $submitted_form['form_editor_user_id']))
                || (($form_list_view['viewer_filter_submitter'] == 1)
                    && (($viewer['id'] == $submitted_form['submitter_user_id']) || pg_file_open_record_address($ask, $viewer, $submitted_form['id'])))
                || (($form_list_view['viewer_filter_watcher'] == 1)
                    && pg_file_open_record_watched($ask, $viewer, $form_list_view['form_item_view_page_id'], $submitted_form['id']));
        }

        // A record's file opens through the list when the list shows the
        // record (pg_record_file_classic_list_records()).
        if ($list_viewer) {
            require_once(PG_FUNCTIONS_DIR . '/includes/record_files.php');

            if (pg_file_open_joint($ask, 'list ' . (int) $form_list_view['page_id'] . ' ' . $viewer['id'], $submitted_form['id'], function () use ($ask) {
                return pg_file_open_record_ids($ask);
            }, function ($ids) use ($form_list_view, $submitted_form, $viewer) {
                return pg_record_file_classic_list_records($form_list_view, $submitted_form['custom_form_page_id'], $ids, $viewer['signed_in'] ? array(
                    'username' => (string) $viewer['row']['username'],
                    'email_address' => pg_proven_email_address($viewer['id'], $viewer['row']['email_address'])) : array());
            }) === true) {
                return true;
            }
        }
    }

    // The form item view the list names shows a record by its own rule. It is
    // asked unless the list's viewer filter kept the visitor out.
    if (($list_prints && !$list_viewer) || !$form_list_view['form_item_view_page_id']) {
        return false;
    }

    $form_item_view = pg_file_open_item_view($ask, $form_list_view['form_item_view_page_id'], function () use ($ask) {
        $pages = array();

        foreach ($ask->joint['lists'] ?? array() as $lists) {
            foreach ($lists ?: array() as $list) {
                $pages[(int) $list['form_item_view_page_id']] = (int) $list['form_item_view_page_id'];
            }
        }

        unset($pages[0]);

        return $pages;
    });

    // The item view page may be gone (form_item_view_page_id is not cleared
    // when the page is deleted, and a missing folder would read as public).
    if (!is_array($form_item_view) || !isset($form_item_view['folder_id'])
        || !$prints($form_item_view['layout']) || !pg_file_open_can_view($ask, $form_item_view['folder_id'])) {
        return false;
    }

    if ($form_item_view['submitter_security'] != 1) {
        return pg_file_open_classic_shown($ask, $viewer, $form_item_view, $submitted_form);
    }

    // Shown to the record's own people alone.
    return $viewer['signed_in']
        && (($viewer['id'] == $submitted_form['form_editor_user_id'])
            || ($viewer['id'] == $submitted_form['submitter_user_id'])
            || pg_file_open_record_address($ask, $viewer, $submitted_form['id'])
            || pg_file_open_record_watched($ask, $viewer, $form_item_view['page_id'], $submitted_form['id']));
}
