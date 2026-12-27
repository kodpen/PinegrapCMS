<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Workspace notes an erased account wrote for itself. They go with the
 * account, as its own plans do: the note, its earlier versions, and the
 * files that lie in the note's folder and are used nowhere else. Two kinds
 * stay: a note a channel owns, which is the channel's by then, and a note
 * somebody else still reads, whose writer is shown as a former member once
 * the account is gone.
 *
 * What the account kept around notes goes as well: its lock, its groups
 * nobody else sees, what it was given to read, the marks of notes brought in
 * from elsewhere.
 *
 * pg_privacy_own_notes_erase() is the ws_notes entry of
 * pg_privacy_erase_tables(); the dry run and the erasure ask the same
 * condition, and so does the export.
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
 * The condition on ws_notes that matches the notes only these accounts read
 * (pure). A share counts while its channel or its person is still there; one
 * account of the person sharing with another of theirs does not count.
 *
 * @param array $user_ids
 * @param bool  $channel_notes whether ws_notes.owner_channel_id is there
 * @return string '' when there is no account
 */
function pg_privacy_own_notes_where(array $user_ids, $channel_notes = true)
{
    $ids = array();

    foreach ($user_ids as $id) {
        if ((int) $id > 0) {
            $ids[(int) $id] = (int) $id;
        }
    }

    if (!$ids) {
        return '';
    }

    $in = implode(',', $ids);

    return "ws_notes.user_id IN (" . $in . ")"
        . ($channel_notes ? " AND ws_notes.owner_channel_id = 0" : '') . "
        AND NOT EXISTS (SELECT 1 FROM ws_note_shares s WHERE s.note_id = ws_notes.id
            AND (EXISTS (SELECT 1 FROM ws_channels c WHERE c.id = s.channel_id)
                OR (s.user_id NOT IN (" . $in . ") AND EXISTS (SELECT 1 FROM user u WHERE u.user_id = s.user_id))))";
}

/**
 * The same condition for this site; '' when it has no notes.
 *
 * @param array $user_ids
 * @return string
 */
function _pg_privacy_own_notes_here(array $user_ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');

    if (!pg_user_ws_load() || !ws_notes_ready()) {
        return '';
    }

    return pg_privacy_own_notes_where($user_ids, ws_note_channel_owner_ready());
}

/**
 * Counts the notes that go with the accounts, and deletes them when the
 * erasure runs.
 *
 * @param array $user_ids
 * @param bool  $apply
 * @return int how many notes
 */
