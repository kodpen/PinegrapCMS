<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the "Creating forms and fields" area of an assistant's job
 * (the "Complete with an assistant" flow box): the change kind form_new,
 * the tool propose_form and the difference drawer of a new form.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Fields one proposed form holds at most, and choices one field. */
define('WS_ASSIST_FN_FIELDS_MAX', 50);
define('WS_ASSIST_FN_CHOICES_MAX', 50);

/**
 * Loads the form editor's functions this module calls.
 */
function ws_assist_fn_load()
{
    if (!function_exists('pg_cf_field_types')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
    }
}

/**
 * The field types a job may give a new form: those the form editor offers
 * (pg_cf_field_types()) but the information block, which asks nothing, and
 * the file upload, whose folder is chosen on the field's own screen; and the
 * number box, a text box drawn for a number (pg_cf_rules_number_box()). Pure.
 *
 * @return string[]
 */
function ws_assist_fn_types()
{
    ws_assist_fn_load();

    $types = array_values(array_diff(pg_cf_field_types(), array('information', 'file upload')));
    array_splice($types, (int) array_search('text box', $types, true) + 1, 0, array('number box'));

    return $types;
}

/**
 * The fields a job proposes for a new form, checked and kept as the form
 * editor saves them: label, name (the label as a field name may hold it,
 * pg_cf_clean_field_name(), unique as the editor compares names), type,
 * required, the choices of a pick list, radio button or check box, and a
 * date field's rule "Not before this field" (`not_before`, only when given).
 * Labels and choices hold no < or >, which the form block would read as
 * markup. A part no field has is refused by its name.
 * The sentence, naming fields[N], when one is wrong. Pure but for the words.
 *
 * @param mixed $list [{label, type, required, choices}]
 * @return array|string
 */
function ws_assist_fn_fields($list)
{
    if (!is_array($list) || empty($list)) {
        return 'fields: ' . lang('give at least one field.');
    }

    if (count($list) > WS_ASSIST_FN_FIELDS_MAX) {
        return 'fields: ' . lang(array('string' => 'at most {var:1} fields in one form.', 'vars' => WS_ASSIST_FN_FIELDS_MAX));
    }

    $types = ws_assist_fn_types();
    $out = array();
    $names = array();
    $not_before = array();

    foreach (array_values($list) as $n => $field) {
        $at = 'fields[' . $n . ']: ';
        $field = is_array($field) ? $field : array();
        $label = is_scalar($field['label'] ?? null) ? trim(preg_replace('/\s+/u', ' ', (string) $field['label'])) : '';
        $type = is_scalar($field['type'] ?? null) ? strtolower(trim((string) $field['type'])) : '';

        if ($label === '') {
            return $at . lang('give the field a label.');
        }

        if (mb_strlen($label) > 255) {
            return $at . lang('a label is at most 255 characters.');
        }

        // The form block reads its labels from markup.
        if (preg_match('/[<>]/', $label)) {
            return $at . lang('a label cannot hold < or >.');
        }

        if (!in_array($type, $types, true)) {
            return $at . lang(array('string' => '"{var:1}" is not a field type. Use one of: {var:2}.', 'vars' => array($type, implode(', ', $types))));
        }

        // Named, not dropped: the form would be made without it.
        foreach (array_diff_key($field, array_flip(array('label', 'name', 'type', 'required', 'choices', 'not_before'))) as $part => $given) {
            if (!in_array($given, array(null, '', false, array()), true)) {
                return lang(array('string' => '{var:1} is not a part of a field: it takes {var:2}. Anything else is set on the form\'s own screen once it is made.', 'vars' => array('fields[' . $n . '].' . $part, 'label, type, required, choices, not_before')));
            }
        }

        $name = pg_cf_clean_field_name($label);
        $key = mb_strtolower(ws_assist_fn_fold($name), 'UTF-8');

        if (($name === '') || isset($names[$key])) {
            return ($name === '') ? $at . lang('give the field a label with letters in it.')
                : $at . lang(array('string' => '"{var:1}" is the label of {var:2} already.', 'vars' => array($label, 'fields[' . $names[$key] . ']')));
        }

        $names[$key] = $n;
        $not_before[$n] = $field['not_before'] ?? null;
        $choices = array();

        foreach ((is_array($field['choices'] ?? null) ? $field['choices'] : array()) as $choice) {
            $choice = is_scalar($choice) ? trim(preg_replace('/\s+/u', ' ', (string) $choice)) : '';

            if ($choice === '') {
                continue;
            }

            if (mb_strlen($choice) > 255) {
                return $at . lang('a choice is at most 255 characters.');
            }

            if (preg_match('/[<>]/', $choice)) {
                return $at . lang('a choice cannot hold < or >.');
            }

            if (!in_array($choice, $choices, true)) {
                $choices[] = $choice;
            }
        }

        if (pg_cf_type_has_options($type) && empty($choices)) {
            return $at . lang(array('string' => 'a "{var:1}" field needs its choices.', 'vars' => $type));
        }

        if (!pg_cf_type_has_options($type) && !empty($choices)) {
            return $at . lang(array('string' => 'a "{var:1}" field takes no choices.', 'vars' => $type));
        }

        if (count($choices) > WS_ASSIST_FN_CHOICES_MAX) {
            return $at . lang(array('string' => 'at most {var:1} choices.', 'vars' => WS_ASSIST_FN_CHOICES_MAX));
        }

        // A check box of several choices is never required: the form block
        // requires one box only when it stands alone.
        $required = (($type === 'check box') && (count($choices) > 1)) ? false : ($field['required'] ?? false);

        $out[] = array(
            'label'    => $label,
            'name'     => $name,
            'type'     => $type,
            'required' => ($required === true) || in_array($required, array(1, '1', 'true', 'yes'), true),
            'choices'  => $choices,
        );
    }

    // Once every field is read: the rule names another one of them.
    return pg_cf_not_before_given($out, $not_before);
}

