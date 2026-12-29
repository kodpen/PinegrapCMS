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
// options, a "Ranking" one field drawn as a pick list a place whose
// answer is its options in order, a "Picture choice" a radio or check box
// group whose options carry a picture. A radio group, check boxes or a
// picture choice may also end with an "Other" option (`rules.other`). A text
// box may be the address of a video and a date and time the moment the record
// was updated (record_video_update.php). The
// kind is a key of form_fields.rules, so no column or type value is added,
// and a field without one is exactly what its control says.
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
 * ranking: array('is' => 'ranking', 'options' => text[]), on a pick list (as
 *         drawn, a pick list a place) or a text area (as stored); the
 *         options are plain, one line, at most 200 characters, each once, at
 *         most pg_cf_ranking_max() (pg_cf_ranking_options_clean()).
 * picture: array('is' => 'picture'), on a radio group or check boxes; the
 *         pictures are the options' markup, the answer the option's text.
 * video:  array('is' => 'video'), on a text box: the address of a YouTube or
 *         Vimeo video (record_video_update.php).
 * number: array('is' => 'number'), on a text box: a control drawn as a number
 *         box, set and taken off by the design save (pg_cf_rules_number_box()).
 * updated: array('is' => 'updated', 'after' => field name), on a date and
 *         time: when the record was updated; it counts when it is later than
 *         the field named, '' for none (record_video_update.php).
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
    if ($kind['is'] === 'ranking') {
        if ($type !== '' && $type !== 'pick list' && $type !== 'text area') return null;
        return array('is' => 'ranking',
            'options' => pg_cf_ranking_options_clean(isset($kind['options']) ? $kind['options'] : array()));
    }
    if ($kind['is'] === 'picture') {
        if ($type !== '' && $type !== 'radio button' && $type !== 'check box') return null;
        return array('is' => 'picture');
    }
    if ($kind['is'] === 'video') {
        return ($type === '' || $type === 'text box') ? array('is' => 'video') : null;
    }
    if ($kind['is'] === 'number') {
        return ($type === '' || $type === 'text box') ? array('is' => 'number') : null;
    }
    if ($kind['is'] === 'updated') {
        if ($type !== '' && $type !== 'date and time') return null;
        return array('is' => 'updated',
            'after' => pg_cf_clean_field_name((isset($kind['after']) && is_string($kind['after'])) ? $kind['after'] : ''));
    }
    return null;
}

/**
 * A control's rules with the kind its <input type> says: a number box is
 * stored as a text box, so the kind `number` is all that tells it from a
 * phone or a postcode. A control that is no number box loses that kind. Pure.
 *
 * @param array  $rules      the control's `_cf.rules`
 * @param string $input_type the input's type in lower case, '' for no input
 * @return array
 */
function pg_cf_rules_number_box($rules, $input_type)
{
    if ($input_type === 'number') {
        $rules['kind'] = array('is' => 'number');
    } elseif (isset($rules['kind']) && is_array($rules['kind']) && isset($rules['kind']['is']) && $rules['kind']['is'] === 'number') {
        unset($rules['kind']);
    }
    return $rules;
}

// The most options a ranking has: each is a place and a pick list.
function pg_cf_ranking_max()
{
    return 20;
}

/**
 * A ranking's options: plain text on one line, at most 200 characters each,
 * empty ones and repeats left out, at most pg_cf_ranking_max(). Pure.
 *
 * @param mixed $options
 * @return string[]
 */
function pg_cf_ranking_options_clean($options)
{
    $out = array();
    foreach (is_array($options) ? $options : array() as $option) {
        if (!is_scalar($option)) continue;
        $option = pg_cf_table_row_clean((string)$option);
        if ($option === '' || in_array($option, $out, true)) continue;
        $out[] = $option;
        if (count($out) >= pg_cf_ranking_max()) break;
    }
    return $out;
}

// Whether a control's raw `_cf.rules` say it is a ranking's pick list.
function pg_cf_rules_are_ranking($rules)
{
    if (is_string($rules)) $rules = json_decode($rules, true);
    return is_array($rules) && isset($rules['kind']['is']) && $rules['kind']['is'] === 'ranking';
}

/**
 * A ranking's posted answer as stored: the values sent, one a place
 * (`<id>[]`), joined one per line; a text sent whole keeps its lines. null
 * for a field that is not a ranking, so the post is left as it came. A
 * value that is not text is dropped, so the check refuses the answer. Pure.
 *
 * @param array $field  a form_fields row (pg_cf_field_kind())
 * @param mixed $posted the posted value
 * @return string|null
 */
function pg_cf_ranking_join($field, $posted)
{
    if (pg_cf_field_kind($field)['is'] !== 'ranking') return null;
    if (!is_array($posted)) return is_scalar($posted) ? implode("\n", pg_cf_ranking_lines((string)$posted)) : '';
    $lines = array();
    foreach ($posted as $item) {
        if (is_scalar($item)) $lines[] = trim((string)$item);
    }
    return implode("\n", $lines);
}

// A ranking's answer as its lines, spaces around each trimmed; array() for
// an empty answer.
function pg_cf_ranking_lines($value)
{
    $value = trim(str_replace("\r", '', is_scalar($value) ? (string)$value : ''));
    return ($value === '') ? array() : array_map('trim', explode("\n", $value));
}

