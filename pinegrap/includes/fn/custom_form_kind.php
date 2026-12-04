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

/**
 * The stylesheet of a rating's row (`.pg-rating`, board N1): 44 px targets;
 * a star or a heart drawn in the warning colour, filled for the chosen one
 * and those before it, outlined for the rest; numbered round buttons
 * (outlined grey, readable on any background) filled the same way. The radios stay in the page (Bootstrap's `.btn-check`), so
 * keyboard, required and sending need no script. The designer's canvas
 * carries the same text in IFRAME_CSS (assets/js/style_designer.src.js).
 *
 * @return string
 */
function pg_cf_rating_css()
{
    return '.pg-rating{display:flex;flex-wrap:wrap;gap:.25rem;clear:left}'
         . '.pg-rating .btn{min-width:44px;min-height:44px;display:inline-flex;align-items:center;justify-content:center}'
         . '.pg-rating[data-pg-rating=number] .btn-check:checked+.btn,.pg-rating[data-pg-rating=number] .btn:has(~.btn-check:checked){color:#000;background-color:var(--bs-warning);border-color:var(--bs-warning)}'
         . '.pg-rating[data-pg-rating=star] .btn,.pg-rating[data-pg-rating=heart] .btn{padding:0;font-size:0;border-color:transparent!important;background:none!important;color:var(--bs-warning)!important}'
         . '.pg-rating[data-pg-rating=star] .btn::before{content:"\\2606";font-size:28px;line-height:1}'
         . '.pg-rating[data-pg-rating=star] .btn-check:checked+.btn::before,.pg-rating[data-pg-rating=star] .btn:has(~.btn-check:checked)::before{content:"\\2605"}'
         . '.pg-rating[data-pg-rating=heart] .btn::before{content:"\\2661";font-size:28px;line-height:1}'
         . '.pg-rating[data-pg-rating=heart] .btn-check:checked+.btn::before,.pg-rating[data-pg-rating=heart] .btn:has(~.btn-check:checked)::before{content:"\\2665"}';
}

/**
 * The rating's stylesheet and its one script, once per page: a second click
 * on the chosen star of a field that is not required clears it. Without the
 * script a rating is still answered and sent.
 *
 * @return string
 */
function pg_cf_rating_assets()
{
    static $emitted = false;
    if ($emitted) return '';
    $emitted = true;
    return '<style>' . pg_cf_rating_css() . '</style>'
         . '<script>document.addEventListener("click",function(e){'
         . 'var l=e.target&&e.target.closest?e.target.closest(".pg-rating>label"):null;if(!l)return;'
         . 'var i=document.getElementById(l.htmlFor);if(!i||!i.checked||i.required)return;'
         . 'e.preventDefault();i.checked=false;i.dispatchEvent(new Event("change",{bubbles:true}));});</script>';
}

/**
 * Draw a rating's row on the site: a node with the class `pg-rating` whose
 * radios belong to a rating field gets `data-pg-rating` = the kind's shape,
 * so the stored kind, not the markup, says how it is drawn. Called by
 * pg_cf_apply_field_bindings() before its children are renamed. Pure.
 *
 * @param array $tree a tree node, changed in place
 * @param array $map  pg_cf_field_map(): lower-cased name => form_fields row
 */
function pg_cf_rating_draw(&$tree, $map)
{
    if (!is_array($tree) || empty($tree['children']) || !is_array($tree['children'])) return;
    $cls = (isset($tree['props']['cssClass']) && is_string($tree['props']['cssClass'])) ? $tree['props']['cssClass'] : '';
    if (!in_array('pg-rating', preg_split('/\s+/', trim($cls)), true)) return;
    foreach ($tree['children'] as $child) {
        if (!is_array($child) || !isset($child['props']['tag']) || strtolower((string)$child['props']['tag']) !== 'input') continue;
        $a = _pg_cf_node_attrs($child);
        $key = mb_strtolower(pg_cf_clean_field_name(isset($a['name']) ? $a['name'] : ''), 'UTF-8');
        if ($key === '' || !isset($map[$key])) continue;
        $kind = pg_cf_field_kind($map[$key]);
        if ($kind['is'] !== 'rating') return;
        $attrs = (isset($tree['props']['_attrs']) && is_array($tree['props']['_attrs'])) ? $tree['props']['_attrs'] : array();
        $attrs = array_values(array_filter($attrs, function ($x) {
            return !(is_array($x) && isset($x['name']) && $x['name'] === 'data-pg-rating');
        }));
        $attrs[] = array('name' => 'data-pg-rating', 'value' => $kind['shape']);
        $tree['props']['_attrs'] = $attrs;
        return;
    }
}

/**
 * A rating field's options: the numbers 1 to its count, the one the design
 * marks chosen kept as the default. Any other field is returned unchanged.
 * Pure; used by _pg_cf_controls().
 *
 * @param array $control one control of _pg_cf_controls()
 * @return array
 */
function pg_cf_kind_options($control)
{
    $kind = pg_cf_field_kind($control);
    if ($kind['is'] !== 'rating') return $control;
    $chosen = '';
    foreach ((isset($control['options']) && is_array($control['options'])) ? $control['options'] : array() as $o) {
        if (!empty($o['default'])) { $chosen = (string)$o['value']; break; }
    }
    $control['options'] = array();
    foreach (pg_cf_rating_options($kind['count']) as $n) {
        $control['options'][] = array('label' => $n, 'value' => $n, 'default' => ($n === $chosen),
            'email_address' => '', 'upload_folder' => 0, 'trigger' => '');
    }
    return $control;
}