/**
 * A field name without its accents, as the database compares two names
 * (form-names-distinct). Pure.
 *
 * @param string $name
 * @return string
 */
function ws_assist_fn_fold($name)
{
    $plain = function_exists('transliterator_transliterate') ? transliterator_transliterate('Any-Latin; Latin-ASCII', (string) $name) : false;

    return is_string($plain) ? $plain : strtr((string) $name, array('ı' => 'i', 'İ' => 'I', 'ş' => 's', 'Ş' => 'S', 'ğ' => 'g', 'Ğ' => 'G', 'ü' => 'u', 'Ü' => 'U', 'ö' => 'o', 'Ö' => 'O', 'ç' => 'c', 'Ç' => 'C'));
}

/**
 * The Custom Form block's design elements for the fields, as the form
 * editor reads them back (_pg_cf_controls()): a control a field, labelled,
 * a radio or check box field as a fieldset, then the submit button. Built
 * by the converter the panel's "Convert to design elements" uses
 * (pg_layout_form_convert(), from no layout), each node given an id. Pure.
 *
 * @param array  $fields ws_assist_fn_fields()
 * @param string $submit the button's words
 * @return array the block's tree
 */
function ws_assist_fn_tree($fields, $submit)
{
    ws_assist_fn_load();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');
    $rows = array();

    foreach (array_values((array) $fields) as $n => $field) {
        $options = array();

        foreach ((array) $field['choices'] as $choice) {
            $options[] = array('label' => (string) $choice, 'value' => (string) $choice, 'default' => false);
        }

        $rows[$n + 1] = array(
            'id' => $n + 1, 'name' => (string) $field['name'], 'label' => (string) $field['label'],
            'type' => ((string) $field['type'] === 'number box') ? 'text box' : (string) $field['type'],
            'required' => !empty($field['required']), 'options' => $options, 'default_value' => '', 'multiple' => false, 'maxlength' => 0,
            'regex' => '', 'regex_message' => '', 'rows' => 0, 'information' => '', 'office_use_only' => false, 'rss_field' => '',
            'contact_field' => '', 'upload_folder' => 0, 'quiz_question' => false, 'quiz_answer' => '', 'wysiwyg' => false,
        );
    }

    $tree = pg_layout_form_convert('', $rows)['tree'];

    // The rows above are no rows of a form: the first save gives the ids.
    $rules = array_filter(array_column(array_values((array) $fields), 'not_before', 'name'));
    $numbers = array_flip(array_column(array_filter((array) $fields, function ($field) {
        return $field['type'] === 'number box';
    }), 'name'));
    $count = 0;
    $clean = function (&$node) use (&$clean, &$count, $rules, $numbers) {
        $node['_id'] = 'sd_' . (++$count);

        if (isset($node['props']['_cf']['ids'])) {
            unset($node['props']['_cf']['ids']);
        }

        foreach (isset($node['props']['_cf']) ? (array) ($node['props']['_attrs'] ?? array()) : array() as $attr) {
            if ((($attr['name'] ?? '') === 'name') && isset($rules[$attr['value'] ?? ''])) {
                $node['props']['_cf']['rules'] = pg_cf_rules_clean(array('not_before' => $rules[$attr['value']]));
            }

            // Any number, a part or a negative one too.
            if ((($attr['name'] ?? '') === 'name') && isset($numbers[$attr['value'] ?? ''])) {
                _pg_lfc_set_attr($node, 'type', 'number');
                _pg_lfc_set_attr($node, 'step', 'any');
            }
        }

        foreach ($node['children'] as &$child) {
            $clean($child);
        }

        unset($child);
    };

    // The site's own markup: sites draw with Bootstrap 5.
    $button = pg_di_mk('semantic', array('tag' => 'button', 'cssClass' => 'btn btn-primary', 'text' => (string) $submit, /* @pg-site-output */
        '_attrs' => array(array('name' => 'type', 'value' => 'submit'))));
    array_splice($tree['children'], max(0, count($tree['children']) - 1), 0, array($button));
    $clean($tree);
    $tree['_id'] = 'root';

    return $tree;
}

/**
 * A made form's fields as a proposal holds them, from its rows
 * (pg_cf_load_page_fields()); a block that asks nothing is left out. Pure.
 *
 * @param array[] $rows
 * @return array[]
 */
