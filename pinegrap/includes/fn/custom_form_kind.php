<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: the kind of a designed form field
// (form_fields.rules `kind`).
//
// A field's control decides its form_fields.type; a kind says what the
// control stands for when the markup alone cannot: a "Star rating" is a
// radio group whose options are the numbers 1 to N. The kind is a key of
// form_fields.rules, so no column or type value is added, and a field
// without one is exactly what its control says.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The shapes a rating is drawn in; the first is the default.
function pg_cf_rating_shapes()
{
    return array('star', 'heart', 'number');
}

/**
 * A field's `kind` rule in its one shape, or null when it is not a known
 * kind or does not fit the field's type.
 *
 * rating: array('is' => 'rating', 'count' => 3..10 (default 5),
 *               'shape' => star|heart|number (default star)), on a radio
 *         group only.
 *
 * @param mixed  $kind the stored or posted `kind` value
 * @param string $type form_fields.type; '' when not known
 * @return array|null
 */
function pg_cf_kind_clean($kind, $type = '')
{
    if (!is_array($kind) || !isset($kind['is']) || !is_string($kind['is'])) return null;

    if ($kind['is'] === 'rating') {
        if ($type !== '' && $type !== 'radio button') return null;
        $count = (isset($kind['count']) && is_numeric($kind['count'])) ? (int)$kind['count'] : 5;
        $count = max(3, min(10, $count));
        $shapes = pg_cf_rating_shapes();
        $shape = (isset($kind['shape']) && is_string($kind['shape']) && in_array($kind['shape'], $shapes, true))
            ? $kind['shape'] : $shapes[0];
        return array('is' => 'rating', 'count' => $count, 'shape' => $shape);
    }
    return null;
}

/**
 * What a form field is: its cleaned `kind` rule, or, for a field without
 * one, array('is' => <form_fields.type>) — what its control says.
 *
 * @param array $field a form_fields row (or a derived control) with `type`
 *                     and `rules` (JSON text or an array)
 * @return array always with `is`
 */
function pg_cf_field_kind($field)
{
    $type  = (is_array($field) && isset($field['type']) && is_scalar($field['type'])) ? (string)$field['type'] : '';
    $rules = (is_array($field) && isset($field['rules'])) ? $field['rules'] : array();
    if (is_string($rules)) {
        $rules = (trim($rules) === '') ? array() : json_decode($rules, true);
    }
    if (is_array($rules) && isset($rules['kind'])) {
        $kind = pg_cf_kind_clean($rules['kind'], $type);
        if ($kind !== null) return $kind;
    }
    return array('is' => $type);
}

// The options of a rating of $count: the numbers 1 to $count as text.
function pg_cf_rating_options($count)
{
    $count = max(3, min(10, (int)$count));
    $out = array();
    for ($i = 1; $i <= $count; $i++) {
        $out[] = (string)$i;
    }
    return $out;
}

/**
 * A stored answer as plain text for Submitted Forms, the export, the mails
 * and the API: a rating's number as "4 / 5"; any other answer, and a
 * rating's answer that is not one of its numbers, unchanged.
 *
 * @param array  $field a form_fields row (see pg_cf_field_kind())
 * @param string $value the stored answer
 * @return string
 */
function pg_cf_kind_answer_text($field, $value)
{
    $value = is_scalar($value) ? (string)$value : '';
    $kind = pg_cf_field_kind($field);
    if ($kind['is'] === 'rating' && preg_match('/^[1-9][0-9]?$/', trim($value))
        && (int)trim($value) <= $kind['count']) {
        return (int)trim($value) . ' / ' . $kind['count'];
    }
    return $value;
}
