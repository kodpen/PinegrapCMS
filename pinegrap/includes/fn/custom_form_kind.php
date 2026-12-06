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
// radio group whose options are the numbers 1 to N, a "Scale" one whose
// options are the numbers From to To with a text under each end, a
// "Table question" row one radio group of a table whose columns are its
// options. The kind is a key of form_fields.rules, so no column or type value is added, and a field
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
 * scale:  array('is' => 'scale', 'from' => 0|1 (default 0),
 *               'to' => 5..10 (default 10), 'left' => text, 'right' => text),
 *         on a radio group only; the end texts are plain, at most 80
 *         characters (pg_cf_scale_end_clean()).
 * table:  array('is' => 'table', 'table' => id, 'row' => text), one row of
 *         a table question, on a radio group only; the id names the table
 *         the row stands in (pg_cf_table_id_clean()), the row is its
 *         statement (pg_cf_table_row_clean()). A kind without an id is none.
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
    if ($kind['is'] === 'scale') {
        if ($type !== '' && $type !== 'radio button') return null;
        $from = (isset($kind['from']) && is_numeric($kind['from']) && (int)$kind['from'] === 1) ? 1 : 0;
        $to = (isset($kind['to']) && is_numeric($kind['to'])) ? (int)$kind['to'] : 10;
        return array('is' => 'scale', 'from' => $from, 'to' => max(5, min(10, $to)),
            'left'  => pg_cf_scale_end_clean(isset($kind['left']) ? $kind['left'] : ''),
            'right' => pg_cf_scale_end_clean(isset($kind['right']) ? $kind['right'] : ''));
    }
    if ($kind['is'] === 'table') {
        if ($type !== '' && $type !== 'radio button') return null;
        $table = pg_cf_table_id_clean(isset($kind['table']) ? $kind['table'] : '');
        if ($table === '') return null;
        return array('is' => 'table', 'table' => $table,
            'row' => pg_cf_table_row_clean(isset($kind['row']) ? $kind['row'] : ''));
    }
    return null;
}

// A table question's id: letters, digits, '_' and '-', at most 40; '' for
// anything else. The designer's twin is _cfTableIdClean().
function pg_cf_table_id_clean($id)
{
    if (!is_string($id) || !preg_match('/^[A-Za-z0-9_-]{1,40}$/', $id)) return '';
    return $id;
}

// A table question's row statement: plain, on one line, at most 200
// characters. The designer's twin is _cfTableRowClean().
function pg_cf_table_row_clean($text)
{
    if (!is_string($text)) return '';
    $text = trim(preg_replace('/\s+/u', ' ', preg_replace('/<[^>]*>/', '', $text)));
    return mb_substr($text, 0, 200, 'UTF-8');
}

/**
 * The label of a table question's row as the lists show it: "Table · Row",
 * the table's title (the legend around it) and the row's statement; the
 * statement alone without a title. '' when the rules are not a table row
 * with a statement, so the field is labelled as any radio group. Pure; the
 * designer's twin is _cfLabelSource().
 *
 * @param string $legend the enclosing <fieldset>'s legend, '' for none
 * @param mixed  $rules  the field's raw `rules` (array or JSON text)
 * @return string
 */
function pg_cf_table_row_label($legend, $rules)
{
    $kind = pg_cf_field_kind(array('type' => 'radio button', 'rules' => $rules));
    if ($kind['is'] !== 'table' || $kind['row'] === '') return '';
    $legend = trim(preg_replace('/\s+/u', ' ', is_string($legend) ? $legend : ''));
    return ($legend === '') ? $kind['row'] : $legend . ' · ' . $kind['row'];
}

// A scale's end text: plain, on one line, at most 80 characters. The
// designer's twin is _cfScaleEndClean().
function pg_cf_scale_end_clean($text)
{
    if (!is_string($text)) return '';
    $text = trim(preg_replace('/\s+/u', ' ', preg_replace('/<[^>]*>/', '', $text)));
    return mb_substr($text, 0, 80, 'UTF-8');
}

/**
 * The options of a rating or a scale as text: a rating's 1 to its count,
 * a scale's From to To; array() for any other kind.
 *
 * @param array $kind a cleaned kind (pg_cf_field_kind())
 * @return string[]
 */