function ws_assist_fn_read_fields($rows)
{
    $out = array();

    foreach ((array) $rows as $row) {
        if (in_array((string) ($row['type'] ?? ''), array('information', 'signature'), true) || !empty($row['retired'])) {
            continue;
        }

        $choices = array();

        foreach ((array) ($row['options'] ?? array()) as $option) {
            $choices[] = ((string) ($option['label'] ?? '') !== '') ? (string) $option['label'] : (string) ($option['value'] ?? '');
        }

        $out[] = array(
            'label'    => (string) $row['label'],
            'name'     => (string) $row['name'],
            'type'     => (pg_cf_field_kind($row)['is'] === 'number') ? 'number box' : (string) $row['type'],
            'required' => !empty($row['required']),
            'choices'  => $choices,
        );
        $rules = pg_cf_rules_clean($row['rules'] ?? '', (string) $row['type']);

        if (isset($rules['not_before'])) {
            $out[count($out) - 1]['not_before'] = $rules['not_before'];
        }
    }

    return $out;
}

/**
 * The address of a new form's or page's: its name in plain letters (the
 * table every address is made with, then what intl knows beside it), words
 * joined by hyphens, at most 60 characters; $none when no letter is left.
 * Pure.
 *
 * @param string $name
 * @param string $none the address of a name with no plain letters
 * @return string
 */
function ws_assist_fn_address($name, $none = 'form')
{
    $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(ws_assist_fn_fold(pg_address_to_ascii($name)))), '-');
    $slug = trim(substr($slug, 0, 60), '-');

    return ($slug === '') ? (string) $none : $slug;
}

/**
 * The change kind of a new form: a draft page of the design the Forms
 * screen's "New form" would offer, holding one Custom Form block, made on
 * approval (ws_change_write_form_new()). Its record is that page; every
 * field is read back from the form (ws_assist_fn_record_of()), so undo
 * finds the form as it was made or refuses. Pure but for the words.
 *
 * @return array type => kind
 */
function ws_assist_fn_kinds()
{
    return array(
        'form_new' => array(
            'label'    => lang('New form'),
            'area'     => 'forms', 'hint' => 'the form itself',
            'right'    => '',
            'tag'      => 'page',
            'table'    => 'page',
            'key'      => 'page_id',
            'actions'  => array('create', 'delete'),
            'required' => array('name'),
            'names'    => array('page_title', 'page_name'),
            'fields'   => array(
                'name'         => array('text', 100, lang('Form name'), '__fn_name'),
                'fields'       => array('form_fields', array(WS_ASSIST_FN_FIELDS_MAX, WS_ASSIST_FN_CHOICES_MAX), lang('Fields'), '__fn_fields'),
                'message'      => array('long', 1000, lang('Message after sending'), '__fn_message'),
                'notify_email' => array('email', 100, lang('E-mail to notify'), '__fn_notify'),
            ),
            // The page goes to the Recycle Bin like any page.
            'create_reversible' => true,
            // Each answer is e-mailed there.
            'tier3'    => array('notify_email'),
        ),
    );
}

/**
 * A fields value as its change keeps it: the list, or its JSON, checked by
 * ws_assist_fn_fields(); null when it cannot be one. Pure.
 *
 * @param array $field the kind's field
 * @param mixed $value
 * @return array|null
 */
function ws_assist_fn_value($field, $value)
{
    if (is_string($value)) {
        $value = json_decode($value, true);
    }

    $fields = is_array($value) ? ws_assist_fn_fields($value) : null;

    return is_array($fields) ? $fields : null;
}

/**
 * Why ws_assist_fn_value() refuses a fields value: the reason of
 * ws_assist_fn_fields(), or the shape when it is no list. Pure but for the
 * words.
 *
 * @param mixed  $value
 * @param string $label the field as the sentence names it
 * @return string '' when it is taken
 */
function ws_assist_fn_value_refusal($value, $label)
{
    $value = is_string($value) ? json_decode($value, true) : $value;

    if (!is_array($value) || (!empty($value) && ($value !== array_values($value)))) {
        return lang(array('string' => '{var:1} is a list of {var:2}, one for each field; type is one of: {var:3}.', 'vars' => array((string) $label, '{label, type, required, choices}', implode(', ', ws_assist_fn_types()))));
    }

    $fields = ws_assist_fn_fields($value);

    return is_string($fields) ? $fields : '';
}

/**
 * The shape of a new form's fields as the guide of the changes tells it to
 * an assistant (ws_ai_changes_guide()). Pure.
 *
 * @return string
 */
function ws_assist_fn_guide()
{
    ws_assist_fn_load();
    $types = ws_assist_fn_types();

    return ' (a JSON list of {label, type, required, choices}: type is one of ' . implode(', ', $types)
        . '; choices, a list of texts, only for ' . implode(', ', array_filter($types, 'pg_cf_type_has_options'))
        . '. It takes no "Other" choice: say that it is set on the form once made)';
}

/**
 * A fields value as a line of the card: how many and their labels. Pure
 * but for the words.
 *
 * @param mixed $value
 * @param int   $limit
 * @return string
 */
