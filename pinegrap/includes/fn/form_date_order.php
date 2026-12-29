<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: the visitor rule "Not before this field" of a
// designed form's date field (form_fields.rules `not_before`).
//
// The rule names another date field of the same form, by its name as the
// form's other rules do (pg_cf_rule_other_field()), so a copy of the form
// points at the copy's own field. pg_cf_not_before_of() alone says which
// field a rule is held to; the design save, the site's checks, the drawn
// control and the API all ask it.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The field types the rule stands on and may name. A time alone is no day.
function pg_cf_not_before_types()
{
    return array('date', 'date and time');
}

/**
 * A `not_before` rule in its one shape: array('field' => <other date field's
 * name>, 'same_day' => bool), the same day allowed unless it says no; null
 * without a field. Pure.
 *
 * @param mixed  $rule
 * @param string $type form_fields.type; '' when not known
 * @return array|null
 */
function pg_cf_not_before_clean($rule, $type = '')
{
    if (!is_array($rule) || (($type !== '') && !in_array($type, pg_cf_not_before_types(), true))) return null;
    $field = pg_cf_clean_field_name((isset($rule['field']) && is_scalar($rule['field'])) ? (string)$rule['field'] : '');
    if ($field === '') return null;
    $same = array_key_exists('same_day', $rule) ? $rule['same_day'] : true;
    return array('field' => $field, 'same_day' => !in_array($same, array(false, 0, '0', '', 'false', 'no'), true));
}

/**
 * The field a field's `not_before` rule names, among the form's rows, when
 * that field can answer it: another date field of the form that visitors
 * fill in. Null otherwise. Pure.
 *
 * @param array $field  form_fields row: name, type, rules
 * @param array $fields the form's rows: name, type, office_use_only
 * @return array|null
 */
function pg_cf_not_before_named($field, $fields)
{
    $rules = pg_cf_rules_clean(isset($field['rules']) ? $field['rules'] : '', isset($field['type']) ? (string)$field['type'] : '');
    $other = isset($rules['not_before']) ? pg_cf_rule_other_field($rules, $fields, 'not_before') : null;
    if ($other === null || !in_array((string)$other['type'], pg_cf_not_before_types(), true) || !empty($other['office_use_only'])
        || pg_cf_rule_key($other['name']) === pg_cf_rule_key($field['name'])) {
        return null;
    }
    return $other;
}

/**
 * The field a field's `not_before` rule is held to, null when the rule asks
 * nothing: it has none, the field it names is gone, is no date field any
 * more or is the staff's own (pg_cf_not_before_named()), or the rules go
 * round in a circle and this field is the circle's first in the form. Two
 * dates naming each other could never both be right, so the rule on the
 * later question stands. Pure.
 *
 * @param array $field  form_fields row: name, type, rules
 * @param array $fields the form's rows in form order
 * @return array|null
 */
function pg_cf_not_before_of($field, $fields)
{
    $other = pg_cf_not_before_named($field, $fields);
    if ($other === null) return null;

    $own    = pg_cf_rule_key($field['name']);
    $circle = array($own => true);
    for ($at = $other; $at !== null; $at = pg_cf_not_before_named($at, $fields)) {
        $key = pg_cf_rule_key($at['name']);
        if ($key === $own) {
            foreach ((array)$fields as $row) {
                $k = pg_cf_rule_key(isset($row['name']) ? $row['name'] : '');
                if (isset($circle[$k])) return ($k === $own) ? null : $other;
            }
        }
        // A circle further on, without this field.
        if (isset($circle[$key])) break;
        $circle[$key] = true;
    }
    return $other;
}

/**
 * A form's fields as the design save writes them, without the `not_before`
 * rules that ask nothing (pg_cf_not_before_of()): a deleted field takes the
 * rule off the ones that named it. The design keeps the rule, and the Form
 * Field panel says why it is off. Pure.
 *
 * @param array $controls   _pg_cf_controls() in the making, in form order
 * @param array $not_a_day  keys of $controls whose box holds a month or a
 *                          week, stored as a date
 * @return array
 */
function pg_cf_not_before_settle($controls, $not_a_day = array())
{
    $rows = $controls;
    foreach ($not_a_day as $key) $rows[$key]['type'] = 'month';
    foreach ($controls as $key => $control) {
        if (isset($control['rules']['not_before']) && pg_cf_not_before_of($rows[$key], $rows) === null) {
            unset($controls[$key]['rules']['not_before']);
        }
    }
    return $controls;
}

/**
 * A date field's answer as the rule compares it: 'Y-m-d', with ' H:i' for a
 * date and time; '' for none, or for text that is no date (the type check's
 * business). Read in the site's own day and month order, as the answer is
 * stored.
 *
 * @param mixed  $value
 * @param string $type
 * @return string
 */
function pg_cf_not_before_day($value, $type)
{
    if (!is_scalar($value) || trim((string)$value) === '') return '';
    if ($type === 'date and time') {
        $time = validate_date_and_time($value) ? prepare_form_data_for_input($value, 'date and time') : '';
        return preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})/', (string)$time, $m) ? $m[1] . ' ' . $m[2] : '';
    }
    return pg_date_input_iso($value);
}

/**
 * Whether a date breaks the rule beside the date it may not come before.
 * Two dates with a time are compared whole, so "the same day" is the same
 * moment there; else the days alone. Nothing to compare breaks nothing.
 * Pure.
 *
 * @param array  $rule   pg_cf_not_before_clean()
 * @param string $day    pg_cf_not_before_day() of the field
 * @param string $before pg_cf_not_before_day() of the field it names
 * @return bool
 */
