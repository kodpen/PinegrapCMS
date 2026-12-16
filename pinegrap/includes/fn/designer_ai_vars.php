<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Page Design Studio - "Move values to variables" as an Assistant
 * operation: move_to_variables.
 *
 * A colour, a font size or a font written again and again in the inline
 * styles of a page's elements becomes one of the design's variables
 * (includes/fn/design_variables.php): a built-in one such as Brand takes the
 * value, or a new own colour or size is made with it, and every place that
 * wrote the value reads the variable instead, as a bound Options control
 * does. The variables are the design's file, which only the Studio writes,
 * so the tree is left as it is here and the Studio is handed the values and
 * their places at Apply, where the person's checkboxes on the card choose
 * which of them move.
 *
 * Everything here is pure: no database, no request.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most values one proposal moves (a design keeps 24 own variables). */
define('PG_DESIGN_AI_VARS_MAX', 24);

/**
 * The inline style properties whose values may move, and the kind of value
 * each holds: the ones Options offers variables for.
 *
 * @return array property => color, size or font
 */
function pg_design_ai_vars_props()
{
    return array('color' => 'color', 'background-color' => 'color', 'border-color' => 'color', 'font-size' => 'size', 'font-family' => 'font');
}

/**
 * A value in the form it is compared and written in, and its kind: a hex
 * colour in lower case, a size in px or rem, or a font stack. null for
 * anything else (a var(), a keyword, a calc()).
 *
 * @param mixed  $value
 * @param string $kind  the kind wanted, or '' for any
 * @return array|null kind, value
 */
function pg_design_ai_vars_value($value, $kind = '')
{
    if (!is_scalar($value)) {
        return null;
    }

    $value = trim(preg_replace('/\s+/', ' ', (string) $value));

    if (($kind === '' || $kind === 'color') && ($value !== '') && ($value[0] === '#')) {
        $rgb = _pg_theme_rgb($value);

        return $rgb ? array('kind' => 'color', 'value' => _pg_theme_hex($rgb)) : null;
    }

    if (($kind === '' || $kind === 'size') && preg_match('/^(\d{1,3}(?:\.\d{1,4})?)(px|rem)$/i', $value, $m)) {
        return array('kind' => 'size', 'value' => _pg_design_variable_num((float) $m[1]) . strtolower($m[2]));
    }

    if ($kind === '' || $kind === 'font') {
        $font = pg_design_variable_value(array('kind' => 'font'), $value);

        // A word with digits is a size or a number, never a font's name.
        if (($font !== null) && !preg_match('/\d/', $font) && !in_array(strtolower($font), array('inherit', 'initial', 'unset', 'revert'), true)) {
            return array('kind' => 'font', 'value' => preg_replace('/\s*,\s*/', ', ', $font));
        }
    }

    return null;
}

/**
 * The pairs of an inline style: property (lower case) and value as written.
 *
 * @param string $style
 * @return array of array(prop, value)
 */
function pg_design_ai_vars_pairs($style)
{
    $out = array();

    foreach (explode(';', (string) $style) as $pair) {
        $at = strpos($pair, ':');

        if ($at !== false) {
            $out[] = array(strtolower(trim(substr($pair, 0, $at))), trim(substr($pair, $at + 1)));
        }
    }

    return $out;
}

/**
 * The colours, sizes and fonts written more than once in the inline styles
 * of the page's own elements (not inside a widget, a shared component or a
 * region), the most used first: kind, value, count, places (node, prop,
 * was: the value as written there).
 *
 * @param array $tree
 * @return array
 */