function ws_assist_fn_show($value, $limit = 300)
{
    $labels = array_column(array_filter((array) $value, 'is_array'), 'label');
    $count = (count($labels) === 1) ? lang('1 field') : lang(array('string' => '{var:1} fields', 'vars' => count($labels)));
    $text = $count . (empty($labels) ? '' : ': ' . implode(', ', $labels));

    return (mb_strlen($text) > $limit) ? rtrim(mb_substr($text, 0, $limit - 1)) . '…' : $text;
}

/**
 * What happens when a visitor sends the form, as the drawer's "On submit:"
 * line says it. Pure but for the words.
 *
 * @param string $name    the form's name
 * @param string $notify  the address told, '' for none
 * @param string $message the words shown after sending, '' for the default
 * @return string
 */
function ws_assist_fn_on_submit($name, $notify, $message)
{
    $parts = array(lang(array('string' => 'the record goes into the form “{var:1}”', 'vars' => (string) $name)));
    $parts[] = (trim((string) $notify) === '') ? lang('no e-mail is sent') : lang(array('string' => 'an e-mail goes to {var:1}', 'vars' => trim((string) $notify)));

    if (trim((string) $message) !== '') {
        $parts[] = lang(array('string' => 'the visitor reads “{var:1}”', 'vars' => trim((string) $message)));
    }

    return implode('; ', $parts) . ((trim((string) $message) === '') ? '.' : '');
}

/**
 * The arguments of propose_form as propose_change calls of the kind, a
 * field each (the fields' list whole), in order. An error for the
 * assistant when the name or a field is wrong. Pure.
 *
 * @param array $args name, fields [{label, type, required, choices}],
 *                    on_submit {message, notify_email}, reason, rule
 * @return array[]|array list of propose_change arguments, or error
 */
function ws_assist_fn_tool_args($args)
{
    $name = trim((string) preg_replace('/\s+/u', ' ', is_scalar($args['name'] ?? null) ? (string) $args['name'] : ''));

    if ($name === '') {
        return array('error' => 'name: give the form a name.');
    }

    if (mb_strlen($name) > 100) {
        return array('error' => 'name: a form name is at most 100 characters.');
    }

    $fields = ws_assist_fn_fields($args['fields'] ?? null);

    if (is_string($fields)) {
        return array('error' => $fields);
    }

    $submit = is_array($args['on_submit'] ?? null) ? $args['on_submit'] : array();
    $values = array('name' => $name, 'fields' => $fields);

    foreach (array('message', 'notify_email') as $key) {
        $value = is_scalar($submit[$key] ?? null) ? trim((string) $submit[$key]) : '';

        // The message is shown on the site as markup (custom_form.php).
        if (($key === 'message') && preg_match('/[<>]/', $value)) {
            return array('error' => 'on_submit.message: the message cannot hold < or >.');
        }

        if ($value !== '') {
            $values[$key] = $value;
        }
    }

    $out = array();

    // The rule followed is logged once, with the first field.
    foreach ($values as $field => $value) {
        $out[] = array('type' => 'form_new', 'action' => 'create', 'id' => 0, 'field' => $field, 'value' => $value,
            'reason' => (string) ($args['reason'] ?? ''), 'rule' => empty($out) ? (string) ($args['rule'] ?? '') : '');
    }

    return $out;
}

/**
 * Why a new form's page is not taken back, '' when it may be: it holds a
 * form of its own and nobody has sent it yet. Pure but for the words.
 *
 * @param array $record ws_change_record() with ws_assist_fn_record_of()
 * @return string
 */
function ws_assist_fn_delete_refusal($record)
{
    if (empty($record['__fn_page_form'])) {
        return lang('This page holds no form of its own.');
    }

    return ((int) ($record['__fn_records'] ?? 0) > 0) ? lang('This form has records, so it is not deleted from here.') : '';
}

/**
 * The design a new form's page joins: the one the "New form" chooser
 * offers first (pg_designer_design_targets()), 0 on a site with no visual
 * design.
 *
 * @return int
 */
function ws_assist_fn_design()
{
    if (!function_exists('pg_designer_design_targets')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
    }

    return (int) (pg_designer_design_targets(0)['default'] ?? 0);
}

/**
 * A page read as a new form's record: its form's name, fields, message and
 * address told, whether it holds a form and how many records it has.
 *
 * @param string $type
 * @param array  $row  the page row
 * @return array
 */
