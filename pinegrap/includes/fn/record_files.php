<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which files a record (a submitted form, a collection item) owns. A record
 * owns a file only when the file is an upload (files.attachment = 1) that
 * nothing outside the rows being removed names: another record's form_data
 * row, or any other place that holds a file by id (a signature, a comment's
 * or a chat's attachment, a contact's picture, a volunteer document, a
 * Workspace message...). A library picture (attachment = 0), which the
 * designer's Preview may set as a record's picture, is only shown by the
 * record and never goes with it.
 *
 * Every path that lets a record's file go (the upload replace and removal,
 * the record's delete, a field's delete, the personal data erasure) asks
 * pg_record_files_owned() and deletes the files row and the file on disk
 * only for the ids it gives back; for the others only the form_data row
 * goes. Uploads only a record's History names (a restore and the Preview's
 * picture change keep the file they replace) go when the revisions naming
 * them go and nothing names them any more (pg_record_revision_files_unnamed()).
 *
 * The places a file is held by id are the ones the file manager's
 * "Where used" lists (includes/explorer/handle_file_usage.php), the other
 * id columns of the schema (pg_record_file_id_uses()) and the columns that
 * keep ids as a comma list (pg_record_file_id_list_uses()).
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
 * The columns outside form_data that hold a files.id: table => columns. A
 * file's own versions and translations belong to the file and are no use.
 * short_links.file_id is a VARCHAR holding the id of the file a short link
 * opens.
 *
 * @return array<string,array<int,string>>
 */
function pg_record_file_id_uses()
{
    return array(
        'form_signatures'        => array('file_id'),
        'comments'               => array('file_id'),
        'contacts'               => array('file_id'),
        'chat_messages'          => array('attachment_file_id'),
        'volunteer_documents'    => array('file_id'),
        'erp_signatures'         => array('file_id'),
        'file_translation'       => array('picture_file_id'),
        'system_theme_css_rules' => array('file_id'),
        'ws_messages'            => array('file_id'),
        'ws_poll_options'        => array('file_id'),
        'ws_tasks'               => array('cover_file_id'),
        'ws_voice'               => array('file_id'),
        'ws_canvas_parts'        => array('file_id'),
        'ws_file_edits'          => array('original_file_id', 'edited_file_id'),
        'short_links'            => array('file_id'),
    );
}

/**
 * The columns that hold files.id values as a comma list: table => columns.
 * A mail draft keeps the files chosen for it in draft_files, which no
 * message names until the mail is sent.
 *
 * @return array<string,array<int,string>>
 */
function pg_record_file_id_list_uses()
{
    return array(
        'ws_mail_items' => array('draft_files'),
    );
}

/**
 * The positive ids a comma list holds, each once (pure).
 *
 * @param mixed $value
 * @return array<int,int> ascending
 */
function pg_record_file_id_list_ids($value)
{
    $ids = array();

    foreach (explode(',', is_scalar($value) ? (string) $value : '') as $part) {
        $part = trim($part);

        if (ctype_digit($part) && ((int) $part > 0)) {
            $ids[(int) $part] = (int) $part;
        }
    }

    sort($ids);

    return array_values($ids);
}

/**
 * The REGEXP that matches a comma list naming one of the ids as a whole
 * item, so 1 never matches 12; '' for no id (pure). Made of digits and
 * REGEXP signs only.
 *
 * @param array $ids
 * @return string
 */
function pg_record_file_id_list_regexp(array $ids)
{
    $clean = array();

    foreach ($ids as $id) {
        if ((is_int($id) || (is_string($id) && ctype_digit($id))) && ((int) $id > 0)) {
            $clean[(int) $id] = (int) $id;
        }
    }

    return $clean ? '(^|,) *(' . implode('|', $clean) . ') *(,|$)' : '';
}

/**
 * The ids a record owns among its files (pure): uploads (attachment = 1)
 * that nothing else names.
 *
 * @param array $files rows of files: id, attachment
 * @param array $named ids something else still names
 * @return array<int,int> ascending
 */
function pg_record_file_owned_ids(array $files, array $named)
{
    $named = array_flip(array_map('intval', $named));
    $owned = array();

    foreach ($files as $file) {
        $id = isset($file['id']) ? (int) $file['id'] : 0;

        if (($id > 0) && isset($file['attachment']) && ((int) $file['attachment'] === 1) && !isset($named[$id])) {
            $owned[$id] = $id;
        }
    }

    sort($owned);

    return array_values($owned);
}