/**
 * Whether a ranking's answer is every one of its options exactly once: none
 * missing, none twice, none the field does not have. An empty answer is no
 * answer and passes (the required check decides). Pure.
 *
 * @param string   $value   the answer, one option a line
 * @param string[] $options the kind's options
 * @return bool
 */
function pg_cf_ranking_ok($value, $options)
{
    $lines = pg_cf_ranking_lines($value);
    if (!$lines) return true;
    $want = array_values((array)$options);
    if (count($lines) !== count($want) || count(array_unique($lines)) !== count($lines)) return false;
    $sorted = $lines;
    sort($sorted, SORT_STRING);
    sort($want, SORT_STRING);
    return $sorted === $want;
}

/**
 * The error a ranking's posted answer gets when it is not every option
 * once, as HTML; null when it passes or the field is not a ranking.
 *
 * @param array $field a form_fields row with type, label and rules
 * @param mixed $value the answer (pg_cf_ranking_join())
 * @return string|null
 */
function pg_cf_ranking_error($field, $value)
{
    $kind = pg_cf_field_kind($field);
    if ($kind['is'] !== 'ranking' || pg_cf_ranking_ok($value, $kind['options'])) return null;
    $label = isset($field['label']) ? (string)$field['label'] : '';
    if (function_exists('pg_tr_label')) $label = pg_tr_label($label);
    return lang(array('string' => 'Please rank every option of {var:1} once.', 'vars' => h($label)));
}

/**
 * Number the pick lists of a ranking's list (`ol[data-pg-ranking]`) whose
 * field is a ranking: each gets `_pg_cf_rank` = its place from 0, for
 * pg_cf_apply_field_bindings() to name it `<id>[]` and choose that place's
 * line (pg_cf_ranking_pick()). Called before the children are renamed. Pure.
 *
 * @param array $tree a tree node, changed in place
 * @param array $map  pg_cf_field_map(): lower-cased name => form_fields row
 */
function pg_cf_ranking_mark(&$tree, $map)
{
    if (!is_array($tree) || empty($tree['children']) || !is_array($tree['children'])) return;
    if (!array_key_exists('data-pg-ranking', _pg_cf_node_attrs($tree))) return;
    $place = 0;
    $mark = function (&$n) use (&$mark, &$place, $map) {
        if (!is_array($n)) return;
        if (isset($n['props']['tag']) && strtolower((string)$n['props']['tag']) === 'select') {
            $a = _pg_cf_node_attrs($n);
            $key = mb_strtolower(pg_cf_clean_field_name(isset($a['name']) ? $a['name'] : ''), 'UTF-8');
            if ($key !== '' && isset($map[$key]) && pg_cf_field_kind($map[$key])['is'] === 'ranking') {
                $n['props']['_pg_cf_rank'] = $place++;
            }
            return;
        }
        if (!empty($n['children']) && is_array($n['children'])) {
            foreach ($n['children'] as &$c) $mark($c);
            unset($c);
        }
    };
    foreach ($tree['children'] as &$child) $mark($child);
    unset($child);
}

/**
 * The option a ranking's pick list at $place shows: that line of the
 * starting value (the answer sent back with an error, a default) when it is
 * one of the options; null to keep the one the design chose. Pure.
 *
 * @param array $row    the field's form_fields row
 * @param mixed $stored pg_cf_field_initial_value()
 * @param int   $place  from 0
 * @return string|null
 */
