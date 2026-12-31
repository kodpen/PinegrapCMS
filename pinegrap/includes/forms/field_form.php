<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The form field form, shared by the field screens (add_field.php,
 * edit_field.php): the field type and settings cards, the name check, the
 * choices parser and the writes that follow a save (choices, trigger targets,
 * sort order, the form's last modified info and the custom layout warning).
 * The screens keep what differs: which form the field belongs to, the access
 * checks, the INSERT or UPDATE of the field row and the redirects.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_upload_folder.php');

/**
 * The form type of a page's form: custom, shipping or billing.
 *
 * An express order page holds a shipping and a billing form; $express_form_type
 * ('shipping' or anything else) picks one of them.
 *
 * @param string $page_type
 * @param string $express_form_type
 * @return string  '' when the page type has no field form
 */
function pg_field_form_page_form_type($page_type, $express_form_type)
{
    switch ($page_type) {
        case 'custom form':
            return 'custom';

        case 'express order':
            return ($express_form_type == 'shipping') ? 'shipping' : 'billing';

        case 'shipping address and arrival':
            return 'shipping';

        case 'billing information':
            return 'billing';
    }

    return '';
}

/**
 * The name of a page form type as the field screens show it.
 *
 * @param string $form_type  custom, shipping or billing
 * @return string
 */
function pg_field_form_type_name($form_type)
{
    switch ($form_type) {
        case 'custom':
            return lang('custom form');

        case 'shipping':
            return lang('custom shipping form');

        case 'billing':
            return lang('custom billing form');
    }

    return '';
}

/**
 * The SQL condition that picks the fields of one form.
 *
 * Product group templates and express order forms pin form_type as well as the
 * id: a set's generated product copies carry the same product_group_id, and an
 * express order page holds two forms.
 *
 * @param string $column     page_id, product_id or product_group_id
 * @param string $id
 * @param string $page_type
 * @param string $form_type
 * @return string
 */
function pg_field_form_filter($column, $id, $page_type, $form_type)
{
    $filter = "form_fields." . $column . " = '" . e($id) . "'";

    if ($form_type == 'product_group') {
        $filter .= " AND form_fields.form_type = 'product_group'";
    } elseif ($column == 'page_id') {
        $filter .= pg_field_form_page_type_filter($page_type, $form_type);
    }

    return $filter;
}

/**
 * The form_type condition of a page's billing or shipping form fields.
 *
 * A page type change keeps the page's form_fields rows, so a page that was a
 * custom form still holds rows with form_type 'custom'. A billing or shipping
 * form reads only the rows of its own form_type; a custom form reads every row
 * of its page (empty condition).
 *
 * @param string $page_type
 * @param string $express_form_type  express order only: 'shipping' or the billing form
 * @return string  " AND (form_fields.form_type = '...')" or ''
 */
function pg_field_form_page_type_filter($page_type, $express_form_type = '')
{
    $form_type = pg_field_form_page_form_type($page_type, $express_form_type);

    if (($form_type !== 'billing') && ($form_type !== 'shipping')) {
        return '';
    }

    return " AND (form_fields.form_type = '" . $form_type . "')";
}

/**
 * The form name and quiz setting of a page form; the page name when the form
 * has no name of its own. Only a custom form has a quiz, and an express order
 * page keeps its form name on the billing form.
 *
 * @param string $page_type
 * @param string $form_type
 * @param string $page_id
 * @param string $page_name
 * @return array  array(form name, quiz)
 */
function pg_field_form_page_form_name($page_type, $form_type, $page_id, $page_name)
{
    $form_name = '';
    $quiz = '';

    $form_settings_table = pg_form_settings_table($page_type, $form_type);

    if (($form_settings_table !== '') && ($page_type != 'express order' or $form_type != 'shipping')) {
        $sql_quiz = ($form_type == 'custom') ? ", quiz" : "";

        $query = "SELECT form_name" . $sql_quiz . " FROM " . $form_settings_table . " WHERE page_id = ?";
        $result = db_q($query, array((string) $page_id)) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);

        $form_name = $row['form_name'] ?? '';
        $quiz = $row['quiz'] ?? '';
    }

    if (!$form_name) {
        $form_name = $page_name;
    }

    return array($form_name, $quiz);
}

/**
 * The form name of a product or variant set form: its own, else the short
 * description, else the product name.
 *
 * @param string $form_name
 * @param string $short_description
 * @param string $product_name
 * @return string
 */
function pg_field_form_product_form_name($form_name, $short_description, $product_name)
{
    if (($form_name == '') && ($short_description != '')) {
        return $short_description;
    }

    if (($form_name == '') && ($product_name != '')) {
        return $product_name;
    }

    return $form_name;
}

/**
 * The query string part that sends the user back to the right form of an
 * express order page.
 *
 * @param string $page_type
 * @param string $form_type
 * @return string
 */
function pg_field_form_express_query($page_type, $form_type)
{
    if ($page_type != 'express order') {
        return '';
    }

    return '&form_type=' . (($form_type == 'shipping') ? 'shipping' : 'billing');
}

/**
 * Does a field name hold a character that breaks field variables
 * (^^name^^) on list views and in e-mails?
 *
 * @param string $name
 * @return bool
 */
function pg_field_form_name_has_reserved_chars($name)
{
    foreach (array('^', '&', '[', ']', '<', '>', '/') as $character) {
        if (mb_strpos($name, $character) !== false) {
            return true;
        }
    }

    return false;
}

/**
 * Marks the errors of a posted field name.
 *
 * @param liveform $liveform
 * @param string $name  the trimmed name
 */
function pg_field_form_validate_name($liveform, $name, $names_in_use = array(), $stored_name = null)
{
    if ($name == '') {
        $liveform->mark_error('name', lang('The field must have a name. Please type in a name for the field.'));
    }

    if (pg_field_form_name_has_reserved_chars($name)) {
        $liveform->mark_error('name', lang('The field name cannot contain the following special characters') . ': ^ &amp; [ ] &lt; &gt; /');
    }

    if (pg_field_form_name_taken($name, $names_in_use, $stored_name)) {
        $liveform->mark_error('name', lang('Another field of this form already has this name. Please type in a different name.'));
    }
}

/**
 * Whether a field name is already used by another field of the same form.
 * The export headings, the import mapping, the API value keys, the ^^name^^
 * merge field and the "required when" rule all find a field by its name, so
 * a second field with the same name loses its data on each of those paths.
 * The SQL paths match form_fields.name by its collation (utf8mb4_unicode_ci),
 * which ignores case and diacritics ('klasor' = 'klasör'), so $names_in_use
 * are the other fields' names the database compares equal to the posted one
 * (pg_field_form_names_in_use()) and any of them makes the name taken. A
 * field saved again under its own stored name (case aside) is not refused,
 * so a form that already holds two equal names keeps saving.
 *
 * @param string $name           the trimmed posted name
 * @param array $names_in_use    the form's other names equal to it in the database
 * @param string|null $stored_name  the field's stored name (edit), null for a new field
 * @return bool
 */
function pg_field_form_name_taken($name, $names_in_use, $stored_name = null)
{
    $want = mb_strtolower(trim((string) $name), 'UTF-8');

    if ($want === '') {
        return false;
    }

    if (($stored_name !== null) && (mb_strtolower(trim((string) $stored_name), 'UTF-8') === $want)) {
        return false;
    }

    foreach ((array) $names_in_use as $used) {
        if (trim((string) $used) !== '') {
            return true;
        }
    }

    return false;
}

/**
 * The names of a form's other fields that the database compares equal to
 * $name (the column's collation: no case, no diacritics), the field
 * $exclude_id left out.
 *
 * @param string $form_type_filter  pg_field_form_filter()'s answer
 * @param int $exclude_id           the field being edited, 0 for a new field
 * @param string $name              the posted name
 * @return array
 */
