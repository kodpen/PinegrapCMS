<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A collection item's fields corrected in place from the Page Design
 * Studio's Preview: which fields can be written there and with which
 * control, who may write them, and the save itself.
 *
 * The save goes the way the item's edit screen (edit_submitted_form.php)
 * writes a field: the same type and kind checks
 * (pg_submitted_form_check_field()), the same form_data rows
 * (pg_submitted_form_save_value()), the address name made again from the
 * Title or slug field, and a revision of the item with the source
 * 'designer' (includes/fn/record_revisions.php). It never touches a page's
 * tree: a record's save is apart from the design, its undo and Publish.
 *
 * A field someone else changed after the Preview read it is not written:
 * the caller sends, beside each new value, the value it started from, and a
 * field whose stored value is neither comes back as a conflict with both
 * values. Nothing is written while any field is in conflict.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

// The liveform the save checks its values in; emptied before and after.
const PG_REC_EDIT_LIVEFORM = 'pg_record_edit_in_place';

// The most fields one save may carry.
const PG_REC_EDIT_MAX_FIELDS = 100;

// The most characters one field takes in place, whatever its own length
// (the external API's ceiling for a long text body).
const PG_REC_EDIT_MAX_LENGTH = 200000;

/**
 * The control a field is edited with, '' when it is not edited from the
 * Preview: 'text' (a text box, an e-mail address, a plain text area),
 * 'rich' (a formatted text area), 'number' (a number kind), 'date' (a
 * date), 'picture' (an image kind of a file upload), 'address' (a slug
 * kind, the text the record's address is made from), 'choice' (a single
 * pick list or radio buttons), 'check' (check boxes or a pick list of
 * several values) and 'reference' (a reference kind, the codes of another
 * collection's records). Products, pages, rows, files other than pictures,
 * times, signatures and information fields stay on the item's own screen.
 * Pure.
 *
 * @param array  $field  form_fields row: type, wysiwyg, multiple
 * @param string $kind   pg_coll_field_kinds() kind of the field, '' for none
 * @return string
 */
function pg_rec_edit_control($field, $kind = '')
{
    $type = (string) ($field['type'] ?? '');
    $kind = (string) $kind;

    if ($kind === 'image') {
        return ($type === 'file upload') ? 'picture' : '';
    }

    if ($kind === 'reference') {
        return in_array($type, array('text box', 'pick list', 'radio button', 'check box'), true) ? 'reference' : '';
    }

    if (in_array($kind, array('product', 'page', 'rows'), true)) {
        return '';
    }

    if ($kind === 'number') {
        return ($type === 'text box') ? 'number' : '';
    }

    if ($kind === 'slug') {
        return ($type === 'text box') ? 'address' : '';
    }

    switch ($type) {
        case 'text box':
        case 'email address':
            return 'text';
        case 'text area':
            return !empty($field['wysiwyg']) ? 'rich' : 'text';
        case 'date':
            return 'date';
        case 'pick list':
            return !empty($field['multiple']) ? 'check' : 'choice';
        case 'radio button':
            return 'choice';
        case 'check box':
            return 'check';
    }

    return '';
}

/**
 * How a field holding several values joins them into the one string the
 * Preview reads, compares and sends: "\n" between the rows of check boxes
 * or of a pick list of several values, ',' for a reference text box (one
 * row holding the codes), '' for a field of one value. Pure.
 *
 * @param array  $field    form_fields row: type, multiple
 * @param string $control  pg_rec_edit_control()
 * @return string
 */
function pg_rec_edit_separator($field, $control)
{
    $type = (string) ($field['type'] ?? '');

    if (!in_array($control, array('check', 'reference'), true)) {
        return '';
    }

    if (($type === 'check box') || (($type === 'pick list') && !empty($field['multiple']))) {
        return "\n";
    }

    return (($control === 'reference') && ($type === 'text box')) ? ',' : '';
}

/**
 * A value as the field's form_data rows take it: a list of the non-empty
 * parts for a field of rows ("\n"), else the string. Pure.
 *
 * @param string $value
 * @param string $separator  pg_rec_edit_separator()
 * @return string|array
 */
function pg_rec_edit_value_rows($value, $separator)
{
    if ($separator !== "\n") {
        return (string) $value;
    }

    return array_values(array_filter(array_map('trim', explode("\n", (string) $value)), 'strlen'));
}

/**
 * Whether a person may write an item's fields in place: whoever its edit
 * screen lets save it as the forms' manager, a Manager or above, or a user
 * with Manage Forms who may edit the folder of the item's form. A form
 * editor or a submitter, who reach the screen only through a site's form
 * item view page, does not. Pure.
 *
 * @param array $user         validate_user(): role, manage_forms
 * @param bool  $folder_edit  check_edit_access() of the form page's folder
 * @return bool
 */
function pg_rec_edit_may($user, $folder_edit)
{
    if (!is_array($user) || !isset($user['role'])) {
        return false;
    }

    return ((int) $user['role'] <= 2) || (!empty($user['manage_forms']) && $folder_edit);
}

/**
 * Whether a person's content changes wait for approval on this site
 * (includes/fn/content_proposals.php): the switch is on and they are a
 * content level (roles 2 and 3). Such a change is not written in place.
 * Pure.
 *
 * @param array $user
 * @param bool  $approval_on  pg_content_proposals_on()
 * @return bool
 */
function pg_rec_edit_waits($user, $approval_on)
{
    return $approval_on && is_array($user) && ((int) ($user['role'] ?? 0) >= 2);
}

/**
 * The sent changes as field id => array('value', 'base'), strings only, or
 * a string saying why they are refused. Each change is
 * array('field_id', 'value', 'base'); 'base' is the value the caller
 * started from. Pure.
 *
 * @param mixed $changes
 * @return array|string
 */