function ws_assist_fn_record_of($type, $row)
{
    if ($type !== 'form_new') {
        return $row;
    }

    ws_assist_fn_load();
    $form = db_item("SELECT form_name, confirmation_message, administrator_email_to_email_address FROM custom_form_pages WHERE page_id = '" . (int) $row['id'] . "' LIMIT 1");

    $fields = is_array($form) ? pg_cf_load_page_fields((int) $row['id']) : array();

    // Loaded with what they ask of a visitor alone: what a field is, a number
    // box, is told by the stored rules.
    if ($fields && pg_schema_has('form_fields', 'rules')) {
        $rules = array_column((array) db_items("SELECT id, rules FROM form_fields WHERE page_id = '" . (int) $row['id'] . "'"), 'rules', 'id');

        foreach ($fields as $i => $field) {
            $fields[$i]['rules'] = (string) ($rules[$field['id']] ?? '');
        }
    }

    $row['__fn_page_form'] = is_array($form);
    $row['__fn_name'] = is_array($form) ? (string) $form['form_name'] : '';
    $row['__fn_fields'] = ws_assist_fn_read_fields($fields);
    $row['__fn_message'] = is_array($form) ? trim(str_replace("\r\n", "\n", (string) $form['confirmation_message'])) : '';
    $row['__fn_notify'] = is_array($form) ? trim((string) $form['administrator_email_to_email_address']) : '';
    $row['__fn_records'] = (int) db_value("SELECT COUNT(*) FROM forms WHERE page_id = '" . (int) $row['id'] . "'");

    return $row;
}

/**
 * Who may make or take back a new form: a full designer (administrator or
 * designer), as for a page's words; a made page's folder must be theirs to
 * edit. Null for another kind.
 *
 * @param array  $viewer
 * @param string $type
 * @param int    $record_id
 * @return bool|null
 */
function ws_assist_fn_allowed($viewer, $type, $record_id)
{
    if ($type !== 'form_new') {
        return null;
    }

    if (!function_exists('pg_designer_is_full')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');
    }

    if (!pg_designer_is_full($viewer)) {
        return false;
    }

    if ((int) $record_id <= 0) {
        return true;
    }

    $folder = db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $record_id . "'");

    return ($folder !== null) && ($folder !== false) && pg_folder_edit_access($folder, $viewer['id'], $viewer['role']);
}

/**
 * Why a new form cannot be made or taken back, '' when it can: a new one
 * has fields, a message without markup, a name no other form holds and a
 * design to stand in.
 *
 * @param string     $action create or delete
 * @param array|null $record
 * @param array      $values field => value
 * @return string
 */
function ws_assist_fn_check($action, $record, $values)
{
    if ($action === 'delete') {
        return ws_assist_fn_delete_refusal((array) $record);
    }

    if (empty($values['fields'])) {
        return lang(array('string' => '{var:1} is required', 'vars' => array('fields')));
    }

    // The form shows its message as markup: words only, as in a label.
    if (preg_match('/[<>]/', (string) ($values['message'] ?? ''))) {
        return lang('The message after sending cannot hold < or >.');
    }

    $name = trim((string) ($values['name'] ?? ''));

    if (($name !== '') && db_value("SELECT page_id FROM custom_form_pages WHERE form_name = '" . e($name) . "' LIMIT 1")) {
        return lang(array('string' => 'A form named “{var:1}” is there already.', 'vars' => $name));
    }

    return (ws_assist_fn_design() > 0) ? '' : lang('This site has no visual design to make the form\'s page in.');
}

/**
 * Makes a new form, or takes one back. Made: a draft page of the design
 * the "New form" chooser offers, named after the form, holding one Custom
 * Form block whose design elements are the fields; the design save
 * (pg_designer_save_page()) writes the page and the form editor's sync
 * (pg_cf_reconcile_page_form()) the form, as "New collection with pages"
 * makes a collection. Taken back: the page goes to the Recycle Bin as a
 * deleted page does (pg_recycle_page()), while nobody has sent the form.
 *
 * @param array      $viewer
 * @param string     $action create or delete
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id (the page), binned
 */