function pg_field_form_names_in_use($form_type_filter, $exclude_id, $name)
{
    $names = db_values(
        "SELECT name FROM form_fields
        WHERE (" . $form_type_filter . ")
            AND (form_fields.id <> '" . (int) $exclude_id . "')
            AND (form_fields.name = '" . e((string) $name) . "')");

    return is_array($names) ? $names : array();
}

/**
 * The field a name means among the rows the database matched by name. The
 * column's collation ignores case and diacritics, so a form saved before
 * names were checked may answer 'klasor' and 'klasör' for either: the exact
 * name wins, then the same name in another case, then the first row.
 *
 * @param array $rows  rows with a 'name' key, in the database's order
 * @param string $name the name looked for
 * @return array|null
 */
function pg_field_form_pick_by_name($rows, $name)
{
    $name = (string) $name;
    $lower = mb_strtolower($name, 'UTF-8');
    $same_case_aside = null;

    foreach ((array) $rows as $row) {
        $row_name = (string) $row['name'];

        if ($row_name === $name) {
            return $row;
        }

        if (($same_case_aside === null) && (mb_strtolower($row_name, 'UTF-8') === $lower)) {
            $same_case_aside = $row;
        }
    }

    if ($same_case_aside !== null) {
        return $same_case_aside;
    }

    $rows = array_values((array) $rows);

    return $rows ? $rows[0] : null;
}

/**
 * The required value a field is saved with: an information field is never
 * required.
 *
 * @param string $type
 * @param mixed $posted  the posted required checkbox
 * @return mixed
 */
function pg_field_form_required_value($type, $posted)
{
    return ($type == 'information') ? 0 : $posted;
}

/**
 * The field types a form of this kind offers, as select_field_type() lists
 * them: a file upload on a custom form, a product form and a variant set's
 * form template; a signature only on a custom form, and only where its column
 * exists.
 *
 * @param string $form_type        custom, shipping, billing, product, product_group
 * @param bool $signature_ready    pg_signature_ready()
 * @return array
 */
function pg_field_form_types($form_type, $signature_ready)
{
    $types = array('text box', 'text area', 'pick list', 'radio button', 'check box');

    if (in_array($form_type, array('custom', 'product', 'product_group'), true)) {
        $types[] = 'file upload';
    }

    $types = array_merge($types, array('date', 'date and time', 'email address', 'information', 'time'));

    if (($form_type == 'custom') && $signature_ready) {
        $types[] = 'signature';
    }

    return $types;
}

/**
 * Marks the error of a posted field type that the form does not offer: the
 * type column is an ENUM, so any other value was stored as an empty type.
 *
 * @param liveform $liveform
 * @param mixed $type
 * @param string $form_type
 */
function pg_field_form_validate_type($liveform, $type, $form_type)
{
    $signature_ready = function_exists('pg_signature_ready') && pg_signature_ready();

    if (!is_string($type) || !in_array($type, pg_field_form_types($form_type, $signature_ready), true)) {
        $liveform->mark_error('type', lang('Please select a field type.'));
    }
}

/**
 * Marks the error of a required pick list, radio button or check box with no
 * choice: the page draws nothing to pick or tick, so nobody could send the
 * form, or buy the product. So is a choice longer than its column: a consent
 * sentence without its end, or an e-mail address without its own.
 *
 * @param liveform $liveform
 * @param array    $post type, required, options
 */
function pg_field_form_validate_choices($liveform, $post)
{
    $type = is_string($post['type'] ?? null) ? $post['type'] : '';
    $options = is_string($post['options'] ?? null) ? $post['options'] : '';

    if (!empty($post['required']) && pg_cf_type_has_options($type) && !pg_field_form_option_lines($options)) {
        $liveform->mark_error('options', lang('A required field needs at least one choice under "Value Options". For a single check box, write the text next to the box.'));
    }

    $too_long = pg_cf_type_has_options($type) ? pg_field_form_long_choice(pg_field_form_option_lines($options)) : '';

    if ($too_long !== '') {
        $liveform->mark_error('options', $too_long);
    }
}

/**
 * What is wrong with the first choice that does not fit its row, '' when all
 * do (pg_cf_choice_lengths()).
 *
 * @param array $options pg_field_form_option_lines()
 * @return string
 */
function pg_field_form_long_choice($options)
{
    $lengths = pg_cf_choice_lengths();

    foreach ($options as $option) {
        $name = ($option['label'] !== '') ? $option['label'] : $option['value'];
        $name = pg_name_too_long($name, 60) ? mb_substr($name, 0, 60, 'UTF-8') . '…' : $name;

        if (pg_name_too_long($option['label'], $lengths['text']) || pg_name_too_long($option['value'], $lengths['text'])) {
            return lang(array('string' => 'The choice "{var:1}" is longer than {var:2} characters. Put the long text in a field of the type Information and keep the choice short.', 'vars' => array($name, $lengths['text'])));
        }

        if (pg_name_too_long($option['email_address'], $lengths['mail'])) {
            return lang(array('string' => 'The e-mail addresses of the choice "{var:1}" are longer than {var:2} characters together. Remove one, or use one address that reaches several people.', 'vars' => array($name, $lengths['mail'])));
        }
    }

    return '';
}

/**
 * Marks the error of a posted "Connect to Contact" value that is neither in
 * the list nor the one the field already has.
 *
 * @param liveform $liveform
 * @param mixed  $value
 * @param string $stored the field's stored binding, '' for a new field
 */
function pg_field_form_validate_contact_field($liveform, $value, $stored = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_binding_save.php');

    if (!pg_cf_contact_field_takes($value, $stored)) {
        $liveform->mark_error('contact_field', lang('The choice in "Connect to Contact" is not one of the list, so nothing was saved. Please choose one from the list.'));
    }
}

/**
 * The options of "Connect to Contact". A stored binding that is not in the
 * list is offered as well, so a save that leaves it alone keeps it; a refused
 * choice sent back shows the stored one.
 *
 * @param mixed  $value  the field's binding on the form
 * @param string $stored the field's stored binding, '' for a new field
 * @return string HTML
 */
function pg_field_form_contact_field_options($value, $stored = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_binding_save.php');

    $chosen = pg_cf_contact_field_takes($value, $stored) ? (string) $value : (string) $stored;
    $list = pg_cf_contact_fields();

    return '<option value="">-' . lang('None') . '-</option>'
        . (((string) $stored !== '') && !isset($list[$stored])
            ? '<option value="' . h($stored) . '"' . (($chosen === (string) $stored) ? ' selected="selected"' : '') . '>' . h($stored) . '</option>' : '')
        . select_contact_field($chosen);
}

/**
 * Whether a field keeps an upload rule (allowed types, largest size) in
 * form_fields.rules: a File Upload field of a product form or of a variant
 * set's form template.
 *
 * @param string $form_type
 * @param mixed  $type the field type
 * @return bool
 */
function pg_field_form_has_upload_rule($form_type, $type)
{
    return in_array($form_type, array('product', 'product_group'), true) && ($type === 'file upload');
}

/**
 * The upload settings drawn on the field form, from a stored rule; a field
 * with no upload rule yet starts with images and PDF.
 *
 * @param string|null $rules form_fields.rules
 * @return array upload_images, upload_pdf, upload_extensions, upload_max_mb
 */
function pg_field_form_upload_values($rules)
{
    $decoded = (is_string($rules) && (trim($rules) !== '')) ? json_decode($rules, true) : null;

    if (!is_array($decoded) || !isset($decoded['upload'])) {
        return array('upload_images' => 1, 'upload_pdf' => 1, 'upload_extensions' => '', 'upload_max_mb' => '');
    }

    $rule = pg_pfu_rule_clean($decoded);

    return array(
        'upload_images' => $rule['images'] ? 1 : 0,
        'upload_pdf' => $rule['pdf'] ? 1 : 0,
        'upload_extensions' => implode(', ', $rule['extensions']),
        'upload_max_mb' => ($rule['max_mb'] > 0) ? (string) $rule['max_mb'] : '',
    );
}

/**
 * Checks the posted upload settings of a product form's File Upload field
 * and the folder its files go into, marking what is wrong.
 *
 * @param liveform    $liveform
 * @param array       $post
 * @param string      $form_type
 * @param string|null $stored_rules the field's form_fields.rules, null for a new field
 * @return string|null the form_fields.rules value to store; null when the field keeps no upload rule
 */
function pg_field_form_validate_upload($liveform, $post, $form_type, $stored_rules = null)
{
    if (!pg_field_form_has_upload_rule($form_type, $post['type'] ?? '')) {
        return null;
    }

    $limits = pg_upload_limits();
    $posted = pg_pfu_rule_from_post($post, $limits['file_max']);

    foreach ($posted['errors'] as $name => $message) {
        $liveform->mark_error($name, $message);
    }

    $folder_id = is_scalar($post['upload_folder_id'] ?? null) ? trim((string) $post['upload_folder_id']) : '';

    if (($folder_id === '') || ($folder_id === '0') || !pg_field_form_folder_exists($folder_id)) {
        $liveform->mark_error('upload_folder_id', lang('Please select the folder the uploaded files go into.'));
    }

    return pg_pfu_rules_json($posted['rule'], $stored_rules);
}

/**
 * A posted whole number from 0 to $max: empty is 0. A negative, decimal or
 * too large value is refused rather than stored clipped or rounded by the
 * unsigned INT column.
 *
 * @param mixed $value
 * @param int $max
 * @return array  array(valid, the number or 0)
 */
function pg_field_form_number($value, $max)
{
    if (!is_string($value) && !is_int($value)) {
        return array(false, 0);
    }

    $value = trim((string) $value);

    if ($value === '') {
        return array(true, 0);
    }

    if (!preg_match('/^[0-9]{1,10}$/', $value) || ((int) $value > $max)) {
        return array(false, 0);
    }

    return array(true, (int) $value);
}

/**
 * The largest value of each number box of the field form.
 *
 * @return array  posted name => maximum
 */
function pg_field_form_number_limits()
{
    return array('size' => 1000, 'maxlength' => 65535, 'rows' => 1000, 'cols' => 1000);
}

/**
 * The number boxes the field form shows for a field type (change_field_type()
 * in backend.src.js); the others are hidden but still posted.
 *
 * @param string $type
 * @return array  posted names
 */
function pg_field_form_number_boxes($type)
{
    $boxes = array();

    if (in_array($type, array('text box', 'pick list', 'file upload', 'date', 'date and time', 'email address', 'time'), true)) {
        $boxes[] = 'size';
    }

    if (in_array($type, array('text box', 'text area', 'email address'), true)) {
        $boxes[] = 'maxlength';
    }

    if ($type == 'text area') {
        $boxes[] = 'rows';
        $boxes[] = 'cols';
    }

    return $boxes;
}

/**
 * Checks the number boxes of the field form and returns their values, 0 for
 * an empty or refused one. A refused box the type shows is marked on the
 * liveform; a hidden one is saved as 0, as its value is not used.
 *
 * @param liveform $liveform
 * @param array $post
 * @return array  posted name => number
 */
function pg_field_form_validate_numbers($liveform, $post)
{
    $numbers = array();
    $shown = pg_field_form_number_boxes((string) ($post['type'] ?? ''));

    foreach (pg_field_form_number_limits() as $name => $max) {
        list($valid, $number) = pg_field_form_number($post[$name] ?? '', $max);

        if (!$valid && in_array($name, $shown, true)) {
            $liveform->mark_error($name, lang(array('string' => 'Please enter a whole number from 0 to {var:1}.', 'vars' => $max)));
        }

        $numbers[$name] = $number;
    }

    return $numbers;
}

/**
 * Refuses a Correct Answer longer than its column (pg_cf_quiz_answer_error()).
 *
 * @param liveform $liveform
 * @param array $post
 */
function pg_field_form_validate_quiz($liveform, $post)
{
    $error = pg_cf_quiz_answer_error(pg_cf_quiz_answer_for_input($post['quiz_answer'] ?? '', $post['type'] ?? ''));

    if ($error !== null) {
        $liveform->mark_error('quiz_answer', $error);
    }
}

/**
 * One line of the choices text, split into its parts:
 * label|value|on|target field=option,option|upload folder id ^^e-mail,e-mail^^
 *
 * @param string $line
 * @return array  label, value, default_selected (0/1), email_address (the
 *                valid addresses, ', ' separated), invalid_email (bool),
 *                trigger (the raw trigger part), upload_folder_id (the raw
 *                folder part)
 */
function pg_field_form_parse_option_line($line)
{
    $email_address_list = '';
    $invalid_email = false;

    // Conditional admin e-mail addresses, comma separated: ^^a@x.com,b@x.com^^
    if (preg_match('/\^\^(.*?)\^\^/', $line, $matches)) {
        foreach (explode(',', $matches[1]) as $email_address) {
            $email_address = pg_email_one_spelling(trim($email_address));

            if (validate_email_address($email_address)) {
                if ($email_address_list != '') {
                    $email_address_list .= ', ';
                }

                $email_address_list .= $email_address;
            } else {
                $invalid_email = true;
            }
        }

        $line = str_replace($matches[0], '', $line);
    }

    $parts = explode('|', $line);
    $label = trim($parts[0]);

    return array(
        'label' => $label,
        // Without a value of its own a choice's value is its label.
        'value' => isset($parts[1]) ? trim($parts[1]) : $label,
        'default_selected' => (mb_strtolower(trim($parts[2] ?? '')) == 'on') ? 1 : 0,
        'email_address' => $email_address_list,
        'invalid_email' => $invalid_email,
        'trigger' => trim($parts[3] ?? ''),
        'upload_folder_id' => trim($parts[4] ?? ''),
    );
}

/**
 * The choices of the choices text, one per line; a line with neither a label
 * nor a value (a blank line, a stray "|") is no choice. A choice with an empty
 * value is written "Select…|".
 *
 * @param string $options_text
 * @param string $were  the posted `options_were` (assets/js/pg_option_lines.js):
 *                      a JSON list of what each line was, null for a new one;
 *                      '' when the browser did not follow the lines
 * @return array  pg_field_form_parse_option_line() of each choice, with
 *                `choice` => array('from' => the label and value it had, or
 *                null for a new one) when that is known
 */
function pg_field_form_option_lines($options_text, $were = '')
{
    $options = array();
    $lines = explode("\n", (string) $options_text);
    $were = is_string($were) ? json_decode($were, true) : null;
    $were = (is_array($were) && (count($were) === count($lines))) ? array_values($were) : null;

    foreach ($lines as $index => $option_line) {
        $option = pg_field_form_parse_option_line($option_line);

        if (($option['label'] === '') && ($option['value'] === '')) {
            continue;
        }

        if ($were !== null) {
            $from = is_string($were[$index]) ? pg_field_form_parse_option_line($were[$index]) : array('label' => '', 'value' => '');
            $option['choice'] = array('from' => (($from['label'] . $from['value']) === '') ? null
                : array('label' => $from['label'], 'value' => $from['value']));
        }

        $options[] = $option;
    }

    return $options;
}

/**
 * A pick list trigger (target field=option,option) split into the target
 * field's name and its options.
 *
 * @param string $trigger
 * @return array  array(field name, array of options)
 */
function pg_field_form_parse_trigger($trigger)
{
    $parts = explode('=', $trigger);
    $options = array();

    foreach (explode(',', $parts[1] ?? '') as $option) {
        $options[] = trim($option);
    }

    return array(trim($parts[0]), $options);
}

/**
 * Writes the choices of a pick list, radio button or check box field from
 * the posted choices text, with their trigger targets, in place of the stored
 * ones. Those go for every type: a field turned into a type without choices
 * would keep its old ones otherwise. The values a renamed choice had stay
 * with the field (pg_cf_save_option_names()).
 *
 * @param int|string $field_id
 * @param string $type            the field type
 * @param string $options_text    the posted choices, one per line
 * @param string $form_type_filter  pg_field_form_filter() of the field's form
 * @param array $option_columns   the form id columns written on every choice
 * @param string $target_column   the form id column of a trigger target
 * @param string $target_id       its value
 * @param string $were            the posted `options_were`
 * @return array  array(an e-mail address was invalid, a trigger was invalid)
 */
function pg_field_form_save_options($field_id, $type, $options_text, $form_type_filter, $option_columns, $target_column, $target_id, $were = '')
{
    $invalid_email_address = false;
    $invalid_trigger = false;
    $options = pg_cf_type_has_options($type) ? pg_field_form_option_lines($options_text, $were) : array();
    $stored = $options ? pg_cf_stored_choices($field_id) : array();
    $same = $options ? pg_cf_save_option_names($field_id, $stored, $options) : array();

    $choices = array();
    $count = 1;

    foreach ($options as $index => $option) {
        if ($option['invalid_email']) {
            $invalid_email_address = true;
        }

        $target_field_id = '';
        $target_options = array();

        // A pick list choice may show or hide the options of another pick list
        // on the same form.
        if (($type == 'pick list') && ($option['trigger'] != '')) {
            list($target_field_name, $target_options) = pg_field_form_parse_trigger($option['trigger']);

            if ($target_field_name != '') {
                // The name matches by the column's collation (no case, no
                // diacritics): a 'şehir' target must not land on 'sehir'.
                $target = pg_field_form_pick_by_name(db_items(
                    "SELECT id, name
                    FROM form_fields
                    WHERE
                        ($form_type_filter)
                        AND (name = '" . e($target_field_name) . "')
                        AND (type = 'pick list')
                    ORDER BY id"), $target_field_name);
                $target_field_id = $target ? $target['id'] : '';

                if (($target_field_id == '') || (count($target_options) == 0)) {
                    $target_field_id = '';
                    $target_options = array();
                    $invalid_trigger = true;
                }
            } else {
                $target_options = array();
                $invalid_trigger = true;
            }
        }

        $upload_folder_id = '';

        // A pick list or radio button choice may send uploads to its own
        // folder: the one it has already, or a new one that exists and that
        // the user may edit.
        if ((($type == 'pick list') || ($type == 'radio button')) && ($option['upload_folder_id'] != '')) {
            $upload_folder_id = pg_form_upload_folder_checked(
                $option['upload_folder_id'],
                isset($same[$index]) ? $stored[$same[$index]]['upload_folder_id'] : 0,
                $option['label']) ?: '';
        }

        $columns = array();

        foreach ($option_columns as $column => $value) {
            $columns[$column] = (string) $value;
        }

        $columns['label'] = (string) $option['label'];
        $columns['value'] = (string) $option['value'];
        $columns['email_address'] = (string) $option['email_address'];
        $columns['default_selected'] = (string) $option['default_selected'];
        $columns['sort_order'] = (string) $count;
        $columns['target_form_field_id'] = (string) $target_field_id;
        $columns['upload_folder_id'] = (string) $upload_folder_id;

        $choices[] = array('row' => $columns, 'targets' => $target_options);
        $count++;
    }

    // A type without choices has none here, so the ones it had go.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_rows_replace.php');
    pg_form_field_choices_replace($field_id, $choices, array($target_column => (string) $target_id)) or output_error('Query failed.');

    return array($invalid_email_address, $invalid_trigger);
}

/**
 * Is there a folder with this id?
 *
 * @param string $folder_id
 * @return bool
 */
function pg_field_form_folder_exists($folder_id)
{
    $result = db_q("SELECT COUNT(*) FROM folder WHERE folder_id = ?", array((string) $folder_id)) or output_error('Query failed.');
    $row = mysqli_fetch_row($result);

    return $row && ($row[0] > 0);
}

/**
 * The name of a folder, or null when no folder has this id.
 *
 * @param int|string $folder_id
 * @return string|null
 */
function pg_field_form_folder_name($folder_id)
{
    $result = db_q("SELECT folder_name FROM folder WHERE folder_id = ?", array((string) $folder_id)) or output_error('Query failed.');
    $row = mysqli_fetch_row($result);

    return $row ? (string) $row[0] : null;
}

/**
 * The upload folder options with the stored folder kept. select_folder()
 * has no option for a deleted folder or one it no longer offers (in the
 * Recycle Bin, or out of the user's reach), and no blank first option, so
 * the browser would show the first folder as selected and a plain Save would
 * write it. The stored folder is appended selected and marked, with a line
 * asking for another folder.
 *
 * @param string      $options_html the <option> tags select_folder() gave
 * @param int|string  $value        the stored folder id, 0 for none
 * @param string|null $name         the stored folder's name, null when the
 *                                  folder row is gone
 * @return array options (the option tags), help (the line, or '')
 */
function pg_field_form_kept_folder($options_html, $value, $name)
{
    $id = (int) $value;

    if (($id <= 0) || (strpos($options_html, '<option value="' . $id . '"') !== false)) {
        return array('options' => $options_html, 'help' => '');
    }

    if ($name === null) {
        $label = lang('(deleted folder)');
        $line = lang('The folder this field uploads to was deleted. Choose another folder.');
    } else {
        $label = trim($name . ' ' . lang('(no longer offered)'));
        $line = lang('The folder this field uploads to is no longer offered here. Choose another folder.');
    }

    return array(
        'options' => $options_html . '<option value="' . $id . '" selected>' . h($label) . '</option>',
        'help' => '<div id="upload_folder_id_help" class="form-text fg-danger">' . h($line) . '</div>',
    );
}

/**
 * One stored choice as a line of the choices text (the format
 * pg_field_form_parse_option_line() reads). Each part is written only when it
 * or a later part has a value.
 *
 * @param array $option         label, value, default_selected,
 *                              target_form_field_name, upload_folder_id,
 *                              email_address
 * @param array $target_values  the options the trigger shows
 * @return string
 */
function pg_field_form_option_line($option, $target_values)
{
    $target_name = isset($option['target_form_field_name']) ? (string) $option['target_form_field_name'] : '';
    $has_folder = ($option['upload_folder_id'] != 0);

    $line = $option['label'];

    // Compared as text: a loose compare takes "01" and "1" for equal numbers,
    // and the value would be read back as the label on the next save.
    if (((string) $option['value'] !== (string) $option['label']) || ($option['default_selected'] == 1) || ($target_name != '') || $has_folder) {
        $line .= '|' . $option['value'];
    }

    if (($option['default_selected'] == 1) || ($target_name != '') || $has_folder) {
        $line .= '|' . (($option['default_selected'] == 1) ? 'on' : '');
    }

    if (($target_name != '') || $has_folder) {
        $line .= '|';

        if ($target_name != '') {
            $line .= $target_name . '=' . implode(',', $target_values);
        }
    }

    if ($has_folder) {
        $line .= '|' . $option['upload_folder_id'];
    }

    if ($option['email_address'] != '') {
        $line .= ' ^^' . $option['email_address'] . '^^';
    }

    return $line;
}

/**
 * A pick list's first choice for the choices text. One stored with neither a
 * label nor a value (the starter products' size and colour lists) is what
 * keeps the first real choice from being chosen for the customer. A blank line
 * is no choice when it is read back, so it is written with a label.
 *
 * @param array $option  label, value and the rest of the choice
 * @return array
 */
function pg_field_form_first_choice_named($option)
{
    if ((trim((string) $option['label']) === '') && (trim((string) $option['value']) === '')) {
        $option['label'] = lang('-Select-');
        $option['value'] = '';
    }

    return $option;
}

/**
 * The stored choices of a field as the choices text, one line per choice,
 * each line starting with a new line as the edit screen always printed it.
 *
 * @param int $field_id
 * @param string $type
 * @return string
 */
function pg_field_form_options_text($field_id, $type)
{
    $sql_trigger_select = '';
    $sql_trigger_join = '';

    // Only a pick list has trigger targets.
    if ($type == 'pick list') {
        $sql_trigger_select = ", form_fields.name AS target_form_field_name";
        $sql_trigger_join = "LEFT JOIN form_fields ON form_field_options.target_form_field_id = form_fields.id";
    }

    $result = db_q(
        "SELECT
            form_field_options.id,
            form_field_options.label,
            form_field_options.value,
            form_field_options.email_address,
            form_field_options.upload_folder_id,
            form_field_options.default_selected
            $sql_trigger_select
        FROM form_field_options
        $sql_trigger_join
        WHERE form_field_options.form_field_id = ?
        ORDER BY form_field_options.sort_order",
        array((string) $field_id)) or output_error('Query failed.');

    $text = '';

    while ($option = mysqli_fetch_assoc($result)) {
        $target_values = array();

        if (isset($option['target_form_field_name']) && ($option['target_form_field_name'] != '')) {
            $targets = db_q("SELECT value FROM target_options WHERE trigger_option_id = ?", array((string) $option['id'])) or output_error('Query failed.');

            while ($target = mysqli_fetch_assoc($targets)) {
                $target_values[] = $target['value'];
            }
        }

        if (($type == 'pick list') && ($text === '')) {
            $option = pg_field_form_first_choice_named($option);
        }

        $text .= "\n" . pg_field_form_option_line($option, $target_values);
    }

    return $text;
}

/**
 * The field ids of a form in their new order, with $field_id placed after
 * $position ('top' for first).
 *
 * @param array $other_ids  the form's other field ids in their current order
 * @param string $field_id
 * @param string $position
 * @return array
 */
function pg_field_form_sorted_ids($other_ids, $field_id, $position)
{
    $fields = array();

    if ($position == 'top') {
        $fields[] = $field_id;
    }

    foreach ($other_ids as $id) {
        $fields[] = $id;

        if ((string) $id === (string) $position) {
            $fields[] = $field_id;
        }
    }

    // A position that is none of the other fields (deleted while the screen
    // was open) puts the field last: left out, it kept its old sort order
    // and shared it with another field.
    if (!in_array($field_id, $fields, true)) {
        $fields[] = $field_id;
    }

    return $fields;
}

/**
 * Renumbers the sort order of a form's fields with $field_id after $position.
 *
 * @param string $field_id
 * @param string $position
 * @param string $form_type_filter
 */
function pg_field_form_update_sort_order($field_id, $position, $form_type_filter)
{
    $other_ids = array();

    $query = "SELECT id
             FROM form_fields
             WHERE ($form_type_filter) AND (id != '" . e($field_id) . "')
             ORDER BY sort_order";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

    while ($row = mysqli_fetch_assoc($result)) {
        $other_ids[] = $row['id'];
    }

    $count = 1;

    foreach (pg_field_form_sorted_ids($other_ids, $field_id, $position) as $id) {
        db_q("UPDATE form_fields SET sort_order = ? WHERE id = ?", array((string) $count, (string) $id)) or output_error('Query failed.');

        $count++;
    }
}

/**
 * Stamps the product or page a changed form belongs to as last modified by
 * the user. A variant set's form template belongs to neither.
 *
 * @param string $form_type
 * @param int|string $user_id
 * @param string $product_id
 * @param string $page_id
 */
function pg_field_form_touch_owner($form_type, $user_id, $product_id, $page_id)
{
    if ($form_type == 'product') {
        db_q(
            "UPDATE products SET user = ?, timestamp = UNIX_TIMESTAMP() WHERE id = ?",
            array((string) $user_id, (string) $product_id)) or output_error('Query failed.');
    } elseif ($form_type != 'product_group') {
        db_q(
            "UPDATE page SET page_timestamp = UNIX_TIMESTAMP(), page_user = ? WHERE page_id = ?",
            array((string) $user_id, (string) $page_id)) or output_error('Query failed.');
    }
}

/**
 * Warns that a modified custom layout may need editing after its form's
 * fields changed: when the page draws its own layout file
 * (pg_layout_drawn_pages(), the style's layout type override and a missing
 * file read as the site draws the page). The generated layout follows the
 * fields by itself.
 *
 * @param liveform $liveform  the liveform of the screen the user lands on
 * @param string $page_type
 * @param string $page_id
 */
function pg_field_form_layout_warning($liveform, $page_type, $page_id)
{
    if (!check_if_page_type_supports_layout($page_type)) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');

    $drawn = pg_layout_drawn_pages(array((int) $page_id));

    if (isset($drawn[(int) $page_id]) && ($drawn[(int) $page_id]['drawn'] === 'file')) {
        $liveform->add_warning(lang('You might need to edit the custom layout now, because you have made changes to fields on the custom form.'));
    }
}

/**
 * The notice after a save, with the choices that were dropped.
 *
 * @param string $notice
 * @param bool $invalid_email_address
 * @param bool $invalid_trigger
 * @return string
 */
function pg_field_form_saved_notice($notice, $invalid_email_address, $invalid_trigger)
{
    if ($invalid_email_address) {
        $notice .= lang(' However, there were one or more e-mail addresses entered for choices that were invalid, so they have been removed.');
    }

    if ($invalid_trigger) {
        if ($invalid_email_address) {
            $notice .= lang(' Also, there were one or more triggers entered for choices that were invalid, so they have been removed.');
        } else {
            $notice .= lang(' However, there were one or more triggers entered for choices that were invalid, so they have been removed.');
        }
    }

    return $notice;
}

/**
 * What the save has to tell about renamed choices and refused upload
 * folders, as messages of the screen the user lands on
 * (pg_cf_option_notes(), pg_form_upload_folder_refused_text()).
 *
 * @param liveform $liveform
 * @return void
 */
function pg_field_form_option_notices($liveform)
{
    $folders = pg_form_upload_folder_refused_text();

    if ($folders !== '') {
        $liveform->add_warning(h($folders));
    }

    foreach (pg_cf_option_notes() as $note) {
        if ($note['warning']) {
            $liveform->add_warning(h($note['text']));
        } else {
            $liveform->add_notice(h($note['text']));
        }
    }
}

/**
 * The values a new field's form starts with.
 *
 * @param string $folder_id  the form's folder, the default upload folder
 * @return array
 */
function pg_field_form_new_field($folder_id)
{
    return array(
        'id' => '',
        'name' => '',
        'rss_field' => '',
        'label' => '',
        'type' => '',
        'required' => 1,
        'default_value' => '',
        'use_folder_name_for_default_value' => 0,
        'size' => '',
        'maxlength' => '',
        'wysiwyg' => 0,
        'rows' => '',
        'cols' => '',
        'multiple' => 0,
        'spacing_above' => 0,
        'spacing_below' => 0,
        'contact_field' => '',
        'office_use_only' => 0,
        'translate_values' => 1,
        'translate_values_shown' => 1,
        'translate_default' => 1,
        'upload_folder_id' => $folder_id,
        'upload_images' => 1,
        'upload_pdf' => 1,
        'upload_extensions' => '',
        'upload_max_mb' => '',
        'quiz_question' => 0,
        'quiz_answer' => '',
        'information' => '',
        'options' => '',
        'options_were' => '',
    );
}

/**
 * A field row's "Include in translation" as the form draws it:
 * `translate_values` what the switch shows, `translate_values_shown` the
 * same, posted beside it so a save can tell a switch that was turned, and
 * `translate_default` whether an untouched switch goes off with "Hide This
 * Field from Submitter".
 *
 * @param mixed $stored     form_fields.translate_values, null before the upgrade
 * @param mixed $office     form_fields.office_use_only
 * @param bool  $collection the form is used as a collection
 * @return array
 */
function pg_field_form_translate_columns($stored, $office, $collection)
{
    $on = pg_tr_field_on($stored, $office, $collection) ? 1 : 0;

    return array(
        'translate_values' => $on,
        'translate_values_shown' => $on,
        'translate_default' => ((($stored === null) || ((int) $stored === 1)) && !$collection) ? 1 : 0,
    );
}

/**
 * The value a posted "Include in translation" switch is stored as: the
 * stored one when the switch is as it was drawn, else 2 for on and 0 for off
 * (pg_tr_field_on()).
 *
 * @param mixed $posted $_POST['translate_values']
 * @param mixed $shown  $_POST['translate_values_shown']; null: not posted
 * @param array $columns pg_field_form_translate_columns() of the stored field
 * @param mixed $stored  form_fields.translate_values, 1 for a new field
 * @return int 0, 1 or 2
 */
function pg_field_form_translate_value($posted, $shown, $columns, $stored)
{
    $on = !empty($posted);
    $was = ($shown === null) ? !empty($columns['translate_values_shown']) : !empty($shown);

    if ($on === $was) {
        return pg_cf_translate_value((string) $stored);
    }

    return $on ? 2 : 0;
}

/**
 * ' checked="checked"' for a switched-on flag.
 *
 * @param mixed $value
 * @return string
 */
function pg_field_form_checked($value)
{
    return ($value == 1) ? ' checked="checked"' : '';
}

/**
 * The check box columns of the field form: a box that is not ticked is not
 * posted at all, so a sent-back form reads it as off.
 *
 * @return array
 */
function pg_field_form_check_box_columns()
{
    return array('required', 'wysiwyg', 'multiple', 'spacing_above', 'spacing_below',
        'use_folder_name_for_default_value', 'office_use_only', 'translate_values', 'quiz_question',
        'upload_images', 'upload_pdf');
}

/**
 * The field form drawn from a sent-back post: each posted value is laid over
 * $field (a new or stored field), and a check box missing from the post is
 * off. A box the form did not show keeps the value of $field.
 *
 * @param array $field
 * @param array $posted  column => posted value, for the columns found in the post
 * @return array
 */
function pg_field_form_posted_field($field, $posted)
{
    $check_boxes = pg_field_form_check_box_columns();

    foreach ($check_boxes as $column) {
        $field[$column] = (isset($posted[$column]) && ($posted[$column] == 1)) ? 1 : 0;
    }

    foreach ($posted as $column => $value) {
        if (($column == 'id') || in_array($column, $check_boxes, true) || !array_key_exists($column, $field)) {
            continue;
        }

        if (is_array($value)) {
            $value = (string) reset($value);
        }

        $field[$column] = (string) $value;
    }

    return $field;
}

/**
 * The values of a field form sent back to its screen: column => value for
 * each field form column found in the liveform session, or null when the
 * form was not sent back (or was sent back for another field id).
 *
 * @param liveform $liveform
 * @param array $field  the new or stored field; its id must match the post
 * @return array|null
 */
function pg_field_form_session_values($liveform, $field)
{
    if ($liveform->prefill()) {
        return null;
    }

    if ((string) $field['id'] !== (string) $liveform->get_field_value('id')) {
        return null;
    }

    $posted = array();

    foreach (array_keys($field) as $column) {
        $value = $liveform->get_field_value($column);

        if ($value !== null) {
            $posted[$column] = $value;
        }
    }

    $position = $liveform->get_field_value('position');

    if ($position !== null) {
        $posted['position'] = $position;
    }

    return $posted;
}

/**
 * The allowed types and the largest size of a product form's File Upload
 * field, drawn under its folder.
 *
 * @param array $field the field form values (pg_field_form_upload_values() keys)
 * @return string HTML
 */
function pg_field_form_upload_rule_rows($field)
{
    $limits = pg_upload_limits();
    $server_mb = ((int) $limits['file_max'] > 0) ? (int) floor((int) $limits['file_max'] / (1024 * 1024)) : 0;
    $max_help = ($server_mb > 0)
        ? lang(array('string' => 'Empty: {var:1} MB, the biggest file this server accepts.', 'vars' => array($server_mb)))
        : '';

    return '
                    <div class="col-12 my-1">
                        <div class="form-field">
                            <div class="switch"><input type="checkbox" id="upload_images" name="upload_images" value="1"' . pg_field_form_checked($field['upload_images'] ?? 1) . '></div>
                            <label for="upload_images">' . lang('Images (JPG, PNG, GIF, WebP)') . '</label>
                        </div>
                    </div>
                    <div class="col-12 my-1">
                        <div class="form-field">
                            <div class="switch"><input type="checkbox" id="upload_pdf" name="upload_pdf" value="1"' . pg_field_form_checked($field['upload_pdf'] ?? 1) . '></div>
                            <label for="upload_pdf">' . lang('PDF') . '</label>
                        </div>
                    </div>
                    <div class="col-12 pg-field-span-6 my-3">
                        <label for="upload_extensions" class="form-label">' . lang('Other file types') . '</label>
                        <input type="text" id="upload_extensions" name="upload_extensions" class="form-control" maxlength="255" value="' . h((string) ($field['upload_extensions'] ?? '')) . '" aria-describedby="upload_extensions_help">
                        <div id="upload_extensions_help" class="form-text">' . h(lang('Extensions separated by commas, such as ai, psd. With no type chosen, any file the site does not block is accepted.')) . '</div>
                    </div>
                    <div class="col-12 pg-field-span-6 my-3">
                        <label for="upload_max_mb" class="form-label">' . lang('Largest file size (MB)') . '</label>
                        <input type="number" id="upload_max_mb" name="upload_max_mb" class="form-control" min="1"' . ($server_mb > 0 ? ' max="' . $server_mb . '"' : '') . ' step="1" value="' . h((string) ($field['upload_max_mb'] ?? '')) . '"' . ($max_help !== '' ? ' aria-describedby="upload_max_mb_help"' : '') . '>
                        ' . ($max_help !== '' ? '<div id="upload_max_mb_help" class="form-text">' . h($max_help) . '</div>' : '') . '
                    </div>';
}

/**
 * The field type card and the settings, information and choices cards.
 *
 * @param liveform $liveform
 * @param array $field    pg_field_form_new_field() or the stored field; options
 *                        is the choices text
 * @param array $context  form_type, quiz, position (the field it follows or
 *                        'top'), form_id (the page, product or set id),
 *                        page_type, upload_folder_row (print the upload folder
 *                        picker), form_label (the form, HTML, first Summary
 *                        row), status_rows (more Summary rows, HTML)
 * @return string
 */
function pg_field_form_cards($liveform, $field, $context)
{
    $form_type = $context['form_type'];

    $output_rss_field_row = '';
    $output_quiz_rows = '';
    $output_contact_field_row = '';
    $output_office_use_only_row = '';
    $output_translate_values_row = '';
    $output_upload_folder_id_row = '';

    if ($form_type == 'custom') {
        $output_rss_field_row =
            '<div class="col-12 pg-field-span-6 my-3 collapse" id="rss_field_row">
                <label for="rss_field" class="form-label">' . lang('RSS / Search Element') . '</label>
                <select id="rss_field" name="rss_field" class="form-control">' . select_rss_field($field['rss_field']) . '</select>
            </div>';

        if ($context['quiz'] == 1) {
            $output_quiz_rows =
                '<div class="col-12 my-1 collapse" id="quiz_question_row">
                    <div class="form-field">
                        <div class="switch"><input class="collapse-switcher" type="checkbox" id="quiz_question" name="quiz_question" value="1"' . pg_field_form_checked($field['quiz_question']) . ' data-bs-target="#quiz_answer_row"></div>
                        <label class="" for="quiz_question">' . lang('Quiz Question') . '</label>
                    </div>
                </div>
                <div class="collapse popover fade bs-popover-bottom p-0 mb-3" id="quiz_answer_row">
                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                    <div class="popover-body">
                        <div class="row">
                            <div class="col-12 my-3">
                                <label for="quiz_answer" class="form-label">' . lang('Correct Answer') . '</label>
                                <textarea name="quiz_answer" id="quiz_answer" class="form-control" rows="3" aria-describedby="quiz_answer_error quiz_answer_help">' . h(pg_cf_quiz_answer_for_output($field['quiz_answer'], $field['type'])) . '</textarea>
                                <div id="quiz_answer_error" class="invalid-feedback" role="alert"></div>
                                <div id="quiz_answer_help" class="form-text">' . h(lang('Write one right answer per line: a question with several choices needs exactly these ticked, a ranking needs this order, any other question takes any one of them.')) . '</div>
                            </div>
                        </div>
                    </div>
                </div>
                <script>
                    // An answer too long for its column is told under the box and holds the save.
                    $(document).ready(function() {
                        var box = document.getElementById("quiz_answer");
                        var error = document.getElementById("quiz_answer_error");
                        var question = document.getElementById("quiz_question");
                        var text = ' . json_encode(lang(array('string' => 'The right answers do not fit and are not saved: {var:1} characters, at most 255. Shorten them; a choice may be named by its value.', 'vars' => '%1')), JSON_HEX_TAG | JSON_HEX_AMP) . ';
                        var check = function() {
                            var lines = box.value.split("\\n").map(function(line) { return line.trim(); }).filter(Boolean);
                            var length = Array.from(lines.join("\\n")).length;
                            var message = (length > 255) ? text.replace("%1", length) : "";
                            error.textContent = message;
                            error.classList.toggle("d-block", message !== "");
                            box.classList.toggle("is-invalid", message !== "");
                            box.setCustomValidity(question.checked ? message : "");
                        };
                        box.addEventListener("input", check);
                        question.addEventListener("change", check);
                        check();
                    });
                </script>';
        }

        $output_contact_field_row =
            '<div class="col-12 pg-field-span-6 my-3 collapse" id="contact_field_row">
                <label for="contact_field" class="form-label">' . lang('Connect to Contact') . '</label>
                <select name="contact_field" id="contact_field" class="form-control">' . pg_field_form_contact_field_options($field['contact_field'], $context['contact_field_stored'] ?? '') . '</select>
                <span class="form-text">' . lang('Prefill & Update the Submitter\'s Contact Field') . '</span>
            </div>';

        $output_office_use_only_row =
            '<div class="col-12 my-1 collapse" id="office_use_only_row">
                <div class="form-field">
                    <div class="switch"><input class="" type="checkbox" id="office_use_only" name="office_use_only" value="1"' . pg_field_form_checked($field['office_use_only']) . '></div>
                    <label class="" for="office_use_only">' . lang('Hide This Field from Submitter') . '</label>
                </div>
            </div>';

        // Answers to a text field are translated where a widget includes the
        // form's records; codes or icon names typed into one are left out.
        if (pg_schema_has('form_fields', 'translate_values')) {
            $output_translate_values_row =
                '<div class="col-12 my-1 collapse" id="translate_values_row">
                    <div class="form-field">
                        <div class="switch"><input class="" type="checkbox" id="translate_values" name="translate_values" value="1"' . pg_field_form_checked($field['translate_values']) . (!empty($field['translate_default']) ? ' data-off-for-staff="1"' : '') . '></div>
                        <label class="" for="translate_values">' . lang('Include in translation') . '</label>
                        <input type="hidden" id="translate_values_shown" name="translate_values_shown" value="' . (int) $field['translate_values_shown'] . '">
                    </div>
                </div>';
        }
    }

    if ($context['upload_folder_row']) {
        $folder_options = select_folder($field['upload_folder_id']);
        $kept_folder = pg_field_form_kept_folder($folder_options, $field['upload_folder_id'], null);

        // Only a stored folder that the list left out needs its name.
        if ($kept_folder['help'] !== '') {
            $kept_folder = pg_field_form_kept_folder($folder_options, $field['upload_folder_id'], pg_field_form_folder_name($field['upload_folder_id']));
        }

        $output_upload_folder_id_row =
            '<div class="col-12 my-3 collapse" id="upload_folder_id_row">
                <div class="row">
                    <div class="col-12 pg-field-span-6 my-3">
                        <label for="upload_folder_id" class="form-label">' . lang('Folder to upload File') . '</label>
                        <select name="upload_folder_id" id="upload_folder_id" class="form-control"' . ($kept_folder['help'] !== '' ? ' aria-describedby="upload_folder_id_help"' : '') . '>' . $kept_folder['options'] . '</select>
                        ' . $kept_folder['help'] . '
                    </div>
                    ' . (in_array($form_type, array('product', 'product_group'), true) ? pg_field_form_upload_rule_rows($field) : '') . '
                </div>
            </div>';
    }

    $name_attributes = pg_field_form_name_attributes($field);

    // The Summary: the form, and the type and name as they change; a screen
    // adds its own rows (edit: Last Modified).
    $status_rows = (string) ($context['status_rows'] ?? '');
    $summary = pg_field_form_status_row(lang('Form'), (string) ($context['form_label'] ?? ''), false)
        . pg_field_form_status_row(lang('Field Type'), '<span id="field_summary_type">' . ($field['type'] !== '' ? h(get_field_type_name($field['type'])) : '') . '</span>', false)
        . pg_field_form_status_row(lang('Name'), '<span id="field_summary_name">' . h($field['name']) . '</span>', $status_rows === '')
        . $status_rows;

    return '
                        <div class="col-12 lg:col-8 2xl:col-9 order-1">
                            <div class="card mb-7">
                                <label for="type" class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Field Type') . '
                                </label>
                                <div class="card-body pt-0">
                                    <div class="row">
                                        <div class="col-12 pg-field-span-6">
                                            <select id="type" name="type" required class="form-control collapse-if-selected" data-bs-target="#options_field_row" onchange="change_field_type(this.options[this.selectedIndex].value)"><option value="">-' . lang(array('string'=>'Select {var:1}','vars'=>lang('field'))) . '-</option>' .  select_field_type($field['type'], $form_type) . '</select>
                                            <script>
                                                $(document).ready(function() {
                                                    change_field_type($("select#type option:selected").val());
                                                });
                                            </script>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <!-- The card collapses itself, so it stands straight in the form column. -->
                            <div class="card mb-7 collapse" id="options_field_row">
                                    <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Field Settings') . '
                                    </h2>
                                    <div class="card-body pt-0">
                                        <div class="row">
                                            <div class="col-12 my-3">
                                                <label for="name" class="form-label">' . lang('Name') . '</label>
                                                ' . $liveform->output_field($name_attributes) . '
                                            </div>
                                            ' . $output_rss_field_row . '
                                            <div class="col-12 my-3 collapse" id="label_row">
                                                <label for="label" class="form-label">' . lang('Label') . '</label>
                                                <input type="text" name="label" value="' . h($field['label']) . '" placeholder="' . lang('Label to display on pages') . '" id="label" class="form-control" maxlength="255" />
                                            </div>
                                            <div class="col-12 md:col-3 my-3 collapse" id="size_row">
                                                <label for="size" class="form-label">' . lang('Size') . '</label>
                                                <input type="number" placeholder="' . lang('Auto') . '" name="size" value="' . h($field['size']) . '" id="size" class="form-control" min="0" max="1000" step="1" />
                                            </div>
                                            <div class="col-12 md:col-3 my-3 collapse" id="maxlength_row">
                                                <label for="maxlength" class="form-label">' . lang('Maximum Characters') . '</label>
                                                <input type="number" placeholder="' . lang('Unlimited') . '" name="maxlength" value="' . h($field['maxlength']) . '" id="maxlength" class="form-control" min="0" max="65535" step="1" />
                                            </div>
                                            <div class="col-12 md:col-6 my-3 collapse" id="position_row">
                                                <label for="position" class="form-label">' . lang('Position') . '</label>
                                                <select name="position" id="position" class="form-control">' . select_field_position($context['position'], $field['id'], $context['form_id'], $context['page_type'], $form_type) . '</select>
                                            </div>
                                            ' . $output_contact_field_row . '
                                            <div class="col-12 my-1 collapse" id="required_row">
                                                <div class="form-field">
                                                    <div class="switch"><input class="" type="checkbox" id="required" name="required" value="1"' . pg_field_form_checked($field['required']) . '></div>
                                                    <label class="" for="required">' . lang('Is This Field Required?') . '</label>
                                                </div>
                                            </div>
                                            ' . $output_office_use_only_row . '
                                            ' . $output_translate_values_row . '
                                            <div class="col-12 my-1 collapse" id="wysiwyg_row">
                                                <div class="form-field">
                                                    <div class="switch"><input class="" type="checkbox" id="wysiwyg" name="wysiwyg" value="1"' . pg_field_form_checked($field['wysiwyg']) . '></div>
                                                    <label class="" for="wysiwyg">' . lang('Enable Rich-text Editor') . '</label>
                                                </div>
                                            </div>
                                            <div class="col-12 my-1 collapse" id="multiple_row">
                                                <div class="form-field">
                                                    <div class="switch"><input class="" type="checkbox" id="multiple" name="multiple" value="1"' . pg_field_form_checked($field['multiple']) . '></div>
                                                    <label class="" for="multiple">' . lang('Allow Multiple Selection') . '</label>
                                                </div>
                                            </div>
                                            ' . $output_quiz_rows . '
                                            <div class="col-12 collapse" id="spacing_row">
                                                <div class="my-1">
                                                    <div class="form-field">
                                                        <div class="switch"><input class="" type="checkbox" id="spacing_above" name="spacing_above" value="1"' . pg_field_form_checked($field['spacing_above']) . '></div>
                                                        <label class="" for="spacing_above">' . lang('Add Spacing Above') . '</label>
                                                    </div>
                                                </div>
                                                <div class="my-1">
                                                    <div class="form-field">
                                                        <div class="switch"><input class="" type="checkbox" id="spacing_below" name="spacing_below" value="1"' . pg_field_form_checked($field['spacing_below']) . '></div>
                                                        <label class="" for="spacing_below">' . lang('Add Spacing Below') . '</label>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-12 collapse" id="default_value_row">
                                                <div class="form-field">
                                                    <div class="switch"><input class="collapse-switcher" type="checkbox" id="use_folder_name_for_default_value" name="use_folder_name_for_default_value" value="1"' . pg_field_form_checked($field['use_folder_name_for_default_value']) . ' data-bs-target="#default_value_input_row"></div>
                                                    <label class="" for="use_folder_name_for_default_value">' . lang('Use Folder name for field default value') . '</label>
                                                </div>
                                                <div class="row">
                                                    <div class="col-12 my-3 collapse show-reverse" id="default_value_input_row">
                                                        <label for="default_value" class="form-label">' . lang('Default Value') . '</label>
                                                        <input value="' . h($field['default_value']) . '" type="text" name="default_value" id="default_value" class="form-control" maxlength="255"/>
                                                    </div>
                                                </div>
                                            </div>
                                            ' . $output_upload_folder_id_row . '
                                            <div class="col-12 my-1 collapse" id="rows_row">
                                                <h3 class="pg-group-label">' . lang('Amount of Rows and Columns to Display') . '</h3>
                                                <div class="w-100 border-3 border-top border-start position-relative">
                                                    <div style="background: var(--pg-border-color);width: 3px;height: 14px;right: 0px;position: absolute;"></div>
                                                    <div style="background: var(--pg-border-color);width: 14px;height: 3px;bottom: 0px;position: absolute;"></div>
                                                    <div class="m-5 position-relative"  style="height:150px;">
                                                        <div class="position-absolute end-0 top-0">
                                                            <label for="cols" class="form-label float-end">' . lang('Columns') . '</label>
                                                            <input type="text" placeholder="' . lang('Columns') . '" name="cols" id="cols" value="' . h($field['cols']) . '" class="form-control text-end"  maxlength="4" inputmode="numeric" data-inputmask-alias="integer" data-inputmask-min="0" data-inputmask-max="1000"/>
                                                        </div>
                                                        <div class="position-absolute start-0 bottom-0">
                                                            <input type="text" name="rows" placeholder="' . lang('Rows') . '" id="rows" value="' . h($field['rows']) . '" class="form-control text-end" maxlength="4" inputmode="numeric" data-inputmask-alias="integer" data-inputmask-min="0" data-inputmask-max="1000"/>
                                                            <label for="rows" class="form-label mb-0 mt-3">' . lang('Rows') . '</label>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="card mb-7 collapse" id="information_row">
                                    <h2 class="card-header bg-reset border-0 pg-title-section" id="information_heading">
                                    ' . lang('Information') . '
                                    </h2>
                                    <div class="card-body p-0">
                                        <div class="row">
                                            <div class="col-12">
                                                <textarea id="information" name="information" aria-labelledby="information_heading">' . h(prepare_rich_text_editor_content_for_output($field['information'])) . '</textarea>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="card mb-7 collapse" id="choices_row">
                                    <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Value Options') . '
                                    </h2>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-12 md:col-12 lg:col-6">
                                                <textarea name="options" id="options" aria-label="' . h(lang('Value Options')) . '" placeholder="' . lang('Please Enter Values Here') . '" class="form-control rounded-4 bg-1" style="min-height: calc(20em + .75rem + 2px);height:100%;" wrap="off">' . h($field['options']) . '</textarea>
                                                <input type="hidden" name="options_were" id="options_were" value="' . h($field['options_were'] ?? '') . '">
                                                <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_option_lines.js?v=' . (int) @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_option_lines.js') . '"></script>
                                                ' . pg_code_editor_attach(array('id' => 'options', 'code_type' => 'plain')) . '
                                            </div>
                                            <div class="col-12 md:col-12 lg:col-6">
                                                ' . pg_field_form_choices_help() . '
                                            </div>
                                        </div>
                                    </div>
                            </div>
                        </div>
                        <div class="col-12 lg:col-4 2xl:col-3 order-2">
                            <!-- 3.3rem: the fixed control panel header covers the top of the window. -->
                            <div class="position-sticky" style="top:3.3rem;">
                                <div class="card mb-7">
                                    <h2 class="card-header bg-reset border-0 pg-title-section">
                                        ' . lang('Summary') . '
                                    </h2>
                                    <div class="card-body pt-0">
                                        <dl class="mb-0">' . $summary . '
                                        </dl>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <script>
                            // The Summary follows the type and the name as they change.
                            (function () {
                                var type = document.getElementById("type");
                                var name = document.getElementById("name");
                                var type_summary = document.getElementById("field_summary_type");
                                var name_summary = document.getElementById("field_summary_name");
                                var show_type = function () {
                                    var option = type.options[type.selectedIndex];
                                    type_summary.textContent = (option && option.value !== "") ? option.text : "";
                                };
                                type.addEventListener("change", show_type);
                                name.addEventListener("input", function () { name_summary.textContent = name.value; });
                                show_type();
                            })();
                        </script>';
}

/**
 * The liveform attributes of the Name box. A new field's name is required in
 * the browser too, and a sent-back one comes from the liveform; a stored one
 * is filled in raw, as output_field() escapes the value itself.
 *
 * @param array $field  pg_field_form_new_field() or the stored field
 * @return array
 */
function pg_field_form_name_attributes($field)
{
    $attributes = array('type' => 'text', 'id' => 'name', 'name' => 'name', 'placeholder' => lang('Field Name'), 'maxlength' => '100', 'class' => 'form-control ');

    if ((string) $field['id'] === '') {
        $attributes['required'] = 'required';
    } else {
        $attributes['value'] = (string) $field['name'];
    }

    return $attributes;
}

/**
 * One Summary row of the status column: a label and its value.
 *
 * @param string $label  The label, plain text
 * @param string $value  The value, already HTML
 * @param bool   $last   False draws the line under the row
 * @return string
 */
function pg_field_form_status_row($label, $value, $last = true)
{
    return '
                                            <div class="d-flex justify-content-between gap-3 py-2' . ($last ? '' : ' border-bottom') . '">
                                                <dt class="fw-normal">' . h($label) . '</dt>
                                                <dd class="mb-0 fw-bold text-end text-break">' . $value . '</dd>
                                            </div>';
}

/**
 * The screen row: the columns (pg_field_form_cards()) and the sticky save
 * bar with the given buttons.
 *
 * @param string $cards    pg_field_form_cards()
 * @param string $buttons  The buttons inside the bar's group
 * @return string
 */
function pg_field_form_layout($cards, $buttons)
{
    return '
                    <div class="row">' . $cards . '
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

/**
 * The three choice formats with an example each, beside the choices text.
 *
 * @return string
 */
function pg_field_form_choices_help()
{
    $on_off = lang('on') . '/' . lang('off');

    $formats = array(
        array(
            lang('Choice') . ' 1<br />' . lang('Choice') . ' 2<br />' . lang('Choice') . ' 3',
            lang('Apple') . '<br />' . lang('Banana') . '<br />' . lang('Pear'),
        ),
        array(
            lang('Label') . ' 1|' . lang('Value') . ' 1<br />' . lang('Label') . ' 2|' . lang('Value') . ' 2<br />' . lang('Label') . ' 3|' . lang('Value') . ' 3<br />',
            lang('Apple') . '|' . lang('apple') . '<br />' . lang('Banana') . '|' . lang('banana') . '<br />' . lang('Pear') . '|' . lang('pear'),
        ),
        array(
            lang('Label') . ' 1|' . lang('Value') . ' 1|' . $on_off . '<br />' . lang('Label') . ' 2|' . lang('Value') . ' 2|' . $on_off . '<br />' . lang('Label') . ' 3|' . lang('Value') . ' 3|' . $on_off,
            lang('Apple') . '|' . lang('apple') . '|' . lang('on') . '<br />' . lang('Banana') . '|' . lang('banana') . '|' . lang('off') . '<br />' . lang('Pear') . '|' . lang('pear') . '|' . lang('on'),
        ),
    );

    $margins = array('mb-1', 'my-1', 'mt-1');
    $output = '';

    foreach ($formats as $index => $format) {
        $number = $index + 1;

        $output .= '
                                                <div class="col-12 ' . $margins[$index] . ' card-group">
                                                    <div class="card">
                                                        <div class="card-header">' . lang('Format') . ' ' . $number . '</div>
                                                        <div class="card-body text-nowrap overflow-auto">
                                                            <p>' . $format[0] . '</p>
                                                        </div>
                                                    </div>
                                                    <div class="card">
                                                        <div class="card-header">' . lang('Example') . ' ' . $number . '</div>
                                                        <div class="card-body text-nowrap overflow-auto">
                                                            <p>' . $format[1] . '</p>
                                                        </div>
                                                    </div>
                                                </div>';
    }

    return '<div class="row">' . $output . '
                                            </div>';
}