function pg_design_ai_repeated_values($tree)
{
    $seen = array();
    $props = pg_design_ai_vars_props();

    $walk = function ($node, $root) use (&$walk, &$seen, $props) {
        if (!is_array($node) || (!$root && (pg_design_ai_island_kind($node) !== ''))) {
            return;
        }

        foreach ((array) ($node['props']['_attrs'] ?? array()) as $attr) {
            if (!is_array($attr) || (strtolower((string) ($attr['name'] ?? '')) !== 'style')) {
                continue;
            }

            foreach (pg_design_ai_vars_pairs($attr['value'] ?? '') as $pair) {
                $value = isset($props[$pair[0]]) ? pg_design_ai_vars_value($pair[1], $props[$pair[0]]) : null;

                if ($value) {
                    $key = $value['kind'] . ':' . strtolower($value['value']);

                    if (!isset($seen[$key])) {
                        $seen[$key] = $value + array('count' => 0, 'places' => array(), 'n' => count($seen));
                    }

                    $seen[$key]['count']++;
                    $seen[$key]['places'][] = array('node' => (string) ($node['_id'] ?? ''), 'prop' => $pair[0], 'was' => $pair[1]);
                }
            }
        }

        foreach ((array) ($node['children'] ?? array()) as $child) {
            $walk($child, false);
        }
    };

    $walk($tree, true);

    $out = array_values(array_filter($seen, function ($v) { return $v['count'] > 1; }));

    usort($out, function ($a, $b) {
        return ($a['count'] !== $b['count']) ? $b['count'] - $a['count'] : $a['n'] - $b['n'];
    });

    return array_map(function ($v) {
        unset($v['n']);

        return $v;
    }, $out);
}

/**
 * The built-in variables a kind of value may become: key => label.
 *
 * @param string $kind color, size or font
 * @return array
 */
function pg_design_ai_vars_targets($kind)
{
    $out = array();

    foreach (pg_design_variable_list() as $key => $def) {
        if ((($kind === 'color') && ($def['kind'] === 'color')) || (($kind === 'font') && ($def['kind'] === 'font')) || (($kind === 'size') && ($key === 'size_base'))) {
            $out[$key] = $def['label'];
        }
    }

    return $out;
}

/**
 * The operation move_to_variables (pure). The tree is left as it is;
 * `place` says what the Studio writes at Apply.
 *
 * @param array $tree
 * @param array $index pg_design_ai_index()
 * @param array $op    values: each {value, variable} (a built-in variable
 *                     takes the value) or {value, name} (a new own colour or
 *                     size)
 * @return array ok, error, code, tree, line, dropped, moved (what the card
 *               shows), place (what the Studio writes)
 */