function pg_cf_not_before_broken($rule, $day, $before)
{
    if ($day === '' || $before === '') return false;
    if (strlen($day) !== strlen($before)) {
        $day    = substr($day, 0, 10);
        $before = substr($before, 0, 10);
    }
    $c = strcmp($day, $before);
    return $rule['same_day'] ? ($c < 0) : ($c <= 0);
}

/**
 * The sentence for a broken rule: the field's own validation message when it
 * has one, else both fields by their labels. As text; $html escapes the
 * form's own words.
 *
 * @param array $field label, validation_message
 * @param array $other label
 * @param array $rule  pg_cf_not_before_clean()
 * @param bool  $html
 * @return string
 */
function pg_cf_not_before_message($field, $other, $rule, $html = true)
{
    $word = function ($text) use ($html) {
        $text = function_exists('pg_tr_label') ? pg_tr_label($text) : (string)$text;
        return $html ? h($text) : $text;
    };
    $own = isset($field['validation_message']) ? trim((string)$field['validation_message']) : '';
    if ($own !== '') return $word($own);
    return lang(array(
        'string' => $rule['same_day'] ? '{var:1} cannot be before {var:2}.' : '{var:1} must be after {var:2}.',
        'vars'   => array($word($field['label']), $word($other['label']))));
}

/**
 * The attributes that carry the rule to the browser
 * (pg_cf_validation_script()), which moves the box's `min` with the other
 * field: that field's id, whether the same day is allowed, and the sentence.
 * Empty when the rule asks nothing.
 *
 * @param array $field  form_fields row
 * @param array $fields the form's rows in form order
 * @return array<string, string>
 */
function pg_cf_not_before_attrs($field, $fields)
{
    $other = pg_cf_not_before_of($field, $fields);
    if ($other === null) return array();
    $rule = pg_cf_rules_clean($field['rules'], (string)$field['type'])['not_before'];
    return array(
        'data-pg-not-before'      => (string)(int)$other['id'],
        'data-pg-not-before-same' => $rule['same_day'] ? '1' : '0',
        'data-pg-not-before-text' => pg_cf_not_before_message($field, $other, $rule, false),
    );
}

/**
 * The fields of a new form with the rule an assistant gives them,
 * {field: the other field's label, same_day}, as the control's `_cf.rules`
 * hold it (`not_before`, cleaned by pg_cf_rules_clean()). A sentence for the
 * assistant, naming fields[N], when one cannot stand. Pure.
 *
 * @param array[] $fields label, name and type (form_fields.type for a date)
 * @param array   $given  index in $fields => what the assistant gave, null for none
 * @return array[]|string
 */
function pg_cf_not_before_given($fields, $given)
{
    $rows = $fields;
    foreach ($given as $n => $rule) {
        if ($rule === null || $rule === '' || $rule === array()) continue;
        $at = 'fields[' . $n . ']: ';
        if (!in_array($fields[$n]['type'], pg_cf_not_before_types(), true)) return $at . 'not_before: ' . lang('only a date field takes "Not before this field".');
        $want = pg_cf_rule_key((is_array($rule) && isset($rule['field']) && is_scalar($rule['field'])) ? $rule['field'] : '');
        $rows[$n]['rules'] = array();
        foreach ($fields as $other) {
            if ($want !== '' && in_array($want, array(pg_cf_rule_key($other['label']), pg_cf_rule_key($other['name'])), true)) {
                $rows[$n]['rules'] = pg_cf_rules_clean(array('not_before' => array('field' => $other['name']) + $rule), $fields[$n]['type']);
                break;
            }
        }
        if (pg_cf_not_before_named($rows[$n], $rows) === null) return $at . 'not_before.field: ' . lang('the label of another date field of this form.');
        $fields[$n]['not_before'] = $rows[$n]['rules']['not_before'];
    }
    foreach ($rows as $n => $row) {
        if (!empty($row['rules']) && pg_cf_not_before_of($row, $rows) === null) return 'fields[' . $n . ']: not_before: ' . lang('two dates cannot each come after the other.');
    }
    return $fields;
}

/**
 * What a field asks of a visitor, out of its rules: not what the field is
 * (a rating, an "Other" option) nor the names its options had. Pure.
 *
 * @param mixed  $rules form_fields.rules or the control's `_cf.rules`
 * @param string $type  form_fields.type
 * @return array
 */
function pg_cf_visitor_rules($rules, $type)
{
    return array_intersect_key(pg_cf_rules_clean($rules, $type),
        array('min_date' => true, 'not_before' => true, 'required_when' => true, 'shown_when' => true, 'shown_with' => true));
}

// What an assistant reads of the rule, as a property of a form's field.
function pg_cf_not_before_tool_property()
{
    return array('type' => 'object',
        'description' => 'The rule "Not before this field" of a date field: a visitor cannot give a day before the one in another date field of the form (a departure before the arrival, a return before the pick-up). Staff are not held to it.',
        'properties'  => (object)array(
            'field'    => array('type' => 'string', 'description' => 'The label of the other date field.'),
            'same_day' => array('type' => 'boolean', 'description' => '"The same day is allowed", true by default; false asks for a later day, such as a stay of at least one night.'),
        ), 'required' => array('field'));
}