function pg_rec_edit_changes($changes)
{
    if (!is_array($changes) || !$changes) {
        return lang('No change was sent.');
    }

    if (count($changes) > PG_REC_EDIT_MAX_FIELDS) {
        return lang('Too many fields were sent.');
    }

    $out = array();

    foreach ($changes as $change) {
        $id = is_array($change) && isset($change['field_id']) && is_scalar($change['field_id']) ? (int) $change['field_id'] : 0;

        if (
            ($id <= 0)
            || !array_key_exists('value', $change) || !is_scalar($change['value'] ?? '')
            || !array_key_exists('base', $change) || !is_scalar($change['base'] ?? '')
        ) {
            return lang('Each change must be an object of {field_id, value, base}.');
        }

        $out[$id] = array('value' => (string) $change['value'], 'base' => (string) $change['base']);
    }

    return $out;
}

/**
 * What a save does with each sent field, against the stored values: a
 * field already holding the new value is left ('same'); one still holding
 * the value the caller started from is written ('write'); any other is a
 * conflict, someone having changed it meanwhile ('conflicts', with the
 * caller's value as 'mine' and the stored one as 'theirs'). A field with
 * no stored value reads as ''. Pure.
 *
 * @param array $changes  pg_rec_edit_changes()
 * @param array $current  field id => stored value
 * @return array write (id => value), same (ids), conflicts (id => mine, theirs)
 */
function pg_rec_edit_plan($changes, $current)
{
    $plan = array('write' => array(), 'same' => array(), 'conflicts' => array());

    foreach ($changes as $id => $change) {
        $stored = isset($current[$id]) ? (string) $current[$id] : '';

        if ($stored === $change['value']) {
            $plan['same'][] = (int) $id;
        } elseif ($stored === $change['base']) {
            $plan['write'][(int) $id] = $change['value'];
        } else {
            $plan['conflicts'][(int) $id] = array('mine' => $change['value'], 'theirs' => $stored);
        }
    }

    return $plan;
}

/**
 * A field's stored value as the in-place save compares and writes it: a
 * picture as its file id ('' for none), a field of rows as its rows' data
 * joined by "\n" in id order, any other control as the data of its first
 * form_data row. Pure.
 *
 * @param string $control    pg_rec_edit_control()
 * @param array  $rows       the field's form_data rows in id order: data, file_id
 * @param string $separator  pg_rec_edit_separator()
 * @return string
 */
function pg_rec_edit_stored($control, $rows, $separator = '')
{
    if (!$rows) {
        return '';
    }

    if ($separator === "\n") {
        return implode("\n", array_values(array_filter(array_map(function ($row) {
            return trim((string) ($row['data'] ?? ''));
        }, $rows), 'strlen')));
    }

    $row = reset($rows);

    // A picture is its files row; one kept as an address in `data` (a
    // template's sample record, an import) is that address, as the site
    // draws it: the Preview shows it and can remove or replace it. It is
    // never sent back unchanged, so it never meets the files row check.
    if ($control === 'picture') {
        if ((int) ($row['file_id'] ?? 0) > 0) {
            return (string) (int) $row['file_id'];
        }

        return trim((string) ($row['data'] ?? ''));
    }

    return (string) ($row['data'] ?? '');
}

/**
 * The item a save or a read is for: its forms row with the page, folder and
 * name of its form; null when there is none or its form is not a
 * collection.
 *
 * @param int $form_id  forms.id
 * @return array|null
 */