function pg_design_ai_vars_op($tree, $index, $op)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'code' => 'design_op_invalid', 'tree' => null, 'line' => '', 'dropped' => array());
    };

    $found = pg_design_ai_repeated_values($tree);
    $kinds = array('color' => 'colour', 'size' => 'size', 'font' => 'font');
    $list = implode(', ', array_map(function ($v) use ($kinds) {
        return $v['value'] . ' (' . $kinds[$v['kind']] . ', ' . $v['count'] . ' times)';
    }, $found));
    $repeated = empty($found) ? 'the page\'s inline styles repeat no colour, size or font.' : 'repeated: ' . $list . '.';
    $values = isset($op['values']) ? $op['values'] : null;

    if (is_string($values)) {
        $values = json_decode($values, true);
    }

    if (!is_array($values) || empty($values)) {
        return $fail('values: a list of {"value":"…","variable":"brand"} or {"value":"…","name":"…"}; ' . $repeated);
    }

    if (count($values) > PG_DESIGN_AI_VARS_MAX) {
        return $fail('values: at most ' . PG_DESIGN_AI_VARS_MAX . '.');
    }

    $by_value = array();

    foreach ($found as $v) {
        $by_value[$v['kind'] . ':' . strtolower($v['value'])] = $v;
    }

    $moves = array();
    $moved = array();
    $taken = array();
    $places = 0;

    foreach (array_values($values) as $i => $want) {
        $at = 'values[' . $i . ']: ';
        $value = is_array($want) ? pg_design_ai_vars_value($want['value'] ?? null) : null;

        if (!$value) {
            return $fail($at . '"' . pg_design_ai_cut(is_array($want) && is_scalar($want['value'] ?? null) ? (string) $want['value'] : '') . '" is no colour, size or font; ' . $repeated);
        }

        $key = $value['kind'] . ':' . strtolower($value['value']);

        if (isset($moved[$key])) {
            return $fail($at . $value['value'] . ' is given twice.');
        }

        if (!isset($by_value[$key])) {
            return $fail($at . $value['value'] . ' is used once or not at all; only a repeated value moves; ' . $repeated);
        }

        $variable = is_scalar($want['variable'] ?? null) ? strtolower(trim((string) $want['variable'])) : '';
        $name = is_scalar($want['name'] ?? null) ? mb_substr(trim((string) $want['name']), 0, 40) : '';

        if (($variable === '') === ($name === '')) {
            return $fail($at . 'give variable or name: a built-in variable that takes the value, or the name of a new one.');
        }

        if ($variable !== '') {
            $targets = pg_design_ai_vars_targets($value['kind']);

            if (!isset($targets[$variable])) {
                return $fail($at . 'variable: ' . $variable . ' is no ' . $kinds[$value['kind']] . ' variable; one of ' . implode(', ', array_keys($targets)) . ', or give a name for a new one.');
            }

            $list_def = pg_design_variable_list();

            if (pg_design_variable_value($list_def[$variable], $value['value']) === null) {
                return $fail($at . $value['value'] . ' is outside what ' . $variable . ' takes; give a name for a new variable instead.');
            }

            $label = $targets[$variable];
            $custom = false;
        } else {
            if ($value['kind'] === 'font') {
                return $fail($at . 'a font becomes font_heading or font_body, never a new variable.');
            }

            $variable = trim(substr(trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-'), 0, 24), '-');

            if ($variable === '') {
                return $fail($at . 'name: letters or digits.');
            }

            $label = $name;
            $custom = true;
        }

        if (isset($taken[($custom ? 'c-' : '') . $variable])) {
            return $fail($at . 'the variable ' . $variable . ' is given twice.');
        }

        $taken[($custom ? 'c-' : '') . $variable] = true;
        $moved[$key] = true;
        $hit = $by_value[$key];
        $places += count($hit['places']);
        $moves[] = array('kind' => $value['kind'], 'value' => $hit['value'], 'variable' => $variable, 'name' => $label, 'custom' => $custom, 'places' => $hit['places']);
    }

    $shown = array_map(function ($m) {
        return array('value' => $m['value'], 'kind' => $m['kind'], 'count' => count($m['places']), 'name' => $m['name'], 'custom' => $m['custom']);
    }, $moves);
    $line = 'move_to_variables: ' . count($moves) . ' ' . ((count($moves) === 1) ? 'value' : 'values') . ', ' . $places . ' places';

    return array('ok' => true, 'error' => '', 'code' => '', 'tree' => $tree, 'line' => $line . ' (written in the Studio when applied)', 'dropped' => array(),
        'moved' => $shown, 'place' => array('kind' => 'variables', 'values' => $moves));
}

/**
 * Whether a list of operations moves values to variables.
 *
 * @param mixed $ops
 * @return bool
 */
function pg_design_ai_moves_any($ops)
{
    foreach ((array) pg_design_ai_ops_in($ops) as $op) {
        if (is_array($op) && (strtolower((string) ($op['op'] ?? '')) === 'move_to_variables')) {
            return true;
        }
    }

    return false;
}

/**
 * The card's lines of the values a proposal moves, in the person's
 * language: the value with how many times it is used, the variable it
 * becomes, and `pick`, the line's checkbox: its place among the values of
 * every move the proposal hands the Studio, in order.
 *
 * @param array $moved the proposal's steps.moved: one list per operation
 * @return array of line, values (label, value), pick
 */
function pg_design_ai_vars_present($moved)
{
    $out = array();
    $pick = 0;

    foreach ((array) $moved as $list) {
        foreach ((array) $list as $one) {
            if (!is_array($one) || !isset($one['value'], $one['kind'])) {
                continue;
            }

            $vars = array((string) $one['value'], (int) $one['count']);

            if ($one['kind'] === 'color') {
                $line = lang(array('string' => 'Colour {var:1}, used {var:2} times', 'vars' => $vars));
            } elseif ($one['kind'] === 'size') {
                $line = lang(array('string' => 'Size {var:1}, used {var:2} times', 'vars' => $vars));
            } else {
                $line = lang(array('string' => 'Font {var:1}, used {var:2} times', 'vars' => $vars));
            }

            $becomes = empty($one['custom']) ? (string) $one['name'] : lang(array('string' => 'A new variable “{var:1}”', 'vars' => array((string) $one['name'])));
            $out[] = array('line' => $line, 'values' => array(array('label' => lang('Becomes'), 'value' => $becomes)), 'pick' => $pick++);
        }
    }

    return $out;
}