function pg_privacy_own_notes_erase(array $user_ids, $apply)
{
    $where = _pg_privacy_own_notes_here($user_ids);

    if ($where === '') {
        return 0;
    }

    if (!$apply) {
        return (int) db_value("SELECT COUNT(*) FROM ws_notes WHERE " . $where);
    }

    $notes = (array) db_items("SELECT * FROM ws_notes WHERE " . $where . " ORDER BY id");

    foreach ($notes as $note) {
        // What is found through the note goes before its row, so an erasure
        // that ends in between finds the rest again. An emptied text names
        // none of the note's files.
        db("UPDATE ws_notes SET body = '' WHERE id = '" . (int) $note['id'] . "'");

        if (ws_note_versions_ready()) {
            db("DELETE FROM ws_note_versions WHERE note_id = '" . (int) $note['id'] . "'");
        }

        if (function_exists('ws_blocks_index')) {
            ws_blocks_index('note', (int) $note['id'], '');
        }

        // The question asked of an assistant in the note is a copy of its text.
        if (pg_schema_has('ws_ai_requests', 'note_reply')) {
            db("UPDATE ws_ai_requests SET note_text = '', note_reply = '',
                status = IF(status IN ('queued', 'sent', 'running'), 'cancelled', status)
                WHERE note_id = '" . (int) $note['id'] . "'");
        }

        _pg_privacy_own_note_files_delete(_pg_privacy_own_note_folders(isset($note['folder_id']) ? (int) $note['folder_id'] : 0));
        ws_note_delete_rows($note, 0);
    }

    _pg_privacy_own_notes_leftovers($user_ids);

    return count($notes);
}

/**
 * A note's folder and the folders below it, the deepest last. A folder
 * another note or a channel has is not one of them.
 *
 * @param int $folder_id
 * @return array<int,int>
 */
function _pg_privacy_own_note_folders($folder_id)
{
    if (($folder_id <= 0) || !db_value("SELECT 1 FROM folder WHERE folder_id = '" . (int) $folder_id . "'")) {
        return array();
    }

    $ids = array((int) $folder_id);

    for ($level = $ids; $level;) {
        $level = array_map('intval', (array) db_values("SELECT folder_id FROM folder WHERE folder_parent IN (" . implode(',', $level) . ")"));

        foreach (array('ws_channels', 'ws_notes') as $table) {
            if ($level && pg_schema_has($table, 'folder_id')) {
                $level = array_diff($level, array_map('intval', (array) db_values("SELECT folder_id FROM " . $table . " WHERE folder_id IN (" . implode(',', $level) . ")")));
            }
        }

        $level = array_diff($level, $ids);
        $ids = array_merge($ids, $level);
    }

    return $ids;
}

/**
 * Deletes the files of a note's folders that nothing else uses, then
 * the folders left empty. A file in use stays where it is, open to an
 * administrator alone, and its folder loses the note's title.
 *
 * @param array<int,int> $folder_ids the deepest last
 * @param string         $name       what a folder that stays is called, '' for a note's
 */
function _pg_privacy_own_note_files_delete(array $folder_ids, $name = '')
{
    if (!$folder_ids) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/explorer/recycle_bin.php');

    $files = (array) db_items("SELECT id, name FROM files WHERE folder IN (" . implode(',', $folder_ids) . ")
        AND design = 0 AND activated_desktop_theme = 0 AND activated_mobile_theme = 0");
    $named = array_flip(pg_record_files_named(array_column($files, 'id')));
    $gone = array();

    foreach ($files as $file) {
        if (!isset($named[(int) $file['id']]) && !_pg_privacy_own_note_file_shown($file)) {
            $gone[] = $file;
        }
    }

    // A folder below the note's may have been opened to the public.
    pg_cloudflare_note_files(array_column($gone, 'id'));
    pg_record_files_delete($gone);

    pg_picture_load();

    foreach ($gone as $file) {
        pg_file_versions_delete_file($file['id']);
        pg_recycle_forget('file', $file['id']);
    }

    foreach (array_reverse($folder_ids) as $id) {
        $held = db_value("SELECT (SELECT COUNT(*) FROM folder WHERE folder_parent = '" . $id . "')
            + (SELECT COUNT(*) FROM page WHERE page_folder = '" . $id . "')
            + (SELECT COUNT(*) FROM files WHERE folder = '" . $id . "')");

        // A query that failed answers nothing, and the folder stays.
        if ((string) $held === '0') {
            db("DELETE FROM aclfolder WHERE aclfolder_folder = '" . $id . "'");
            db("DELETE FROM folder WHERE folder_id = '" . $id . "'");
            pg_recycle_forget('folder', $id);
        } else {
            // The folder carries the note's title as its name.
            db("UPDATE folder SET folder_name = '" . e(($name !== '') ? $name . ' (' . $id . ')' : pg_privacy_own_note_folder_name($id)) . "' WHERE folder_id = '" . $id . "'");
        }
    }
}

/**
 * The name of a deleted note's folder that stays because a file in it is in
 * use: it says nothing of the note, and its number tells it from another.
 *
 * @param int $folder_id
 * @return string
 */
function pg_privacy_own_note_folder_name($folder_id)
{
    return lang('Files of a deleted note') . ' (' . (int) $folder_id . ')';
}

/**
 * Whether a text of the site, a gallery, a message or another note shows the
 * file by its name: the places "Where used" reads.
 *
 * @param array $file id, name
 * @return bool
 */
function _pg_privacy_own_note_file_shown(array $file)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/explorer/handle_file_usage.php');

    $name = pg_explorer_usage_search_name($file['name'], $file['id']);

    if ($name === '') {
        return false;
    }

    $likes = array();

    foreach (pg_explorer_file_usage_name_forms($name) as $form) {
        $likes[] = '%' . addcslashes($form, '\\%_') . '%';
    }

    $places = pg_explorer_file_usage_text_columns() + array('ws_messages' => array('body'), 'ws_notes' => array('body'), 'ws_tasks' => array('description'));

    foreach (pg_explorer_file_usage_gallery_sources() as $source) {
        $places[$source['xref']] = array($source['column']);
    }

    foreach ($places as $table => $columns) {
        $columns = array_filter($columns, function ($column) use ($table) {
            return pg_schema_has($table, $column);
        });

        if ($columns && db_value("SELECT 1 FROM " . $table . " WHERE " . pg_explorer_file_usage_like_where($columns, $likes) . " LIMIT 1")) {
            return true;
        }
    }

    return false;
}

/**
 * What the accounts kept around notes. A group they shared stays with its
 * notes, for the people who read it.
 *
 * @param array $user_ids
 */
function _pg_privacy_own_notes_leftovers(array $user_ids)
{
    $mine = _pg_privacy_export_in('user_id', $user_ids);

    if ($mine === '') {
        return;
    }

    if (ws_note_groups_ready()) {
        db("DELETE FROM ws_note_group_shares WHERE " . $mine);
        db("DELETE FROM ws_note_groups WHERE " . $mine . " AND NOT EXISTS (SELECT 1 FROM ws_note_group_shares s WHERE s.group_id = ws_note_groups.id)");
        db("DELETE FROM ws_note_places WHERE " . $mine . " AND NOT EXISTS (SELECT 1 FROM ws_note_groups g WHERE g.id = ws_note_places.group_id AND g.user_id = ws_note_places.user_id)");
    }

    foreach (array('ws_note_shares', 'ws_note_sources', 'ws_note_locks', 'ws_note_deletions') as $table) {
        if (pg_schema_has($table, 'user_id')) {
            db("DELETE FROM " . $table . " WHERE " . $mine);
        }
    }
}

/**
 * The notes that would go with the accounts, for the personal data export:
 * which there are, when they were written and how many files they hold. The
 * title and the text are the writer's own: whoever runs the export would read
 * them, so they are not in it (pg_privacy_own_notes_line() says so).
 *
 * @param array $user_ids
 * @param int   $limit at most this many, 0 for all
 * @return array rows, truncated
 */
function pg_privacy_own_notes_export(array $user_ids, $limit)
{
    $where = _pg_privacy_own_notes_here($user_ids);

    if ($where === '') {
        return array('rows' => array(), 'truncated' => false);
    }

    $notes = (array) db_items("SELECT id, folder_id, created_at, updated_at FROM ws_notes WHERE " . $where . " ORDER BY id"
        . (((int) $limit > 0) ? " LIMIT " . ((int) $limit + 1) : ''));
    $truncated = ((int) $limit > 0) && (count($notes) > (int) $limit);
    $rows = array();

    foreach ($truncated ? array_slice($notes, 0, (int) $limit) : $notes as $note) {
        $folders = _pg_privacy_own_note_folders((int) $note['folder_id']);

        $rows[] = array(
            'record'     => 'note',
            'id'         => $note['id'],
            'created_at' => $note['created_at'],
            'updated_at' => $note['updated_at'],
            'files'      => $folders ? (int) db_value("SELECT COUNT(*) FROM files WHERE folder IN (" . implode(',', $folders) . ")") : 0,
        );
    }

    return array('rows' => $rows, 'truncated' => $truncated);
}

/**
 * The line an export holding own notes carries, on the screen, in the JSON
 * file and in the PDF summary; '' when it holds none.
 *
 * @param array $rows the export's Workspace rows
 * @return string
 */
function pg_privacy_own_notes_line(array $rows)
{
    foreach ($rows as $row) {
        if (($row['record'] ?? '') === 'note') {
            return lang('Own Workspace notes are listed by number, dates and file count only: with the title or the text, whoever runs the export would read a private note.');
        }
    }

    return '';
}