function pg_rec_edit_record($form_id)
{
    $form_id = (int) $form_id;

    if (($form_id <= 0) || !pg_coll_ready()) {
        return null;
    }

    $row = db_item(
        "SELECT
            forms.id,
            forms.page_id,
            forms.reference_code,
            forms.address_name,
            forms.complete,
            forms.contact_id,
            page.page_folder AS folder_id,
            custom_form_pages.form_name
        FROM forms
        INNER JOIN page ON page.page_id = forms.page_id
        INNER JOIN custom_form_pages ON custom_form_pages.page_id = forms.page_id
        WHERE forms.id = '" . $form_id . "' AND custom_form_pages.collection = '1'
        LIMIT 1");

    // A collection in the Recycle Bin is offline and purged with it: its
    // items are not written from a Preview.
    if (!$row || pg_folder_binned((int) $row['folder_id'])) {
        return null;
    }

    return $row;
}

/**
 * The fields of an item's form that are edited in place, in form order,
 * each with its control and its stored value, and the picture's file name.
 *
 * @param array $record  pg_rec_edit_record()
 * @return array field id => row (id, name, label, type, wysiwyg, required,
 *               rss_field, office_use_only, control, value, file_name)
 */
function pg_rec_edit_fields($record)
{
    $page_id = (int) $record['page_id'];
    $kinds = pg_coll_field_kinds($page_id);
    $fields = array();

    foreach ((array) db_items(
        "SELECT id, name, label, type, wysiwyg, multiple, required, maxlength, rss_field, office_use_only
        FROM form_fields
        WHERE page_id = '" . $page_id . "'
        ORDER BY sort_order ASC, id ASC") as $field
    ) {
        $control = pg_rec_edit_control($field, $kinds[(int) $field['id']]['kind'] ?? '');

        if ($control !== '') {
            $field['control'] = $control;
            $field['separator'] = pg_rec_edit_separator($field, $control);
            $field['options'] = array();
            $field['reference_page_id'] = (int) ($kinds[(int) $field['id']]['reference_page_id'] ?? 0);
            $field['value'] = '';
            $field['file_name'] = '';
            $fields[(int) $field['id']] = $field;
        }
    }

    if (!$fields) {
        return array();
    }

    $fields = pg_rec_edit_with_options($page_id, $fields);

    $rows = array();

    foreach ((array) db_items(
        "SELECT form_data.form_field_id, form_data.data, form_data.file_id, files.name AS file_name
        FROM form_data
        LEFT JOIN files ON files.id = form_data.file_id
        WHERE form_data.form_id = '" . (int) $record['id'] . "'
            AND form_data.form_field_id IN (" . implode(',', array_keys($fields)) . ")
        ORDER BY form_data.id ASC") as $row
    ) {
        $rows[(int) $row['form_field_id']][] = $row;
    }

    foreach ($fields as $id => $field) {
        $fields[$id]['value'] = pg_rec_edit_stored($field['control'], $rows[$id] ?? array(), $field['separator']);

        if (($field['control'] === 'reference') && ($field['reference_page_id'] > 0)) {
            $fields[$id]['options'] = pg_reference_visitor_options($field['reference_page_id'], array_column($rows[$id] ?? array(), 'data'));
        }

        if ($field['control'] === 'rich') {
            $fields[$id]['value'] = pg_rec_edit_rich_out($fields[$id]['value'], PATH);
        }

        if (($field['control'] === 'picture') && ($fields[$id]['value'] !== '')) {
            // A picture kept as an address names itself.
            $fields[$id]['file_name'] = ctype_digit($fields[$id]['value'])
                ? (string) ($rows[$id][0]['file_name'] ?? '')
                : $fields[$id]['value'];
        }
    }

    return $fields;
}

/**
 * The fields of choices with their options, as value => label in the
 * form's order: a choice or check box field its option rows, a reference
 * field the records of the collection it points into that the site shows
 * (pg_reference_visitor_options(); pg_rec_edit_fields() adds the stored
 * ones). A choice or check box field with no
 * option rows (a lone box) has nothing to choose and is left out.
 *
 * @param int   $page_id  the form's page
 * @param array $fields   field id => row with control
 * @return array
 */
function pg_rec_edit_with_options($page_id, $fields)
{
    $ids = array();

    foreach ($fields as $id => $field) {
        if (in_array($field['control'], array('choice', 'check'), true)) {
            $ids[] = (int) $id;
        }
    }

    if ($ids) {
        foreach ((array) db_items(
            "SELECT form_field_id, label, value
            FROM form_field_options
            WHERE page_id = '" . (int) $page_id . "' AND form_field_id IN (" . implode(',', $ids) . ")
            ORDER BY sort_order ASC, id ASC") as $option
        ) {
            $value = (string) $option['value'];
            $fields[(int) $option['form_field_id']]['options'][$value] = ((string) $option['label'] !== '') ? (string) $option['label'] : $value;
        }
    }

    foreach ($fields as $id => $field) {
        if ($field['control'] === 'reference') {
            $fields[$id]['options'] = ($field['reference_page_id'] > 0) ? pg_reference_visitor_options($field['reference_page_id']) : array();
        } elseif (in_array($field['control'], array('choice', 'check'), true) && !$field['options']) {
            unset($fields[$id]);
        }
    }

    return $fields;
}

/**
 * A field's options as the Preview reads them: a list of {value, label},
 * since a code of digits would lose its order as an object key. Pure.
 *
 * @param array $options  value => label
 * @return array
 */
function pg_rec_edit_options_out($options)
{
    $out = array();

    foreach ((array) $options as $value => $label) {
        $out[] = array('value' => (string) $value, 'label' => (string) $label);
    }

    return $out;
}

/**
 * The fields as the Preview reads them: id, name, label, control, required,
 * rss (the RSS role, which a bound post title or picture names), value,
 * file_name. Pure.
 *
 * @param array $fields  pg_rec_edit_fields()
 * @return array
 */
function pg_rec_edit_fields_out($fields)
{
    $out = array();

    foreach ($fields as $field) {
        $out[] = array(
            'id' => (int) $field['id'],
            'name' => (string) $field['name'],
            'label' => (string) $field['label'],
            'control' => $field['control'],
            'required' => !empty($field['required']),
            'rss' => (string) ($field['rss_field'] ?? ''),
            'value' => $field['value'],
            'file_name' => $field['file_name'],
            'multiline' => (($field['type'] ?? '') === 'text area') && ($field['control'] === 'text'),
            'separator' => (string) ($field['separator'] ?? ''),
            'options' => pg_rec_edit_options_out($field['options'] ?? array()),
        );
    }

    return $out;
}

/**
 * A formatted text as the item's screen and the site draw it: cleaned as
 * staff text (pg_sanitize_rich_text()) and its {path} placeholders filled.
 * The Preview puts it into its own document, so an event handler or a
 * script stored in the field must not come with it; the save compares and
 * writes in this same form. Pure.
 *
 * @param string $html  the stored form_data value
 * @param string $path  the site path, PATH
 * @return string
 */
function pg_rec_edit_rich_out($html, $path)
{
    $html = pg_sanitize_rich_text((string) $html, 'staff');

    if ($html === '') {
        return '';
    }

    return str_replace(array('href="{path}', 'src="{path}', 'value="{path}'), array('href="' . $path, 'src="' . $path, 'value="' . $path), $html);
}

/**
 * Why a value cannot be kept in a field, '' when it can: a required field
 * emptied (a formatted text holding tags and no words or picture is empty),
 * a line of text or a number over the field's own length, any value over
 * PG_REC_EDIT_MAX_LENGTH. Lengths count characters. Pure.
 *
 * @param array  $field  label, control, required, maxlength
 * @param string $value
 * @return string  HTML, as a liveform message
 */
function pg_rec_edit_value_refusal($field, $value)
{
    $value = (string) $value;
    $control = (string) ($field['control'] ?? '');
    $label = h(function_exists('pg_tr_label') ? pg_tr_label((string) ($field['label'] ?? '')) : (string) ($field['label'] ?? ''));

    $empty = ($control === 'rich')
        ? ((trim(html_entity_decode(strip_tags($value), ENT_QUOTES, 'UTF-8'), " \t\n\r\0\x0B\xC2\xA0") === '') && !preg_match('~<(img|video|iframe|hr)\b~i', $value))
        : (trim($value) === '');

    if (!empty($field['required']) && $empty) {
        return lang(array('string' => '{var:1} is required.', 'vars' => $label));
    }

    $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    $limit = (int) ($field['maxlength'] ?? 0);

    if (($limit <= 0) || !in_array($control, array('text', 'number', 'address'), true) || ($limit > PG_REC_EDIT_MAX_LENGTH)) {
        $limit = PG_REC_EDIT_MAX_LENGTH;
    }

    if ($length > $limit) {
        return lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array($label, (string) $limit)));
    }

    return '';
}

/**
 * Whether a formatted text is sent as its own markup written out in words:
 * the field holds tags, the sent value has none, and read once more it has
 * the field's first tag again. A Studio window opened before an update sent
 * a text this way; stored, the site would print the tags. Pure.
 *
 * @param string $value   the value sent, as pg_rec_edit_rich_out() gives it
 * @param string $stored  the value the field holds
 * @return bool
 */
function pg_rec_edit_markup_as_words($value, $stored)
{
    $tag = '~<[a-z][^>]*>~i';

    return preg_match($tag, (string) $stored, $first)
        && !preg_match($tag, (string) $value)
        && (strpos(html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $first[0]) !== false);
}

/**
 * The item's title, as the foot bar names it: the first Title field's value,
 * else its reference code. Pure.
 *
 * @param array $record  pg_rec_edit_record()
 * @param array $fields  pg_rec_edit_fields()
 * @return string
 */
function pg_rec_edit_title($record, $fields)
{
    foreach ($fields as $field) {
        if (($field['rss_field'] === 'title') && (trim((string) $field['value']) !== '')) {
            return trim(strip_tags((string) $field['value']));
        }
    }

    return (string) $record['reference_code'];
}

/**
 * Whether the session user may write an item in place, and whether their
 * change would wait for approval.
 *
 * @param array $user
 * @param array $record  pg_rec_edit_record()
 * @return array may, waits
 */
function pg_rec_edit_rights($user, $record)
{
    $may = pg_rec_edit_may($user, ((int) ($user['role'] ?? 3) <= 2) || pg_page_edit_access((int) $record['page_id'], (int) $record['folder_id']));
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/content_proposals.php');
    $approval_on = pg_content_proposals_on();

    return array('may' => $may, 'waits' => $may && pg_rec_edit_waits($user, $approval_on));
}

/**
 * The item as the Preview reads it before an edit.
 *
 * @param array $user
 * @param int   $form_id
 * @return array status (ok, missing, denied), may, waits, record, fields
 */
function pg_rec_edit_read($user, $form_id)
{
    $record = pg_rec_edit_record($form_id);

    if (!$record) {
        return array('status' => 'missing', 'message' => lang('This item could not be found.'));
    }

    $rights = pg_rec_edit_rights($user, $record);

    if (!$rights['may']) {
        return array('status' => 'denied', 'message' => lang('Access denied.'));
    }

    $fields = pg_rec_edit_fields($record);

    return array(
        'status' => 'ok',
        'may' => true,
        'waits' => $rights['waits'],
        'record' => pg_rec_edit_record_out($record, $fields),
        'fields' => pg_rec_edit_fields_out($fields),
    );
}

/**
 * The item's own part of an answer. Pure.
 *
 * @param array $record
 * @param array $fields
 * @return array
 */
function pg_rec_edit_record_out($record, $fields)
{
    return array(
        'id' => (int) $record['id'],
        'form_page_id' => (int) ($record['page_id'] ?? 0),
        'reference_code' => (string) $record['reference_code'],
        'address_name' => (string) $record['address_name'],
        'title' => pg_rec_edit_title($record, $fields),
        'form_name' => (string) $record['form_name'],
        'complete' => !empty($record['complete']),
    );
}

/**
 * Why a picture field cannot take a file, '' when it can: the file must be
 * in the files table, named as an image and in a folder the person may see.
 *
 * @param string $value  the file id, '' for none
 * @return string
 */
function pg_rec_edit_picture_refusal($value)
{
    if ($value === '') {
        return '';
    }

    if (!ctype_digit($value)) {
        return lang('Please choose an image (JPG, PNG, GIF or WebP).');
    }

    $file = db_item("SELECT id, name, folder, attachment, design FROM files WHERE id = '" . (int) $value . "' LIMIT 1");

    if (
        !pg_rec_edit_picture_file_ok($file, $file && pg_folder_binned((int) $file['folder']), $file && (pg_files_beyond_folder(array($file)) !== array()))
        || !check_view_access((int) $file['folder'])
    ) {
        return lang('Please choose an image (JPG, PNG, GIF or WebP).');
    }

    return '';
}

/**
 * Whether a files row may be a record's picture, by the pickers' rule
 * (pg_picker_files_where()): an image name, in a folder, not an attachment
 * (another record's form upload, a volunteer document), not a design file,
 * not in the Recycle Bin (purged with it) and not one that belongs to
 * something beside its folder, as a team chat's does.
 * A file id can be sent by hand, so the save asks what "Choose a
 * picture…" would offer. Pure.
 *
 * @param array|null $file    files row: name, folder, attachment, design
 * @param bool       $binned  its folder is in the Recycle Bin
 * @param bool       $beyond  pg_files_beyond_folder() names it
 * @return bool
 */
function pg_rec_edit_picture_file_ok($file, $binned, $beyond)
{
    return is_array($file)
        && pg_coll_image_name_ok((string) ($file['name'] ?? ''))
        && ((int) ($file['folder'] ?? 0) > 0)
        && empty($file['attachment'])
        && empty($file['design'])
        && !$binned
        && !$beyond;
}

/**
 * Checks the values to write with the item edit screen's own checks.
 *
 * @param array $record  pg_rec_edit_record()
 * @param array $fields  pg_rec_edit_fields()
 * @param array $write   field id => value
 * @return array  field id => plain-text message; empty when all pass
 */
function pg_rec_edit_check($record, $fields, $write)
{
    $errors = array();
    $liveform = pg_rec_edit_liveform($fields, $write);
    $pretty_urls = check_if_pretty_urls_are_enabled($record['page_id']);

    foreach ($write as $id => $value) {
        $field = $fields[$id];
        $refusal = pg_rec_edit_value_refusal($field, $value);

        if (($refusal === '') && ($field['control'] === 'rich') && pg_rec_edit_markup_as_words($value, $field['value'])) {
            $refusal = lang(array('string' => '{var:1} was sent with its formatting written out as words, so it was not saved. Reload the page and try again.', 'vars' => h((string) $field['label'])));
        }

        if ($refusal !== '') {
            $liveform->mark_error($id, $refusal);
            continue;
        }

        if ($field['control'] === 'picture') {
            $refusal = pg_rec_edit_picture_refusal($value);

            if ($refusal !== '') {
                $liveform->mark_error($id, h($refusal));
            }

            continue;
        }

        pg_submitted_form_check_field($liveform, $field, $record['page_id'], $pretty_urls, (string) $record['id']);

        // A reference takes what the read offered, and an older record asked
        // for by itself.
        if (($field['control'] === 'reference') && ($field['reference_page_id'] > 0) && !$liveform->check_field_error($id)) {
            pg_coll_check_field($liveform, $field, array((int) $id => array('kind' => 'reference', 'reference_page_id' => (int) $field['reference_page_id'], 'options' => $field['options'] + pg_reference_visitor_options($field['reference_page_id'], array(), $value))));
        }

        if (in_array($field['control'], array('choice', 'check'), true) && !$liveform->check_field_error($id)) {
            $error = pg_rec_edit_option_refusal($field, $value);

            if ($error !== '') {
                $liveform->mark_error($id, $error);
            }
        }
    }

    foreach ($liveform->field_error_texts() as $id => $text) {
        $errors[(int) $id] = ($text !== '') ? $text : lang('Please check this field.');
    }

    return array('errors' => $errors, 'liveform' => $liveform);
}

/**
 * Why a choice or check box value cannot be kept, '' when it can: each of
 * its values must be one of the field's options or a value the record
 * holds now, so an option the list has since lost may stay (as
 * pg_submitted_form_check_site_rules() lets it on the site). Pure.
 *
 * @param array  $field  label, type, separator, options (value => label),
 *                       value (the stored one)
 * @param string $value
 * @return string  HTML, as a liveform message
 */
function pg_rec_edit_option_refusal($field, $value)
{
    $separator = (string) ($field['separator'] ?? '');
    $kept = (array) pg_rec_edit_value_rows((string) ($field['value'] ?? ''), "\n");
    $allowed = array_merge(array_map('strval', array_keys((array) ($field['options'] ?? array()))), $kept);
    $values = ($separator === "\n") ? pg_rec_edit_value_rows($value, $separator) : array((string) $value);

    foreach ($values as $one) {
        if (($one !== '') && !in_array($one, $allowed, true)) {
            $label = (string) ($field['label'] ?? '');

            if (function_exists('pg_tr_label')) {
                $label = pg_tr_label($label);
            }

            return lang(array('string' => 'Please choose a valid option for {var:1}', 'vars' => h($label)));
        }
    }

    return '';
}

/**
 * A fresh liveform holding the item's Title and slug values as they will be
 * after the save (the address check reads them) and the values to write.
 *
 * @param array $fields
 * @param array $write
 * @return liveform
 */
function pg_rec_edit_liveform($fields, $write)
{
    unset($_SESSION['software']['liveforms'][PG_REC_EDIT_LIVEFORM]);

    $liveform = new liveform(PG_REC_EDIT_LIVEFORM);

    foreach ($fields as $id => $field) {
        if ($field['control'] !== 'picture') {
            $liveform->assign_field_value($id, pg_rec_edit_value_rows(array_key_exists($id, $write) ? $write[$id] : $field['value'], $field['separator'] ?? ''));
        }
    }

    return $liveform;
}

/**
 * Writes one item's fields corrected in place.
 *
 * @param array $user     validate_user()
 * @param int   $form_id  forms.id
 * @param mixed $changes  list of array('field_id', 'value', 'base')
 * @return array status: saved, unchanged, conflict, invalid, approval,
 *               denied, missing, refused; message; record and fields after
 *               a save; conflicts (field_id, label, by, mine, theirs); errors
 *               (field_id, message)
 */
function pg_rec_edit_save($user, $form_id, $changes)
{
    $form_id = (int) $form_id;

    if ($form_id <= 0) {
        return array('status' => 'missing', 'message' => lang('This item could not be found.'));
    }

    // Two saves of one item run one after the other: the stored values are
    // compared with each change's base and written under the same lock, so
    // a second save meets the first one's values as a conflict.
    $lock = pg_rec_edit_lock_name($form_id);

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 10)") !== 1) {
        return array('status' => 'refused', 'message' => lang('Someone else is saving this item. Please try again.'));
    }

    $answer = pg_rec_edit_save_locked($user, $form_id, $changes);

    db("SELECT RELEASE_LOCK('" . e($lock) . "')");

    return $answer;
}

