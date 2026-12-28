<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A form field's contact binding (form_fields.contact_field) as a save takes
 * it: one of pg_cf_contact_fields(), and the words for one that is not.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * Whether a save may write $value as a field's contact binding: none, one of
 * the list, or the one the field already has, so a stored binding that left
 * the list holds up no other change.
 *
 * @param mixed      $value
 * @param string     $stored the field's stored binding, '' for a new field
 * @param array|null $list   pg_cf_contact_fields(), read when not given
 * @return bool
 */
function pg_cf_contact_field_takes($value, $stored = '', $list = null)
{
    if (!is_string($value)) return $value === null;
    if ($value === '' || $value === (string)$stored) return true;
    if ($list === null) $list = pg_cf_contact_fields();
    return isset($list[$value]);
}

/**
 * The binding a design's save writes for one field. One that may not be
 * written leaves the stored one, and the field is named to the person saving
 * (pg_cf_contact_field_refused_text()).
 *
 * @param array  $field  the field a control draws (label, name, contact_field)
 * @param string $stored the field's stored binding, '' for a new field
 * @param array  $list   pg_cf_contact_fields()
 * @return string
 */
function pg_cf_contact_field_save_value($field, $stored, $list)
{
    $value = isset($field['contact_field']) ? $field['contact_field'] : '';
    if (pg_cf_contact_field_takes($value, $stored, $list)) return (string)$value;
    pg_cf_contact_field_refused((string)(isset($field['label']) && (string)$field['label'] !== '' ? $field['label'] : (isset($field['name']) ? $field['name'] : '')));
    return (string)$stored;
}

/**
 * The fields whose contact binding this request's saves refused. A label adds
 * one; without one the list is returned and emptied.
 *
 * @param string|null $label
 * @return string[]
 */
function pg_cf_contact_field_refused($label = null)
{
    static $labels = array();
    if ($label !== null) {
        $labels[$label] = $label;
        return array();
    }
    $refused = array_values($labels);
    $labels = array();
    return $refused;
}

/**
 * What a save says of the contact bindings it refused, '' for none. Plain
 * text; the list is emptied.
 *
 * @return string
 */
function pg_cf_contact_field_refused_text()
{
    $refused = pg_cf_contact_field_refused();
    return $refused ? lang(array(
        'string' => 'The contact binding of {var:1} was not saved, because it is not one of the list. What was set before stays; choose a binding from the list.',
        'vars'   => array(strip_tags(implode(', ', $refused))),
    )) : '';
}