/**
 * The file ids the given values_json strings of record_revisions hold
 * (pure): a file is stored as {"file_id": n} (pg_record_revision_values()).
 *
 * @param array $values_json_list
 * @return array<int,int> ascending, unique
 */
function pg_record_revision_file_ids(array $values_json_list)
{
    $ids = array();

    foreach ($values_json_list as $values_json) {
        foreach (pg_record_revision_decode($values_json) as $list) {
            foreach ((array) $list as $value) {
                if (is_array($value) && !empty($value['file_id']) && ((int) $value['file_id'] > 0)) {
                    $ids[(int) $value['file_id']] = (int) $value['file_id'];
                }
            }
        }
    }

    sort($ids);

    return array_values($ids);
}

/**
 * The LIKE pattern a revision's values_json names a file by. The closing
 * brace keeps 1 from matching 12.
 *
 * @param int $file_id
 * @return string
 */
function pg_record_revision_file_pattern($file_id)
{
    return '%{"file_id":' . (int) $file_id . '}%';
}

/**
 * The ids among the given ones that some place outside form_data holds
 * (pg_record_file_id_uses()).
 *
 * @param array<int,int>       $ids
 * @param array<string,string> $leaving_uses table => SQL condition matching
 *                             the rows of it that go with the file
 * @return array<int,int>
 */
function _pg_record_files_used_elsewhere(array $ids, array $leaving_uses = array())
{
    $named = array();

    if (!$ids) {
        return $named;
    }

    // Quoted: short_links.file_id is a VARCHAR, compared as the string it
    // holds; an INT column takes the quoted numbers as well.
    $in = "'" . implode("','", array_map('intval', $ids)) . "'";

    foreach (pg_record_file_id_uses() as $table => $columns) {
        foreach ($columns as $column) {
            if (!pg_schema_has($table, $column)) {
                continue;
            }

            $stays = (isset($leaving_uses[$table]) && ((string) $leaving_uses[$table] !== '')) ? " AND NOT (" . $leaving_uses[$table] . ")" : '';

            foreach (db_values("SELECT DISTINCT " . $column . " FROM " . $table . " WHERE " . $column . " IN (" . $in . ")" . $stays) as $id) {
                $named[] = (int) $id;
            }
        }
    }

    $regexp = pg_record_file_id_list_regexp($ids);

    foreach (pg_record_file_id_list_uses() as $table => $columns) {
        foreach ($columns as $column) {
            if (($regexp === '') || !pg_schema_has($table, $column)) {
                continue;
            }

            foreach (db_values("SELECT " . $column . " FROM " . $table . " WHERE " . $column . " REGEXP '" . $regexp . "'") as $list) {
                $named = array_merge($named, pg_record_file_id_list_ids($list));
            }
        }
    }

    return $named;
}

/**
 * The ids among the given ones that something still names: a form_data row
 * outside the ones that go, or another place that holds a file by id.
 *
 * @param array<int,int>       $ids
 * @param string               $leaving      SQL condition on form_data rows that go, '' for none
 * @param array<string,string> $leaving_uses see _pg_record_files_used_elsewhere()
 * @return array<int,int>
 */
