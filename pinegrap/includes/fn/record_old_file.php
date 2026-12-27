<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The earlier file names of a record's upload fields. A replaced upload the
 * record owns is deleted at once, and its address was already in a newsletter,
 * a feed reader or a page a CDN keeps. form_old_file keeps its name beside the
 * record and the field (not the file that replaced it), so the visitor
 * is sent on to the file the field has at that moment and nothing chains
 * (pg_record_old_file_send()).
 *
 * A file's name is its address and is unique over the whole site, folders do
 * not count; a new upload passes over a kept name (get_unique_name()), and a
 * name belongs to the field that had it last. So two records never answer for
 * each other.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The earlier names an upload field of a record keeps; older ones are dropped.
const PG_RECORD_OLD_FILE_MAX = 20;

// Whether the table is there (before its upgrade step nothing is kept).
function pg_record_old_file_ready()
{
    return pg_schema_has('form_old_file', 'file_name');
}

/**
 * Keeps the name of a file that a record's upload field had and that another
 * one has just replaced.
 *
 * @param int    $form_id  forms.id
 * @param int    $field_id form_fields.id
 * @param string $name     files.name
 */
function pg_record_old_file_keep($form_id, $field_id, $name)
{
    $form_id = (int) $form_id;
    $field_id = (int) $field_id;
    $name = (string) $name;

    if (($form_id <= 0) || ($field_id <= 0) || ($name === '') || !pg_record_old_file_ready()) {
        return;
    }

    db("DELETE FROM form_old_file WHERE file_name = '" . e($name) . "'");
    db("INSERT INTO form_old_file (form_id, form_field_id, file_name, created_at)
        VALUES ('" . $form_id . "', '" . $field_id . "', '" . e($name) . "', '" . time() . "')");

    $drop = pg_record_old_address_overflow(
        db_values("SELECT id FROM form_old_file WHERE form_id = '" . $form_id . "' AND form_field_id = '" . $field_id . "'"),
        PG_RECORD_OLD_FILE_MAX);

    if ($drop) {
        db("DELETE FROM form_old_file WHERE id IN (" . implode(',', $drop) . ")");
    }
}

/**
 * Keeps the name of an upload another file has just taken the place of while
 * the History still holds it (the Preview's picture change, a restore). A
 * library picture only shown by the record keeps its address for itself, and
 * a file taken away without a new one leads nowhere.
 *
 * @param int $form_id  forms.id
 * @param int $field_id form_fields.id
 * @param int $old_id   files.id the field had
 * @param int $new_id   files.id it has now
 */
function pg_record_old_file_replaced($form_id, $field_id, $old_id, $new_id)
{
    if (((int) $old_id > 0) && ((int) $new_id > 0) && ((int) $old_id !== (int) $new_id) && pg_record_old_file_ready()) {
        pg_record_old_file_keep($form_id, $field_id, db_value("SELECT name FROM files WHERE (id = '" . (int) $old_id . "') AND (attachment = '1')"));
    }
}

/**
 * Whether a file name still leads to a record's file, so a new upload takes
 * another one: a phone sends every photo as image.jpg, and the old address
 * would show another record's.
 *
 * @param string $name
 * @return bool
 */
function pg_record_old_file_kept($name)
{
    return pg_record_old_file_ready()
        && (bool) db_value("SELECT 1 FROM form_old_file WHERE file_name = '" . e((string) $name) . "' LIMIT 1");
}

/**
 * Drops the kept names of a record, or of a field on every record.
 *
 * @param string $column form_id or form_field_id
 * @param int    $id
 */
function pg_record_old_file_delete($column, $id)
{
    if (((int) $id > 0) && in_array($column, array('form_id', 'form_field_id'), true) && pg_record_old_file_ready()) {
        db("DELETE FROM form_old_file WHERE " . $column . " = '" . (int) $id . "'");
    }
}

/**
 * The file an old name leads to: the one the upload field of a complete record
 * has now. Null for any other name, a field left without a file and a record
 * gone or taken off the site.
 *
 * @param string|null $name null for the newest kept name of all
 * @return array|null files row (id, name, folder, attachment) with the record's
 *                    form_id, form_page_id and field_name
 */
function pg_record_old_file_now($name)
{
    $row = db_item(
        "SELECT files.id, files.name, files.folder, files.attachment,
            forms.id AS form_id, forms.page_id AS form_page_id, form_fields.name AS field_name
        FROM form_old_file
        INNER JOIN forms ON forms.id = form_old_file.form_id AND forms.complete = 1
        INNER JOIN form_data ON form_data.form_id = form_old_file.form_id AND form_data.form_field_id = form_old_file.form_field_id AND form_data.file_id > 0
        INNER JOIN form_fields ON form_fields.id = form_old_file.form_field_id
        INNER JOIN files ON files.id = form_data.file_id"
        . (($name !== null) ? " WHERE form_old_file.file_name = '" . e((string) $name) . "'" : '') . "
        ORDER BY form_old_file.id DESC
        LIMIT 1");

    return (is_array($row) && !empty($row['id'])) ? $row : null;
}

/**
 * Whether the visitor may open the file an old name leads to: 'everyone' for
 * a file any visitor may open, 'visitor' for one this signed-in visitor may,
 * '' for neither. Never wider than get_file.php, which asks again at the
 * file's own address; a member's file that only a classic page shows stays ''.
 *
 * @param array $file pg_record_old_file_now()
 * @return string
 */
function pg_record_old_file_opens($file)
{
    if (pg_file_open_to_everyone($file['id'])) {
        return 'everyone';
    }

    if (!defined('USER_LOGGED_IN') || !USER_LOGGED_IN) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/record_files.php');

    if (check_view_access($file['folder']) == true) {
        if (((int) $file['attachment'] !== 1)
            || (check_edit_access($file['folder']) == true)
            || pg_record_file_designed_access($file['form_page_id'], $file['form_id'], $file['field_name'])) {
            return 'visitor';
        }
    }

    return pg_record_file_own_access($file['id'], (int) USER_ID) ? 'visitor' : '';
}

/**
 * Where an old address sends the visitor, from the site's root: the file's
 * name of today and what was asked for with it (a picture's width). Pure.
 *
 * @param string $path the site's base path (PATH)
 * @param string $name files.name
 * @param array  $get  the request's query parameters
 * @return string
 */
function pg_record_old_file_location($path, $name, $get)
{
    unset($get['page']);

    return $path . rawurlencode($name) . ($get ? '?' . http_build_query($get) : '');
}

/**
 * Sends the visitor of a missing address on when a record's file had it, with
 * a temporary answer no shared cache keeps: the file may be replaced again.
 *
 * Asked where a page is about to answer 404 (pg_short_link_not_found()), so a
 * live page, file or short link wins, and a visitor who may not open the file
 * reads the very page an unknown address gets. The time tells nothing either:
 * an unknown name asks the same of the newest kept one and does nothing with
 * the answer.
 *
 * @param string $name the missing address
 */
function pg_record_old_file_send($name)
{
    // A file's name has an extension; a page's address asks nothing here.
    if ((strpos((string) $name, '.') === false) || !pg_record_old_file_ready()) {
        return;
    }

    $newest = pg_record_old_file_now(null);
    $file = pg_record_old_file_now($name);
    $asked = $file ?: $newest;
    $opens = $asked ? pg_record_old_file_opens($asked) : '';

    if (!$file || ($opens === '')) {
        return;
    }

    header('Cache-Control: ' . (($opens === 'everyone') ? 'private, max-age=300' : 'private, no-store'));
    header_remove('Pragma');
    header_remove('Expires');
    header('Location: ' . URL_SCHEME . HOSTNAME . pg_record_old_file_location(PATH, (string) $file['name'], $_GET), true, 302);
    exit();
}