function ws_change_write_form_new($viewer, $action, $record, $values)
{
    $fail = function ($error) use ($record) {
        return array('ok' => false, 'error' => $error, 'id' => is_array($record) ? (int) $record['id'] : 0);
    };

    if ($action === 'delete') {
        $refusal = ws_assist_fn_delete_refusal((array) $record);

        if (($refusal === '') && !ws_change_recycle_ready()) {
            $refusal = lang('This site has no Recycle Bin, so a page is not deleted from here.');
        }

        $binned = ($refusal === '') ? pg_recycle_page((int) $record['id'], $viewer) : array('status' => 'error', 'message' => $refusal);

        return ($binned['status'] === 'binned') ? array('ok' => true, 'error' => '', 'id' => (int) $record['id'], 'binned' => true) : $fail((string) $binned['message']);
    }

    ws_assist_fn_load();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/collection_pages.php');
    $style_id = ws_assist_fn_design();
    $name = trim((string) ($values['name'] ?? ''));

    if ($style_id <= 0) {
        return $fail(lang('This site has no visual design to make the form\'s page in.'));
    }

    // Another page or address holding the name moves it on to the next free one.
    $address = ws_assist_fn_address($name);

    for ($n = 2; pg_coll_pages_taken(array($address)) && ($n < 50); $n++) {
        $address = ws_assist_fn_address($name) . '-' . $n;
    }

    $tree = ws_assist_fn_tree((array) ($values['fields'] ?? array()), lang('Submit'));
    $sname = _sc_unique_name($address . '-custom-form-widget');
    $now = time();
    db("INSERT INTO shared_components (name, description, tree_json, system_region_config, category, created_by, created_at, updated_at)
        VALUES ('" . e($sname) . "', '', '" . e(pg_designer_tree_encode($tree)) . "', '" . e(json_encode(array('regionType' => 'custom_form', 'form_source' => 'page'))) . "', '', '" . (int) $viewer['id'] . "', '$now', '$now')");
    $sid = (int) mysqli_insert_id(db::$con);

    if ($sid <= 0) {
        return $fail(lang('The operation failed.'));
    }

    // The save's Site Log line names who made the page; a job applying at
    // once runs with no one signed in, so the applying person lends a name.
    if (!isset($_SESSION) || !is_array($_SESSION)) {
        $_SESSION = array();
    }

    $lent = !isset($_SESSION['sessionusername']);

    if ($lent) {
        $_SESSION['sessionusername'] = ws_account_username($viewer['id']);
    }

    // The design's own header and footer go round the form.
    $page_tree = pg_coll_pages_framed_tree(pg_design_frame($style_id), 'collection', $sid, $sname, '', $tree);
    $saved = pg_designer_save_page($style_id, pg_coll_pages_page_fields($address, $name, 0, $page_tree, true), $viewer);

    if (empty($saved['ok']) || ((int) $saved['page_id'] <= 0)) {
        if ($lent) {
            unset($_SESSION['sessionusername']);
        }

        db("DELETE FROM shared_components WHERE id = '$sid' LIMIT 1");

        return $fail(trim(implode(' ', (array) ($saved['errors'] ?? array()))) ?: lang('The operation failed.'));
    }

    $page_id = (int) $saved['page_id'];

    if (function_exists('pg_audit_record')) {
        pg_audit_record('create', 'shared_components', $sid);
    }

    $settings = array('form_name' => $name);

    if (trim((string) ($values['message'] ?? '')) !== '') {
        $settings['confirmation_message'] = (string) $values['message'];
    }

    if (trim((string) ($values['notify_email'] ?? '')) !== '') {
        $settings['notify_email'] = (string) $values['notify_email'];
    }

    pg_cf_reconcile_page_form($page_id, (int) $viewer['id'], $settings);
    pg_announce('page.created', array('id' => $page_id, 'name' => (string) $saved['page_name']));
    ws_change_log(lang(array('string' => 'Form ({var:1}) was made as a draft page in the Workspace, on an assistant\'s proposal.', 'vars' => $name)));

    if ($lent) {
        unset($_SESSION['sessionusername']);
    }

    return array('ok' => true, 'error' => '', 'id' => $page_id);
}

/**
 * propose_form for a job: one new form (assist_jobs.php), offered while the
 * job may propose the kind. Its form is checked here, then each of its
 * fields goes as propose_change of the kind.
 *
 * @param array $changes type => actions the job may propose
 * @return array|null the tool, in the chat API's function format
 */
function ws_assist_fn_tool($changes)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_everyday_words.php');
    if (!in_array('create', (array) ($changes['form_new'] ?? array()), true)) {
        return null;
    }

    return array('type' => 'function', 'function' => array(
        'name'        => 'propose_form',
        'description' => 'Propose a new form: its name, its fields and what happens when a visitor sends it. A person approves it, and it is made as a draft page holding the form; or the job makes it at once where its permissions allow. Field types: ' . implode(', ', ws_assist_fn_types()) . '. A number box is for a number that is added up or compared (people, pieces); a phone or a postcode is a text box.',
        'parameters'  => array('type' => 'object', 'properties' => (object) array(
            'name'      => array('type' => 'string', 'description' => 'The form\'s name, no other form\'s.'),
            'fields'    => array('type' => 'array', 'description' => 'Up to ' . WS_ASSIST_FN_FIELDS_MAX . ' fields, in order.', 'items' => array('type' => 'object', 'properties' => (object) array(
                'label'    => array('type' => 'string'),
                'type'     => array('type' => 'string', 'enum' => ws_assist_fn_types()),
                'required' => array('type' => 'boolean'),
                'choices'  => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'For a pick list, radio button or check box.'),
                'not_before' => pg_cf_not_before_tool_property(),
            ), 'required' => array('label', 'type'))),
            'on_submit' => array('type' => 'object', 'properties' => (object) array(
                'message'      => array('type' => 'string', 'description' => 'What the visitor reads after sending.'),
                'notify_email' => array('type' => 'string', 'description' => 'An address told of each record; none sends no e-mail.'),
            )),
            'reason'    => array('type' => 'string', 'description' => ws_ai_reason_told()),
            'rule'      => array('type' => 'string', 'description' => 'Title of the memory entry whose rule this follows.'),
        ), 'required' => array('name', 'fields')),
    ));
}

/**
 * Runs propose_form: the form checked, then each field proposed as
 * propose_change of the kind through the job's own runner, so the gate,
 * the limit and the log are the job's.
 *
 * @param array $row   the request
 * @param array $state the conversation, by reference
 * @param array $args
 * @return array what the assistant is told
 */