/**
 * The name of the lock one item's in-place saves run under. Pure.
 *
 * @param int $form_id
 * @return string
 */
function pg_rec_edit_lock_name($form_id)
{
    return 'pg_rec_edit_' . (int) $form_id;
}

/**
 * pg_rec_edit_save() inside the item's lock.
 *
 * @param array $user
 * @param int   $form_id
 * @param mixed $changes
 * @return array
 */
function pg_rec_edit_save_locked($user, $form_id, $changes)
{
    $record = pg_rec_edit_record($form_id);

    if (!$record) {
        return array('status' => 'missing', 'message' => lang('This item could not be found.'));
    }

    $rights = pg_rec_edit_rights($user, $record);

    if (!$rights['may']) {
        return array('status' => 'denied', 'message' => lang('Access denied.'));
    }

    if ($rights['waits']) {
        return array('status' => 'approval', 'message' => lang('Content changes wait for approval on this site, so this item is not changed from the Preview.'));
    }

    $changes = pg_rec_edit_changes($changes);

    if (is_string($changes)) {
        return array('status' => 'refused', 'message' => $changes);
    }

    $fields = pg_rec_edit_fields($record);

    foreach (array_keys($changes) as $id) {
        if (!isset($fields[$id])) {
            return array('status' => 'refused', 'message' => lang('A field sent cannot be changed from the Preview.'), 'field_id' => $id);
        }
    }

    // A formatted text is compared and written as it is read: cleaned as
    // staff text, with the site path in its addresses.
    foreach ($changes as $id => $change) {
        if ($fields[$id]['control'] === 'rich') {
            $changes[$id]['value'] = pg_rec_edit_rich_out($change['value'], PATH);
        }
    }

    $current = array();

    foreach ($fields as $id => $field) {
        $current[$id] = $field['value'];
    }

    $plan = pg_rec_edit_plan($changes, $current);

    if ($plan['conflicts']) {
        $conflicts = array();

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_meanwhile.php');

        foreach ($plan['conflicts'] as $id => $conflict) {
            $conflicts[] = array('field_id' => $id, 'label' => (string) $fields[$id]['label'], 'by' => pg_submitted_form_changed_by($record['id'], $id, (int) $user['id'])) + $conflict;
        }

        return array(
            'status' => 'conflict',
            'message' => lang('Someone else changed this item meanwhile. Choose which value to keep.'),
            'conflicts' => $conflicts,
            'record' => pg_rec_edit_record_out($record, $fields),
            'fields' => pg_rec_edit_fields_out($fields),
        );
    }

    if (!$plan['write']) {
        return array('status' => 'unchanged', 'message' => '', 'record' => pg_rec_edit_record_out($record, $fields), 'fields' => pg_rec_edit_fields_out($fields));
    }

    // The names of a formatted text's marks are stored as they were typed.
    foreach ($plan['write'] as $id => $value) {
        if ($fields[$id]['control'] === 'rich') {
            $plan['write'][$id] = pg_rich_text_marks_typed($value);
        }
    }

    $checked = pg_rec_edit_check($record, $fields, $plan['write']);

    if ($checked['errors']) {
        unset($_SESSION['software']['liveforms'][PG_REC_EDIT_LIVEFORM]);

        $errors = array();

        foreach ($checked['errors'] as $id => $text) {
            $errors[] = array('field_id' => $id, 'message' => $text);
        }

        return array('status' => 'invalid', 'message' => $errors[0]['message'], 'errors' => $errors);
    }

    pg_rec_edit_write($user, $record, $fields, $plan['write'], $checked['liveform']);

    unset($_SESSION['software']['liveforms'][PG_REC_EDIT_LIVEFORM]);

    $record = pg_rec_edit_record($record['id']) ?: $record;
    $fields = pg_rec_edit_fields($record);

    return array(
        'status' => 'saved',
        'message' => '',
        'record' => pg_rec_edit_record_out($record, $fields),
        'fields' => pg_rec_edit_fields_out($fields),
    );
}

