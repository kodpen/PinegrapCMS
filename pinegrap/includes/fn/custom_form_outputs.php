<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: what a submitted custom form leaves outside the
// submission - how long an answer written to the contact may be, and the
// folder its uploads and signatures are filed in.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * How many characters the contact column a field is connected to holds, read
 * from the column itself: the session is not strict, so a longer answer
 * would lose its end there without a word. 0 for a field that is not
 * connected, a column with no declared length and every type but the ones a
 * visitor types plain text into.
 *
 * @param array      $field   form_fields row: type, wysiwyg, contact_field
 * @param array|null $lengths contacts column => length, null to read them
 * @return int
 */
function pg_cf_contact_width($field, $lengths = null)
{
    static $read = null;

    $type = isset($field['type']) ? (string) $field['type'] : '';
    $column = isset($field['contact_field']) ? (string) $field['contact_field'] : '';

    if (
        !in_array($type, array('text box', 'text area', 'email address'), true)
        || (($type === 'text area') && !empty($field['wysiwyg']))
        || !pg_cf_contact_column($column)
    ) {
        return 0;
    }

    if ($lengths === null) {
        if ($read === null) {
            $read = pg_import_column_lengths(db_items("SHOW COLUMNS FROM contacts"));
        }

        $lengths = $read;
    }

    return (int) ($lengths[$column] ?? 0);
}

/**
 * The error an answer gets when it is longer than the field's own maximum
 * length or than the contact column it is written to, as HTML; null when it
 * passes. The shorter length is the one named. The column holds a line break
 * as it was posted, as two characters, where the field's own maximum counts
 * it once.
 *
 * @param array $field form_fields row: type, wysiwyg, maxlength, label
 * @param mixed $value the posted value
 * @param int   $width the contact column's length (pg_cf_contact_width()), 0
 *                     when the answer is not held to it
 * @return string|null
 */
function pg_cf_answer_length_error($field, $value, $width)
{
    $error = pg_cf_max_length_error($field, $value);
    $own = max(0, (int) ($field['maxlength'] ?? 0));

    if (($width <= 0) || (($error !== null) && ($own <= $width))) {
        return $error;
    }

    $over = pg_cf_max_length_error(
        array('maxlength' => $width) + $field,
        is_array($value) ? $value : str_replace("\r\n", "\n\n", (string) $value));

    return ($over !== null) ? $over : $error;
}

/**
 * The maxlength a field's box is drawn with: its own maximum length or the
 * contact column's, whichever is shorter; 0 for none.
 *
 * @param array      $field      form_fields row: type, wysiwyg, contact_field, maxlength
 * @param bool       $to_contact whether the form writes to the contact
 * @param array|null $lengths    as pg_cf_contact_width() takes it
 * @return int
 */
function pg_cf_box_max_length($field, $to_contact, $lengths = null)
{
    $own = max(0, (int) ($field['maxlength'] ?? 0));
    $width = $to_contact ? pg_cf_contact_width($field, $lengths) : 0;

    return (($width > 0) && (($own === 0) || ($width < $own))) ? $width : $own;
}

/**
 * The names of a tree's hidden inputs, lower-cased, as keys. Pure.
 *
 * @param array $tree a designer tree
 * @return array name => true
 */
function pg_cf_hidden_input_names($tree)
{
    $names = array();

    if (!is_array($tree)) {
        return $names;
    }

    if ((($tree['type'] ?? '') === 'semantic') && (strtolower((string) ($tree['props']['tag'] ?? '')) === 'input')) {
        $attrs = _pg_cf_node_attrs($tree);

        if (strtolower((string) ($attrs['type'] ?? '')) === 'hidden') {
            $names[mb_strtolower(pg_cf_clean_field_name($attrs['name'] ?? ''), 'UTF-8')] = true;
        }
    }

    foreach ((array) ($tree['children'] ?? array()) as $child) {
        $names += pg_cf_hidden_input_names($child);
    }

    return $names;
}

/**
 * Whether the page's designed form draws the field as a hidden input. Its
 * value comes from the design or the page address, so an error about it
 * would stop a visitor who can change nothing.
 *
 * @param int   $page_id the form's page
 * @param array $field   form_fields row: name
 * @return bool
 */