function ws_assist_fn_tool_run($row, &$state, $args)
{
    $calls = ws_assist_fn_tool_args((array) $args);

    if (isset($calls['error'])) {
        return array('error' => $calls['error']);
    }

    if (ws_assist_fn_design() <= 0) {
        return array('error' => 'This site has no visual design, so no form can be made. Say so in the answer.');
    }

    $taken = ws_assist_fn_check('create', null, array('name' => $calls[0]['value'], 'fields' => array(1)));

    if ($taken !== '') {
        return array('error' => $taken);
    }

    // A turn of a list works on its record in hand; the new form is the
    // turn's own while it is proposed.
    $record = $state['record'] ?? null;
    $earlier = $state;
    $out = null;

    foreach ($calls as $call) {
        if ($record !== null) {
            $state['record'] = 'form_new:0';
        }

        $out = ws_assist_tool_run($row, $state, 'propose_change', $call);

        if ($record !== null) {
            $state['record'] = $record;
        }

        if (!empty($out['error'])) {
            ws_assist_proposed_back($state, $earlier);

            return $out;
        }
    }

    return $out;
}

/**
 * A field type as the drawer names it. Pure but for the words.
 *
 * @param string $type
 * @return string
 */
function ws_assist_fn_type_label($type)
{
    $labels = array(
        'text box'      => lang('Short text'),
        'number box'    => lang('Number'),
        'text area'     => lang('Long text'),
        'email address' => lang('E-mail'),
        'radio button'  => lang('Single choice'),
        'pick list'     => lang('Pick list'),
        'check box'     => lang('Check box'),
        'date'          => lang('Date'),
        'date and time' => lang('Date and time'),
        'time'          => lang('Time'),
    );

    return $labels[(string) $type] ?? (string) $type;
}

/**
 * The drawer of a new form, in place of the side by side one: the form's
 * name, "New form · N fields · not made yet" and the pill "New"; the
 * fields to make, a row each (label, its choices under it, type,
 * required); "Why:", "On submit:", where it looked and the rule; the foot
 * "Approve and make", "Edit" (the name, the message and the address the
 * proposal gives), "Dismiss" and, once made, "Open the page". Pure but for
 * the words.
 *
 * @param array  $data   ws_assist_diff_data()
 * @param array  $change ws_ai_changes (record_id, status, fields)
 * @param string $url    the made page in the editor, '' before
 * @return array head, body, foot (markup)
 */