function pg_cf_ranking_pick($row, $stored, $place)
{
    $kind = pg_cf_field_kind($row);
    if ($kind['is'] !== 'ranking') return null;
    $lines = is_array($stored) ? array_values($stored) : pg_cf_ranking_lines($stored);
    $line = isset($lines[$place]) && is_scalar($lines[$place]) ? trim((string)$lines[$place]) : '';
    return ($line !== '' && in_array($line, $kind['options'], true)) ? $line : null;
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
 * A ranking's pick lists as the one field the save writes: a text area
 * (its answer is the options in order, one per line) whose kind holds the
 * options the first pick list draws, as many rows as options. No option
 * rows, no default and no address parameter: every place starts at the
 * design's order. Pure.
 *
 * @param array $control one control of _pg_cf_controls(), a pick list
 * @return array
 */
function pg_cf_ranking_control($control)
{
    $values = array();
    foreach ((isset($control['options']) && is_array($control['options'])) ? $control['options'] : array() as $o) {
        if (isset($o['value'])) $values[] = (string)$o['value'];
    }
    $rules = is_array($control['rules']) ? $control['rules'] : array();
    $rules['kind'] = pg_cf_kind_clean(array('is' => 'ranking', 'options' => $values), 'text area');
    $control['rules'] = $rules;
    $control['type'] = 'text area';
    $control['options'] = array();
    $control['multiple'] = false;
    $control['default_value'] = '';
    $control['url_param'] = '';
    // A line an option, so Edit Submitted Form shows the whole order.
    $control['rows'] = max(2, min(pg_cf_ranking_max(), count($values)));
    return $control;
}

/**
 * A picture choice's options as stored: each option's value is its text
 * (the label the save read from the markup), so the answer stored is the
 * option's text whatever value the markup holds; an option without text and
 * a second one with the same text are left out. The site draws the same
 * values (pg_cf_picture_draw()). Pure.
 *
 * @param array $control one control of _pg_cf_controls()
 * @return array
 */
function pg_cf_picture_options($control)
{
    $out = array();
    $seen = array();
    foreach ((isset($control['options']) && is_array($control['options'])) ? $control['options'] : array() as $o) {
        $text = pg_cf_picture_text_clean(isset($o['label']) ? $o['label'] : '');
        if ($text === '' || isset($seen[$text])) continue;
        $seen[$text] = true;
        $o['label'] = $text;
        $o['value'] = $text;
        $out[] = $o;
    }
    $control['options'] = $out;
    return $control;
}

// A picture option's text: plain, one line, at most 200 characters.
function pg_cf_picture_text_clean($text)
{
    return pg_cf_table_row_clean(is_scalar($text) ? (string)$text : '');
}

/**
 * One option of a picture choice as its markup holds it: the option's box
 * (`div.pg-picture-opt`) with its radio or check box and the tile label
 * holding the picture and the text. Pure.
 *
 * @param array $block the option's box node
 * @return array|null array('text' => option text, 'picture' => image
 *                    address or '') or null when the box holds no option
 */
function pg_cf_picture_option($block)
{
    if (!is_array($block) || empty($block['children']) || !is_array($block['children'])) return null;
    $has_input = false;
    $label = null;
    foreach ($block['children'] as $child) {
        $tag = (is_array($child) && isset($child['props']['tag'])) ? strtolower((string)$child['props']['tag']) : '';
        if ($tag === 'input') $has_input = true;
        if ($tag === 'label' && $label === null) $label = $child;
    }
    if (!$has_input || $label === null) return null;
    $picture = '';
    $find = function ($n) use (&$find, &$picture) {
        if (!is_array($n) || $picture !== '') return;
        if (pg_cf_picture_is_image($n) && isset($n['props']['src']) && is_string($n['props']['src'])) {
            $picture = trim($n['props']['src']);
            return;
        }
        if (!empty($n['children']) && is_array($n['children'])) foreach ($n['children'] as $c) $find($c);
    };
    $find($label);
    return array('text' => pg_cf_picture_text_clean(_pg_cf_node_text($label)), 'picture' => $picture);
}

/**
 * Draw a picture choice's row on the site (`.pg-picture`, board N5): each
 * option's radio or check box takes the option's text as its value (what
 * the save stored, pg_cf_picture_options()) and its picture the text as
 * its alternative text. Rows of any other field are left alone. Called by
 * pg_cf_apply_field_bindings() before the children are renamed. Pure.
 *
 * @param array $tree a tree node, changed in place
 * @param array $map  pg_cf_field_map(): lower-cased name => form_fields row
 */
function pg_cf_picture_draw(&$tree, $map)
{
    if (!is_array($tree) || empty($tree['children']) || !is_array($tree['children'])) return;
    $cls = (isset($tree['props']['cssClass']) && is_string($tree['props']['cssClass'])) ? $tree['props']['cssClass'] : '';
    if (!in_array('pg-picture', preg_split('/\s+/', trim($cls)), true)) return;
    foreach ($tree['children'] as &$block) {
        // The "Other" tile sends its own mark (pg_cf_other_draw()).
        if (pg_cf_other_block($block)) continue;
        $option = pg_cf_picture_option($block);
        if ($option === null || $option['text'] === '') continue;
        foreach ($block['children'] as &$child) {
            if (!is_array($child) || !isset($child['props']['tag'])) continue;
            $tag = strtolower((string)$child['props']['tag']);
            if ($tag === 'input') {
                $a = _pg_cf_node_attrs($child);
                $key = mb_strtolower(pg_cf_clean_field_name(isset($a['name']) ? $a['name'] : ''), 'UTF-8');
                if ($key === '' || !isset($map[$key]) || pg_cf_field_kind($map[$key])['is'] !== 'picture') continue 2;
                $attrs = (isset($child['props']['_attrs']) && is_array($child['props']['_attrs'])) ? $child['props']['_attrs'] : array();
                $attrs = array_values(array_filter($attrs, function ($x) {
                    return !(is_array($x) && isset($x['name']) && $x['name'] === 'value');
                }));
                $attrs[] = array('name' => 'value', 'value' => $option['text']);
                $child['props']['_attrs'] = $attrs;
            } elseif ($tag === 'label') {
                pg_cf_picture_alt($child, $option['text']);
            }
        }
        unset($child);
    }
    unset($block);
}

// Whether a node is a picture: the designer's Image element or an <img>.
function pg_cf_picture_is_image($node)
{
    if (!is_array($node) || !isset($node['props']) || !is_array($node['props'])) return false;
    if (isset($node['type']) && $node['type'] === 'content') {
        return isset($node['props']['contentType']) && $node['props']['contentType'] === 'image';
    }
    return isset($node['props']['tag']) && strtolower((string)$node['props']['tag']) === 'img';
}

// Give every picture under a node the alternative text $alt.
function pg_cf_picture_alt(&$node, $alt)
{
    if (!is_array($node)) return;
    if (pg_cf_picture_is_image($node)) {
        $node['props']['alt'] = $alt;
    }
    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$c) pg_cf_picture_alt($c, $alt);
        unset($c);
    }
}

