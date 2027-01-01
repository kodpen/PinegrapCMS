<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The submitted form's fields, shared by the create and the edit screens
 * (add_submitted_form.php, edit_submitted_form.php): the "Form Data" field
 * markup of a custom form, the type checks of a posted value, the stored
 * upload and the form_data rows of a posted value. The screens keep what
 * differs: who may open them, the required checks (the edit screen also
 * takes posts from a site's form item view page), the forms row itself,
 * replacing or deleting an existing file, notifications and redirects.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The liveform entry that lists the file upload fields whose chosen file was
// dropped when the form was sent back (a browser never refills a file box).
const PG_SUBMITTED_FORM_CHOOSE_AGAIN = '__choose_file_again';

require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_meanwhile.php');

/**
 * The fields of a form whose answer is posted as a list, as
 * pg_request_unexpected_lists() takes them: the check box groups and the pick
 * lists. A form drawn while a group had several choices posts a list after it
 * was cut down to one, so every group may.
 *
 * @param int $page_id the custom form's page
 * @return array field id => 1
 */
function pg_submitted_form_list_fields($page_id)
{
    $lists = array();

    foreach (db_values("SELECT id FROM form_fields WHERE (page_id = '" . (int) $page_id . "') AND (type IN ('check box', 'pick list'))") as $field_id) {
        $lists[(int) $field_id] = 1;
    }

    return $lists;
}

/**
 * The state of a file upload field's attachment, from its form_data row
 * joined to files: 'none' (no file), 'deleted' (form_data still names a
 * file whose files row is gone), 'binned' (the file sits in the Recycle Bin:
 * its name parked as pgbin_<id>_<name>, or its folder inside the bin) or
 * 'ok'. 'name' is the name to show: a parked name without its prefix. Pure.
 *
 * @param array|null $row  file_id, found_id (files.id), name, folder
 * @param array $bin_folder_ids  The Recycle Bin folder and its subfolders
 * @return array  array('state' => string, 'name' => string)
 */
function pg_submitted_form_attachment_state($row, $bin_folder_ids)
{
    if (!is_array($row) || ((int) $row['file_id'] <= 0)) {
        return array('state' => 'none', 'name' => '');
    }

    if ((int) $row['found_id'] <= 0) {
        return array('state' => 'deleted', 'name' => '');
    }

    $name = (string) $row['name'];
    $prefix = (defined('PG_RECYCLE_PARK_PREFIX') ? PG_RECYCLE_PARK_PREFIX : 'pgbin_') . (int) $row['found_id'] . '_';

    if ((strlen($name) > strlen($prefix)) && (strpos($name, $prefix) === 0)) {
        return array('state' => 'binned', 'name' => substr($name, strlen($prefix)));
    }

    if (in_array((int) $row['folder'], array_map('intval', (array) $bin_folder_ids), true)) {
        return array('state' => 'binned', 'name' => $name);
    }

    return array('state' => 'ok', 'name' => $name);
}

/**
 * The picture of an image field above its file's link, 240 px wide, drawn
 * from the photo's smaller copy (get_file.php ?w=).
 *
 * @param array $file name, type, image_width, image_height of files
 * @return string HTML
 */
function pg_submitted_form_photo_html($file)
{
    list($width, $height) = pg_file_image_dimensions(array(
        'name' => $file['name'], 'type' => $file['type'], 'image_width' => $file['image_width'], 'image_height' => $file['image_height']));

    return '<div class="mb-2"><img class="img-thumbnail" src="' . OUTPUT_PATH . h(encode_url_path($file['name'])) . '?w=480" alt="" width="240"'
        . (($width > 0) ? ' height="' . max(1, (int) round(240 * $height / $width)) . '"' : '') . ' loading="lazy"></div>';
}

/**
 * The options of a pick list, radio button or check box group on Edit
 * Submitted Form, with each stored value the list does not have (an option
 * renamed or deleted after the submission) added as an option marked
 * "(not in the list)". Its value is the stored one, so the save writes it back
 * unchanged unless staff choose another. An answer given in the field's
 * "Other" option ("<label>: <text>", pg_cf_other_text()) is no stray value:
 * it is shown as it was given, unmarked. One given before its option was
 * renamed is that option, which sends the stored value for this submission,
 * so the save leaves the answer as it was written.
 *
 * @param array $options   form_field_options rows: id, label, value, default_selected
 * @param mixed $stored    The stored value, a string or a list
 * @param int|string $field_id
 * @param array $field     the form_fields row (type, rules); empty when not known
 * @return array
 */
function pg_submitted_form_keep_stored_options($options, $stored, $field_id, $field = array())
{
    $outside = pg_cf_values_outside_options($stored, array_column($options, 'value'));

    foreach ($outside as $index => $value) {
        $place = array_search(pg_cf_option_today($field, $value), array_column($options, 'value'), true);

        // Beside the option's value of today a second answer stays apart.
        if (($place !== false) && !in_array($options[$place]['value'], array_map('strval', (array) $stored), true)) {
            $options[$place]['value'] = $value;
            unset($outside[$index]);
        }
    }

    foreach ($outside as $index => $value) {
        $other = $field ? pg_cf_other_text($field, $value) : null;
        $options[] = array(
            'id' => $field_id . '_stored' . $index,
            'label' => ($other !== null) ? (string) $value : $value . ' ' . lang('(not in the list)'),
            'value' => $value,
            'default_selected' => 0,
        );
    }

    return $options;
}

/**
 * The fields of a form a stored submission has no form_data row for: added
 * after it was sent, so never asked. Edit Submitted Form shows them empty; a
 * default value drawn there would be saved as an answer nobody gave. An
 * office use only field keeps its default: the site's form never writes one.
 * One of another form widget of the page does not: its default would make the
 * record one of both forms. Uploads, signatures and information blocks are drawn from elsewhere. Pure.
 *
 * @param array $fields    form_fields rows: id, type, office_use_only
 * @param array $answered  the field ids that have a row
 * @param array $other     pg_form_part_not_asked()
 * @return int[]
 */
function pg_submitted_form_unanswered_ids($fields, $answered, $other = array())
{
    $answered = array_map('intval', (array) $answered);
    $ids = array();

    foreach ((array) $fields as $field) {
        if (
            !in_array((int) $field['id'], $answered, true)
            && (((int) $field['office_use_only'] === 0) || isset($other[(int) $field['id']]))
            && !in_array($field['type'], array('file upload', 'signature', 'information'), true)
        ) {
            $ids[] = (int) $field['id'];
        }
    }

    return $ids;
}

/**
 * Whether a stored answer cannot be read as the field's type: words typed
 * while the field was a text box, before it became a date, a time or an
 * e-mail address. The edit screens show such an answer as it was given, and
 * a save that leaves it as it is keeps it (pg_submitted_form_answer_untouched());
 * read as a date it came out as "//next week" and no save was accepted. Pure.
 *
 * @param string $type  the field's type now
 * @param mixed $stored the stored value
 * @return bool
 */
function pg_submitted_form_unreadable_answer($type, $stored)
{
    $stored = is_scalar($stored) ? trim((string) $stored) : '';
    $shapes = array(
        'date' => '/^\d{4}-\d{1,2}-\d{1,2}$/',
        'date and time' => '/^\d{4}-\d{1,2}-\d{1,2}[ T]\d{1,2}:\d{2}/',
        'time' => '/^\d{1,2}:\d{2}/',
    );

    if ($stored === '') {
        return false;
    }

    if ($type === 'email address') {
        return !validate_email_address($stored);
    }

    return isset($shapes[$type]) && (preg_match($shapes[$type], $stored) !== 1);
}

/**
 * Whether a question asks for one text: several answers it was given as check
 * boxes are shown in its box together. Pure.
 *
 * @param array $field form_fields row: type
 * @return bool
 */
function pg_submitted_form_takes_text($field)
{
    return in_array($field['type'], array('text box', 'text area', 'email address', 'date', 'date and time', 'time'), true);
}

/**
 * Whether a posted value is an answer older than the field's type left as it
 * was shown: it is neither checked nor written again. Beside an unreadable
 * one, several answers of a field that takes one by now, and a file of a
 * field that is no upload any more, whose box is empty. Pure.
 *
 * @param array $field    form_fields row: type, multiple
 * @param mixed $posted
 * @param array $stored   pg_submitted_form_stored_values()
 * @param bool  $has_file whether the stored answer is a file
 * @return bool
 */
function pg_submitted_form_answer_untouched($field, $posted, $stored, $has_file = false)
{
    if ($has_file && is_scalar($posted) && (trim((string) $posted) === '')) {
        return !in_array($field['type'], array('file upload', 'signature'), true);
    }

    if ((count($stored) > 1) && is_scalar($posted)) {
        if (pg_submitted_form_takes_text($field)) {
            return pg_submitted_form_comparable_answer(array('type' => 'text area'), $posted) === pg_submitted_form_comparable_answer(array('type' => 'text area'), implode(', ', $stored));
        }

        // Of several marked answers a list shows the last; radio buttons show none.
        return ($field['type'] === 'pick list') && empty($field['multiple']) && ((string) $posted === (string) end($stored));
    }

    return (count($stored) === 1)
        && is_scalar($posted)
        && pg_submitted_form_unreadable_answer($field['type'], $stored[0])
        && (trim((string) $posted) === trim((string) $stored[0]));
}

/**
 * The answers of a record its fields cannot show, given before the question
 * changed: a file where text is asked, a text where a file is, several where
 * one is chosen. Pure.
 *
 * @param array $fields form_fields rows: id, type, multiple
 * @param array $rows   form_data rows: form_field_id, data, file_id and the
 *                      file's `name`, null for one that is gone
 * @return array field id => array('text' => , 'file' => whether it is a file's name)
 */
function pg_submitted_form_earlier_answers($fields, $rows)
{
    $texts = array();
    $files = array();
    $earlier = array();

    foreach ((array) $rows as $row) {
        if (((int) $row['file_id'] > 0) && ((string) $row['name'] !== '')) {
            $files[(int) $row['form_field_id']] = (string) $row['name'];
        } elseif (trim((string) $row['data']) !== '') {
            $texts[(int) $row['form_field_id']][] = (string) $row['data'];
        }
    }

    foreach ((array) $fields as $field) {
        $id = (int) $field['id'];
        $upload = in_array($field['type'], array('file upload', 'signature', 'information'), true);
        $one = ($field['type'] === 'radio button') || (($field['type'] === 'pick list') && empty($field['multiple']));

        if (!$upload && isset($files[$id])) {
            $earlier[$id] = array('text' => $files[$id], 'file' => true);
        } elseif (isset($texts[$id]) && (($field['type'] === 'file upload') || ($one && (count($texts[$id]) > 1)))) {
            $earlier[$id] = array('text' => implode(', ', $texts[$id]), 'file' => false);
        }
    }

    return $earlier;
}

/**
 * Whether a field was added after the submission was sent and is still
 * empty: no stored row and nothing posted. No row is written for it, so it
 * stays a question that was not asked. Pure.
 *
 * @param mixed $posted a value or a list of them
 * @param array $stored the field's stored values
 * @return bool
 */
function pg_submitted_form_not_asked($posted, $stored)
{
    foreach (is_array($posted) ? $posted : array($posted) as $value) {
        if (is_array($value) || (trim((string) $value) !== '')) {
            return false;
        }
    }

    return $stored === array();
}

/**
 * The fields the form's rules ("Show this field if", and those of a group or
 * a step around it) hide for a submission's answers, as id => true. The site's
 * form neither asks nor requires such a field, so an empty one is no missing
 * answer on the staff's screens either; nor is one of another form widget of
 * the page than the record was sent with (includes/fn/form_widget_parts.php).
 *
 * @param int   $page_id the form's page
 * @param int   $form_id forms.id, 0 for a record not written yet
 * @param array $given   field id => the value being saved, over the stored one
 * @return array
 */
function pg_submitted_form_rule_hidden($page_id, $form_id, $given = array())
{
    $fields = (array) db_items(
        "SELECT id, name, type, office_use_only, " . (pg_schema_has('form_fields', 'rules') ? 'rules' : "'' AS rules") . " FROM form_fields
         WHERE (page_id = '" . (int) $page_id . "') AND (type != 'information')
         ORDER BY sort_order");

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_widget_parts.php');
    $not_asked = pg_form_part_not_asked($page_id, $form_id, $fields);

    if (!array_filter(array_column($fields, 'rules'))) {
        return $not_asked;
    }

    $rows = ((int) $form_id > 0)
        ? (array) db_items("SELECT form_field_id, data, file_id FROM form_data WHERE form_id = '" . (int) $form_id . "' ORDER BY id")
        : array();

    // A rule that names a question no longer asked, or one of the page's other
    // form, is skipped, as on the site.
    $asked = array_filter(pg_cf_asked_fields($fields, $page_id), function ($field) use ($not_asked) {
        return !isset($not_asked[(int) $field['id']]);
    });

    return pg_submitted_form_rule_hidden_in($asked, $rows, $given) + $not_asked;
}

/**
 * pg_submitted_form_rule_hidden() of the rows read. Pure.
 *
 * @param array $fields form_fields rows: id, name, type, office_use_only, rules
 * @param array $rows   form_data rows: form_field_id, data, file_id
 * @param array $given  field id => the value being saved
 * @return array
 */
function pg_submitted_form_rule_hidden_in($fields, $rows, $given)
{
    return pg_cf_shown_when_hidden($fields, $given + pg_cf_quiz_stored_values($fields, $rows, true));
}

/**
 * The answers a post carries, as the rules read them: field id => value. A
 * box group with nothing ticked is not posted at all; $whole_form says the
 * post is of a screen that draws every field, so a missing one is empty.
 *
 * @param object $liveform
 * @param array  $fields     form_fields rows: id, type
 * @param bool   $whole_form
 * @param array  $not_offered  ids of the fields left to their stored answers
 * @return array
 */
function pg_submitted_form_posted_answers($liveform, $fields, $whole_form, $not_offered = array())
{
    $given = array();

    foreach ($fields as $field) {
        $id = (string) $field['id'];

        if (in_array($field['id'], $not_offered, true)) {
            continue;
        }

        if (($field['type'] == 'file upload') || ($field['type'] == 'signature')) {
            if (!empty($_FILES[$id]['name'])) {
                $given[$id] = $_FILES[$id]['name'];
            }
        } elseif (isset($_POST[$id]) || ($whole_form && ($field['type'] == 'check box'))) {
            $given[$id] = $liveform->get_field_value($id);
        }
    }

    return $given;
}

/**
 * A stored answer as Edit Submitted Form puts it into the field: an answer
 * older than the field's type as it was given, several in one text, a rich text answer through the
 * staff profile (rows stored as 'standard' were never filtered, and the
 * editor parses the value as HTML), a date in the site's format.
 *
 * @param array $field  form_fields row: type, wysiwyg
 * @param mixed $data   the stored value, or the list of them
 * @return mixed
 */
function pg_submitted_form_shown_answer($field, $data)
{
    if (is_array($data) && pg_submitted_form_takes_text($field)) {
        $data = implode(', ', $data);
    }

    if (($field['type'] == 'text area') && ($field['wysiwyg'] == 1) && is_string($data)) {
        $data = prepare_rich_text_editor_content_for_output(pg_sanitize_rich_text($data, 'editor'));
    }

    if (pg_submitted_form_unreadable_answer($field['type'], $data)) {
        return $data;
    }

    return prepare_form_data_for_output($data, $field['type'], $prepare_for_html = false);
}

/**
 * The answer a field without a stored one is drawn, and so posted, with: its
 * default value, of a choice the options marked as default or equal to it;
 * a single pick list without one starts on its first option. Pure.
 *
 * @param array $field    form_fields row: type, multiple, default_value
 * @param array $options  form_field_options rows: value, default_selected
 * @return array
 */
function pg_submitted_form_default_answer($field, $options)
{
    $default = (string) ($field['default_value'] ?? '');

    if (!in_array($field['type'], array('pick list', 'radio button', 'check box'), true)) {
        return array($default);
    }

    $chosen = array();

    foreach ($options as $option) {
        $on = ($field['type'] === 'radio button')
            ? (pg_submitted_form_radio_checked($option, $default) !== '')
            : (((int) $option['default_selected'] === 1) || ((string) $option['value'] === $default));

        if ($on) {
            $chosen[] = (string) $option['value'];
        }
    }

    $single_list = ($field['type'] === 'pick list') && ((int) ($field['multiple'] ?? 0) !== 1);

    if ($single_list && !$chosen && $options) {
        $first = reset($options);
        $chosen[] = (string) $first['value'];
    }

    // The browser keeps the last of several chosen options of a single choice.
    return ($single_list || ($field['type'] === 'radio button')) ? array_slice($chosen, -1) : $chosen;
}

/**
 * The value of a field's hidden "<field id>_was": the answer the screen
 * opened with, as a JSON list. '' when it cannot be written as JSON; the
 * field is then saved as posted. Pure.
 *
 * @param mixed $shown  a value or a list of them
 * @return string
 */
function pg_submitted_form_was_value($shown)
{
    return (string) json_encode(array_values((array) $shown), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * An answer in the form two of them are compared in: the values that are not
 * empty, in no order. A browser posts every line break as CRLF, the save
 * trims, and a date control may write the same day another way. Pure.
 *
 * @param array $field  form_fields row: type
 * @param mixed $answer a value or a list of them
 * @return array
 */
function pg_submitted_form_comparable_answer($field, $answer)
{
    $checks = array('date' => 'validate_date', 'date and time' => 'validate_date_and_time', 'time' => 'validate_time');
    $values = array();

    foreach ((array) $answer as $value) {
        $value = is_scalar($value) ? trim(str_replace("\r\n", "\n", (string) $value)) : '';

        if ($value === '') {
            continue;
        }

        if (isset($checks[$field['type']]) && call_user_func($checks[$field['type']], $value)) {
            $value = (string) prepare_form_data_for_input($value, $field['type']);
        }

        $values[] = $value;
    }

    sort($values, SORT_STRING);

    return $values;
}

/**
 * Whether a save keeps the stored answer of a field: nobody touched it on
 * the screen, and a colleague changed it since the screen opened. The form
 * posts every field it was opened with, so a corrected byline put back the
 * publication date moved meanwhile. A field changed on the screen is written
 * as posted, also over a colleague's change, and so is every field of a form
 * without the "_was" value. Pure.
 *
 * @param array $field  form_fields row: type
 * @param mixed $posted
 * @param mixed $was    the posted "<field id>_was" (pg_submitted_form_was_value())
 * @param mixed $shown  the answer stored now, as the screen shows it
 * @return bool
 */
function pg_submitted_form_keeps_stored($field, $posted, $was, $shown)
{
    $opened = is_string($was) ? json_decode($was, true) : null;

    if (!is_array($opened) || ($opened !== array_values($opened))) {
        return false;
    }

    $posted = pg_submitted_form_comparable_answer($field, $posted);

    return ($posted === pg_submitted_form_comparable_answer($field, $opened))
        && ($posted !== pg_submitted_form_comparable_answer($field, $shown));
}

/**
 * Puts the stored answer into a field pg_submitted_form_keeps_stored() keeps,
 * so the checks, and the screen when the save is refused, work with it. It
 * then counts as the answer the screen opened with.
 *
 * @param liveform $liveform
 * @param array $field  form_fields row: id, type
 * @param mixed $shown  the answer stored now, as the screen shows it
 * @return bool  Whether the field keeps its stored answer
 */
function pg_submitted_form_keep_stored($liveform, $field, $shown)
{
    $was = $field['id'] . '_was';

    if (!pg_submitted_form_keeps_stored($field, $liveform->get_field_value($field['id']), $liveform->get_field_value($was), $shown)) {
        return false;
    }

    $liveform->assign_field_value($field['id'], $shown);
    $liveform->assign_field_value($was, pg_submitted_form_was_value($shown));
    $liveform->assign_field_value($field['id'] . '_opened', pg_submitted_form_opened_mark($shown));

    return true;
}

/**
 * The fields a save still leaves as they are stored after the hook code of a
 * form item view page ran: one whose value the code changed is written.
 *
 * @param liveform $liveform
 * @param array $ids     the ids of the fields left alone
 * @param array $values  their values before the code ran, in the same order
 * @return array
 */
function pg_submitted_form_untouched_by_hook($liveform, $ids, $values)
{
    $untouched = array();

    foreach (array_values($ids) as $index => $id) {
        if ($liveform->get_field_value($id) === $values[$index]) {
            $untouched[] = $id;
        }
    }

    return $untouched;
}

/**
 * Whether a form item view page offers a field for editing: a layout text
 * names it (^^name^^, also inside a condition), as the page's own edit form
 * asks, or a hand-written edit form of the page prints it by its id. Pure.
 *
 * @param array $field       form_fields row: id, name
 * @param array $layouts     the page's layout texts, one a collection
 * @param array $own_fields  pg_own_form_page_fields()
 * @return bool
 */
function pg_submitted_form_page_offers($field, $layouts, $own_fields = array())
{
    if (isset($own_fields[(int) $field['id']])) {
        return true;
    }

    foreach ($layouts as $layout) {
        if (preg_match('/\^\^' . escape_regex($field['name']) . '\^\^/i', (string) $layout)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether a post sends another answer than the stored one for a field the
 * save refuses.
 *
 * @param liveform $liveform  before the stored answer is put back
 * @param array $field        form_fields row: id, type, wysiwyg
 * @param array $stored       the stored values, as they are written
 * @param int|string $page_id  the custom form's page
 * @param int|string $form_id
 * @return bool
 */
function pg_submitted_form_sends_change($liveform, $field, $stored, $page_id, $form_id)
{
    $id = $field['id'];

    if (!pg_submitted_form_edit_writes_field($field)) {
        return false;
    }

    if ($field['type'] == 'file upload') {
        if (($_FILES[$id]['name'] ?? '') != '') {
            return true;
        }

        return ($liveform->get_field_value($id . '_delete_file') == 1)
            && !empty(pg_submitted_form_stored_file($form_id, $id)['file_id']);
    }

    $rows = pg_coll_rows_posted($liveform->get_field_value('rows_' . $id));

    if ($rows !== null) {
        $spec = pg_coll_rows_fields($page_id)[(int) $id]['spec'] ?? array('ok' => false);

        return $spec['ok'] && !pg_coll_rows_same_lists($rows, pg_coll_rows_stored_list($spec, $form_id, $id));
    }

    if (!isset($_POST[$id])) {
        return false;
    }

    $sent = pg_submitted_form_comparable_answer($field, $liveform->get_field_value($id));
    $shown = pg_submitted_form_shown_answer($field, (count($stored) > 1) ? $stored : ($stored[0] ?? ''));

    return ($sent !== pg_submitted_form_comparable_answer($field, $shown))
        && ($sent !== pg_submitted_form_comparable_answer($field, $stored));
}

/**
 * The Site Log line of a save that refused changed fields: the page and the
 * fields by name, never a value. Long names and a long list are cut. Pure.
 *
 * @param array $fields       form_fields rows: label, name
 * @param string $page_name
 * @param string $form_name
 * @param string $reference_code
 * @return string
 */
function pg_submitted_form_refused_line($fields, $page_name, $form_name, $reference_code)
{
    $cut = function ($name) {
        $name = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $name)));

        return (mb_strlen($name) > 60) ? mb_substr($name, 0, 59) . '…' : $name;
    };
    $names = array_map(function ($field) use ($cut) {
        // A label often ends with a colon.
        return $cut(rtrim(pg_submitted_form_field_caption($field), " :"));
    }, array_slice($fields, 0, 10));

    if (count($fields) > 10) {
        $names[] = '…';
    }

    return pg_log_lang(array(
        'string' => 'fields ({var:1}) were not saved because the page ({var:2}) does not offer them for editing (form name: {var:3}, reference code: {var:4})',
        'vars' => array(implode(', ', $names), $cut($page_name), $cut($form_name), $reference_code),
    ));
}

/**
 * The layout texts that say which fields a form item view page offers, or
 * null when the page has none.
 *
 * @param int|string $page_id  The form item view page
 * @return array|null
 */
function pg_submitted_form_page_layouts($page_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');

    $page_id = (int) $page_id;
    $mobile_style_id = (int) db_value("SELECT mobile_style_id FROM page WHERE page_id = '" . $page_id . "'");
    $drawn = array(pg_layout_drawn_pages(array($page_id)));

    if ($mobile_style_id > 0) {
        $drawn[] = pg_layout_drawn_pages(array($page_id), pg_layout_style_override($mobile_style_id));
    }

    foreach ($drawn as $pages) {
        if (($pages[$page_id]['drawn'] ?? '') === 'file') {
            return null;
        }
    }

    return array_column((array) db_items("SELECT layout FROM form_item_view_pages WHERE page_id = '" . $page_id . "'"), 'layout');
}

/**
 * The hidden "<field>_was" fields of Edit Submitted Form and of a form item
 * view page's edit form, and beside each "<field>_opened", the mark of the
 * same answer that the rich text editor does not respell
 * (pg_submitted_form_opened_mark()); a file upload field has the mark alone.
 * A form drawn again after a refused save carries the ones it posted.
 *
 * @param liveform $liveform
 * @param array $names  field ids and names drawn on the screen
 * @return string
 */
function pg_submitted_form_was_fields($liveform, $names)
{
    $output = '';

    foreach ($names as $name) {
        $was = $liveform->get_field_value($name . '_was');

        if (is_string($was) && ($was !== '')) {
            $output .= '<input type="hidden" name="' . h($name) . '_was" value="' . h($was) . '" />';
        }

        $opened = $liveform->get_field_value($name . '_opened');

        if ((!is_string($opened) || ($opened === '')) && is_string($was) && ($was !== '')) {
            $opened = pg_submitted_form_opened_mark(json_decode($was, true));
        }

        if (is_string($opened) && ($opened !== '')) {
            $output .= '<input type="hidden" name="' . h($name) . '_opened" value="' . h($opened) . '" />';
        }
    }

    return $output;
}

/**
 * Printed after the rich text editor's script: the editor writes a text its
 * own way (<br />, &nbsp;, a paragraph around plain text), so the "_was" of an
 * editor that opened with the stored text becomes that text as the editor
 * posts it untouched. One drawn with other text (a refused save, a loaded
 * revision) keeps its value and is saved as changed.
 *
 * @return string
 */
function pg_submitted_form_was_editor_script()
{
    return '<script>
            CKEDITOR.on("instanceReady", function (event) {
                var editor = event.editor;
                var was = document.querySelector("input[name=\'" + editor.name + "_was\']");
                var plain = function (text) { return String(text || "").replace(/\r\n/g, "\n").trim(); };
                if (was && plain(JSON.parse(was.value)[0]) === plain(editor.element.getValue())) {
                    was.value = JSON.stringify([editor.getData()]);
                }
            });
        </script>';
}

/**
 * The options of a single pick list whose stored answer is empty, or that may
 * be left empty, with an empty choice first when the list has none: the
 * browser would otherwise show, and post, the first option, and an answer
 * once given could not be taken back. Other lists come back as they are. Pure.
 *
 * @param array $options  form_field_options rows
 * @param mixed $stored   the stored value
 * @param array $field    form_fields row: id, type, multiple, required
 * @return array
 */
function pg_submitted_form_empty_choice($options, $stored, $field)
{
    if (
        ($field['type'] !== 'pick list')
        || ((int) $field['multiple'] === 1)
        || is_array($stored)
        || ((trim((string) $stored) !== '') && !empty($field['required']))
        || in_array('', array_map('strval', array_column($options, 'value')), true)
    ) {
        return $options;
    }

    array_unshift($options, array('id' => $field['id'] . '_empty', 'label' => '', 'value' => '', 'default_selected' => 0));

    return $options;
}

/**
 * A pick list's options as liveform's select takes them. Each option is
 * keyed by its place and carries its label, so two options with the same
 * label (two records or products of one name) are both offered: keyed by the
 * label, the later one replaced the earlier. liveform prints a label as it
 * is, so it is escaped here. Pure.
 *
 * @param array $options  Rows: label, value, default_selected
 * @return array
 */
function pg_submitted_form_pick_list_options($options)
{
    $pick_list_options = array();

    foreach (array_values((array) $options) as $index => $option) {
        $pick_list_options['option_' . $index] = array(
            'label' => h((string) $option['label']),
            'value' => $option['value'],
            'default_selected' => $option['default_selected'],
        );
    }

    return $pick_list_options;
}

/**
 * Whether a radio button of a new submitted form starts checked: the option
 * holding the field's start value, else, when the field has none, the option
 * marked as the default (a designed form stores its checked radio button so,
 * and the site checks it). Only one option of a group is ever chosen. Pure.
 *
 * @param array $option  value, default_selected
 * @param string $start  pg_submitted_form_start_value()
 * @return string  'checked' or ''
 */
function pg_submitted_form_radio_checked($option, $start)
{
    if ((string) $start !== '') {
        return ((string) $option['value'] === (string) $start) ? 'checked' : '';
    }

    return ((int) ($option['default_selected'] ?? 0) === 1) ? 'checked' : '';
}

/**
 * The hidden field printed before a choice group that posts nothing when
 * left empty, so the group is in the post either way. It goes first: a
 * checked box or chosen option of the same name comes after it and replaces
 * its empty value. A new submitted form needs it on a check box group, a
 * radio group and a multiple pick list: sent back with an error elsewhere,
 * a group missing from the post had no liveform entry and drew its default
 * again, so an unticked default box came back ticked and was saved so. An
 * existing one needs it on a check box group and a multiple pick list: its
 * save replaces only the fields found in the post, so an emptied one kept
 * its old choices. A radio group cannot be emptied in a browser; there a
 * missing one is a question nobody answered. Pure.
 *
 * @param array $field  form_fields row: id, type, multiple
 * @param bool $existing  The submitted form is saved already
 * @return string  HTML, '' for none
 */
function pg_submitted_form_group_hidden_field($field, $existing)
{
    $type = (string) $field['type'];

    if (
        ($type === 'check box')
        || (!$existing && ($type === 'radio button'))
        || (($type === 'pick list') && ((int) ($field['multiple'] ?? 0) === 1))
    ) {
        return '<input type="hidden" name="' . h($field['id']) . '" />';
    }

    return '';
}

/**
 * The attributes an e-mail address field's box takes on the add and edit
 * screens: the browser checks the format and a phone opens its e-mail
 * keyboard without spelling fixes or a capital first letter. The server
 * still checks the address (pg_submitted_form_check_field()). Other field
 * types take none.
 *
 * @param string $type the form field's type
 * @return array attribute => value
 */
function pg_submitted_form_email_attrs($type)
{
    if ($type !== 'email address') {
        return array();
    }

    return array('type' => 'email', 'inputmode' => 'email', 'autocomplete' => 'email', 'spellcheck' => 'false', 'autocapitalize' => 'off');
}

/**
 * The value a field starts with on a new submitted form: the folder name when
 * the field is set to use it and the name is known, else its default value,
 * as the site's form does (pg_cf_field_initial_value()).
 *
 * @param array $field  A form_fields row
 * @param string $folder_name  The custom form page's folder name
 * @return string
 */
function pg_submitted_form_start_value($field, $folder_name)
{
    if (!empty($field['use_folder_name_for_default_value']) && ((string) $folder_name !== '')) {
        return (string) $folder_name;
    }

    return isset($field['default_value']) ? (string) $field['default_value'] : '';
}

/**
 * The "Form Data" fields of a custom form, with the scripts its fields need.
 *
 * A new submitted form ($form_id '') offers the signature pad and a plain
 * upload; an existing one shows its signature (never redrawn), its stored
 * file with replace and delete, and a hidden field before each check box
 * group and multiple pick list so an emptied one still arrives in the post.
 *
 * @param liveform $liveform
 * @param array $user
 * @param int|string $page_id  The custom form's page
 * @param bool $office_use_only_access  Office use only fields are shown too
 * @param int|string $form_id  The submitted form, '' while it is created
 * @param int $folder_id  The custom form page's folder; a new submitted form
 *                        starts its "use folder name" fields with its name
 * @param array $below  field id => markup drawn under that text field's box
 * @return array  'fields' (markup), 'wysiwyg_javascript', 'enctype'
 */
function pg_submitted_form_fields_markup($liveform, $user, $page_id, $office_use_only_access, $form_id = '', $folder_id = 0, $below = array())
{
    $existing = ($form_id !== '');

    // A new submitted form starts like the site's form: a field set to use the
    // folder name for its default value starts with the name of the custom
    // form page's folder (its Default Value box is hidden, so default_value
    // may be empty or stale).
    $folder_name = '';

    if (!$existing && ((int) $folder_id > 0)) {
        $folder_name = (string) db_value("SELECT folder_name FROM folder WHERE folder_id = '" . (int) $folder_id . "' LIMIT 1");
    }

    // get all fields for this form
    $query = "SELECT
                id,
                label,
                type,
                required,
                information,
                default_value,
                use_folder_name_for_default_value,
                size,
                maxlength,
                wysiwyg,
                `rows`, # Backticks for reserved word.
                cols,
                multiple,
                spacing_above,
                spacing_below,
                contact_field,
                office_use_only,
                name" . (pg_schema_has('form_fields', 'rules') ? ', rules' : '') . "
             FROM form_fields
             WHERE page_id = ?
             ORDER BY sort_order";
    $result = db_q($query, array((string) $page_id)) or output_error('Query failed.');

    $fields = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $fields[] = $row;
    }

    // A question no longer asked is shown where it was answered, and says so;
    // a submission without an answer, and a new one, leave it out.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_answers.php');
    $retired_fields = pg_form_answers_retired($fields, (int) $page_id);

    if ($retired_fields) {
        $answered_fields = $existing ? array_flip(array_map('intval', (array) db_values(
            "SELECT DISTINCT form_field_id FROM form_data WHERE (form_id = '" . (int) $form_id . "') AND (data <> '' OR file_id > 0)"))) : array();

        foreach ($fields as $i => $field) {
            if (isset($retired_fields[(int) $field['id']])) {
                if (isset($answered_fields[(int) $field['id']])) {
                    $fields[$i]['label'] = pg_form_answers_label($field['label'], true);
                } else {
                    unset($fields[$i]);
                }
            }
        }
    }

    $wysiwyg_fields = array();

    $output_fields = '';
    $picker_kinds = array();
    $coll_kinds = pg_coll_field_kinds((int) $page_id);
    $signature_exists = false;

    // Prepare to keep track if whether there are file upload fields or not,
    // in order to know later if we need to output enctype for form.
    $file_upload_exists = false;

    $earlier_answers = $existing ? pg_submitted_form_earlier_answers($fields, (array) db_items(
        "SELECT form_data.form_field_id, form_data.data, form_data.file_id, files.name
        FROM form_data LEFT JOIN files ON files.id = form_data.file_id
        WHERE form_data.form_id = '" . (int) $form_id . "' ORDER BY form_data.id")) : array();

    $choose_again = $liveform->get_field_value(PG_SUBMITTED_FORM_CHOOSE_AGAIN);
    $choose_again = is_array($choose_again) ? array_map('strval', $choose_again) : array();

    foreach ($fields as $field) {
        $field_required = '';
        $start_value = pg_submitted_form_start_value($field, $folder_name);

        // If this is an office use only field and the user may not edit those from this screen, then skip it.
        if (($field['office_use_only'] != 0) && ($office_use_only_access == false)) {
            continue;
        }

        // if field is for office use only, then prepare to apply office use only style to row
        if ($field['office_use_only'] == 1) {
            $row_class = 'fg-secondary';

        // else field is not for office use only, so don't prepare any special styling
        } else {
            $row_class = '';
        }

        if ($field['size'] == 0) {
            $field['size'] = '';
        }

        if ($field['maxlength'] == 0) {
            $field['maxlength'] = '';
        }

        if ($field['rows'] == 0) {
            $field['rows'] = '';
        }

        if ($field['cols'] == 0) {
            $field['cols'] = '';
        }

        if ($field['label'] && $field['required']) {
            $field['label'] .= '*';
        }

        if ($field['required']) {
            $field_required = '<div class="invalid-feedback">' . lang('Required Area') . '</div>';
        }

        // The answer from before the question changed, under its field.
        $earlier_note = '';

        if (isset($earlier_answers[(int) $field['id']])) {
            $earlier = $earlier_answers[(int) $field['id']];
            $earlier_note = '<div class="form-text text-break">' . lang(array(
                'string' => 'Answered before the question changed: {var:1}',
                'vars' => array($earlier['file']
                    ? '<a href="' . OUTPUT_PATH . h(encode_url_path($earlier['text'])) . '" target="_blank">' . h($earlier['text']) . '</a>'
                    : h($earlier['text'])))) . '</div>';
            $field_required .= $earlier_note;
        }

        // if field has options, get options
        if (($field['type'] == 'pick list') || ($field['type'] == 'radio button') || ($field['type'] == 'check box')) {
            $query = "SELECT
                        id,
                        label,
                        value,
                        default_selected
                     FROM form_field_options
                     WHERE form_field_id = ?
                     ORDER BY sort_order";
            $result = db_q($query, array((string) $field['id'])) or output_error('Query failed.');

            $options = array();

            while ($row = mysqli_fetch_assoc($result)) {
                $options[] = $row;
            }
        }

        // A collection's reference pick list, radio button or check box
        // group offers the records of the form it points into instead of
        // the options drawn for it, a product or page pick list the
        // products or pages, a pick list after an empty choice, as the site
        // form does (pg_cf_apply_field_bindings()).
        $coll_kind = isset($coll_kinds[(int) $field['id']]) ? $coll_kinds[(int) $field['id']] : array('kind' => '', 'reference_page_id' => 0);
        // The list is cut at the most recent: the stored record stays a
        // choice, or the save would empty the field.
        $coll_choices = in_array($field['type'], array('pick list', 'radio button', 'check box'), true) ? pg_coll_choices_asked($coll_kind, $liveform->get_field_value($field['id'])) : null;

        if ($coll_choices !== null) {
            $options = ($field['type'] == 'pick list')
                ? array(array('id' => $field['id'] . '_ref', 'label' => '', 'value' => '', 'default_selected' => 0))
                : array();

            foreach ($coll_choices as $code => $label) {
                $options[] = array('id' => $field['id'] . '_ref' . count($options), 'label' => $label, 'value' => $code, 'default_selected' => 0);
            }
        }

        // On an existing submitted form a stored value the option list no
        // longer has stays on screen as its own option, so saving another
        // field neither drops it nor turns it into the first option.
        if ($existing && ($coll_choices === null) && in_array($field['type'], array('pick list', 'radio button', 'check box'), true)) {
            $options = pg_submitted_form_keep_stored_options($options, $liveform->get_field_value($field['id']), $field['id'], $field);

            if ($liveform->field_in_session($field['id'])) {
                $options = pg_submitted_form_empty_choice($options, $liveform->get_field_value($field['id']), $field);
            }
        }

        // if field should have spacing above, add spacing
        if ($field['spacing_above']) {
            $output_fields .=
                '<div class="py-3 ' . $row_class . '"></div>';
        }

        switch ($field['type']) {
            case 'text box':
            case 'email address':
                // A collection's rows field draws its rows editor: a table
                // of the child records whose list travels in one field
                // (includes/fn/collection_rows.php).
                if ($coll_kind['kind'] === 'rows') {
                    $output_fields .= pg_coll_rows_field_markup($liveform, $field, $page_id, $form_id, $office_use_only_access);

                    // Its date and time cells are the panel's date control:
                    // the options and the field script are printed below.
                    $rows_spec = pg_coll_rows_spec_for(array('page_id' => (int) $page_id, 'kind' => 'rows', 'reference_page_id' => $coll_kind['reference_page_id']));
                    foreach (pg_coll_rows_picker_kinds($rows_spec) as $rows_picker) {
                        $picker_kinds[$rows_picker] = true;
                    }
                    break;
                }

                // How a length of time is written, under its box.
                $duration_unit = pg_duration_unit($coll_kind['kind']);
                $duration_hint = ($duration_unit !== '') ? '<div class="form-text" id="' . h($field['id']) . '_hint">' . h(pg_duration_hint($duration_unit)) . '</div>' : '';

                $output_fields .=
                    '<div class="col-12 md:col-6 lg:col-4 my-3 ' . $row_class . '">
                        ' . pg_ai_write_label_row('<label class="form-label" for="' . h($field['id']) . '">' . h($field['label']) . '</label>', pg_ai_write_form_button($user, $page_id, $field['id'])) . '
                        ' . $liveform->output_field(array_merge(array('type'=>'text', 'name'=>$field['id'], 'id'=>$field['id'], 'value'=>$start_value, 'size'=>$field['size'], 'class'=>'form-control', 'maxlength'=>$field['maxlength']), pg_submitted_form_email_attrs($field['type']), pg_coll_input_attrs($coll_kind['kind'], $field['type']), $duration_hint ? array('aria-describedby' => $field['id'] . '_hint') : array())) . '
                        ' . $duration_hint . '
                        ' . $field_required . ($below[(int) $field['id']] ?? '') . '
                    </div>';
                break;

            case 'text area':
                $style = '';

                // A plain text area opens as tall as the text it holds
                // (pgFitTextArea() in backend.src.js); the rich text editor
                // sizes its own box.
                $fit_class = ($field['wysiwyg'] == 1) ? '' : ' pg-fit-text';
                $rich_hint = '';

                // if field is wysiwyg
                if ($field['wysiwyg'] == 1) {
                    // add field to wysiwyg fields array, so that we can prepare JavaScript later
                    $wysiwyg_fields[] = $field['id'];

                    // if rows was not set, then set default rows so that WYSIWYG editor appears correctly
                    if (!$field['rows']) {
                        $field['rows'] = 15;
                    }

                    // if cols was not set, then set default width so that WYSIWYG editor appears correctly
                    if (!$field['cols']) {
                        $style = 'width: 100%';
                    }

                    $rich_hint = '<div class="form-text">' . h(lang('On the site this text keeps its links, lists, tables and the pictures of this site. Video players, embedded pages and pictures from other sites are left out.')) . '</div>';
                }

                $output_fields .=
                    '<div class="col-12 my-3 ' . $row_class . '">
                        ' . pg_ai_write_label_row('<label class="form-label" for="' . h($field['id']) . '">' . h($field['label']) . '</label>', pg_ai_write_form_button($user, $page_id, $field['id'])) . '
                        ' . $liveform->output_field(array('type'=>'textarea', 'name'=>$field['id'], 'id'=>$field['id'], 'value'=>$start_value, 'maxlength'=>$field['maxlength'], 'class'=>'form-control' . $fit_class, 'rows'=>$field['rows'], 'cols'=>$field['cols'], 'style'=>$style)) . '
                        ' . $rich_hint . '
                        ' . $field_required . '
                    </div>';
                break;

            case 'pick list':
                if ($field['multiple'] == 1) {
                    $name = $field['id'] . '[]';
                    $multiple = 'multiple';
                } else {
                    $name = $field['id'];
                    $multiple = '';
                }

                $pick_list_options = pg_submitted_form_pick_list_options($options);

                $output_fields .=
                    '<div class="col-12 md:col-6 lg:col-4 my-3 ' . $row_class . '">
                        <label class="form-label" for="' . h($field['id']) . '">' . h($field['label']) . '</label>
                        ' . pg_submitted_form_group_hidden_field($field, $existing) . $liveform->output_field(array('type'=>'select', 'name'=>$name, 'id'=>$field['id'], 'value'=>$start_value, 'options'=>$pick_list_options, 'class'=>'form-control', 'size'=>$field['size'], 'multiple'=>$multiple)) . '
                        ' . $field_required . '
                    </div>';

                break;

            case 'radio button':
                $output_options = '';

                foreach ($options as $option) {
                    $checked = pg_submitted_form_radio_checked($option, $start_value);

                    $output_options .= '
                    <div class="form-field">
                        ' . $liveform->output_field(array('type'=>'radio', 'name'=>$field['id'], 'id'=>'software_option_' . $option['id'], 'value'=>$option['value'], 'checked'=>$checked, 'class'=>'radio')) . '
                        <label class="pg-text-2" for="software_option_' . $option['id'] . '"> ' . h($option['label']) . '</label>
                    </div>';
                }

                $output_fields .=
                    '<div class="col-12 my-3 ' . $row_class . '">
                        ' . pg_submitted_form_group_hidden_field($field, $existing) . '
                        <fieldset>
                            <legend class="form-label">' . h($field['label']) . '</legend>
                            ' . $output_options . '
                        </fieldset>
                    </div>';

                break;

            case 'check box':
                $output_options = '';

                // If there is more than one option in this check box group, then the field
                // name has to be an array, otherwise only the last option that is checked
                // would be submitted.  This matches the canonical form rendering that
                // get_form_info() uses in functions.php.  A reference group always posts
                // an array: its records come and go.
                if ((count($options) > 1) || ($coll_kind['kind'] == 'reference')) {
                    $name = $field['id'] . '[]';

                // else there is just one option for this check box group
                } else {
                    $name = $field['id'];
                }

                foreach ($options as $option) {
                    // if this checkbox should be selected by default, prepare to select by default
                    if (($option['default_selected'] == 1) || ($option['value'] == $start_value)) {
                        $checked = 'checked';
                    } else {
                        $checked = '';
                    }

                    $output_options .= '
                    <div class="form-field">
                        ' . $liveform->output_field(array('type'=>'checkbox', 'name'=>$name, 'id'=>'software_option_' . $option['id'], 'value'=>$option['value'], 'checked'=>$checked, 'class'=>'check pg-checkbox')) . '
                        <label class="pg-text-2" for="software_option_' . $option['id'] . '"> ' . h($option['label']) . '</label>
                    </div>';
                }

                // On an existing submitted form the hidden field puts the group in the
                // post even when nothing is checked, because the save replaces only the
                // fields found in the post.  It has to stay BEFORE the check boxes: when
                // the group's name is an array, PHP replaces this empty scalar value with
                // the array of checked values, while a hidden field after them would
                // replace that array with an empty string and lose every checked value.
                // It goes before the fieldset, not right after the legend: Bootstrap
                // floats the legend and clears only the element that follows it, so a
                // hidden input there left the first option squeezed beside the legend.
                // A new submitted form needs it too (pg_submitted_form_group_hidden_field()).
                $output_fields .=
                    '<div class="col-12 my-3 ' . $row_class . '">
                        ' . pg_submitted_form_group_hidden_field($field, $existing) . '
                        <fieldset>
                            <legend class="form-label">' . h($field['label']) . '</legend>
                            ' . $output_options . '
                        </fieldset>
                    </div>';

                break;

            case 'signature':
                // A signature on an existing submitted form is shown, never offered. Once
                // drawn it is evidence, and a control that could redraw or clear it would
                // make the record worth less than the paper it replaces. The row is
                // checked against its seal because this screen is where someone would
                // look after suspecting the database was edited.
                if ($existing) {
                    $signature_record = function_exists('pg_signature_record')
                        ? pg_signature_record($form_id, $field['id'])
                        : false;

                    $output_fields .=
                    '<div class="col-12 my-3 ' . $row_class . '">
                        <div class="pg-card-inner p-4">
                            <label class="form-label">' . h($field['label']) . '</label>
                            ' . ($signature_record
                                ? pg_signature_display($signature_record)
                                : '<div class="pg-text-2">' . lang('Not signed') . '</div>') . '
                        </div>
                    </div>';

                // A new one gets the same pad the visitor signs on. An operator entering a
                // form that arrived on paper, or sitting with the customer, signs here;
                // nothing about the record differs, and who was logged in is part of it.
                } else {
                    // The pad marks a required field itself, so the mark put at the
                    // end of the label above is taken off again.
                    $pad_field = $field;

                    if ($field['required'] && (substr($field['label'], -1) === '*')) {
                        $pad_field['label'] = substr($field['label'], 0, -1);
                    }

                    $output_fields .=
                    '<div class="col-12 my-3 ' . $row_class . '">
                        <div class="pg-card-inner p-4">
                            ' . pg_signature_field($pad_field) . '
                            ' . $field_required . '
                        </div>
                    </div>';

                    $signature_exists = true;
                }

                break;

            case 'file upload':
                $output_file_info = '';
                $output_upload_label = '';
                $output_delete_option = '';
                $output_file_note = '';

                if ($existing) {
                    // The field's file, read by id: files.id comes back null when
                    // the file was deleted for good while form_data still names it.
                    $file = db_item(
                        "SELECT
                            form_data.file_id,
                            files.id AS found_id,
                            files.name,
                            files.size,
                            files.folder,
                            files.type,
                            files.image_width,
                            files.image_height
                        FROM form_data
                        LEFT JOIN files on form_data.file_id = files.id
                        WHERE
                            (form_data.form_id = '" . escape($form_id) . "')
                            AND (form_data.form_field_id = '" . $field['id'] . "')");

                    $attachment = pg_submitted_form_attachment_state($file, ($file && ((int) $file['found_id'] > 0)) ? pg_recycle_bin_folder_ids() : array());

                    // A file in the Recycle Bin still opens, but goes when the bin
                    // is emptied; a deleted one is only a note.
                    if ($attachment['state'] == 'binned') {
                        $output_file_note = '<div class="pg-field-help fg-warning mt-0 mb-3">' . lang('This file is in the Recycle Bin. Restore it in the File Manager or it will be lost when the bin is emptied.') . '</div>';
                    } elseif ($attachment['state'] == 'deleted') {
                        $output_file_note = '<div class="pg-field-help fg-warning mt-0 mb-3">' . lang('The attached file was deleted from the File Manager.') . '</div>';
                    }

                    // If there is an existing file for this field, then output info for
                    // that. A submission without a row for the field gives null here.
                    if (($attachment['state'] == 'ok') || ($attachment['state'] == 'binned')) {
                        // An image field shows its picture above the file's link,
                        // from the photo's smaller copy; the link opens it as sent.
                        $output_file_info = (($coll_kind['kind'] == 'image') && pg_coll_image_name_ok($file['name']))
                            ? pg_submitted_form_photo_html($file)
                            : '';
                        $output_file_info .= '
                        <div class="mb-3">
                            <a class="pg-button pg-button-quiet max-w-100" href="' . OUTPUT_PATH . h(encode_url_path($file['name'])) . '" target="_blank">
                                <i class="bi bi-paperclip" aria-hidden="true"></i>
                                <span class="text-truncate">' . h($attachment['name']) . ' (' . convert_bytes_to_string($file['size']) . ')</span>
                            </a>
                            <div class="d-none pg-print-block">' . h($attachment['name']) . '</div>
                        </div>';
                        $output_upload_label = '<div class="pg-field-help mt-0 mb-2">' . lang('Replace File') . ':</div>';

                        // If this field is optional, then output delete option.
                        if ($field['required'] == 0) {
                            $output_delete_option = '
                            <div class="d-flex align-items-center gap-3 mt-3">
                                ' . $liveform->output_field(array('type'=>'checkbox', 'name'=> $field['id'] . '_delete_file', 'id'=> $field['id'] . '_delete_file', 'value'=>'1', 'class'=>'pg-switch no-bs')) . '
                                <label class="pg-text-2 fg-danger" for="' . $field['id'] . '_delete_file">' . lang('Delete File') . '</label>
                            </div>';
                        }
                    }
                }

                $file_attributes = array('type'=>'file', 'name'=>$field['id'], 'id'=>$field['id'], 'class'=>'form-control', 'size'=>$field['size']);
                $output_choose_again = '';

                // The form came back with an error elsewhere: the file chosen
                // here was not kept, so say so next to the box.
                if (in_array((string) $field['id'], $choose_again, true)) {
                    $file_attributes['aria-describedby'] = 'choose_again_' . $field['id'];
                    $output_choose_again = '<div id="choose_again_' . h($field['id']) . '" class="pg-field-help fg-warning">' . lang('The file you chose was not kept because the form was sent back. Please choose it again.') . '</div>';
                }

                $output_fields .=
                '<div class="col-12 my-3 ' . $row_class . '">
                    <div class="pg-card-inner p-4">
                        <label class="form-label" for="' . h($field['id']) . '">' . h($field['label']) . '</label>
                        ' . $output_file_note . $output_file_info . ($existing ? $earlier_note : '') . '
                        <div class="' . ($existing ? 'pg-print-none' : '') . '">
                            ' . $output_upload_label . $liveform->output_field($file_attributes) . '
                            ' . $output_choose_again . '
                            ' . $output_delete_option . '
                        </div>
                        ' . ($existing ? '' : $field_required) . '
                    </div>
                </div>';

                $file_upload_exists = true;

                break;

            case 'date':
                $picker_kinds['date'] = true;
                $output_fields .=
                    '<div class="col-12 md:col-6 lg:col-4 my-3 ' . $row_class . '">
                        <label class="form-label" for="' . h($field['id']) . '">' . h($field['label']) . '</label>
                        ' . $liveform->output_field(array('type'=>'text', 'id' => $field['id'], 'name'=>$field['id'], 'value'=>$field['default_value'], 'size'=>$field['size'], 'class'=>'form-control', 'maxlength'=>'10', 'data-pg-date' => '')) . '
                        ' . $field_required . '
                    </div>';
                break;

            case 'date and time':
                $picker_kinds['date and time'] = true;
                $output_fields .=
                    '<div class="col-12 md:col-6 lg:col-4 my-3 ' . $row_class . '">
                        <label class="form-label" for="' . h($field['id']) . '">' . h($field['label']) . '</label>
                        ' . $liveform->output_field(array('type'=>'text', 'id' => $field['id'], 'name'=>$field['id'], 'value'=>$field['default_value'], 'size'=>$field['size'], 'class'=>'form-control', 'maxlength'=>'22', 'data-pg-datetime' => '')) . '
                        ' . $field_required . '
                    </div>';
                break;

            case 'information':
                $output_fields .=
                    '<div class="py-5 ' . $row_class . '">' . $field['information'] . '</div>';
                break;

            case 'time':
                $picker_kinds['time'] = true;
                $output_fields .=
                    '<div class="col-12 md:col-6 lg:col-4 my-3 ' . $row_class . '">
                        <label class="form-label" for="' . h($field['id']) . '">' . h($field['label']) . '</label>
                        ' . $liveform->output_field(array('type'=>'text', 'id' => $field['id'], 'name'=>$field['id'], 'value'=>$field['default_value'], 'size'=>$field['size'], 'class'=>'form-control', 'maxlength'=>'11', 'data-pg-time' => '')) . '
                        ' . $field_required . '
                        <div class="pg-field-help">' . lang(array('string' => 'Format: {var:1}', 'vars' => array(pg_time_format_help()))) . '</div>
                    </div>';
                break;

            default:
                $output_fields .=
                    '<div class="col-12 my-3 ' . $row_class . '">
                        <label class="form-label">' . h($field['label']) . '</label>
                    </div>';

                break;
        }

        // if field should have spacing below, add spacing
        if ($field['spacing_below']) {
            $output_fields .=
                '<div class="py-3 ' . $row_class . '"></div>';
        }
    }

    // The picker options once, after the fields: they are drawn when the
    // page has loaded and all read the one datetimepicker_options, so a form
    // with a date and time field gets the variant with the time wording.
    if (isset($picker_kinds['date and time'])) {
        $output_fields .= get_date_time_picker_format();
    } elseif (isset($picker_kinds['date'])) {
        $output_fields .= get_date_picker_format();
    }

    if (isset($picker_kinds['time'])) {
        $output_fields .= get_time_picker_format();
    }

    if ($picker_kinds) {
        $output_fields .= pg_fields_script();
    }

    $output_wysiwyg_javascript = '';

    // if there is at least one wysiwyg field, prepare wysiwyg fields
    if ($wysiwyg_fields) {
        // The site prints an answer without any player
        // (pg_sanitize_rich_text()), and so does this screen when it opens it
        // again: the media button would only lose a video.
        $output_wysiwyg_javascript = get_wysiwyg_editor_code($wysiwyg_fields, true, 0, false, '', false);
    }

    // The capture script, once, when this form has a signature pad.
    if ($signature_exists && function_exists('pg_signature_includes')) {
        $output_fields .= pg_signature_includes();
    }

    // "Find from the address" when the form has an address and the two
    // coordinate fields (includes/fn/place_map.php).
    $output_fields .= pg_place_map_form_tools((int) $page_id);

    // The note shows once; the add screen keeps its values in the session.
    if ($choose_again) {
        $liveform->assign_field_value(PG_SUBMITTED_FORM_CHOOSE_AGAIN, array());
    }

    return array(
        'fields' => $output_fields,
        'wysiwyg_javascript' => $output_wysiwyg_javascript,
        // A file upload field needs a multipart post.
        'enctype' => $file_upload_exists ? ' enctype="multipart/form-data"' : '',
    );
}

/**
 * Why someone who does not manage a custom form may not edit or delete one of
 * its records from a site's form item view page; '' when they may. The page
 * must show this form and be one the person may open (pg_page_view_access() of
 * its folder: a page in a private folder or the Recycle Bin gives nobody
 * outside it a way in). Then any signed-in user may when the page says so,
 * else the submitter of an incomplete record, the submitter when the page
 * lets submitters edit, and the record's form editor. A form that is switched
 * off keeps its sent answers from them (pg_form_answers_closed()). Pure.
 *
 * @param array|null $view  The form item view page: custom_form_page_id,
 *                          submitted_form_editable_by_registered_user,
 *                          submitted_form_editable_by_submitter, can_view;
 *                          null when the posted page is none
 * @param array $record     forms row: page_id, user_id, complete, form_editor_user_id,
 *                          and enabled of its form (custom_form_pages)
 * @param int|string $user_id  The person asking
 * @param bool $deleting    The record is deleted, not edited
 * @return string  '', 'mismatch' (not a page of this form), 'denied' or
 *                 'closed' (they could, were the form switched on)
 */
function pg_submitted_form_item_view_edit_refusal($view, $record, $user_id, $deleting = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_answers_closed.php');

    if (!is_array($view) || ((string) ($view['custom_form_page_id'] ?? '') === '') || ((string) $view['custom_form_page_id'] !== (string) ($record['page_id'] ?? ''))) {
        return 'mismatch';
    }

    if (empty($view['can_view'])) {
        return 'denied';
    }

    // A page with submitter security edits only what it would show.
    if (((string) ($view['submitter_security'] ?? '') === '1') && empty($view['can_see_record'])) {
        return 'denied';
    }

    $given = pg_form_answers_closed($record['enabled'] ?? null, $record, $user_id, $deleting) ? 'closed' : '';

    if ((string) ($view['submitted_form_editable_by_registered_user'] ?? '') === '1') {
        return $given;
    }

    $user_id = (int) $user_id;

    if ($user_id <= 0) {
        return 'denied';
    }

    $submitter = ((int) ($record['user_id'] ?? 0) === $user_id);

    if (
        ($submitter && empty($record['complete']))
        || ($submitter && ((string) ($view['submitted_form_editable_by_submitter'] ?? '') === '1'))
        || ((int) ($record['form_editor_user_id'] ?? 0) === $user_id)
    ) {
        return $given;
    }

    return 'denied';
}

/**
 * Whether a form item view page shows a record to the person. Without
 * submitter security it shows every record of its form. With it: the browser
 * session that sent the record, and a signed-in person who may edit the
 * custom form, is its form editor or submitter, has the address of its
 * connect-to-contact e-mail field or watches it on the page. Pure.
 *
 * @param mixed $submitter_security  form_item_view_pages.submitter_security
 * @param array $facts  session_submitted, logged_in, form_edit_access,
 *                      user_id, submitter_id, form_editor_user_id,
 *                      email_matches, watcher
 * @return bool
 */
function pg_submitted_form_item_view_record_visible($submitter_security, array $facts)
{
    if ((string) $submitter_security !== '1') {
        return true;
    }

    if (!empty($facts['session_submitted'])) {
        return true;
    }

    $user_id = (int) ($facts['user_id'] ?? 0);

    if (empty($facts['logged_in']) || ($user_id <= 0)) {
        return false;
    }

    return !empty($facts['form_edit_access'])
        || ($user_id === (int) ($facts['form_editor_user_id'] ?? 0))
        || ($user_id === (int) ($facts['submitter_id'] ?? 0))
        || !empty($facts['email_matches'])
        || !empty($facts['watcher']);
}

/**
 * pg_submitted_form_item_view_record_visible() for the person of this
 * request: the session's submitted reference codes, the custom form's folder,
 * the record's contact e-mail and the page's watchers. The e-mail and watcher
 * rows are read only when nothing before them answers.
 *
 * @param mixed $page_id   The form item view page
 * @param mixed $submitter_security  Its submitter_security setting
 * @param array $record    forms row: id, reference_code, user_id, form_editor_user_id
 * @param mixed $form_folder_id  The custom form's folder
 * @return bool
 */
function pg_submitted_form_item_view_sees_record($page_id, $submitter_security, array $record, $form_folder_id)
{
    if ((string) $submitter_security !== '1') {
        return true;
    }

    $codes = $_SESSION['software']['submitted_form_reference_codes'] ?? array();
    $reference_code = (string) ($record['reference_code'] ?? '');

    $facts = array(
        'session_submitted'   => is_array($codes) && ($reference_code !== '') && in_array($reference_code, $codes),
        'logged_in'           => defined('USER_LOGGED_IN') && USER_LOGGED_IN,
        'form_edit_access'    => false,
        'user_id'             => defined('USER_ID') ? USER_ID : 0,
        'submitter_id'        => $record['user_id'] ?? 0,
        'form_editor_user_id' => $record['form_editor_user_id'] ?? 0,
        'email_matches'       => false,
        'watcher'             => false,
    );

    if (!$facts['logged_in'] || pg_submitted_form_item_view_record_visible($submitter_security, $facts)) {
        return pg_submitted_form_item_view_record_visible($submitter_security, $facts);
    }

    $facts['form_edit_access'] = (bool) check_edit_access($form_folder_id);

    if (!$facts['form_edit_access']) {
        $result = db_q(
            "SELECT form_data.data
            FROM form_data
            LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
            WHERE
                (form_data.form_id = ?)
                AND (form_fields.contact_field = 'email_address')",
            array((string) ($record['id'] ?? '')));
        $row = $result ? mysqli_fetch_assoc($result) : null;
        $submitter_email_address = is_array($row) ? $row['data'] : '';
        $facts['email_matches'] = pg_email_address_matches(pg_proven_email_address(USER_ID, USER_EMAIL_ADDRESS), $submitter_email_address);
    }

    if (!$facts['form_edit_access'] && !$facts['email_matches']) {
        $result = db_q(
            "SELECT COUNT(*)
            FROM watchers
            WHERE
                (
                    (user_id = ?)
                    OR ((" . pg_email_address_sql('email_address', pg_proven_email_address(USER_ID, USER_EMAIL_ADDRESS)) . ") AND (email_address != ''))
                )
                AND (page_id = ?)
                AND (item_id = ?)
                AND (item_type = 'submitted_form')",
            array((string) USER_ID, (string) $page_id, (string) ($record['id'] ?? '')));
        $row = $result ? mysqli_fetch_row($result) : null;
        $facts['watcher'] = is_array($row) && ((int) $row[0] > 0);
    }

    return pg_submitted_form_item_view_record_visible($submitter_security, $facts);
}

/**
 * The page that lists the records of a form somebody just deleted one of
 * from a form item view page: a list of the reader's own records first, then
 * any other they may open. Pure.
 *
 * @param array $pages rows: page_id, opens (the reader may open it), own (a
 *                     list of the reader's own records)
 * @return int 0 when there is none
 */
function pg_submitted_form_deleted_list_pick(array $pages)
{
    $page_id = 0;

    foreach ($pages as $page) {
        if (!$page['opens']) {
            continue;
        }

        if ($page['own']) {
            return (int) $page['page_id'];
        }

        if ($page_id === 0) {
            $page_id = (int) $page['page_id'];
        }
    }

    return $page_id;
}

/**
 * pg_submitted_form_deleted_list_pick() over the site's lists whose records
 * open on a form item view page: the designed ones by their detail page, the
 * classic ones by their form item view page. A designed list's links carry
 * no send_to, so the page is looked for when a record is deleted.
 *
 * @param int $view_page_id the form item view page
 * @return array page_id (0 when there is none), classic (bool)
 */
function pg_submitted_form_deleted_list_page($view_page_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_moved_address.php');
    // pg_ap_tree_names_sql(), which pg_record_moved_live_pages() asks with.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');

    $view_page_id = (int) $view_page_id;
    $may_view = pg_page_view_checker();
    $lists = array();
    $pages = array();

    foreach ((array) db_items(
        "SELECT id, system_region_config FROM shared_components
         WHERE system_region_config LIKE '%\"detail_page_id\"%'") as $row) {
        $cfg = json_decode((string) $row['system_region_config'], true);

        if (is_array($cfg) && in_array($cfg['regionType'] ?? '', pg_sw_form_list_types(), true) && ((int) ($cfg['detail_page_id'] ?? 0) === $view_page_id)) {
            $lists[(int) $row['id']] = !empty($cfg['viewer_filter']);
        }
    }

    foreach ($lists ? pg_record_moved_live_pages(array_keys($lists)) : array() as $page) {
        foreach (pg_sw_page_widgets((int) $page['page_id']) as $widget) {
            if (isset($lists[(int) $widget['id']])) {
                $pages[] = array('page_id' => (int) $page['page_id'], 'opens' => $may_view($page['page_id'], $page['page_folder']), 'own' => $lists[(int) $widget['id']]);
            }
        }
    }

    $designed = pg_submitted_form_deleted_list_pick($pages);

    if ($designed > 0) {
        return array('page_id' => $designed, 'classic' => false);
    }

    $pages = array();

    foreach ((array) db_items(
        "SELECT form_list_view_pages.page_id, form_list_view_pages.viewer_filter, page.page_folder
         FROM form_list_view_pages
         INNER JOIN page ON page.page_id = form_list_view_pages.page_id
         WHERE (form_list_view_pages.form_item_view_page_id = '" . $view_page_id . "')
             AND (form_list_view_pages.collection = 'a')
             AND (page.page_type = 'form list view')
         ORDER BY page.page_id") as $page) {
        $pages[] = array('page_id' => (int) $page['page_id'], 'opens' => $may_view($page['page_id'], $page['page_folder']), 'own' => !empty($page['viewer_filter']));
    }

    return array('page_id' => pg_submitted_form_deleted_list_pick($pages), 'classic' => true);
}

/**
 * Records the file upload fields that had a file chosen when the form is
 * sent back with an error, so the screen can ask for the file again. A field
 * refused for its own file name already says so and is left out.
 *
 * @param liveform $liveform
 * @param array $fields  the custom form's fields (id, type)
 * @param array $files   the posted files ($_FILES)
 */
function pg_submitted_form_mark_chosen_files($liveform, $fields, $files)
{
    $field_ids = array();

    foreach ($fields as $field) {
        if (
            ($field['type'] == 'file upload')
            && isset($files[$field['id']]['name'])
            && ($files[$field['id']]['name'] != '')
            && ($liveform->check_field_error($field['id']) == false)
        ) {
            $field_ids[] = (string) $field['id'];
        }
    }

    $liveform->assign_field_value(PG_SUBMITTED_FORM_CHOOSE_AGAIN, $field_ids);
}

/**
 * What a refusal calls a field: its label, or its name when it has no label,
 * so a message never names nothing. Pure.
 *
 * @param array $field  form_fields row: label, name
 * @return string  Plain text
 */
function pg_submitted_form_field_caption($field)
{
    $label = trim((string) ($field['label'] ?? ''));

    return ($label !== '') ? $label : trim((string) ($field['name'] ?? ''));
}

/**
 * Marks the type errors of one posted field: a blocked upload name, an
 * invalid date, date and time, e-mail address or time, a title whose
 * address name another submitted form of the same custom form already uses,
 * a video field's address of no video (pg_cf_video_error()), and a
 * collection field's kind (pg_coll_check_field()).
 * The required check stays in the screens.
 *
 * @param liveform $liveform
 * @param array $field  form_fields row: id, label, type, rss_field
 * @param int|string $page_id  The custom form's page
 * @param bool $pretty_urls
 * @param int|string $form_id  The submitted form, '' while it is created
 */
function pg_submitted_form_check_field($liveform, $field, $page_id, $pretty_urls, $form_id = '')
{
    // A file the web server would run or read as its own settings is
    // refused at validation, so the form comes back with the field marked
    // rather than a renamed file quietly landing in the upload folder.
    if (
        ($field['type'] == 'file upload')
        && ($liveform->check_field_error($field['id']) == false)
        && (isset($_FILES[$field['id']]) == true)
        && ($_FILES[$field['id']]['name'] != '')
        && pg_upload_name_blocked($_FILES[$field['id']]['name'])
    ) {
        $liveform->mark_error($field['id'], pg_upload_blocked_message(htmlspecialchars($_FILES[$field['id']]['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')));
    }

    // A file PHP did not take in whole (over upload_max_filesize, cut off)
    // arrives with an error code and no temporary file: the field is marked
    // with the file and the limit named, before any row is written.
    if (
        ($field['type'] == 'file upload')
        && ($liveform->check_field_error($field['id']) == false)
        && (isset($_FILES[$field['id']]) == true)
        && is_array($_FILES[$field['id']])
    ) {
        $refusal = pg_submitted_form_upload_refusal($_FILES[$field['id']]);

        if ($refusal !== '') {
            $liveform->mark_error($field['id'], h($refusal));
        }
    }

    // if field has date type and there is not already an error for this field and user entered value for field and submitted date is invalid, prepare error
    if (($field['type'] == 'date') && ($liveform->check_field_error($field['id']) == false) && ($liveform->get_field_value($field['id']) != '') && (validate_date($liveform->get_field_value($field['id'])) == false)) {
        $liveform->mark_error($field['id'], lang(array('string'=>'Please enter a valid date for {var:1}','vars'=>h(pg_submitted_form_field_caption($field)))) );
    }

    // if field has date & time type and there is not already an error for this field and user entered value for field and submitted date & time is invalid, prepare error
    if (($field['type'] == 'date and time') && ($liveform->check_field_error($field['id']) == false) && ($liveform->get_field_value($field['id']) != '') && (validate_date_and_time($liveform->get_field_value($field['id'])) == false)) {
        $liveform->mark_error($field['id'], lang(array('string'=>'Please enter a valid date & time for {var:1}','vars'=>h(pg_submitted_form_field_caption($field)))) );
    }

    // if field has email address type and there is not already an error for this field and user entered value for field and submitted e-mail address is invalid, prepare error
    if (($field['type'] == 'email address') && ($liveform->check_field_error($field['id']) == false) && ($liveform->get_field_value($field['id']) != '') && (validate_email_address($liveform->get_field_value($field['id'])) == false)) {
        $liveform->mark_error($field['id'], lang(array('string'=>'Please enter a valid e-mail address for {var:1}','vars'=>h(pg_submitted_form_field_caption($field)))) );
    }

    // if field has time type and there is not already an error for this field and user entered value for field and submitted time is invalid, prepare error
    if (($field['type'] == 'time') && ($liveform->check_field_error($field['id']) == false) && ($liveform->get_field_value($field['id']) != '') && (validate_time($liveform->get_field_value($field['id'])) == false)) {
        $liveform->mark_error($field['id'], lang(array('string'=>'Please enter a valid time for {var:1}','vars'=>h(pg_submitted_form_field_caption($field)))) );
    }

    // A video field takes the address of a video of the known services.
    if ($liveform->check_field_error($field['id']) == false) {
        $video_error = pg_cf_video_error($field, $liveform->get_field_value($field['id']));

        if ($video_error !== null) {
            $liveform->mark_error($field['id'], $video_error);
        }
    }

    $kinds = pg_coll_field_kinds((int) $page_id);

    // When pretty URLs are enabled, a Title field is checked for an address
    // name already in use only while it makes the record's address: a filled
    // slug field comes first, and the Title is then not refused.
    if (
        ($field['rss_field'] == 'title')
        && ($liveform->check_field_error($field['id']) == false)
        && ($liveform->get_field_value($field['id']) != '')
        && ($pretty_urls == true)
        && ($address_rows = pg_submitted_form_address_rows($liveform, $page_id, $kinds))
        && ($source = pg_coll_address_field($address_rows))
        && ((string) $source['id'] === (string) $field['id'])
        && (((string) $form_id === '')
            || !pg_coll_address_stays((string) db_value("SELECT address_name FROM forms WHERE id = '" . (int) $form_id . "'"), $address_rows))
    ) {
        // If that address name is already in use, then output error. A new
        // submitted form has no id yet, so every other one counts.
        if (pg_record_address_taken($source['data'], $page_id, $form_id)) {
            $liveform->mark_error($field['id'], lang(array('string'=>'That {var:1} is already in use. Please enter a different one.','vars'=>h(pg_submitted_form_field_caption($field)))) );
        }
    }

    // A number, an image, a reference or the rows of a collection's field.
    pg_coll_check_field($liveform, $field, $kinds, null, $form_id);
}

/**
 * Holds a visitor's edit from a form item view page to what the site form
 * (custom_form.php) refuses, with its sentences: the maximum length, the
 * pattern and a pick list, radio button or check box value outside its
 * options. A value equal to the stored one passes, and a stored option the
 * list has since lost may stay, so a record saved before a limit, a pattern
 * or an option change still saves. A field already marked keeps its error.
 * Pure: the caller reads the options and the stored values.
 *
 * @param object $liveform
 * @param array $field  form_fields row: id, label, type, wysiwyg, maxlength,
 *                      validation_regex, validation_message
 * @param array $kinds  pg_coll_field_kinds() of the custom form's page, a
 *                      reference with its choices (pg_reference_visitor_kinds())
 * @param array $option_values  the field's form_field_options values
 * @param array $stored  the field's stored form_data values, in order
 */
function pg_submitted_form_check_site_rules($liveform, $field, $kinds, $option_values, $stored)
{
    if ($liveform->check_field_error($field['id'])) return;

    $value = $liveform->get_field_value($field['id']);
    $posted = array_values(array_filter(array_map('strval', array_filter(is_array($value) ? $value : array($value), 'is_scalar')), 'strlen'));
    $kept = array_values(array_filter(array_map('strval', (array) $stored), 'strlen'));
    sort($posted);
    sort($kept);

    $error = null;

    if ($posted !== $kept) {
        $error = pg_cf_max_length_error($field, $value);

        if ($error === null) {
            $error = pg_cf_pattern_error($field, $value);
        }
    }

    // A field whose choices are records, products or pages is held by
    // pg_coll_check_field() instead, as on the site: a reference to the
    // choices its kind carries.
    $kind = isset($kinds[(int) $field['id']]) ? $kinds[(int) $field['id']]['kind'] : '';

    if (($error === null) && isset($kinds[(int) $field['id']]['options'])) {
        pg_coll_check_field($liveform, $field, $kinds);
    }

    if (($error === null) && ($option_values !== array()) && !in_array($kind, array('reference', 'product', 'page'), true)) {
        $error = pg_cf_option_value_error($field, $value, array_merge($option_values, $kept));
    }

    if ($error !== null) {
        $liveform->mark_error($field['id'], $error);
    }
}

/**
 * Holds a visitor's edit from a form item view page to the form's visitor
 * rules, "Not before today" and "Require this field if", as the site form
 * holds the submission (pg_cf_check_rules()). A day the edit leaves as it is
 * stored may have gone by since, unless a draft is sent with it now. Office
 * use only fields, questions the rules hide and fields the page does not draw
 * are not asked. Pure.
 *
 * @param object $liveform
 * @param array  $field      form_fields row: id, name, label, type, rules,
 *                           office_use_only, validation_message
 * @param array  $fields     every field row of the form
 * @param array  $answers    field id => the answer once saved
 * @param array  $stored     field id => the stored answer
 * @param array  $hidden     pg_submitted_form_rule_hidden()'s answer
 * @param bool   $drawn      whether the post carries the field
 * @param bool   $submit     false when the visitor saves for later
 * @param bool   $completing whether this save sends a draft
 */
function pg_submitted_form_check_visitor_rules($liveform, $field, $fields, $answers, $stored, $hidden, $drawn, $submit, $completing)
{
    $id = (string) $field['id'];

    if (!$drawn || isset($hidden[$id]) || !empty($field['office_use_only'])) {
        return;
    }

    $rules = pg_cf_rules_clean($field['rules'] ?? '', (string) $field['type']);
    $given = $answers[$id] ?? '';

    if (isset($rules['min_date']) && !$completing && is_string($given)
        && (prepare_form_data_for_input($given, 'date') === ($stored[$id] ?? ''))) {
        unset($rules['min_date']);
    }

    // Asked of both dates at once: pg_submitted_form_check_date_order().
    unset($rules['not_before']);

    pg_cf_check_rules($liveform, array('rules' => $rules) + $field, $fields, $submit, function ($row) use ($answers) {
        return $answers[(string) $row['id']] ?? '';
    });
}

/**
 * Holds a visitor's edit from a form item view page to the rule "Not before
 * this field" of the form's dates. Either of the two dates may have been
 * moved, and a page may draw one of them alone: the refusal stands on the
 * date with the rule, or on the other when only that one is drawn. Two dates
 * the edit leaves as they are stored are not asked again, unless a draft is
 * sent with them now. Office use only fields and questions the rules hide
 * are not asked. Pure.
 *
 * @param object $liveform
 * @param array  $fields     every field row of the form, in form order
 * @param array  $answers    field id => the answer once saved
 * @param array  $stored     field id => the stored answer
 * @param array  $hidden     pg_submitted_form_rule_hidden()'s answer
 * @param array  $drawn      ids of the fields the post carries
 * @param bool   $completing whether this save sends a draft
 */
function pg_submitted_form_check_date_order($liveform, $fields, $answers, $stored, $hidden, $drawn, $completing)
{
    $drawn = array_map('strval', $drawn);

    foreach ($fields as $field) {
        $other = (empty($field['office_use_only']) && !isset($hidden[(string) $field['id']])) ? pg_cf_not_before_of($field, $fields) : null;

        if (($other === null) || isset($hidden[(string) $other['id']])) {
            continue;
        }

        $days = array();
        $moved = $completing;

        foreach (array($field, $other) as $row) {
            $id = (string) $row['id'];
            $day = pg_cf_not_before_day($answers[$id] ?? '', (string) $row['type']);
            $days[] = $liveform->check_field_error($row['id']) ? '' : $day;
            $moved = $moved || ($day !== pg_cf_not_before_day($stored[$id] ?? '', (string) $row['type']));
        }

        $rule = pg_cf_rules_clean($field['rules'], (string) $field['type'])['not_before'];

        if (!$moved || !pg_cf_not_before_broken($rule, $days[0], $days[1])) {
            continue;
        }

        foreach (array($field, $other) as $row) {
            if (in_array((string) $row['id'], $drawn, true)) {
                $liveform->mark_error($row['id'], pg_cf_not_before_message($field, $other, $rule));
                break;
            }
        }
    }
}

/**
 * The answers a submission has stored, as the form's rules read them: field
 * id => value, a file by its id.
 *
 * @param int   $form_id forms.id
 * @param array $fields  form_fields rows: id, type, rules
 * @return array
 */
function pg_submitted_form_rule_stored($form_id, $fields)
{
    return pg_cf_quiz_stored_values($fields, (array) db_items(
        "SELECT form_field_id, data, file_id FROM form_data WHERE form_id = '" . (int) $form_id . "' ORDER BY id"), true);
}

/**
 * The values of a field's option list (form_field_options), for
 * pg_submitted_form_check_site_rules().
 *
 * @param int|string $field_id
 * @return array
 */
function pg_submitted_form_option_values($field_id)
{
    return pg_submitted_form_column_values(db_q("SELECT value FROM form_field_options WHERE form_field_id = ?", array((string) $field_id)));
}

/**
 * A field's stored values on a submitted form (one form_data row each, a
 * check box group one per ticked box), in order.
 *
 * @param int|string $form_id
 * @param int|string $field_id
 * @return array
 */
function pg_submitted_form_stored_values($form_id, $field_id)
{
    return pg_submitted_form_column_values(db_q(
        "SELECT data FROM form_data WHERE (form_id = ?) AND (form_field_id = ?) ORDER BY id",
        array((string) $form_id, (string) $field_id)));
}

/**
 * The first column of a query result as strings; none for a failed query.
 *
 * @param mysqli_result|false $result
 * @return array
 */
function pg_submitted_form_column_values($result)
{
    $values = array();

    while ($result && ($row = mysqli_fetch_row($result))) {
        $values[] = (string) $row[0];
    }

    return $values;
}

/**
 * The posted values of a form's Title and slug fields in field order, the
 * rows pg_coll_address_field() reads.
 *
 * @param object $liveform
 * @param int|string $page_id  The custom form's page
 * @param array $kinds  pg_coll_field_kinds() of that page
 * @return array  Each row: id, data, kind, rss, office_use_only
 */
function pg_submitted_form_address_rows($liveform, $page_id, $kinds)
{
    $slug_ids = array();

    foreach ($kinds as $id => $kind) {
        if ($kind['kind'] === 'slug') {
            $slug_ids[] = (int) $id;
        }
    }

    $sql_slugs = $slug_ids ? ' OR (id IN (' . implode(',', $slug_ids) . '))' : '';

    $rows = array();

    foreach ((array) db_items(
        "SELECT id, rss_field, office_use_only FROM form_fields
        WHERE (page_id = '" . escape($page_id) . "') AND ((rss_field = 'title')" . $sql_slugs . ")
        ORDER BY sort_order ASC") as $row
    ) {
        $id = (int) $row['id'];
        $rows[] = array(
            'id' => $id,
            'data' => (string) $liveform->get_field_value($id),
            'kind' => isset($kinds[$id]) ? $kinds[$id]['kind'] : '',
            'rss' => $row['rss_field'],
            'office_use_only' => $row['office_use_only']);
    }

    return $rows;
}

/**
 * Why the file posted for a file upload field is refused, naming the file
 * and, for an oversize one, the biggest single file the server accepts; ''
 * for a file that arrived whole and for an empty box. A file of no bytes is
 * refused too.
 *
 * @param array $upload  one entry of $_FILES
 * @param int|null $file_max  bytes; null reads pg_upload_limits()
 * @return string  Plain text
 */
function pg_submitted_form_upload_refusal($upload, $file_max = null)
{
    $error = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
    $name = (string) ($upload['name'] ?? '');

    if ($error === UPLOAD_ERR_NO_FILE) {
        return '';
    }

    if ($error === UPLOAD_ERR_OK) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_upload_empty.php');

        return pg_form_upload_empty_refusal($upload);
    }

    if (in_array($error, array(UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE), true)) {
        if ($file_max === null) {
            $limits = function_exists('pg_upload_limits') ? pg_upload_limits() : array();
            $file_max = (int) ($limits['file_max'] ?? 0);
        }

        return lang(array(
            'string' => '{var:1} is larger than {var:2}, the biggest single file this server accepts.',
            'vars' => array($name, convert_bytes_to_string((int) $file_max, 1))));
    }

    return lang(array('string' => '{var:1} did not arrive whole. Please choose it again.', 'vars' => array($name)));
}

/**
 * What Add and Edit Submitted Form say when PHP threw the request away for
 * being over post_max_size (pg_post_body_discarded()): nothing typed
 * arrived, so the screen names the size sent and the most one request may
 * carry.
 *
 * @return string  Plain text
 */
function pg_submitted_form_discarded_message()
{
    $limits = function_exists('pg_upload_limits') ? pg_upload_limits() : array();

    return lang(array(
        'string' => 'Nothing was saved: the request was {var:1} and this server accepts at most {var:2} in one request. Choose a smaller file, or raise post_max_size and upload_max_filesize on the server.',
        'vars' => array(convert_bytes_to_string((int) ($_SERVER['CONTENT_LENGTH'] ?? 0), 1), convert_bytes_to_string((int) ($limits['post_max'] ?? 0), 1))));
}

/**
 * Stores the file posted for a file upload field in the field's upload
 * folder under a free name and creates its files record.
 *
 * A file that is not a whole upload, or that cannot be copied in, is not
 * recorded: 0 comes back, which the screens write as a form_data row without
 * a file, the same as an empty box. copy('') throws on PHP 8 and an ignored
 * failed copy left a files row with nothing on the disk.
 *
 * @param array $field  form_fields row: id, upload_folder_id
 * @param int|string $user_id  Stored as the file's owner
 * @return int  The new files.id, or 0
 */
function pg_submitted_form_store_upload($field, $user_id)
{
    $upload = $_FILES[$field['id']] ?? null;

    if (
        !is_array($upload)
        || ((int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK)
        || ((string) ($upload['tmp_name'] ?? '') === '')
        || !is_uploaded_file((string) $upload['tmp_name'])
    ) {
        return 0;
    }

    $file_name = prepare_file_name($_FILES[$field['id']]['name']);

    // Check if file name is already in use and change it if necessary.
    $file_name = get_unique_name(array(
        'name' => $file_name,
        'type' => 'file'));

    $file_temp_name = $_FILES[$field['id']]['tmp_name'];

    // Get the position of the last period in order to get the extension.
    $position_of_last_period = mb_strrpos($file_name, '.');

    $file_extension = '';

    // If there is an extension then remember it.
    if ($position_of_last_period !== false) {
        $file_extension = mb_substr($file_name, $position_of_last_period + 1);
    }

    // create file
    if (!pg_photo_copy_new($file_temp_name, FILE_DIRECTORY_PATH . '/' . $file_name)) {
        return 0;
    }

    $file_size = (int) @filesize(FILE_DIRECTORY_PATH . '/' . $file_name);

    // create file record in database
    $query = "INSERT INTO files (
                name,
                folder,
                type,
                size,
                user,
                design,
                attachment,
                timestamp)
             VALUES (
                ?,
                ?,
                ?,
                ?,
                ?,
                '0',
                '1',
                UNIX_TIMESTAMP())";
    db_q($query, array((string) $file_name, (string) pg_cf_upload_folder($field['upload_folder_id']), (string) $file_extension, (string) $file_size, (string) $user_id)) or output_error('Query failed.');

    return mysqli_insert_id(db::$con);
}

/**
 * The name an upload takes once the file it replaced is deleted: that file's
 * own, when the upload was sent under the same name. The upload is stored
 * before the old file goes, so it got a name with a number and the address
 * people already had would answer 404. '' keeps the name it was stored
 * under. Pure.
 *
 * @param string $stored  name the upload was stored under
 * @param string $wanted  prepare_file_name() of the name it was sent with
 * @param string $removed name of the file deleted, '' for none
 * @return string
 */
function pg_submitted_form_upload_freed_name($stored, $wanted, $removed)
{
    $wanted = (string) $wanted;

    return (($wanted !== '') && ((string) $removed === $wanted) && ((string) $stored !== $wanted)) ? $wanted : '';
}

/**
 * Gives a replacing upload the address of the file it replaced
 * (pg_submitted_form_upload_freed_name()). The file on disk goes back to its
 * stored name when its row cannot be changed.
 *
 * @param int    $file_id the upload just stored
 * @param string $sent    the name it was sent with
 * @param string $removed name of the file deleted, '' for none
 * @return bool whether the name was changed
 */
function pg_submitted_form_upload_take_name($file_id, $sent, $removed)
{
    $stored = (string) db_value("SELECT name FROM files WHERE id = '" . (int) $file_id . "' LIMIT 1");
    $name = ($stored !== '') ? pg_submitted_form_upload_freed_name($stored, prepare_file_name($sent), $removed) : '';

    if (($name === '') || !check_name_availability(array('name' => $name)) || file_exists(FILE_DIRECTORY_PATH . '/' . $name)) {
        return false;
    }

    if (!@rename(FILE_DIRECTORY_PATH . '/' . $stored, FILE_DIRECTORY_PATH . '/' . $name)) {
        return false;
    }

    if (!db_q("UPDATE files SET name = ? WHERE id = ?", array($name, (string) (int) $file_id))) {
        @rename(FILE_DIRECTORY_PATH . '/' . $name, FILE_DIRECTORY_PATH . '/' . $stored);

        return false;
    }

    return true;
}

/**
 * Whether saving an existing submitted form writes this field. A signature is
 * written once, when the form is created: its form_data row points at the
 * drawn file and its form_signatures record seals it, and no edit screen
 * offers it again, so a value posted under its id is not an answer to store.
 * An information field holds no answer. Pure.
 *
 * @param array $field  form_fields row: type
 * @return bool
 */
function pg_submitted_form_edit_writes_field($field)
{
    return !in_array((string) ($field['type'] ?? ''), array('signature', 'information'), true);
}

/**
 * A rich text answer as it is stored: someone who is not staff (a visitor
 * editing a record from a form item view page) is filtered with the visitor
 * profile, as the site's form filters them (custom_form.php); staff keep what
 * they wrote. The site's own addresses become {path}.
 *
 * @param string $html
 * @param bool $visitor
 * @return string
 */
function pg_submitted_form_rich_text_in($html, $visitor)
{
    $html = (string) $html;

    if ($visitor) {
        $html = pg_sanitize_rich_text($html);
    }

    return prepare_rich_text_editor_content_for_input($html);
}

/**
 * The rows of a record's answer to one field as they are now. They are read
 * before the new answer is written and deleted after it
 * (pg_submitted_form_answer_rows_delete()): a refused write leaves the answer
 * the record had.
 *
 * @param int|string $form_id
 * @param int|string $field_id
 * @return int[]
 */
function pg_submitted_form_answer_rows($form_id, $field_id)
{
    if ((int) $form_id < 1) {
        return array();
    }

    return array_map('intval', (array) db_values("SELECT id FROM form_data WHERE form_id = '" . (int) $form_id . "' AND form_field_id = '" . (int) $field_id . "'"));
}

/**
 * Deletes the rows a new answer took the place of.
 *
 * @param int[] $row_ids pg_submitted_form_answer_rows()
 * @return bool false when the database refused it
 */
function pg_submitted_form_answer_rows_delete(array $row_ids)
{
    return !$row_ids || db_q("DELETE FROM form_data WHERE id IN (" . implode(', ', array_map('intval', $row_ids)) . ")");
}

/**
 * Writes the posted value of one field (not a file upload or signature) as
 * form_data rows, all or none: one row per value of a check box group or multiple pick
 * list. Date, date and time and time values keep their type; a rich-text
 * area is stored as html.
 *
 * @param liveform $liveform
 * @param int|string $form_id
 * @param array $field  form_fields row: id, name, type, wysiwyg
 * @param bool $visitor  The writer is not staff: rich text is filtered
 */
function pg_submitted_form_save_value($liveform, $form_id, $field, $visitor = false)
{
    // assume that the form data type is standard until we find out otherwise
    $form_data_type = 'standard';

    // if the form field's type is date, date and time, or time, then set form data type to the form field type
    if (
        ($field['type'] == 'date')
        || ($field['type'] == 'date and time')
        || ($field['type'] == 'time')
    ) {
        $form_data_type = $field['type'];

    // else if the form field is a wysiwyg text area, then set type to html and prepare data for input
    } elseif (($field['type'] == 'text area') && ($field['wysiwyg'] == 1)) {
        $form_data_type = 'html';

        $liveform->assign_field_value($field['id'], pg_submitted_form_rich_text_in($liveform->get_field_value($field['id']), $visitor));
    }

    $values = $liveform->get_field_value($field['id']);

    // A field with one value (not a check box group or pick list) is stored as one row.
    if (is_array($values) == false) {
        $values = array($values);
    }

    $rows = array();

    foreach ($values as $value) {
        array_push($rows, (string) $form_id, (string) $field['id'], (string) prepare_form_data_for_input($value, $field['type']), (string) $field['name'], (string) $form_data_type);
    }

    if ($rows) {
        db_q("INSERT INTO form_data (form_id, form_field_id, data, name, type) VALUES " . implode(', ', array_fill(0, count($values), '(?, ?, ?, ?, ?)')), $rows) or output_error('Query failed.');
    }
}

/**
 * One label and value line of a status column card, inside its
 * <dl class="pg-kv">. Pure.
 *
 * @param string $label  Plain text
 * @param string $value  HTML
 * @return string  HTML
 */
function pg_submitted_form_status_row($label, $value)
{
    return '
                                            <div>
                                                <dt>' . h($label) . '</dt>
                                                <dd>' . $value . '</dd>
                                            </div>';
}

/**
 * The Summary card's line naming the submission's contact, as the submitted
 * forms list names it: a link for a viewer who may open the contact, else
 * the name alone. Pure but for lang().
 *
 * @param int    $contact_id  0 for a submission without a contact
 * @param string $name
 * @param bool   $may_open    pg_can_open_contact()
 * @return string  HTML, '' without a contact
 */
function pg_submitted_form_contact_row($contact_id, $name, $may_open)
{
    if ((int) $contact_id < 1) {
        return '';
    }

    $name = (trim((string) $name) === '') ? '[' . lang('No Name') . ']' : trim((string) $name);

    return pg_submitted_form_status_row(lang('Contact'), $may_open
        ? '<a class="pg-link-secondary" href="edit_contact.php?id=' . (int) $contact_id . '">' . h($name) . '</a>'
        : h($name));
}

/**
 * A card of the status column. Pure.
 *
 * @param string $title  Plain text
 * @param string $body   HTML
 * @return string  HTML
 */
function pg_submitted_form_status_card($title, $body)
{
    return '
                                <div class="card mb-7">
                                    <h2 class="card-header bg-reset border-0 pg-title-section">
                                        ' . h($title) . '
                                    </h2>
                                    <div class="card-body pt-0">' . $body . '
                                    </div>
                                </div>';
}

/**
 * The "Form Data" card of the form column. Pure.
 *
 * @param string $fields  pg_submitted_form_fields_markup()['fields']
 * @param string $notice  HTML above the fields (a loaded revision)
 * @return string  HTML
 */
function pg_submitted_form_data_card($fields, $notice = '')
{
    return '
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Form Data') . '
                                </h2>
                                <div class="card-body pt-0">' . $notice . '
                                    <div class="row">
                                        ' . $fields . '
                                    </div>
                                </div>
                            </div>';
}

/**
 * The screen row of the wide edit layout (ui/edit-screen-wide-layout.md):
 * the form column, the sticky status column after it (so a narrow screen
 * shows the fields first) and the sticky save bar. Pure.
 *
 * @param string $form_column    The cards the operator fills
 * @param string $status_column  The cards that are read (pg_submitted_form_status_card())
 * @param string $buttons        The buttons inside the bar's group
 * @return string  HTML
 */
function pg_submitted_form_layout($form_column, $status_column, $buttons)
{
    return '
                    <div class="row">
                        <div class="col-12 lg:col-8 2xl:col-9 order-1">' . $form_column . '
                        </div>
                        <div class="col-12 lg:col-4 2xl:col-3 order-2">
                            <!-- 3.3rem: the fixed control panel header covers the top of the window. -->
                            <div class="position-sticky" style="top:3.3rem;">' . $status_column . '
                            </div>
                        </div>
                        <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                            <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                                <div class="container">
                                    <div class="btn-group flex-wrap justify-content-center">' . $buttons . '
                                    </div>
                                </div>
                            </nav>
                        </div>
                    </div>';
}