function pg_record_files_named(array $ids, $leaving = '', array $leaving_uses = array())
{
    $ids = array_filter(array_map('intval', $ids));

    if (!$ids) {
        return array();
    }

    $named = db_values(
        "SELECT DISTINCT file_id FROM form_data
        WHERE (file_id IN (" . implode(',', $ids) . "))" . (((string) $leaving !== '') ? " AND NOT (" . $leaving . ")" : ''));

    return array_merge(array_map('intval', $named), _pg_record_files_used_elsewhere($ids, $leaving_uses));
}

/**
 * The files a record may delete among those its removed rows name: the
 * uploads that no form_data row outside them names and that no other place
 * holds by id. The caller deletes the files row and the file on disk only
 * for these; for the rest only its form_data rows go.
 *
 * @param array  $file_ids file ids the rows name
 * @param string $leaving  SQL condition on form_data columns matching the
 *                         rows that go (built from integers only); '' when
 *                         the rows are deleted already
 * @param array<string,string> $leaving_uses table => SQL condition matching
 *                         rows of another place that go too (an erased
 *                         person's contacts)
 * @return array<int,array> rows of files (id, name) the record owns
 */
function pg_record_files_owned(array $file_ids, $leaving = '', array $leaving_uses = array())
{
    $ids = array();

    foreach ($file_ids as $id) {
        if ((int) $id > 0) {
            $ids[(int) $id] = (int) $id;
        }
    }

    if (!$ids) {
        return array();
    }

    $owned = array();

    // A field deleted for every record can name thousands of files.
    foreach (array_chunk(array_values($ids), 500) as $chunk) {
        $in = implode(',', $chunk);
        $files = db_items("SELECT id, name, attachment FROM files WHERE id IN (" . $in . ")", 'id');

        if (!$files) {
            continue;
        }

        $named = pg_record_files_named(array_keys($files), $leaving, $leaving_uses);

        foreach (pg_record_file_owned_ids(array_values($files), $named) as $id) {
            $owned[] = array('id' => $id, 'name' => (string) $files[$id]['name']);
        }
    }

    return $owned;
}

/**
 * Deletes the files rows and the files on disk of the given files.
 *
 * @param array $files rows of files: id, name
 * @return array<int,string> names of the files deleted
 */
function pg_record_files_delete(array $files)
{
    $deleted = array();

    pg_cloudflare_note_files(array_column($files, 'id'));

    foreach ($files as $file) {
        if (db_q("DELETE FROM files WHERE id = ?", array((string) (int) $file['id']))) {
            if ((string) $file['name'] !== '') {
                @unlink(FILE_DIRECTORY_PATH . '/' . basename((string) $file['name']));
            }

            $deleted[] = (string) $file['name'];
        }
    }

    return $deleted;
}

/**
 * The uploads among the files removed revisions named that nothing names
 * any more: no form_data row outside the rows that go, no other place, and
 * no revision row outside the ones that go. A file id read from an old
 * revision may since have been given out again to another feature's file,
 * which then stays.
 *
 * @param array  $file_ids          file ids the removed revisions named
 * @param string $leaving_data      SQL condition on form_data rows that go
 * @param string $leaving_revisions SQL condition on record_revisions rows
 *                                  that go; '' when deleted already
 * @return array<int,array> rows of files (id, name)
 */
function pg_record_revision_files_unnamed(array $file_ids, $leaving_data = '', $leaving_revisions = '')
{
    $out = array();

    foreach (pg_record_files_owned($file_ids, $leaving_data) as $file) {
        $named = db_value(
            "SELECT 1 FROM record_revisions
            WHERE (values_json LIKE '" . escape(pg_record_revision_file_pattern($file['id'])) . "')"
            . (((string) $leaving_revisions !== '') ? " AND NOT (" . $leaving_revisions . ")" : '') . "
            LIMIT 1");

        if (!$named) {
            $out[] = $file;
        }
    }

    return $out;
}

/**
 * Deletes the record_revisions rows matching a condition, then the uploads
 * only those rows named (pg_record_revision_files_unnamed()).
 *
 * @param string $where SQL condition on record_revisions (built from
 *                      integers only)
 * @param int    $limit at most this many rows, 0 for all
 * @return int rows removed
 */
function pg_record_revisions_delete_where($where, $limit = 0)
{
    $limit = ($limit > 0) ? " LIMIT " . (int) $limit : '';

    $revision_ids = array_map('intval', db_values("SELECT revision_id FROM record_revisions WHERE " . $where . " ORDER BY revision_id" . $limit));

    if (!$revision_ids) {
        return 0;
    }

    $holders = array();
    $removed = 0;

    // Only the rows that hold a file are read whole.
    foreach (array_chunk($revision_ids, 200) as $chunk) {
        $in = implode(',', $chunk);

        foreach (db_items(
            "SELECT form_id, values_json FROM record_revisions
            WHERE (revision_id IN (" . $in . ")) AND (values_json LIKE '%{\"file_id\":%')") as $row) {
            foreach (pg_record_revision_decode($row['values_json']) as $field_id => $list) {
                foreach (pg_record_revision_file_ids(array(json_encode(array($field_id => $list)))) as $file_id) {
                    $holders[$file_id] = array((int) $row['form_id'], (int) $field_id);
                }
            }
        }

        if (db("DELETE FROM record_revisions WHERE revision_id IN (" . $in . ")")) {
            $removed += max(0, (int) mysqli_affected_rows(db::$con));
        }
    }

    if ($holders) {
        $files = pg_record_revision_files_unnamed(array_keys($holders));

        pg_record_files_delete($files);

        // A picture the Preview replaced was open until now; its address
        // leads on to the one the field has.
        foreach ($files as $file) {
            pg_record_old_file_keep($holders[$file['id']][0], $holders[$file['id']][1], $file['name']);
        }
    }

    return $removed;
}
