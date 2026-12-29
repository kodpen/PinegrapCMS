<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A renamed option of a form field on a visitor's page: a list compared with
 * the option finds the answers given under every value it had, and the page
 * prints the option's value of today. The stored answers stay as given.
 *
 * form_option_names.php keeps the earlier values (pg_cf_option_earlier()). A
 * value another option has now is that option's alone. A field without a
 * renamed option gets null or its input back, so its queries stay as they
 * were.
 *
 * Loaded by what needs it. includes/record_files.php loads it without the
 * rest of the software: pg_cf_option_answers() and
 * pg_cf_option_answers_sql() need form_option_names.php and PHP only.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(dirname(__FILE__) . '/form_option_names.php');

/**
 * A text as the columns' collation compares it: without case, accents or
 * spaces at the end. The dotless ı stays a letter of its own. Pure.
 *
 * @param string $text
 * @return string
 */
function pg_cf_option_fold($text)
{
    $text = mb_strtolower(rtrim((string) $text, ' '), 'UTF-8');

    if (class_exists('Normalizer', false) && (($plain = Normalizer::normalize($text, Normalizer::FORM_D)) !== false)) {
        $text = $plain;
    } else {
        $text = strtr($text, array('ç' => 'c', 'ğ' => 'g', 'ö' => 'o', 'ş' => 's', 'ü' => 'u', 'â' => 'a', 'î' => 'i', 'û' => 'u',
            'á' => 'a', 'à' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'ñ' => 'n', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ù' => 'u', 'ý' => 'y', 'ÿ' => 'y'));
    }

    return str_replace(array('ß', "\u{03C2}"), array('ss', "\u{03C3}"), (string) preg_replace('/\p{Mn}+/u', '', $text));
}

/**
 * The answers that are the option a value names, by its value of today or
 * one it had. The value as written wins; one that is written otherwise names
 * every option the collation holds for the same text. Null when the field
 * has no renamed option or the value names none: the caller then compares
 * the value as it is. Pure.
 *
 * @param array    $field   a form_fields row (rules, and type where custom_form.php is loaded)
 * @param string[] $options the values of the field's options
 * @param string   $value
 * @return array|null 'names' => every value of the option, 'others' => the
 *                    values of the field's other options, 'today' => the
 *                    option's value of today, '' when $value is not written
 *                    as one of its values
 */
function pg_cf_option_answers($field, $options, $value)
{
    $earlier = pg_cf_option_earlier($field);
    $value = (string) $value;

    if (!$earlier || (trim($value) === '')) {
        return null;
    }

    $names = array();

    foreach (array_merge((array) $options, array_values($earlier)) as $text) {
        if (trim((string) $text) !== '') {
            $names[(string) $text] = array((string) $text);
        }
    }

    foreach ($earlier as $was => $is) {
        if (!isset($names[$was])) {
            $names[$is][] = (string) $was;
        }
    }

    $picked = array();

    foreach ($names as $is => $texts) {
        if (in_array($value, $texts, true)) {
            $picked = array($is => true);
            break;
        }
    }

    $written = (bool) $picked;

    foreach ($written ? array() : $names as $is => $texts) {
        if (in_array(pg_cf_option_fold($value), array_map('pg_cf_option_fold', $texts), true)) {
            $picked[$is] = true;
        }
    }

    if (!$picked) {
        return null;
    }

    return array(
        'names'  => array_merge(...array_values(array_intersect_key($names, $picked))),
        'others' => array_merge(array(), ...array_values(array_diff_key($names, $picked))),
        'today'  => $written ? (string) key($picked) : '',
    );
}

/**
 * How many answers of a record to a field are the option
 * (pg_cf_option_answers()), as SQL inside a query over `forms`. The collation
 * holds "Istanbul" and "İstanbul" for one text, so an answer written exactly
 * as another option is not counted. Pure.
 *
 * @param array    $answers
 * @param int      $field_id
 * @param callable $escape  a text escaped for SQL
 * @param bool     $written count only the answers written exactly as the option
 * @return string
 */
function pg_cf_option_answers_sql($answers, $field_id, $escape, $written = false)
{
    $list = function ($texts, $exact) use ($escape) {
        return '(' . implode(', ', array_map(function ($text) use ($escape, $exact) {
            $text = "'" . call_user_func($escape, (string) $text) . "'";

            return $exact ? 'CAST(' . $text . ' AS BINARY)' : $text;
        }, $texts)) . ')';
    };

    return "(SELECT COUNT(*) FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '" . (int) $field_id . "') AND "
        . ($written
            ? '(CAST(form_data.data AS BINARY) IN ' . $list($answers['names'], true) . ')'
            : '(form_data.data IN ' . $list($answers['names'], false) . ')'
                . ($answers['others'] ? ' AND (CAST(form_data.data AS BINARY) NOT IN ' . $list($answers['others'], true) . ')' : ''))
        . ')';
}

/**
 * The values of a field's options, read once in a request.
 *
 * @param int $field_id
 * @return string[]
 */
function pg_cf_option_values($field_id)
{
    static $values = array();
    $field_id = (int) $field_id;

    if (!isset($values[$field_id])) {
        $values[$field_id] = array_column((array) db_items("SELECT value FROM form_field_options WHERE form_field_id = '" . $field_id . "'"), 'value');
    }

    return $values[$field_id];
}

/**
 * Rows of form_data as the page shows them: an answer given for a renamed
 * option reads as the option's value of today. Pure.
 *
 * @param array $rows each with data, field_type and field_rules
 * @return array
 */
function pg_cf_option_rows_today($rows)
{
    $read = array();

    foreach ((array) $rows as $i => $row) {
        $rules = (string) ($row['field_rules'] ?? '');

        if (strpos($rules, '"earlier"') === false) {
            continue;
        }

        $type = (string) ($row['field_type'] ?? '');

        if (!isset($read[$type][$rules])) {
            $read[$type][$rules] = pg_cf_option_earlier(array('type' => $type, 'rules' => $rules));
        }

        $rows[$i]['data'] = $read[$type][$rules][(string) $row['data']] ?? $row['data'];
    }

    return $rows;
}

/**
 * The SQL of an answer as pg_cf_option_rows_today() reads it, to order by.
 * Pure.
 *
 * @param string $column
 * @param array  $earlier pg_cf_option_earlier()
 * @return string
 */
function pg_cf_option_today_sql($column, $earlier)
{
    if (!$earlier) {
        return $column;
    }

    $sql = 'CASE CAST(' . $column . ' AS BINARY)';

    foreach ($earlier as $was => $is) {
        $sql .= " WHEN CAST('" . e((string) $was) . "' AS BINARY) THEN '" . e((string) $is) . "'";
    }

    return $sql . ' ELSE ' . $column . ' END';
}

/**
 * The answers a search text finds by the value their option has today, as
 * conditions to put beside the search in the stored text. Pure.
 *
 * @param array[] $fields the form's fields (id, type, rules)
 * @param int[]   $ids    the fields searched
 * @param string  $alias  the form_data alias
 * @param string  $text   the text searched
 * @return string[]
 */
function pg_cf_option_search_sql($fields, $ids, $alias, $text)
{
    $out = array();
    $text = pg_cf_option_fold($text);

    foreach (($text === '') ? array() : $fields as $field) {
        $found = array();

        foreach (in_array((int) $field['id'], array_map('intval', $ids), true) ? pg_cf_option_earlier($field) : array() as $was => $is) {
            if (strpos(pg_cf_option_fold($is), $text) !== false) {
                $found[] = "CAST('" . e((string) $was) . "' AS BINARY)";
            }
        }

        if ($found) {
            $out[] = '((' . $alias . ".form_field_id = '" . (int) $field['id'] . "') AND (CAST(" . $alias . '.data AS BINARY) IN (' . implode(', ', $found) . ')))';
        }
    }

    return $out;
}

/**
 * The renamed options of a form by the names a design writes for their
 * field, as pg_sw_index_form_data() files its answers. Pure.
 *
 * @param array[] $fields the form's fields (name, label, type, rules, and
 *                        spelled of pg_sw_filter_form_fields())
 * @return array token => (earlier value => today's value)
 */
function pg_cf_option_tokens($fields)
{
    $out = array();

    foreach ($fields as $field) {
        $earlier = pg_cf_option_earlier($field);

        if (!$earlier) {
            continue;
        }

        $name = mb_strtolower(trim((string) $field['name']), 'UTF-8');
        $label = (string) ($field['label'] ?? '');

        foreach (array($name, preg_replace('/[^a-z0-9_]/', '', $name), mb_strtolower(trim($label), 'UTF-8'), pg_sw_slugify($label), (string) ($field['spelled'] ?? '')) as $token) {
            if (($token !== '') && !isset($out[$token])) {
                $out[$token] = $earlier;
            }
        }
    }

    return $out;
}

/**
 * A condition's compared text, when it is a value an option had, as that
 * option is called today: what it is compared with reads so too. Pure.
 *
 * @param array  $tokens  pg_cf_option_tokens()
 * @param string $token
 * @param string $operand
 * @return string
 */
function pg_cf_option_operand_today($tokens, $token, $operand)
{
    return (string) ($tokens[mb_strtolower((string) $token, 'UTF-8')][trim((string) $operand)] ?? $operand);
}

/**
 * The value conditions of a widget's tree on a field with a renamed option,
 * each comparing the option's value of today; also those on the rows of a
 * list of the field's answers. Pure.
 *
 * @param array $node   a tree node, changed in place
 * @param array $tokens pg_cf_option_tokens()
 */
function pg_cf_option_tree_today(&$node, $tokens)
{
    if (!$tokens || !is_array($node)) {
        return;
    }

    if (isset($node['props']) && is_array($node['props'])) {
        foreach (pg_sw_cond_names() as $name) {
            $token = $node['props']['_bindings'][$name] ?? null;
            $operand = $node['props']['_bindParams'][$name]['value'] ?? null;

            if (is_string($token) && is_scalar($operand)) {
                $node['props']['_bindParams'][$name]['value'] = pg_cf_option_operand_today($tokens, preg_replace('/[^a-z0-9_\-]/i', '', $token), $operand);
            }
        }

        $list = pg_sw_list_spec($node['props']);

        if (is_array($list) && ($list['source'] === 'form_record.values')) {
            $tokens['__value_text'] = $tokens[mb_strtolower($list['arg'], 'UTF-8')] ?? array();
        }
    }

    if (isset($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) {
            pg_cf_option_tree_today($child, $tokens);
        }
    }
}