function ws_assist_fn_diff_html($data, $change, $url)
{
    $values = array();

    foreach ((array) json_decode((string) $change['fields'], true) as $item) {
        $values[(string) ($item['name'] ?? '')] = $item['to'] ?? '';
    }

    $fields = array_filter((array) ($values['fields'] ?? array()), 'is_array');
    $name = trim((string) ($values['name'] ?? ''));
    // Undone, the page is in the Recycle Bin: no draft to open.
    $made = ((int) $change['record_id'] > 0) && ((string) $change['status'] === 'applied');
    $count = (count($fields) === 1) ? lang('1 field') : lang(array('string' => '{var:1} fields', 'vars' => count($fields)));
    $state = $made ? lang('made as a draft') : (((string) $change['status'] === 'pending') ? lang('not made yet') : ws_assist_diff_status_text((string) $change['status']));
    $edit = !empty($data['may_edit']);
    $box = function ($field, $label, $value, $long) use ($edit) {
        $named = ' aria-label="' . h(lang(array('string' => 'New value of {var:1}', 'vars' => $label))) . '" hidden';

        if (!$edit) {
            return '';
        }

        return $long ? '<textarea class="pg-input ws-diff-input" rows="3"' . $named . '>' . h($value) . '</textarea>'
            : '<input type="text" class="pg-input ws-diff-input" value="' . h($value) . '"' . $named . '>';
    };

    $head = '<div class="ws-diff-head">'
        . '<span class="pg-icon-tile pg-tone-violet" aria-hidden="true"><i class="bi bi-ui-checks"></i></span>'
        . '<div class="ws-diff-head-text ws-diff-pane" data-field="name"><h5 class="drawer-title ws-diff-title" title="' . h($name) . '" data-ws-diff-shown>' . h(($name !== '') ? $name : lang('New form')) . '</h5>'
        . $box('name', lang('Form name'), $name, false)
        . '<p class="pg-text-meta ws-diff-meta">' . h(lang('New form') . ' · ' . $count . ' · ' . $state) . '</p></div>'
        . '<div class="ws-diff-head-side"><span class="pg-pill pg-tone-violet">' . h(lang('New')) . '</span></div></div>';

    if (!empty($data['hidden'])) {
        $body = '<p class="pg-text-2 ws-diff-empty">' . h(lang('You may not read this record, so the values are not shown.')) . '</p>';
    } else {
        $rows = '';

        foreach ($fields as $field) {
            $choices = implode(' · ', array_map('strval', (array) ($field['choices'] ?? array())));

            if (is_array($field['not_before'] ?? null)) {
                $other = (string) ($field['not_before']['field'] ?? '');
                $labels = array_column($fields, 'label', 'name');
                $choices = lang('Not before this field') . ': ' . ($labels[$other] ?? $other)
                    . (!empty($field['not_before']['same_day']) ? ' · ' . lang('The same day is allowed') : '');
            }

            $rows .= '<tr class="ws-fn-row"><td>' . h((string) ($field['label'] ?? '')) . (($choices !== '') ? '<span class="pg-text-meta ws-fn-choices">' . h($choices) . '</span>' : '') . '</td>'
                . '<td class="ws-fn-type">' . h(ws_assist_fn_type_label((string) ($field['type'] ?? ''))) . '</td>'
                . '<td class="ws-fn-required">' . (!empty($field['required']) ? '<i class="bi bi-check2" role="img" aria-label="' . h(lang('Mandatory')) . '"></i>' : '') . '</td></tr>';
        }

        $body = '<div class="ws-fn-fields"><h6 class="pg-field-label">' . h(lang('Fields to make')) . '</h6>'
            . '<table class="ws-fn-table"><thead><tr><th scope="col">' . h(lang('Field')) . '</th><th scope="col" class="ws-fn-type">' . h(lang('Type')) . '</th><th scope="col" class="ws-fn-required">' . h(lang('Mandatory')) . '</th></tr></thead>'
            . '<tbody>' . $rows . '</tbody></table></div>';

        $notes = '';
        $lines = array(
            array(lang('Why:'), (string) $data['reason']),
            array(lang('On submit:'), ws_assist_fn_on_submit($name, (string) ($values['notify_email'] ?? ''), (string) ($values['message'] ?? ''))),
            array(lang('Where it looked:'), implode(' · ', (array) $data['looked'])),
            array(lang('Rule followed:'), ((string) $data['rule'] !== '') ? '"' . $data['rule'] . '"' : ''),
        );

        foreach ($lines as $line) {
            if (trim($line[1]) !== '') {
                $notes .= '<p class="ws-diff-note"><strong>' . h($line[0]) . '</strong> ' . h($line[1]) . '</p>';
            }
        }

        // The message and the address are typed again under the notes.
        foreach (array('message' => array(lang('Message after sending'), true), 'notify_email' => array(lang('E-mail to notify'), false)) as $key => $spec) {
            if ($edit && array_key_exists($key, $values)) {
                $notes .= '<div class="ws-diff-pane" data-field="' . h($key) . '"><span data-ws-diff-shown></span>' . $box($key, $spec[0], (string) $values[$key], $spec[1]) . '</div>';
            }
        }

        foreach (array('warning', 'approvals') as $key) {
            $notes .= ((string) $data[$key] !== '') ? '<p class="pg-text-meta ws-diff-note">' . h($data[$key]) . '</p>' : '';
        }

        $body .= '<div class="ws-diff-notes">' . $notes . '</div>';
    }

    $foot = '';

    if (!empty($data['may_apply'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');
        $foot .= '<button type="button" class="pg-button pg-button-fill" data-ws-diff="apply"' . ws_change_asks_attribute($data['asks'] ?? '') . '><i class="bi bi-check2" aria-hidden="true"></i>' . h(lang('Approve and make')) . '</button>';
    }

    if ($edit) {
        $foot .= '<button type="button" class="pg-button pg-button-quiet" data-ws-diff="edit"><i class="bi bi-pencil" aria-hidden="true"></i>' . h(lang('Edit')) . '</button>'
            . '<button type="button" class="pg-button pg-button-fill" data-ws-diff="save" hidden>' . h(lang('Save')) . '</button>'
            . '<button type="button" class="pg-button pg-button-quiet" data-ws-diff="cancel" hidden>' . h(lang('Cancel')) . '</button>';
    }

    $foot .= ws_assist_diff_correct_html($data);

    if (empty($data['may_apply']) && ((string) $change['status'] !== 'pending') && !$made) {
        $foot .= '<span class="pg-text-meta">' . h(ws_assist_diff_status_text((string) $change['status'])) . '</span>';
    }

    $foot .= '<span class="flex-grow-1"></span>';

    if (!empty($data['may_dismiss'])) {
        $foot .= '<button type="button" class="pg-button pg-button-ghost" data-ws-diff="dismiss">' . h(lang('Dismiss')) . '</button>';
    }

    if ($made && ($url !== '')) {
        $foot .= '<a class="pg-button pg-button-ghost" href="' . h($url) . '" target="_blank" rel="noopener" data-ws-diff="open">' . h((string) $data['open']) . '</a>';
    }

    return array('head' => $head, 'body' => $body, 'foot' => $foot);
}

/**
 * The drawer of a proposal when it is a new form (ws_assist_diff()), null
 * for any other.
 *
 * @param array $data ws_assist_diff_data()
 * @return array|null head, body, foot
 */
function ws_assist_fn_diff($data)
{
    $change = db_item("SELECT record_type, record_id, status, fields FROM ws_ai_changes WHERE id = '" . (int) $data['change_id'] . "' LIMIT 1");

    if (!is_array($change) || ((string) $change['record_type'] !== 'form_new')) {
        return null;
    }

    if (!function_exists('pg_page_edit_url')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
    }

    $page = ((int) $change['record_id'] > 0) ? pg_page_edit_row((int) $change['record_id']) : false;
    $url = is_array($page) ? OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_page_edit_url($page) : '';

    return ws_assist_fn_diff_html($data, $change, $url);
}