/**
 * The stylesheet of a picture choice (`.pg-picture`, board N5): tiles three
 * a row, two under 576 px, each its picture (the Image element at 4:3, cut
 * to fill) with its text under it. The chosen tile has a 2 px
 * primary frame and a tick at its corner; the radio or check box stays in
 * the page (Bootstrap's `.btn-check`), so keyboard, required and sending
 * need no script. The designer's canvas carries the same text in
 * IFRAME_CSS.
 *
 * @return string
 */
function pg_cf_picture_css()
{
    return '.pg-picture{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.75rem;clear:left}'
         . '@media (max-width:575.98px){.pg-picture{grid-template-columns:repeat(2,minmax(0,1fr))}}'
         . '.pg-picture-opt{position:relative;min-width:0}'
         . '.pg-picture-tile{display:block;height:100%;min-height:44px;margin:0;padding:.375rem;cursor:pointer;border:1px solid var(--bs-border-color);border-radius:var(--bs-border-radius);background:var(--bs-body-bg);position:relative}'
         . '.pg-picture-frame{border-radius:calc(var(--bs-border-radius) - 2px);overflow:hidden;background:var(--bs-secondary-bg)}'
         . '.pg-picture-frame img{object-fit:cover}'
         . '.pg-picture-text{display:block;padding:.375rem .125rem 0;text-align:center;overflow-wrap:anywhere}'
         . '.btn-check:checked+.pg-picture-tile{border-color:var(--bs-primary);box-shadow:0 0 0 1px var(--bs-primary)}'
         . '.btn-check:checked+.pg-picture-tile::after{content:"\\2713";position:absolute;top:.25rem;right:.25rem;width:1.5rem;height:1.5rem;border-radius:50%;background:var(--bs-primary);color:#fff;font-size:.875rem;line-height:1.5rem;text-align:center}'
         . '.btn-check:focus-visible+.pg-picture-tile{outline:2px solid var(--bs-primary);outline-offset:2px}'
         . '.btn-check:disabled+.pg-picture-tile{opacity:.65;cursor:default}';
}

/**
 * The picture choice's stylesheet, once per page. It needs no script.
 *
 * @return string
 */