function pg_cf_field_drawn_hidden($page_id, $field)
{
    $name = mb_strtolower((string) ($field['name'] ?? ''), 'UTF-8');

    foreach (_pg_cf_page_form_widgets($page_id) as $widget) {
        if (isset(pg_cf_hidden_input_names($widget['tree'])[$name])) {
            return true;
        }
    }

    return false;
}

/**
 * The folder a form's upload goes into instead of one in the Recycle Bin.
 *
 * A folder outside the bin is kept. One in the bin gives way to the folder it
 * was deleted from, when that one is not more open: a private folder that
 * lay in a public one has no such answer. Whoever may open a folder may open
 * the ones below it (pg_folder_private_access()), so a private folder's
 * parent, private too, lets nobody new in. Pure.
 *
 * @param array $rows      folder_id => folder_parent, folder_access_control_type
 * @param int   $folder_id the chosen folder
 * @param int   $bin_id    the Recycle Bin folder, 0 for none
 * @param array $origins   folder in the bin => the folder it was deleted from
 * @return int 0 when no such folder is left: also for a folder that is gone
 */
function pg_cf_upload_folder_pick($rows, $folder_id, $bin_id, $origins)
{
    $folder_id = (int) $folder_id;
    $bin_id = (int) $bin_id;

    if (!isset($rows[$folder_id])) {
        return 0;
    }

    if (!pg_folder_in_bin_chain($rows, $folder_id, $bin_id)) {
        return $folder_id;
    }

    // Up to the first folder outside the bin, through the place each deleted
    // folder came from; the first type met on the way is the chosen folder's.
    $type = '';
    $current = $folder_id;
    $visited = array();

    while (pg_folder_in_bin_chain($rows, $current, $bin_id)) {
        if (($current === $bin_id) || isset($visited[$current])) {
            return 0;
        }

        $visited[$current] = true;

        if ($type === '') {
            $type = (string) $rows[$current]['folder_access_control_type'];
        }

        $parent = (int) $rows[$current]['folder_parent'];
        $current = ($parent === $bin_id) ? (int) ($origins[$current] ?? 0) : $parent;
    }

    if (!isset($rows[$current])) {
        return 0;
    }

    $open = array('private' => 0, 'membership' => 1, 'registration' => 2, 'guest' => 3, 'public' => 4);
    $found = pg_folder_access_resolve($rows, $current, $bin_id);

    if ($type === '') {
        $type = $found;
    }

    return (($open[$found] ?? 4) <= ($open[$type] ?? 0)) ? $current : 0;
}

/**
 * The folder a file or signature sent with a form (custom, product or
 * juror's, by a visitor or by staff) is stored in: the chosen
 * one, or, when it is in the Recycle Bin (whose purge deletes its files) or
 * gone, the one pg_cf_upload_folder_pick() finds, else the private "Form
 * uploads" folder under the top folder, made on first use.
 *
 * @param mixed $folder_id form_fields.upload_folder_id or an option's
 * @return int
 */
function pg_cf_upload_folder($folder_id)
{
    $folder_id = (int) $folder_id;

    if ($folder_id <= 0) {
        return $folder_id;
    }

    $rows = array();

    foreach ((array) db_items("SELECT folder_id, folder_parent, folder_access_control_type FROM folder") as $row) {
        $rows[(int) $row['folder_id']] = $row;
    }

    $bin_id = (int) pg_recycle_bin_folder_id();
    $origins = array();

    if (pg_folder_in_bin_chain($rows, $folder_id, $bin_id)) {
        foreach ((array) db_items("SELECT item_id, original_parent_id FROM recycle_bin WHERE item_type = 'folder'") as $row) {
            $origins[(int) $row['item_id']] = (int) $row['original_parent_id'];
        }
    }

    $picked = pg_cf_upload_folder_pick($rows, $folder_id, $bin_id, $origins);

    if ($picked > 0) {
        return $picked;
    }

    // The site's own language, not the visitor's, so there is one folder.
    return pg_cf_private_folder(pg_log_lang(array('string' => 'Form uploads')), $folder_id);
}