function pg_cf_kind_numbers($kind)
{
    if (!is_array($kind) || !isset($kind['is'])) return array();
    if ($kind['is'] === 'rating') return pg_cf_rating_options($kind['count']);
    if ($kind['is'] !== 'scale') return array();
    $out = array();
    for ($i = $kind['from']; $i <= $kind['to']; $i++) {
        $out[] = (string)$i;
    }
    return $out;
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
 * and the API: a rating's number as "4 / 5", a scale's as "7 / 10" (its
 * To); any other answer, and an answer that is not one of the numbers,
 * unchanged.
 *
 * @param array  $field a form_fields row (see pg_cf_field_kind())
 * @param string $value the stored answer
 * @return string
 */
function pg_cf_kind_answer_text($field, $value)
{
    $value = is_scalar($value) ? (string)$value : '';
    $kind = pg_cf_field_kind($field);
    $numbers = pg_cf_kind_numbers($kind);
    if ($numbers && in_array(trim($value), $numbers, true)) {
        return trim($value) . ' / ' . ($kind['is'] === 'rating' ? $kind['count'] : $kind['to']);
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
 * A rating's or a scale's options: its numbers (pg_cf_kind_numbers()), the
 * one the design marks chosen kept as the default. Any other field is
 * returned unchanged.
 * Pure; used by _pg_cf_controls().
 *
 * @param array $control one control of _pg_cf_controls()
 * @return array
 */
function pg_cf_kind_options($control)
{
    $kind = pg_cf_field_kind($control);
    $numbers = pg_cf_kind_numbers($kind);
    if (!$numbers) return $control;
    $chosen = '';
    foreach ((isset($control['options']) && is_array($control['options'])) ? $control['options'] : array() as $o) {
        if (!empty($o['default'])) { $chosen = (string)$o['value']; break; }
    }
    $control['options'] = array();
    foreach ($numbers as $n) {
        $control['options'][] = array('label' => $n, 'value' => $n, 'default' => ($n === $chosen),
            'email_address' => '', 'upload_folder' => 0, 'trigger' => '');
    }
    return $control;
}

/**
 * The stylesheet of a scale's row (`.pg-scale`, board N2): equal buttons in
 * one row, 44 px high; under 480 px they wrap into rows of six. The chosen
 * one is filled by Bootstrap's `.btn-check:checked + .btn-outline-primary`.
 * The end texts under the row are Bootstrap utilities. The designer's
 * canvas carries the same text in IFRAME_CSS.
 *
 * @return string
 */
function pg_cf_scale_css()
{
    return '.pg-scale{display:grid;grid-auto-flow:column;grid-auto-columns:minmax(0,1fr);gap:.25rem;clear:left}'
         . '.pg-scale .btn{min-height:44px;min-width:0;padding-left:0;padding-right:0;display:inline-flex;align-items:center;justify-content:center}'
         . '@media (max-width:479.98px){.pg-scale{grid-auto-flow:row;grid-template-columns:repeat(6,minmax(0,1fr))}}';
}

/**
 * The scale's stylesheet, once per page. A scale needs no script.
 *
 * @return string
 */
function pg_cf_scale_assets()
{
    static $emitted = false;
    if ($emitted) return '';
    $emitted = true;
    return '<style>' . pg_cf_scale_css() . '</style>';
}

/**
 * The stylesheet of a table question (`.pg-table`, board N3): the head the
 * answers, one radio a cell whose whole cell (44 px high) is its label, the
 * answer's text read by a screen reader only; under 576 px each row is a
 * card, its statement first and its answers one under the other with their
 * text. Without script. The designer's canvas carries the same text in
 * IFRAME_CSS.
 *
 * @return string
 */
function pg_cf_table_css()
{
    return '.pg-table{clear:left}.pg-table thead th{text-align:center;font-weight:500}'
         . '.pg-table td{position:relative;height:44px;min-width:44px;text-align:center;vertical-align:middle}'
         . '.pg-table td input{position:relative;z-index:1;float:none;margin:0;width:1.25em;height:1.25em}'
         . '.pg-table td label{position:absolute;inset:0;cursor:pointer;overflow:hidden;color:transparent;font-size:0}'
         . '@media (max-width:575.98px){.pg-table thead{display:none}'
         . '.pg-table,.pg-table tbody,.pg-table tr,.pg-table tbody th,.pg-table td{display:block;width:100%}'
         . '.pg-table tr{border:1px solid var(--bs-border-color);border-radius:var(--bs-border-radius);padding:.5rem .75rem;margin-bottom:.5rem}'
         . '.pg-table tbody th{border:0;padding:0 0 .25rem;font-weight:600}'
         . '.pg-table td{display:flex;align-items:center;gap:.5rem;height:auto;min-height:44px;padding:0;border:0;text-align:start}'
         . '.pg-table td label{position:static;flex:1 1 auto;display:flex;align-items:center;min-height:44px;color:inherit;font-size:inherit}}';
}

/**
 * The table question's stylesheet, once per page. It needs no script.
 *
 * @return string
 */
function pg_cf_table_assets()
{
    static $emitted = false;
    if ($emitted) return '';
    $emitted = true;
    return '<style>' . pg_cf_table_css() . '</style>';
}