function pg_cf_picture_assets()
{
    static $emitted = false;
    if ($emitted) return '';
    $emitted = true;
    return '<style>' . pg_cf_picture_css() . '</style>';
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
    if ($kind['is'] === 'ranking' && isset($control['type']) && $control['type'] === 'pick list') {
        return pg_cf_ranking_control($control);
    }
    if ($kind['is'] === 'picture') return pg_cf_picture_options($control);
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

/**
 * The stylesheet of a ranking (`.pg-ranking`, board N4) without script:
 * each row its place number and a pick list of the options, 44 px high.
 * The designer's canvas carries the same text in IFRAME_CSS.
 *
 * @return string
 */
function pg_cf_ranking_css()
{
    return '.pg-ranking{clear:left;padding:0;margin-bottom:0}'
         . '.pg-ranking-row{display:flex;align-items:center;gap:.5rem;margin-bottom:.5rem}'
         . '.pg-ranking-place{flex:0 0 2rem;min-height:44px;margin:0;display:flex;align-items:center;justify-content:center;font-weight:600}'
         . '.pg-ranking-row select{flex:1 1 auto;width:auto;min-width:0;min-height:44px}';
}

/**
 * The ranking's stylesheet and its one script, once per page. The script
 * hides the pick lists and gives each row a grip, the option's text and the
 * "Move up" / "Move down" buttons; a move swaps two pick lists' choices, so
 * what is sent is what the pick lists say. Without the script the pick
 * lists are answered and sent as they are.
 *
 * @return string
 */
function pg_cf_ranking_assets()
{
    static $emitted = false;
    if ($emitted) return '';
    $emitted = true;
    $words = json_encode(array('up' => lang('Move up'), 'down' => lang('Move down'), 'drag' => lang('Drag to change the order')),
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    return '<style>' . pg_cf_ranking_css()
         . '.pg-ranking-on .pg-ranking-row{border:1px solid var(--bs-border-color);border-radius:var(--bs-border-radius);background:var(--bs-body-bg);padding:0 .25rem 0 0;gap:.25rem}'
         . '.pg-ranking-on select{position:absolute;width:1px;height:1px;min-height:0;opacity:0;pointer-events:none}'
         . '.pg-ranking-grip{flex:0 0 44px;min-height:44px;display:flex;align-items:center;justify-content:center;cursor:grab;touch-action:none;color:var(--bs-secondary-color);user-select:none}'
         . '.pg-ranking-text{flex:1 1 auto;min-width:0;overflow-wrap:anywhere}'
         . '.pg-ranking-on .btn{min-width:44px;min-height:44px;padding:0}'
         . '.pg-ranking-drag{box-shadow:0 .25rem .75rem rgba(0,0,0,.15);position:relative;z-index:1}'
         . '</style>'
         . '<script>(function(){var W=' . $words . ';'
         . 'function rows(l){return Array.prototype.filter.call(l.children,function(r){return r.querySelector("select");});}'
         . 'function sel(r){return r.querySelector("select");}'
         . 'function sync(l){var rs=rows(l);rs.forEach(function(r,i){var s=sel(r),o=s.options[s.selectedIndex];'
         . 'r.querySelector(".pg-ranking-text").textContent=o?o.text:"";'
         . 'r.querySelector(".pg-ranking-up").disabled=i===0;r.querySelector(".pg-ranking-down").disabled=i===rs.length-1;});}'
         . 'function move(l,i,j){var rs=rows(l);if(j<0||j>=rs.length)return;var a=sel(rs[i]),b=sel(rs[j]),v=a.value;a.value=b.value;b.value=v;'
         . 'a.dispatchEvent(new Event("change",{bubbles:true}));b.dispatchEvent(new Event("change",{bubbles:true}));sync(l);}'
         . 'function btn(c,t,x){var b=document.createElement("button");b.type="button";b.className="btn btn-outline-secondary "+c;' /* @pg-site-output */
         . 'b.setAttribute("aria-label",t);b.title=t;b.textContent=x;return b;}'
         . 'function init(l){if(l.classList.contains("pg-ranking-on"))return;l.classList.add("pg-ranking-on");'
         . 'rows(l).forEach(function(r){var s=sel(r),g=document.createElement("span"),t=document.createElement("span");'
         . 's.tabIndex=-1;s.setAttribute("aria-hidden","true");g.className="pg-ranking-grip";g.title=W.drag;g.setAttribute("aria-hidden","true");g.textContent="☰";'
         . 't.className="pg-ranking-text";r.insertBefore(g,r.firstChild);r.appendChild(t);'
         . 'r.appendChild(btn("pg-ranking-up",W.up,"↑"));r.appendChild(btn("pg-ranking-down",W.down,"↓"));});'
         . 'l.addEventListener("click",function(e){var b=e.target.closest(".pg-ranking-up,.pg-ranking-down");if(!b)return;'
         . 'var rs=rows(l),i=rs.indexOf(b.closest("li")),up=b.classList.contains("pg-ranking-up"),j=up?i-1:i+1;move(l,i,j);'
         . 'var n=rows(l)[j];if(n){var f=n.querySelector(up?".pg-ranking-up":".pg-ranking-down");if(f.disabled)f=n.querySelector(up?".pg-ranking-down":".pg-ranking-up");f.focus();}});'
         . 'l.addEventListener("pointerdown",function(e){var g=e.target.closest(".pg-ranking-grip");if(!g)return;e.preventDefault();'
         . 'var cur=rows(l).indexOf(g.closest("li"));g.setPointerCapture(e.pointerId);'
         . 'function over(y){var rs=rows(l);for(var k=0;k<rs.length;k++){var b=rs[k].getBoundingClientRect();if(y<b.bottom)return k;}return rs.length-1;}'
         . 'function mv(ev){var to=over(ev.clientY);while(to!==cur){var nx=to>cur?cur+1:cur-1;move(l,cur,nx);cur=nx;}'
         . 'rows(l).forEach(function(r,k){r.classList.toggle("pg-ranking-drag",k===cur);});}'
         . 'function up(){g.removeEventListener("pointermove",mv);g.removeEventListener("pointerup",up);g.removeEventListener("pointercancel",up);'
         . 'rows(l).forEach(function(r){r.classList.remove("pg-ranking-drag");});}'
         . 'g.addEventListener("pointermove",mv);g.addEventListener("pointerup",up);g.addEventListener("pointercancel",up);mv(e);});'
         // The places set elsewhere (a kept draft put back, "Start over"; both
         // tell the form) and the browser's own refill after Back.
         . 'if(l.closest("form"))l.closest("form").addEventListener("change",function(){sync(l);});'
         . 'window.addEventListener("pageshow",function(){sync(l);});'
         . 'sync(l);}'
         . 'function all(){document.querySelectorAll("ol[data-pg-ranking]").forEach(init);}'
         . 'if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",all);else all();})();</script>';
}

// ── The "Other" option (board N6) ───────────────────────────────────────
//
// A radio group, check boxes or a picture choice may end with an "Other"
// option: its radio or check box sends pg_cf_other_value() and a text box
// beside it takes what the visitor means. The text box is part of the
// group, never a field of its own. The field carries `rules.other` =
// array('label' => the option's text), written by the design save from
// the markup (_pg_cf_controls()), with `earlier` => the texts it had before
// (pg_cf_other_keep_earlier()); the answer is stored as "<label>: <text>"
// (pg_cf_other_answer()), so the lists, the export, the mails and the API
// show plain text and a summary counts it under "Other" (pg_cf_other_text()).

// The value the "Other" option's radio or check box sends: a mark, never an
// option's value; the server puts the typed text in its place.
function pg_cf_other_value()
{
    return 'pg-other';
}

// The most characters an "Other" text holds.
function pg_cf_other_max()
{
    return 200;
}

/**
 * Whether a field of this kind takes an "Other" option: a plain radio group
 * or check boxes, and a picture choice. A rating, a scale, a table row and
 * a ranking never do: their options are fixed. Pure.
 *
 * @param string $kind_is the `is` of pg_cf_field_kind()
 * @return bool
 */
function pg_cf_kind_takes_other($kind_is)
{
    return in_array((string)$kind_is, array('radio button', 'check box', 'picture'), true);
}

/**
 * A field's `other` rule in its one shape: array('label' => the option's
 * text, plain, one line, at most 200 characters, "Other" when empty); null
 * when the type or the kind takes none. `earlier` holds the texts the option
 * had before, the latest first, at most pg_cf_earlier_max(); it is
 * there only when there is one. Pure.
 *
 * @param mixed  $other   the stored or derived `other` value
 * @param string $type    form_fields.type; '' when not known
 * @param string $kind_is the field's kind (`is` of its cleaned kind); '' for none
 * @return array|null
 */
function pg_cf_other_clean($other, $type = '', $kind_is = '')
{
    if ($other === null || $other === false) return null;
    if ($type !== '' && $type !== 'radio button' && $type !== 'check box') return null;
    if ($kind_is !== '' && $kind_is !== 'picture') return null;
    $label = (is_array($other) && isset($other['label'])) ? pg_cf_picture_text_clean($other['label']) : '';
    $out = array('label' => ($label === '') ? 'Other' : $label);
    $earlier = pg_cf_earlier_texts((is_array($other) && isset($other['earlier'])) ? $other['earlier'] : array(), $out['label'], 'pg_cf_picture_text_clean');
    if ($earlier) $out['earlier'] = $earlier;
    return $out;
}

/**
 * A field's rules as the design save writes them: the markup says the
 * "Other" option's text of today, the stored row the texts it had. An answer
 * is stored behind the text of its day, so a reworded option keeps those,
 * or its earlier answers would belong to no option. The values the other
 * options had are the stored row's too, whatever the design says: the save
 * of the options brings them up to date (pg_cf_save_option_names()). Pure.
 *
 * @param mixed      $rules  the rules read from the markup
 * @param string     $type   form_fields.type to be written
 * @param array|null $stored the form_fields row before the save (type,
 *                           rules); null for a new field
 * @return array pg_cf_rules_clean()
 */
function pg_cf_other_keep_earlier($rules, $type, $stored)
{
    $names = array('earlier' => true, 'option_keys' => true);
    // A drawn question is asked: the mark of one that is not goes too.
    $rules = array_diff_key(pg_cf_rules_clean($rules, $type), $names + array('retired' => true))
           + array_intersect_key(pg_cf_rules_clean($stored && isset($stored['rules']) ? $stored['rules'] : '', $type), $names);
    $was = $stored ? pg_cf_field_other($stored) : null;
    if ($was === null || !isset($rules['other'])) return $rules;
    $rules['other']['earlier'] = array_merge(pg_cf_other_labels($was),
        isset($rules['other']['earlier']) ? $rules['other']['earlier'] : array());
    return pg_cf_rules_clean($rules, $type);
}

/**
 * The texts an "Other" option's answers may stand behind: the one it has,
 * then those it had. Pure.
 *
 * @param array $other pg_cf_field_other()'s answer
 * @return string[]
 */
function pg_cf_other_labels($other)
{
    return array_merge(array($other['label']), isset($other['earlier']) ? $other['earlier'] : array());
}

/**
 * The text typed behind one of an "Other" option's texts in a stored
 * answer, '' for none typed, null when the answer is behind none of them.
 * The longest text is tried first: "Other" may be the start of the one it
 * was changed to. Pure.
 *
 * @param string[] $labels pg_cf_other_labels()'s answer
 * @param string   $value  one stored answer
 * @return string|null
 */
function pg_cf_other_typed($labels, $value)
{
    usort($labels, function ($a, $b) { return strlen($b) - strlen($a); });
    foreach ($labels as $label) {
        if ($value === $label) return '';
        if (strpos($value, $label . ': ') === 0) return (string)substr($value, strlen($label) + 2);
    }
    return null;
}

/**
 * The "Other" answer a joined list of answers ("A, Other: red, green, B")
 * begins with, null when it begins with none. The typed text may hold commas,
 * so it ends where the rest of the list is an option, whatever its letter
 * case, or at the list's end. Pure.
 *
 * @param string[] $labels  pg_cf_other_labels()'s answer
 * @param string   $list
 * @param string[] $options the field's option values
 * @return string|null as written in the list
 */
function pg_cf_other_leading($labels, $list, $options)
{
    $list = (string)$list;
    if ((string)pg_cf_other_typed($labels, $list) === '') return null;
    $options = array_filter(array_map(function ($option) { return mb_strtolower(trim((string)$option), 'UTF-8'); }, (array)$options), 'strlen');
    for ($at = strpos($list, ','); $at !== false; $at = strpos($list, ',', $at + 1)) {
        $rest = mb_strtolower(ltrim(substr($list, $at + 1)), 'UTF-8');
        foreach ($options as $option) {
            if ($rest === $option || strpos($rest, $option . ',') === 0) return substr($list, 0, $at);
        }
    }
    return $list;
}

/**
 * A field's "Other" option (its cleaned `other` rule) or null when it has
 * none. Pure.
 *
 * @param array $field a form_fields row with `type` and `rules` (JSON text or an array)
 * @return array|null
 */
function pg_cf_field_other($field)
{
    $rules = (is_array($field) && isset($field['rules'])) ? $field['rules'] : array();
    if (is_string($rules)) $rules = (trim($rules) === '') ? array() : json_decode($rules, true);
    if (!is_array($rules) || !isset($rules['other'])) return null;
    $kind = pg_cf_field_kind($field);
    $type = (isset($field['type']) && is_scalar($field['type'])) ? (string)$field['type'] : '';
    if (!pg_cf_kind_takes_other($kind['is'])) return null;
    return pg_cf_other_clean($rules['other'], $type, ($kind['is'] === 'picture') ? 'picture' : '');
}

// Whether a posted answer (one value or a check box group's list) chose
// "Other".
function pg_cf_other_chosen($value)
{
    if (is_array($value)) return in_array(pg_cf_other_value(), $value, true);
    return is_scalar($value) && (string)$value === pg_cf_other_value();
}

/**
 * The values a field's answer is checked against: its options, and the
 * "Other" mark when the field has the option. Pure.
 *
 * @param array    $field  a form_fields row
 * @param string[] $values the option values
 * @return string[]
 */
function pg_cf_other_option_values($field, $values)
{
    $values = array_values((array)$values);
    if (pg_cf_field_other($field) !== null && !in_array(pg_cf_other_value(), $values, true)) {
        $values[] = pg_cf_other_value();
    }
    return $values;
}

// The text typed beside "Other": one line, spaces folded; '' for anything
// that is not text.
function pg_cf_other_text_clean($text)
{
    if (!is_scalar($text)) return '';
    return trim(preg_replace('/\s+/u', ' ', (string)$text));
}

/**
 * The error the text beside a chosen "Other" gets, as HTML: none typed
 * (when $submit), or over pg_cf_other_max() characters. null when it
 * passes, when "Other" is not chosen, or the field has no "Other" option.
 * Pure but for lang().
 *
 * @param array $field  a form_fields row with type, label and rules
 * @param mixed $value  the posted answer
 * @param mixed $text   the posted text (`<id>_other`)
 * @param bool  $submit whether the form is sent (saving for later asks no text)
 * @return string|null
 */
function pg_cf_other_error($field, $value, $text, $submit = true)
{
    if (pg_cf_field_other($field) === null || !pg_cf_other_chosen($value)) return null;
    $text = pg_cf_other_text_clean($text);
    $label = isset($field['label']) ? (string)$field['label'] : '';
    if (function_exists('pg_tr_label')) $label = pg_tr_label($label);
    if ($text === '') {
        return $submit ? lang(array('string' => 'Please tell us your other answer for {var:1}.', 'vars' => h($label))) : null;
    }
    if (mb_strlen($text, 'UTF-8') > pg_cf_other_max()) {
        return lang(array('string' => 'Your other answer for {var:1} can be at most 200 characters.', 'vars' => h($label)));
    }
    return null;
}

/**
 * An answer as stored: the "Other" mark replaced by "<label>: <text>" (the
 * label alone when no text was typed), in a check box group's list too.
 * The text is ignored while "Other" is not chosen, and the answer of a
 * field without the option is returned as it came. Pure.
 *
 * @param array $field a form_fields row
 * @param mixed $value the posted answer
 * @param mixed $text  the posted text
 * @return mixed
 */
function pg_cf_other_answer($field, $value, $text)
{
    $other = pg_cf_field_other($field);
    if ($other === null || !pg_cf_other_chosen($value)) return $value;
    $text = pg_cf_other_text_clean($text);
    $answer = ($text === '') ? $other['label'] : $other['label'] . ': ' . mb_substr($text, 0, pg_cf_other_max(), 'UTF-8');
    if (!is_array($value)) return $answer;
    foreach ($value as $i => $v) {
        if (is_scalar($v) && (string)$v === pg_cf_other_value()) $value[$i] = $answer;
    }
    return $value;
}

/**
 * The text typed beside "Other" in a stored answer, or null when the
 * answer is not an "Other" answer of the field: what a summary counts
 * under "Other" and lists under it. Pure.
 *
 * @param array  $field a form_fields row
 * @param string $value one stored answer (one form_data row)
 * @return string|null
 */
function pg_cf_other_text($field, $value)
{
    $other = pg_cf_field_other($field);
    if ($other === null || !is_scalar($value)) return null;
    return pg_cf_other_typed(pg_cf_other_labels($other), (string)$value);
}

// Whether a node is the "Other" option's radio or check box, or its text
// box: the markup's own marks.
function pg_cf_other_is_input($node)
{
    return is_array($node) && isset($node['props']['tag']) && strtolower((string)$node['props']['tag']) === 'input'
        && array_key_exists('data-pg-other', _pg_cf_node_attrs($node));
}
function pg_cf_other_is_text($node)
{
    return is_array($node) && isset($node['props']['tag']) && strtolower((string)$node['props']['tag']) === 'input'
        && array_key_exists('data-pg-other-text', _pg_cf_node_attrs($node));
}

// Whether an option box holds the "Other" option.
function pg_cf_other_block($block)
{
    if (!is_array($block) || empty($block['children']) || !is_array($block['children'])) return false;
    foreach ($block['children'] as $child) {
        if (pg_cf_other_is_input($child)) return true;
    }
    return false;
}

/**
 * Draw the "Other" option of a group on the site: its radio or check box
 * sends pg_cf_other_value(), its text box is named `<field id>_other`, at
 * most 200 characters, with the text sent back after a failed submission.
 * A check box keeps no `required` (the server checks one is ticked). An
 * "Other" box of a field that has no such option (markup not saved yet)
 * is taken out, so nothing is sent the server would refuse. Called by
 * pg_cf_apply_field_bindings() before the children are renamed.
 *
 * @param array       $tree a tree node, changed in place
 * @param array       $map  pg_cf_field_map(): lower-cased name => form_fields row
 * @param object|null $lf   the liveform of a failed submission
 */
function pg_cf_other_draw(&$tree, $map, $lf = null)
{
    if (!is_array($tree) || empty($tree['children']) || !is_array($tree['children'])) return;
    $set = function (&$node, $attr, $value) {
        $list = (isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) ? $node['props']['_attrs'] : array();
        $list = array_values(array_filter($list, function ($x) use ($attr) {
            return !(is_array($x) && isset($x['name']) && $x['name'] === $attr);
        }));
        if ($value !== null) $list[] = array('name' => $attr, 'value' => $value);
        $node['props']['_attrs'] = $list;
    };
    $drop = false;
    foreach ($tree['children'] as $bi => &$block) {
        if (!pg_cf_other_block($block)) continue;
        $row = null;
        foreach ($block['children'] as $child) {
            if (!pg_cf_other_is_input($child)) continue;
            $a = _pg_cf_node_attrs($child);
            $key = mb_strtolower(pg_cf_clean_field_name(isset($a['name']) ? $a['name'] : ''), 'UTF-8');
            if ($key !== '' && isset($map[$key]) && pg_cf_field_other($map[$key]) !== null) $row = $map[$key];
            break;
        }
        if ($row === null) {
            $block['props']['_pg_cf_other_drop'] = true;
            $drop = true;
            continue;
        }
        $fid = (int)(isset($row['id']) ? $row['id'] : 0);
        foreach ($block['children'] as &$child) {
            if (pg_cf_other_is_input($child)) {
                $set($child, 'value', pg_cf_other_value());
                $ca = _pg_cf_node_attrs($child);
                if (isset($ca['type']) && strtolower((string)$ca['type']) === 'checkbox') $set($child, 'required', null);
            } elseif (pg_cf_other_is_text($child)) {
                $set($child, 'name', $fid . '_other');
                $set($child, 'maxlength', (string)pg_cf_other_max());
                $set($child, 'required', null);
                $ca = _pg_cf_node_attrs($child);
                if ((!isset($child['props']['id']) || (string)$child['props']['id'] === '') && empty($ca['id'])) {
                    $child['props']['id'] = 'cf_' . $fid . '_other';
                }
                $typed = ($lf && method_exists($lf, 'get_field_value')) ? $lf->get_field_value($fid . '_other') : '';
                $typed = pg_cf_other_text_clean($typed);
                $set($child, 'value', ($typed !== '') ? $typed : null);
            }
        }
        unset($child);
    }
    unset($block);
    if ($drop) {
        $tree['children'] = array_values(array_filter($tree['children'], function ($c) {
            return !(is_array($c) && !empty($c['props']['_pg_cf_other_drop']));
        }));
    }
}

/**
 * The stylesheet of the "Other" option (`.pg-other`, board N6): the text
 * box beside the option's text, shown only while the option is chosen;
 * in a picture choice the "Other" tile spans the row. The rule that hides
 * the box names the box as a child of the option, so the designer's canvas
 * (which wraps every node) always shows it. The canvas carries the same
 * text in IFRAME_CSS.
 *
 * @return string
 */
function pg_cf_other_css()
{
    return '.pg-other .pg-other-text{display:block;width:100%;max-width:24rem;min-height:44px;margin-top:.375rem}'
         . '.pg-other>.pg-other-text{display:none}'
         . '.pg-other>.form-check-input:checked~.pg-other-text,.pg-other>.btn-check:checked~.pg-other-text{display:block}' /* @pg-site-output */
         . '.pg-picture>.pg-other{grid-column:1/-1}'
         . '.pg-picture .pg-other .pg-picture-tile{height:auto}';
}

/**
 * The "Other" option's stylesheet and its one script, once per page: the
 * text box is required while its option is chosen and not disabled (a
 * field hidden by a rule disables its controls). Without the script the
 * box still shows and hides, and the server asks for the text.
 *
 * @return string
 */
function pg_cf_other_assets()
{
    static $emitted = false;
    if ($emitted) return '';
    $emitted = true;
    return '<style>' . pg_cf_other_css() . '</style>'
         . '<script>(function(){function s(){var b=document.querySelectorAll(".pg-other");for(var k=0;k<b.length;k++){'
         . 'var i=b[k].querySelector("[data-pg-other]"),t=b[k].querySelector(".pg-other-text");if(!i||!t)continue;'
         . 't.disabled=!!i.disabled;t.required=!!(i.checked&&!i.disabled);}}'
         . 'document.addEventListener("change",function(){setTimeout(s,0);});'
         . 'if(document.readyState!=="loading")s();else document.addEventListener("DOMContentLoaded",s);})();</script>';
}