/**
 * The rows of a checked save, in the edit screen's order: the item's state
 * for its revision, each field's form_data rows replaced, who changed it and
 * when, the address name made again, the revision, the activity log line and
 * the texts sent to the languages that translate on save.
 *
 * A picture is pointed at the chosen file; the file it pointed at before is
 * left where it is, as it may be a library file shown elsewhere.
 *
 * @param array    $user
 * @param array    $record
 * @param array    $fields
 * @param array    $write     field id => value
 * @param liveform $liveform  pg_rec_edit_check()'s, holding the checked values
 */
function pg_rec_edit_write($user, $record, $fields, $write, $liveform)
{
    $id = (int) $record['id'];
    $user_id = (int) $user['id'];

    $revision_before = pg_record_revision_before($id);

    foreach ($write as $field_id => $value) {
        $field = $fields[$field_id];

        $replaced_rows = pg_submitted_form_answer_rows($id, $field_id);

        if ($field['control'] === 'picture') {
            db("INSERT INTO form_data (form_id, form_field_id, file_id, name)
                VALUES ('" . $id . "', '" . (int) $field_id . "', '" . (int) $value . "', '" . e($field['name']) . "')");
            pg_record_old_file_replaced($id, $field_id, ctype_digit((string) $field['value']) ? $field['value'] : 0, $value);
        } else {
            pg_submitted_form_save_value($liveform, $id, $field);
        }

        pg_submitted_form_answer_rows_delete($replaced_rows) or output_error('Query failed.');
    }

    db("UPDATE forms SET last_modified_user_id = '" . $user_id . "', last_modified_timestamp = UNIX_TIMESTAMP()
        WHERE id = '" . $id . "' LIMIT 1");

    if (check_if_pretty_urls_are_enabled($record['page_id'])) {
        update_submitted_form_address_name($id);
    }

    pg_record_revision_after($id, $revision_before, 'designer', $user_id);

    log_activity(lang(array(
        'string' => 'submitted form (form name: {var:1}, reference code: {var:2}) was modified in the Page Design Studio',
        'vars' => array((string) $record['form_name'], (string) $record['reference_code']),
    )), (string) ($user['username'] ?? ''));

    if (!empty($record['complete']) && function_exists('pg_tr_records_saved')) {
        pg_tr_records_saved($record['page_id'], $user_id);
    }
}

/**
 * Publishes an item saved for later from the Preview's foot bar: marks it
 * complete by the rule of its own screen's Convert Complete and the list's
 * Status (pg_submitted_form_complete(): every required field filled, its
 * revision, the custom form's e-mails and programme entry), with the
 * designer as the revision's source. Under the item's lock, so a save and
 * a publish of one item run one after the other.
 *
 * @param array $user
 * @param int   $form_id
 * @return array status (published, unchanged, approval, denied, missing,
 *               invalid, refused); message; record and fields when the
 *               item is read
 */
function pg_rec_edit_publish($user, $form_id)
{
    $form_id = (int) $form_id;

    if ($form_id <= 0) {
        return array('status' => 'missing', 'message' => lang('This item could not be found.'));
    }

    $lock = pg_rec_edit_lock_name($form_id);

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 10)") !== 1) {
        return array('status' => 'refused', 'message' => lang('Someone else is saving this item. Please try again.'));
    }

    $answer = pg_rec_edit_publish_locked($user, $form_id);

    db("SELECT RELEASE_LOCK('" . e($lock) . "')");

    return $answer;
}