/**
 * The private folder of this name under the top folder, made on first use.
 * One in the Recycle Bin is not taken.
 *
 * @param string $name
 * @param int    $else the answer when there is no top folder or it cannot be
 *                     made
 * @return int
 */
function pg_cf_private_folder($name, $else = 0)
{
    $folder_id = (int) $else;
    $top = db_item("SELECT folder_id, folder_level FROM folder WHERE folder_parent = '0' ORDER BY folder_id LIMIT 1");
    $top_id = is_array($top) ? (int) ($top['folder_id'] ?? 0) : 0;

    if ($top_id <= 0) {
        return $folder_id;
    }

    $rows = array();

    foreach ((array) db_items("SELECT folder_id, folder_parent, folder_access_control_type FROM folder") as $row) {
        $rows[(int) $row['folder_id']] = $row;
    }

    $bin_id = (int) pg_recycle_bin_folder_id();

    foreach ((array) db_values("SELECT folder_id FROM folder WHERE folder_parent = '" . $top_id . "' AND folder_name = '" . e($name) . "' AND folder_access_control_type = 'private' ORDER BY folder_id") as $found) {
        if (!pg_folder_in_bin_chain($rows, (int) $found, $bin_id)) {
            return (int) $found;
        }
    }

    db("INSERT INTO folder (folder_name, folder_parent, folder_level, folder_order, folder_access_control_type,
            folder_archived, folder_style, mobile_style_id, folder_timestamp, folder_user)
        VALUES ('" . e($name) . "', '" . $top_id . "', '" . ((int) $top['folder_level'] + 1) . "', '9997', 'private', '0', '0', '0', UNIX_TIMESTAMP(), '" . (defined('USER_ID') ? (int) USER_ID : 0) . "')");
    $made = (int) mysqli_insert_id(db::$con);

    if ($made <= 0) {
        return $folder_id;
    }

    log_activity(pg_log_lang(array('string' => 'folder ({var:1}) was created', 'vars' => array($name))), $_SESSION['sessionusername'] ?? '');

    return $made;
}

/**
 * What a visitor sent back with an error is told about the files they had
 * chosen: a browser never fills a file box in again, so a file nobody
 * complained about would be missing from the next try without a word. ''
 * when no such file was sent. Pure but for lang().
 *
 * @param array $fields form_fields rows: id, type, label
 * @param array $files  $_FILES, the boxes the form did not draw emptied
 * @param array $errors field id => error, whose own text names the file
 * @return string HTML
 */
function pg_cf_files_again_message($fields, $files, $errors)
{
    $names = array();

    foreach ((array) $fields as $field) {
        $name = $files[$field['id']]['name'] ?? '';

        if (($field['type'] !== 'file upload') || !is_string($name) || ($name === '') || isset($errors[$field['id']])) {
            continue;
        }

        $label = rtrim(trim(strip_tags((string) (function_exists('pg_tr_label') ? pg_tr_label($field['label']) : $field['label']))), ': ');
        $names[] = ($label !== '') ? $label . ' (' . pg_basename($name) . ')' : pg_basename($name);
    }

    return $names ? lang(array('string' => 'Please choose these files again, they were not kept: {var:1}', 'vars' => h(implode(', ', $names)))) : '';
}

/**
 * A custom form's markup with its Save for Later button free of the browser's
 * own checks. Saving for later asks for no answer (custom_form.php), but
 * without formnovalidate the browser holds the form back at the first empty
 * required field, and only a form that is already full could be saved. A
 * site's stored layout holds the button as it was generated, so the attribute
 * is added to the drawn markup. Pure.
 *
 * @param string $html
 * @return string
 */
function pg_cf_save_button_unchecked($html)
{
    $done = preg_replace_callback(
        '/<(?:button|input)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i',
        function ($tag) {
            if (
                !preg_match('/\sname\s*=\s*(["\']?)save_button\1(?=[\s\/>])/i', $tag[0])
                || preg_match('/\sformnovalidate\b/i', $tag[0])
            ) {
                return $tag[0];
            }

            return preg_replace('/(\s*\/?)>$/', ' formnovalidate$1>', $tag[0]);
        },
        (string) $html);

    return ($done === null) ? (string) $html : $done;
}
