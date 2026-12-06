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
 * The field types a job may give a new form: those the form editor offers
 * (pg_cf_field_types()) but the information block, which asks nothing, and
 * the file upload, whose folder is chosen on the field's own screen. Pure.
 *
 * @return string[]
 */
function ws_assist_fn_types()
{
    return array_values(array_diff(pg_cf_field_types(), array('information', 'file upload')));
}

/**
 * The fields a job proposes for a new form, checked and kept as the form
 * editor saves them: label, name (the label as a field name may hold it,
 * pg_cf_clean_field_name(), unique as the editor compares names), type,
 * required and the choices of a pick list, radio button or check box.
 * The sentence for the assistant, naming fields[N], when one is wrong. Pure.
 *
 * @param mixed $list [{label, type, required, choices}]
 * @return array|string
 */
function ws_assist_fn_fields($list)
{
    if (!is_array($list) || empty($list)) {
        return 'fields: give at least one field.';
    }

    if (count($list) > WS_ASSIST_FN_FIELDS_MAX) {
        return 'fields: at most ' . WS_ASSIST_FN_FIELDS_MAX . ' fields in one form.';
    }

    $types = ws_assist_fn_types();
    $out = array();
    $names = array();

    foreach (array_values($list) as $n => $field) {
        $at = 'fields[' . $n . ']: ';
        $field = is_array($field) ? $field : array();
        $label = is_scalar($field['label'] ?? null) ? trim(preg_replace('/\s+/u', ' ', (string) $field['label'])) : '';
        $type = is_scalar($field['type'] ?? null) ? strtolower(trim((string) $field['type'])) : '';

        if ($label === '') {
            return $at . 'give the field a label.';
        }

        if (mb_strlen($label) > 255) {
            return $at . 'a label is at most 255 characters.';
        }

        if (!in_array($type, $types, true)) {
            return $at . '"' . $type . '" is not a field type. Use one of: ' . implode(', ', $types) . '.';
        }

        $name = pg_cf_clean_field_name($label);
        $key = mb_strtolower(ws_assist_fn_fold($name), 'UTF-8');

        if (($name === '') || isset($names[$key])) {
            return ($name === '') ? $at . 'give the field a label with letters in it.'
                : $at . '"' . $label . '" is the label of fields[' . $names[$key] . '] already.';
        }

        $names[$key] = $n;
        $choices = array();

        foreach ((is_array($field['choices'] ?? null) ? $field['choices'] : array()) as $choice) {
            $choice = is_scalar($choice) ? trim(preg_replace('/\s+/u', ' ', (string) $choice)) : '';

            if ($choice === '') {
                continue;
            }

            if (mb_strlen($choice) > 255) {
                return $at . 'a choice is at most 255 characters.';
            }

            if (!in_array($choice, $choices, true)) {
                $choices[] = $choice;
            }
        }

        if (pg_cf_type_has_options($type) && empty($choices)) {
            return $at . 'a "' . $type . '" field needs its choices.';
        }

        if (!pg_cf_type_has_options($type) && !empty($choices)) {
            return $at . 'a "' . $type . '" field takes no choices.';
        }

        if (count($choices) > WS_ASSIST_FN_CHOICES_MAX) {
            return $at . 'at most ' . WS_ASSIST_FN_CHOICES_MAX . ' choices.';
        }

        $required = $field['required'] ?? false;

        $out[] = array(
            'label'    => $label,
            'name'     => $name,
            'type'     => $type,
            'required' => ($required === true) || in_array($required, array(1, '1', 'true', 'yes'), true),
            'choices'  => $choices,
        );
    }

    return $out;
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