/**
 * pg_rec_edit_publish() inside the item's lock.
 *
 * @param array $user
 * @param int   $form_id
 * @return array
 */
function pg_rec_edit_publish_locked($user, $form_id)
{
    $record = pg_rec_edit_record($form_id);

    if (!$record) {
        return array('status' => 'missing', 'message' => lang('This item could not be found.'));
    }

    $rights = pg_rec_edit_rights($user, $record);

    if (!$rights['may']) {
        return array('status' => 'denied', 'message' => lang('Access denied.'));
    }

    if ($rights['waits']) {
        return array('status' => 'approval', 'message' => lang('Content changes wait for approval on this site, so this item is not changed from the Preview.'));
    }

    if (!empty($record['complete'])) {
        $fields = pg_rec_edit_fields($record);

        return array('status' => 'unchanged', 'message' => '', 'record' => pg_rec_edit_record_out($record, $fields), 'fields' => pg_rec_edit_fields_out($fields));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php');

    $refusal = pg_submitted_form_complete($record, (int) $user['id'], 'designer');

    if ($refusal !== '') {
        return array('status' => 'invalid', 'message' => $refusal);
    }

    log_activity(lang(array(
        'string' => 'submitted form (form name: {var:1}, reference code: {var:2}) was completed in the Page Design Studio',
        'vars' => array((string) $record['form_name'], (string) $record['reference_code']),
    )), (string) ($user['username'] ?? ''));

    if (function_exists('pg_tr_records_saved')) {
        pg_tr_records_saved($record['page_id'], (int) $user['id']);
    }

    $record = pg_rec_edit_record($record['id']) ?: $record;
    $fields = pg_rec_edit_fields($record);

    return array(
        'status' => 'published',
        'message' => '',
        'record' => pg_rec_edit_record_out($record, $fields),
        'fields' => pg_rec_edit_fields_out($fields),
    );
}

/**
 * The fields with the unsaved values the Preview holds in place of the
 * stored ones; a value sent for a field not edited in place is left out.
 * Pure.
 *
 * @param array $fields   pg_rec_edit_fields()
 * @param array $changes  pg_rec_edit_changes()
 * @return array
 */
function pg_rec_edit_draft_fields($fields, $changes)
{
    foreach ((array) $changes as $id => $change) {
        if (isset($fields[$id])) {
            $fields[$id]['value'] = (string) $change['value'];
        }
    }

    return $fields;
}

/**
 * The text the first field of an RSS role gives the record's head (the
 * description is the meta description), as plain text; null when the form
 * has no field of that role that visitors may read. Pure.
 *
 * @param array  $fields  pg_rec_edit_fields()
 * @param string $role    'title', 'description'
 * @return string|null
 */
function pg_rec_edit_rss_text($fields, $role)
{
    foreach (pg_form_list_view_search_fields((array) $fields, false) as $field) {
        if ((string) ($field['rss_field'] ?? '') === (string) $role) {
            $text = html_entity_decode(strip_tags((string) $field['value']), ENT_QUOTES | ENT_HTML5, 'UTF-8');

            return trim(preg_replace('~\s+~u', ' ', $text));
        }
    }

    return null;
}

/**
 * "Warnings for this post": the record's SEO issues checked on the record
 * as the Preview holds it, its unsaved values in place
 * (pg_seo_record_draft_check()). The body is the Preview's own markup, the
 * framed edits in it; the head's title and description are those of the
 * Preview with the record's unsaved title and description put in, since the
 * head is drawn from the stored values (and a draft's head carries no
 * description at all). Nothing is written.
 *
 * @param array $user
 * @param int   $form_id
 * @param array $request  body (the Preview's body markup), head_title,
 *                        head_description, changes (field_id, value, base)
 * @return array status (ok, missing, denied, invalid), warnings
 */
function pg_rec_edit_warnings($user, $form_id, $request)
{
    $record = pg_rec_edit_record($form_id);

    if (!$record) {
        return array('status' => 'missing', 'message' => lang('This item could not be found.'));
    }

    if (!pg_rec_edit_rights($user, $record)['may']) {
        return array('status' => 'denied', 'message' => lang('Access denied.'));
    }

    $changes = array();

    if (!empty($request['changes'])) {
        $changes = pg_rec_edit_changes($request['changes']);

        if (!is_array($changes)) {
            return array('status' => 'invalid', 'message' => $changes);
        }
    }

    $text = function ($key, $limit) use ($request) {
        $value = (isset($request[$key]) && is_string($request[$key])) ? $request[$key] : '';

        return (strlen($value) > $limit) ? substr($value, 0, $limit) : $value;
    };

    $fields = pg_rec_edit_fields($record);
    $draft = pg_rec_edit_draft_fields($fields, $changes);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_draft.php');

    $title = pg_seo_record_draft_title($text('head_title', 2000), pg_rec_edit_title($record, $fields), pg_rec_edit_title($record, $draft));
    $description = pg_rec_edit_rss_text($draft, 'description');
    $address = pg_rec_edit_warn_address($record, $draft);

    return array(
        'status' => 'ok',
        'warnings' => pg_seo_record_draft_check(
            (int) $record['id'],
            $text('body', 2000000),
            $title,
            ($description === null) ? $text('head_description', 2000) : $description,
            $address),
    );
}

/**
 * The address "Warnings for this post" judges: the address field's value as
 * the Preview holds it, else the record's address name (made from the
 * title when the address field is empty), else its reference code, by
 * which a record without an address name is reached. Pure.
 *
 * @param array $record  pg_rec_edit_record(): address_name, reference_code
 * @param array $fields  pg_rec_edit_fields() with the unsaved values
 * @return string
 */
function pg_rec_edit_warn_address($record, $fields)
{
    foreach ((array) $fields as $field) {
        if ((($field['control'] ?? '') === 'address') && (trim((string) $field['value']) !== '')) {
            return trim((string) $field['value']);
        }
    }

    return ((string) $record['address_name'] !== '') ? (string) $record['address_name'] : (string) $record['reference_code'];
}

/**
 * The panel screen a record of a "Preview as" source is opened on, relative
 * to the software directory; '' for no record or a kind with no screen.
 * Pure.
 *
 * @param string $source  pg_preview_as_record_source(): form, product, event
 * @param mixed  $id      the record's id
 * @return string
 */
function pg_rec_edit_open_screen($source, $id)
{
    $screens = array(
        'form'    => 'edit_submitted_form.php',
        'product' => 'edit_product.php',
        'event'   => 'edit_calendar_event.php',
    );
    $id = is_scalar($id) ? (int) $id : 0;

    if (($id <= 0) || !is_string($source) || !isset($screens[$source])) {
        return '';
    }

    return $screens[$source] . '?id=' . $id;
}

/**
 * What a bound element's canvas row offers for the record its widget shows:
 * a collection item is edited in place ("Edit this record's content")
 * unless the person's change would wait for approval; that item, a product
 * or an event is opened on its own screen ("Open the record"). Pure.
 *
 * @param string $source  pg_preview_as_record_source()
 * @param int    $id      the record the widget shows, 0 none
 * @param bool   $may     the person may edit it on its own screen
 * @param bool   $waits   their change would wait for approval
 * @return array status (ok, missing, denied); with ok source, id, screen, edit
 */
function pg_rec_edit_open_out($source, $id, $may, $waits)
{
    $screen = pg_rec_edit_open_screen($source, $id);

    if ($screen === '') {
        return array('status' => 'missing');
    }

    if (!$may) {
        return array('status' => 'denied');
    }

    return array(
        'status' => 'ok',
        'source' => (string) $source,
        'id' => (int) $id,
        'screen' => $screen,
        'edit' => ($source === 'form') && !$waits,
    );
}

/**
 * The record a single-record widget shows in the Preview (the one kept in
 * "Preview as", else the default pick) and what its canvas row offers
 * (pg_rec_edit_open_out()). Rights as on each record's own screen: the
 * item's writer (pg_rec_edit_rights()), the store's right for a product,
 * the event's calendars for an event.
 *
 * @param array $user       validate_user()
 * @param mixed $cfg        the widget's settings
 * @param int   $page_id    the page it is on, 0 unsaved
 * @param int   $record_id  the record kept in "Preview as", 0 the default
 * @return array
 */
function pg_rec_edit_open($user, $cfg, $page_id, $record_id)
{
    $cfg = is_array($cfg) ? $cfg : array();
    $kind = pg_sw_widget_kind($cfg);
    $source = pg_preview_as_record_source($kind);

    if ($source === '') {
        return array('status' => 'missing');
    }

    $setup = pg_preview_as_setup($kind, array('record' => (int) $record_id));
    $target = pg_preview_as_record_target($setup, $cfg, (int) $page_id, $user);
    $id = (int) $target['id'];
    $may = false;
    $waits = false;

    if ($id > 0 && $source === 'form') {
        $record = pg_rec_edit_record($id);

        if (!$record) {
            return array('status' => 'missing');
        }

        $rights = pg_rec_edit_rights($user, $record);
        $may = $rights['may'];
        $waits = $rights['waits'];
    } elseif ($id > 0 && $source === 'product') {
        $may = pg_preview_as_source_right('product', $user) !== 'none';
    } elseif ($id > 0) {
        $may = (pg_preview_as_source_right('event', $user) !== 'none') && validate_calendar_event_access($id);
    }

    return pg_rec_edit_open_out($source, $id, $may, $waits);
}
