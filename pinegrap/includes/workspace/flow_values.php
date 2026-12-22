<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the value boxes of a flow: boxes with no arrows that only give
 * values to the boxes reading them through data threads ({{node.<id>.<key>}}).
 * They have no side effect and no run row: what they give is read when a
 * box that reads it runs. The constants box holds rows written by hand
 * (a name, a type, a value); the derived value box works one value out of
 * one or two others by a rule of a short list (ws_flow_derived_rules()),
 * read as numbers, dates or text, never run as code.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The rows a constants box holds at most, and the length of a value.
define('WS_FLOW_CONSTANTS_MAX', 20);
define('WS_FLOW_CONSTANT_LENGTH', 500);

// The longest input of a derived value box, and the most days it adds.
define('WS_FLOW_DERIVED_LENGTH', 500);
define('WS_FLOW_DERIVED_DAYS', 3650);

// The longest value a derived value box gives, and the longest input once
// filled, in characters: an input may cite a value many times, so without a
// limit a chain of joins grows the value many-fold per box.
define('WS_FLOW_DERIVED_VALUE_LENGTH', 4000);

/**
 * The types a constant takes: those of the values the boxes give
 * (ws_step_output_types()).
 *
 * @return string[]
 */
function ws_flow_constant_types()
{
    return array('text', 'number');
}

/**
 * A constants box's rows in their kept shape: the name cut to a key of small
 * letters, digits and _ (as {{node.<id>.<key>}} reads it), the type one of
 * ws_flow_constant_types() (else text), the value one line. Rows past
 * WS_FLOW_CONSTANTS_MAX are dropped; nothing else is, so the check can say
 * what is wrong. Pure.
 *
 * @param array $config
 * @return array rows: key, type, value
 */
function ws_flow_constants_normalize($config)
{
    $rows = array();

    foreach ((is_array($config['rows'] ?? null) ? $config['rows'] : array()) as $row) {
        if (!is_array($row)) {
            continue;
        }

        $type = ws_flow_text($row['type'] ?? '');

        $rows[] = array(
            'key'   => substr((string) preg_replace('/[^a-z0-9_]/', '', strtolower(ws_flow_text($row['key'] ?? ''))), 0, 32),
            'type'  => in_array($type, ws_flow_constant_types(), true) ? $type : 'text',
            'value' => ws_flow_line(is_scalar($row['value'] ?? '') ? (string) ($row['value'] ?? '') : '', WS_FLOW_CONSTANT_LENGTH),
        );

        if (count($rows) >= WS_FLOW_CONSTANTS_MAX) {
            break;
        }
    }

    return array('rows' => $rows);
}

/**
 * What a constants box gives: one value per row with a name, as a box
 * declares its outputs (key, type, label). Pure.
 *
 * @param array $config ws_flow_constants_normalize()
 * @return array[] key, type, label
 */
function ws_flow_constants_outputs($config)
{
    $out = array();

    foreach ((array) ($config['rows'] ?? array()) as $row) {
        if (preg_match('/^[a-z_][a-z0-9_]{0,31}$/', (string) $row['key']) && !isset($out[$row['key']])) {
            $out[$row['key']] = array('key' => $row['key'], 'type' => $row['type'], 'label' => $row['key']);
        }
    }

    return array_values($out);
}

/**
 * What is wrong with a constants box's rows: none, a name that is not a key,
 * a name twice, a number that is not one. Pure.
 *
 * @param array  $config ws_flow_constants_normalize()
 * @param string $name   the box's name
 * @return string[]
 */
function ws_flow_constants_problems($config, $name)
{
    $rows = (array) ($config['rows'] ?? array());
    $seen = array();
    $out = array();

    if (empty($rows)) {
        $out[] = lang(array('string' => 'The box {var:1} holds no value yet.', 'vars' => $name));
    }

    foreach ($rows as $row) {
        $key = (string) $row['key'];

        if (!preg_match('/^[a-z_][a-z0-9_]{0,31}$/', $key)) {
            $out[] = lang(array('string' => 'A value of the box {var:1} needs a name of small letters, digits and _ that does not start with a digit.', 'vars' => $name));
        } elseif (isset($seen[$key])) {
            $out[] = lang(array('string' => 'The box {var:1} holds two values named {var:2}.', 'vars' => array($name, $key)));
        }

        $seen[$key] = true;

        if (($row['type'] === 'number') && (ws_flow_typed_number($row['value']) === null)) {
            $out[] = lang(array('string' => 'The value {var:2} of the box {var:1} is not a number.', 'vars' => array($name, ($key !== '') ? $key : '?')));
        }
    }

    return array_values(array_unique($out));
}

/**
 * The rules a derived value box works its value out by, with the type of
 * the value each gives: compare (1 when it holds, else 0), join (the two
 * inputs with a space between), add, subtract, round, date format, add
 * days, calculate (one expression of the workspace calculator), and the text
 * rules: replace, take out a number or an e-mail address, capitals, small
 * letters, tidy the spaces, cut to a length, split and take one part.
 * Nothing that reads the database: the box is pure.
 *
 * @return array rule => type
 */
function ws_flow_derived_rules()
{
    return array(
        'compare'     => 'number',
        'join'        => 'text',
        'add'         => 'number',
        'subtract'    => 'number',
        'round'       => 'number',
        'date_format' => 'text',
        'add_days'    => 'text',
        'calculate'   => 'number',
        'replace'        => 'text',
        'extract_number' => 'number',
        'extract_email'  => 'text',
        'upper'          => 'text',
        'lower'          => 'text',
        'trim'           => 'text',
        'cut'            => 'text',
        'split'          => 'text',
    );
}

/**
 * The rules that read a second input (b).
 *
 * @return string[]
 */
function ws_flow_derived_two_inputs()
{
    return array('compare', 'join', 'add', 'subtract', 'add_days', 'replace', 'cut', 'split');
}

/**
 * The rules that read a third input (c): replace (what goes in, empty to
 * take the text out) and split (the part to take, 1 when empty).
 *
 * @return string[]
 */
function ws_flow_derived_three_inputs()
{
    return array('replace', 'split');
}

/**
 * The comparisons the compare rule takes, as a value condition's
 * (ws_scheduled_operators()).
 *
 * @return string[]
 */
function ws_flow_derived_operators()
{
    return array('eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'contains');
}

/**
 * The shapes the date format rule writes a date in, as date() reads them.
 *
 * @return string[]
 */
function ws_flow_derived_formats()
{
    return array('Y-m-d', 'd.m.Y', 'd/m/Y', 'm/d/Y', 'Y-m-d H:i', 'd.m.Y H:i');
}

/**
 * The derived value box's lists as the canvas reads them: each rule with its
 * label, type and whether it reads a second value; the comparisons; the
 * date shapes with an example; the calculator's functions with their help.
 *
 * @return array rules, operators, formats, functions
 */
function ws_flow_derived_lists()
{
    $labels = array(
        'compare'     => lang('Compare two values'),
        'join'        => lang('Join two texts'),
        'add'         => lang('Add two numbers'),
        'subtract'    => lang('Subtract'),
        'round'       => lang('Round a number'),
        'date_format' => lang('Write a date in another shape'),
        'add_days'    => lang('Add days to a date'),
        'calculate'   => lang('Calculate'),
        'replace'        => lang('Replace a text'),
        'extract_number' => lang('Take the number out of a text'),
        'extract_email'  => lang('Take the e-mail address out of a text'),
        'upper'          => lang('Write in capitals'),
        'lower'          => lang('Write in small letters'),
        'trim'           => lang('Tidy the spaces'),
        'cut'            => lang('Cut to a length'),
        'split'          => lang('Split and take one part'),
    );
    $rules = array();

    foreach (ws_flow_derived_rules() as $key => $type) {
        $rules[] = array('key' => $key, 'label' => $labels[$key], 'type' => $type, 'two' => in_array($key, ws_flow_derived_two_inputs(), true), 'three' => in_array($key, ws_flow_derived_three_inputs(), true));
    }

    $formats = array();

    foreach (ws_flow_derived_formats() as $format) {
        $formats[] = array('key' => $format, 'label' => gmdate($format, gmmktime(14, 30, 0, 12, 31, 2026)));
    }

    $functions = array();

    foreach (ws_calc_function_help() as $name => $help) {
        $functions[] = array('name' => ws_calc_local_name($name), 'help' => $help);
    }

    return array('rules' => $rules, 'operators' => ws_flow_derived_operators(), 'formats' => $formats, 'functions' => $functions);
}

/**
 * A derived value box's set-up in its kept shape: a rule of
 * ws_flow_derived_rules() (else join), its inputs a, b and c one line each
 * (they may hold {{node.*}} and {{trigger.*}}), the comparison, the places
 * to round to (0-6) and the date shape. Pure.
 *
 * @param array $config
 * @return array rule, a, b, c, op, places, format
 */
function ws_flow_derived_normalize($config)
{
    $rule = ws_flow_text($config['rule'] ?? '');
    $op = ws_flow_text($config['op'] ?? '');
    $format = ws_flow_text($config['format'] ?? '');
    $places = $config['places'] ?? 0;
    $input = function ($value) {
        return ws_flow_line(is_scalar($value) ? (string) $value : '', WS_FLOW_DERIVED_LENGTH);
    };

    return array(
        'rule'   => isset(ws_flow_derived_rules()[$rule]) ? $rule : 'join',
        'a'      => $input($config['a'] ?? ''),
        'b'      => $input($config['b'] ?? ''),
        'c'      => $input($config['c'] ?? ''),
        'op'     => in_array($op, ws_flow_derived_operators(), true) ? $op : 'eq',
        'places' => (is_bool($places) || !is_numeric($places)) ? 0 : max(0, min(6, (int) $places)),
        'format' => in_array($format, ws_flow_derived_formats(), true) ? $format : 'Y-m-d',
    );
}

/**
 * What a derived value box gives: one value, value, of its rule's type.
 * Pure.
 *
 * @param array $config ws_flow_derived_normalize()
 * @return array[] key, type, label
 */
function ws_flow_derived_outputs($config)
{
    return array(array('key' => 'value', 'type' => ws_flow_derived_rules()[$config['rule'] ?? ''] ?? 'text', 'label' => 'value'));
}

/**
 * The value boxes a derived value box reads, through its inputs. Pure.
 *
 * @param array $config ws_flow_derived_normalize()
 * @return string[] node ids
 */
function ws_flow_derived_reads($config)
{
    $ids = array();

    foreach (array($config['a'] ?? '', $config['b'] ?? '', $config['c'] ?? '') as $text) {
        if (preg_match_all(WS_STEP_VALUE_PATTERN, (string) $text, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                if ((string) $match[1] !== '') {
                    $ids[$match[1]] = $match[1];
                }
            }
        }
    }

    return array_values($ids);
}

/**
 * What is wrong with a derived value box: an input its rule needs left
 * empty, a number of days that is not a whole number. Whether it reads
 * itself through other value boxes is the graph's (ws_flow_derived_loops()).
 * Pure.
 *
 * @param array  $config ws_flow_derived_normalize()
 * @param string $name   the box's name
 * @return string[]
 */
function ws_flow_derived_problems($config, $name)
{
    $out = array();

    if ($config['a'] === '') {
        $out[] = lang(array('string' => 'The box {var:1} needs the value it works from.', 'vars' => $name));
    }

    // Split reads an empty separator as spaces.
    if (in_array($config['rule'], ws_flow_derived_two_inputs(), true) && ($config['b'] === '') && ($config['rule'] !== 'split')) {
        $out[] = lang(array('string' => 'The box {var:1} needs its second value.', 'vars' => $name));
    }

    if (($config['rule'] === 'calculate') && ($config['a'] !== '') && !ws_flow_derived_formula_reads($config['a'])) {
        $out[] = lang(array('string' => 'The box {var:1} has a formula the calculator cannot read.', 'vars' => $name));
    }

    if (($config['rule'] === 'add_days') && (strpos($config['b'], '{{') === false) && ($config['b'] !== '') && !preg_match('/^-?\d{1,4}$/', $config['b'])) {
        $out[] = lang(array('string' => 'The box {var:1} adds days: its second value must be a whole number.', 'vars' => $name));
    }

    if (($config['rule'] === 'cut') && (strpos($config['b'], '{{') === false) && ($config['b'] !== '') && !preg_match('/^[1-9]\d{0,3}$/', $config['b'])) {
        $out[] = lang(array('string' => 'The box {var:1} cuts a text: its second value must be a whole number of characters.', 'vars' => $name));
    }

    if (($config['rule'] === 'split') && (strpos($config['c'], '{{') === false) && ($config['c'] !== '') && !preg_match('/^-?[1-9]\d{0,3}$/', $config['c'])) {
        $out[] = lang(array('string' => 'The box {var:1} splits a text: the part to take must be a whole number other than 0.', 'vars' => $name));
    }

    return $out;
}

/**
 * The derived value boxes of a graph that read their own value, through
 * themselves or other derived value boxes: such a value cannot be worked
 * out. Pure.
 *
 * @param array $nodes node id => box
 * @return string[] node ids
 */
function ws_flow_derived_loops($nodes)
{
    $reads = array();

    foreach ($nodes as $id => $node) {
        if (($node['kind'] ?? '') === 'value') {
            $reads[(string) $id] = ws_flow_derived_reads((array) $node['config']);
        }
    }

    $out = array();

    foreach (array_keys($reads) as $id) {
        $seen = array();
        $queue = $reads[$id];

        while (!empty($queue)) {
            $next = (string) array_shift($queue);

            if ($next === (string) $id) {
                $out[] = (string) $id;
                break;
            }

            if (isset($reads[$next]) && !isset($seen[$next])) {
                $seen[$next] = true;
                $queue = array_merge($queue, $reads[$next]);
            }
        }
    }

    return $out;
}

/**
 * The boxes the derived value boxes $ids read, at any depth through other
 * derived value boxes, each with the derived box read first that leads to
 * it: a box reading a derived value reads those too, so they must come
 * before it. The derived boxes themselves are not listed. Pure.
 *
 * @param array    $nodes node id => box
 * @param string[] $ids   the boxes a reader reads
 * @return array node id => the id of the derived box the reader reads
 */
function ws_flow_derived_sources($nodes, $ids)
{
    $out = array();
    $seen = array();
    $queue = array();

    foreach ($ids as $id) {
        if ((($nodes[$id]['kind'] ?? '') === 'value') && !isset($seen[$id])) {
            $seen[$id] = true;
            $queue[] = array((string) $id, (string) $id);
        }
    }

    while (!empty($queue)) {
        list($id, $via) = array_shift($queue);

        foreach (ws_flow_derived_reads((array) $nodes[$id]['config']) as $read) {
            if (!isset($nodes[$read])) {
                continue;
            }

            if ($nodes[$read]['kind'] === 'value') {
                if (!isset($seen[$read])) {
                    $seen[$read] = true;
                    $queue[] = array($read, $via);
                }
            } elseif (!isset($out[$read])) {
                $out[$read] = $via;
            }
        }
    }

    return $out;
}

/**
 * A number as a derived value writes it: a whole number without a point,
 * else up to six places without trailing zeros; '' for one past what a
 * float holds (a sum of two huge numbers), never INF or NaN. Pure.
 *
 * @param float|int $number
 * @return string
 */
function ws_flow_derived_number($number)
{
    if (!is_finite((float) $number)) {
        return '';
    }

    $text = rtrim(rtrim(sprintf('%.6F', (float) $number), '0'), '.');

    return (($text === '-0') || ($text === '')) ? '0' : $text;
}

/**
 * A number typed into a flow (a condition's value, a constant) read the way
 * the site writes it (ws_calc_number()): in Turkish 1.000 is a thousand and
 * 1.000,50 has decimals. A machine number (1500, 1000.5, 0.125) keeps its
 * value; only 1.000 shaped figures read by the language. The canvas stores a
 * typed comma of a condition's number as a dot, so 1.000.50 is 1.000,50
 * where commas mark decimals. Pure but for the site's language.
 *
 * @param string $text
 * @return float|null null when it is no number, or one past a float
 */
function ws_flow_typed_number($text)
{
    $text = trim((string) $text);
    $comma = ws_calc_decimal_comma();

    if (is_numeric($text) && !($comma && preg_match('/^[+-]?[1-9][0-9]{0,2}(\.[0-9]{3})+$/', $text))) {
        // 1e309 reads as INF: a number past what a float holds is none.
        return is_finite((float) $text) ? (float) $text : null;
    }

    $number = ws_calc_number($text);

    if (($number === null) && $comma && (strpos($text, ',') === false) && (substr_count($text, '.') > 1)) {
        $at = strrpos($text, '.');
        $number = ws_calc_number(substr($text, 0, $at) . ',' . substr($text, $at + 1));
    }

    return (($number === null) || is_finite((float) $number)) ? $number : null;
}

/**
 * A number a derived value box's input gives, read as a value condition
 * reads it (ws_flow_condition_value_holds()): an input typed without a value
 * in it the site's way (ws_flow_typed_number(): in Turkish 1.000 is a
 * thousand); one filled with the run's values as a machine number when it is
 * one (1.25 from a constants box), else the site's way (1.250,50). Pure but
 * for the site's language.
 *
 * @param string $text    the input as filled, trimmed
 * @param string $written the input as written in the box
 * @return float|null null when it is no number
 */
function ws_flow_derived_operand($text, $written)
{
    $text = trim((string) $text);

    if ($text === '') {
        return null;
    }

    // A variable of the flow holds a machine number too.
    $reads = (preg_match(WS_STEP_VALUE_PATTERN, (string) $written) === 1) || (function_exists('ws_flow_variable_names_read') && !empty(ws_flow_variable_names_read((string) $written)));

    if ($reads && is_numeric($text)) {
        return (float) $text;
    }

    return ws_flow_typed_number($text);
}

/**
 * A number read by ws_flow_typed_number() as the site writes it, with every
 * place it has (up to six), so a sentence shows the value that was read.
 *
 * @param float $number
 * @return string
 */
function ws_flow_typed_number_shown($number)
{
    $machine = ws_flow_derived_number($number);
    $point = strpos($machine, '.');

    return ws_calc_format($number, ($point === false) ? 0 : strlen($machine) - $point - 1);
}

/**
 * A date a derived value reads: Y-m-d, Y-m-d H:i, Y-m-d H:i:s, or a Unix
 * time (written in the site's time zone). The time of day only when the
 * text gives one. Pure.
 *
 * @param string $text
 * @return array|null y, m, d, h, i, time (whether it gave a time); null when it is no date
 */
function ws_flow_derived_date($text)
{
    $text = trim((string) $text);

    if (preg_match('/^\d{9,11}$/', $text)) {
        $text = date('Y-m-d H:i', (int) $text);
    }

    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::\d{2})?)?$/', $text, $match)
        || !checkdate((int) $match[2], (int) $match[3], (int) $match[1])
        || ((int) ($match[4] ?? 0) > 23) || ((int) ($match[5] ?? 0) > 59)) {
        return null;
    }

    return array(
        'y'    => (int) $match[1],
        'm'    => (int) $match[2],
        'd'    => (int) $match[3],
        'h'    => (int) ($match[4] ?? 0),
        'i'    => (int) ($match[5] ?? 0),
        'time' => isset($match[4]) && ($match[4] !== ''),
    );
}

/**
 * A calculate box's formula with each {{node.*}} / {{trigger.*}} reference
 * put as a calculator name ("@L<slot>", ws_calc_bind()'s form), so a value
 * is bound by ws_calc_evaluate()'s resolver and never read as formula text.
 * A formula holding @ by hand is given as "@" alone, which the calculator
 * cannot read: a slot is never written by hand. Pure.
 *
 * @param string $formula
 * @return array the formula, and slot => the reference's match
 */
function ws_flow_derived_bind($formula)
{
    $formula = (string) $formula;

    if (strpos($formula, '@') !== false) {
        return array('@', array());
    }

    $slots = array();
    $bound = (string) preg_replace_callback(WS_STEP_VALUE_PATTERN, function ($match) use (&$slots) {
        $slots[] = $match;

        return ' @L' . (count($slots) - 1) . ' ';
    }, $formula);

    return array($bound, $slots);
}

/**
 * Whether the calculator can read a calculate box's formula: tried with 1
 * for every value, so only a formula that cannot be read, an unknown
 * function or a name nobody gave (a cell, a word) fails it, not a division
 * by a value that may be 0. Pure but for the site's language.
 *
 * @param string $formula
 * @return bool
 */
function ws_flow_derived_formula_reads($formula)
{
    // A variable of the flow goes in as a number (ws_flow_variables_fill_numbers()).
    if (defined('WS_FLOW_VARIABLE_PATTERN')) {
        $formula = (string) preg_replace(WS_FLOW_VARIABLE_PATTERN, '(1)', (string) $formula);
    }

    list($bound, $slots) = ws_flow_derived_bind($formula);
    $result = ws_calc_evaluate($bound, function ($token) use ($slots) {
        return (($token[0] === 'var') && isset($slots[$token[1]])) ? 1.0 : 'ref';
    });

    return !empty($result['ok']) || !in_array((string) $result['error'], array('syntax', 'name', 'ref'), true);
}

/**
 * The calculate rule: $formula worked out by the workspace calculator, each
 * value it reads taken from $values with ws_calc_number() (1.250,50, 18%,
 * 450 ₺) and bound as a name. Empty when a value is empty or no number, or
 * the calculator gives an error; else the result rounded to $places. Pure
 * but for the site's language (decimal comma). The value boxes ($machine)
 * give machine numbers (1.125), so theirs are read as such, never the site's
 * way, which on a Turkish site would read 1.125 as 1125.
 *
 * @param string   $formula with {{node.*}} / {{trigger.*}} references
 * @param array    $values  node id => key => value, the trigger's under WS_STEP_TRIGGER
 * @param int      $places  0-6
 * @param string[] $machine the ids of the value boxes among $values
 * @return string
 */
function ws_flow_derived_calculate($formula, $values, $places, $machine = array())
{
    list($bound, $slots) = ws_flow_derived_bind($formula);

    if (trim($bound) === '') {
        return '';
    }

    $numbers = array();
    $machine = array_flip(array_map('strval', (array) $machine));

    foreach ($slots as $slot => $match) {
        $text = mb_substr(ws_step_value_of($match, (array) $values), 0, WS_FLOW_DERIVED_VALUE_LENGTH);
        $box = ws_step_value_box($match);
        $own = (string) ($values[$box][(string) $match[2]] ?? '');
        $number = (isset($machine[$box]) && ($own !== '') && is_numeric($own)) ? (float) $own : ws_calc_number($text);

        if ($number === null) {
            return '';
        }

        $numbers[$slot] = $number;
    }

    $result = ws_calc_evaluate($bound, function ($token) use ($numbers) {
        if (($token[0] === 'var') && isset($numbers[$token[1]])) {
            return $numbers[$token[1]];
        }

        return 'ref';
    });

    if (empty($result['ok']) || !is_numeric($result['value']) || !is_finite((float) $result['value'])) {
        return '';
    }

    return ws_flow_derived_number(round((float) $result['value'], max(0, min(6, (int) $places))));
}

/**
 * The value of a derived value box from its inputs as filled: empty when an
 * input is not what the rule reads (a word to add, a date that is none).
 * The calculate rule takes its formula as written instead, with the run's
 * values beside it (ws_flow_derived_calculate()), never filled in. Pure.
 *
 * @param array  $config ws_flow_derived_normalize()
 * @param string $a      the first input, filled (calculate: as written)
 * @param string $b      the second input, filled
 * @param array  $values the run's values, for calculate
 * @param string $c      the third input, filled
 * @param string[] $machine for calculate, the value boxes among $values
 * @return string
 */
function ws_flow_derived_value($config, $a, $b, $values = array(), $c = '', $machine = array())
{
    if ($config['rule'] === 'calculate') {
        return ws_flow_derived_calculate($a, $values, $config['places'], $machine);
    }

    $a = trim(mb_substr((string) $a, 0, WS_FLOW_DERIVED_VALUE_LENGTH));
    $b = trim(mb_substr((string) $b, 0, WS_FLOW_DERIVED_VALUE_LENGTH));
    $c = trim(mb_substr((string) $c, 0, WS_FLOW_DERIVED_VALUE_LENGTH));
    // Numbers as a value condition reads them: typed the site's way, the
    // run's machine numbers as they are.
    $x = ws_flow_derived_operand($a, $config['a'] ?? '');
    $y = ws_flow_derived_operand($b, $config['b'] ?? '');
    $numbers = ($x !== null) && ($y !== null);

    switch ($config['rule']) {
        case 'compare':
            $op = (string) $config['op'];

            if (in_array($op, array('gt', 'gte', 'lt', 'lte'), true)) {
                return ($numbers && ws_scheduled_compare($x, $op, $y, 'number')) ? '1' : '0';
            }

            // Two numbers are equal by their value (5 is 5.0, 1.000 is 1000).
            if (in_array($op, array('eq', 'neq'), true) && $numbers) {
                return (($x == $y) === ($op === 'eq')) ? '1' : '0';
            }

            return ws_scheduled_compare($a, $op, $b, 'text') ? '1' : '0';

        case 'join':
            return mb_substr(trim($a . ' ' . $b), 0, WS_FLOW_DERIVED_VALUE_LENGTH);

        case 'add':
        case 'subtract':
            return $numbers ? ws_flow_derived_number(($config['rule'] === 'add') ? ($x + $y) : ($x - $y)) : '';

        case 'round':
            return ($x !== null) ? ws_flow_derived_number(round($x, (int) $config['places'])) : '';

        case 'date_format':
        case 'add_days':
            $date = ws_flow_derived_date($a);

            if (($date === null) || (($config['rule'] === 'add_days') && !preg_match('/^-?\d{1,4}$/', $b))) {
                return '';
            }

            $days = ($config['rule'] === 'add_days') ? max(-WS_FLOW_DERIVED_DAYS, min(WS_FLOW_DERIVED_DAYS, (int) $b)) : 0;
            $time = gmmktime($date['h'], $date['i'], 0, $date['m'], $date['d'] + $days, $date['y']);

            if ($config['rule'] === 'add_days') {
                return gmdate($date['time'] ? 'Y-m-d H:i' : 'Y-m-d', $time);
            }

            return gmdate((string) $config['format'], $time);
    }

    return ws_flow_derived_text($config['rule'], $a, $b, $c);
}

/**
 * The value of a text rule (replace, extract_number, extract_email, upper,
 * lower, trim, cut, split) from its inputs as filled and trimmed: empty
 * when an input is not what the rule reads. Replace finds b as written,
 * never as a pattern; split reads an empty b as spaces and c as the part
 * to take (1 when empty, -1 the last). Capitals and small letters follow
 * Turkish on a Turkish site.
 *
 * @param string $rule
 * @param string $a
 * @param string $b
 * @param string $c
 * @return string
 */
function ws_flow_derived_text($rule, $a, $b, $c)
{
    switch ($rule) {
        case 'replace':
            return ($b === '') ? '' : str_replace($b, $c, $a);

        case 'extract_number':
            // A dash right after a letter or digit is part of a code, not a minus.
            if (!preg_match('/(?:(?<![\p{L}\p{N}])-)?\d(?:[\d.,]*\d)?/u', $a, $match)) {
                return '';
            }

            $number = ws_flow_typed_number($match[0]);

            return ($number === null) ? '' : ws_flow_derived_number($number);

        case 'extract_email':
            return preg_match('/[a-z0-9._%+\-]+@[a-z0-9](?:[a-z0-9\-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9\-]*[a-z0-9])?)*\.[a-z]{2,63}\b/i', $a, $match) ? $match[0] : '';

        case 'upper':
        case 'lower':
            return ws_flow_derived_case($a, $rule === 'upper', lang(array('info' => '')) === 'tr');

        case 'trim':
            return trim((string) preg_replace('/\s+/u', ' ', $a));

        case 'cut':
            return preg_match('/^[1-9]\d{0,3}$/', $b) ? mb_substr($a, 0, (int) $b) : '';

        case 'split':
            if (($c !== '') && !preg_match('/^-?[1-9]\d{0,3}$/', $c)) {
                return '';
            }

            $parts = ($b === '') ? preg_split('/\s+/u', $a, -1, PREG_SPLIT_NO_EMPTY) : explode($b, $a);
            $part = ($c === '') ? 1 : (int) $c;
            $at = ($part > 0) ? $part - 1 : count($parts) + $part;

            return (($at >= 0) && isset($parts[$at])) ? trim($parts[$at]) : '';
    }

    return '';
}

/**
 * A text in capitals or small letters; with Turkish rules i and İ, ı and I
 * are pairs. Pure.
 *
 * @param string $text
 * @param bool   $upper   capitals, else small letters
 * @param bool   $turkish the Turkish pairs of i
 * @return string
 */
function ws_flow_derived_case($text, $upper, $turkish)
{
    $text = (string) $text;

    if ($upper) {
        return mb_strtoupper($turkish ? str_replace(array('i', 'ı'), array('İ', 'I'), $text) : $text, 'UTF-8');
    }

    return mb_strtolower($turkish ? str_replace(array('İ', 'I'), array('i', 'ı'), $text) : $text, 'UTF-8');
}

/**
 * A derived value box's input with the run's values in it, as they are
 * (an empty one by its fallback, ws_step_value_of()): the box that reads the value makes it safe where it lands
 * (ws_step_fill_value()). Cut to WS_FLOW_DERIVED_VALUE_LENGTH characters:
 * each value placed takes only the room left, so the text never grows past
 * the limit and the written input's own length. Pure.
 *
 * @param string $text
 * @param array  $values node id => key => value, the trigger's under WS_STEP_TRIGGER
 * @return string
 */
function ws_flow_derived_fill($text, $values)
{
    $room = WS_FLOW_DERIVED_VALUE_LENGTH;

    $fill = function ($part) use ($values, &$room) {
        return (string) preg_replace_callback(WS_STEP_VALUE_PATTERN, function ($match) use ($values, &$room) {
            $value = mb_substr(ws_step_value_of($match, $values), 0, max(0, $room));
            $room -= mb_strlen($value);

            return $value;
        }, (string) $part);
    };

    // The flow's variables in the same pass, so a value placed is never
    // read again as a value of the run.
    $text = function_exists('ws_flow_variables_around') ? ws_flow_variables_around((string) $text, $values, '', $fill) : $fill((string) $text);

    return mb_substr($text, 0, WS_FLOW_DERIVED_VALUE_LENGTH);
}

/**
 * The date words a derived value box's typed inputs may hold, at the moment
 * $now in the site's zone: {{date}} as Y-m-d and {{time}} as H:i, the shapes
 * the date rules read (ws_flow_derived_date()), and {{weekday}} the day's
 * name. A scheduled action's text writes the date for people instead
 * (ws_scheduled_fill()). Pure for a given $now.
 *
 * @param int $now Unix time
 * @return array word => text, for strtr()
 */
function ws_flow_derived_words($now)
{
    $names = function_exists('ws_recurrence_weekday_names') ? ws_recurrence_weekday_names() : array();

    return array(
        '{{date}}'    => date('Y-m-d', $now),
        '{{time}}'    => date('H:i', $now),
        '{{weekday}}' => (string) ($names[(int) date('N', $now)] ?? ''),
    );
}

/**
 * The values the value boxes of a graph give, by box, as
 * ws_step_node_values() gives a settled box's: read when a box that reads
 * them runs, never a run row. A derived value box works its value out from
 * the run's values so far ($values: the settled boxes' and what started the
 * run), a value box's and another derived box's; one that reads itself
 * gives an empty value. {{date}}, {{time}} and {{weekday}} in its typed
 * inputs are the moment $now (ws_flow_derived_words()), filled before the
 * values so a value holding such a word is never read again. Pure.
 *
 * @param array    $graph  ws_flow_graph_normalize()
 * @param array    $values ws_step_node_values() of the run, the trigger's under WS_STEP_TRIGGER
 * @param int|null $now    the moment the date words read, time() when null
 * @return array node id => key => value (the value boxes only)
 */
function ws_flow_pure_values($graph, $values = array(), $now = null)
{
    $words = ws_flow_derived_words(($now === null) ? time() : (int) $now);

    $out = array();
    $derived = array();

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        if (($node['kind'] ?? '') === 'value') {
            $derived[(string) $node['id']] = ws_flow_derived_normalize((array) ($node['config'] ?? array()));
        }

        if (($node['kind'] ?? '') !== 'constants') {
            continue;
        }

        $kept = array();

        foreach ((array) ($node['config']['rows'] ?? array()) as $row) {
            if (preg_match('/^[a-z_][a-z0-9_]{0,31}$/', (string) ($row['key'] ?? '')) && !isset($kept[$row['key']])) {
                $number = (($row['type'] ?? '') === 'number') ? ws_flow_typed_number($row['value']) : null;

                // A number as the site writes it reaches the boxes as a machine number.
                $kept[$row['key']] = ($number === null) ? (string) $row['value'] : ws_flow_derived_number($number);
            }
        }

        $out[(string) $node['id']] = $kept;
    }

    // Each pass works out the derived boxes whose derived inputs are known;
    // those left when a pass adds none read themselves.
    while (!empty($derived)) {
        $added = false;

        foreach ($derived as $id => $config) {
            if (!empty(array_intersect(ws_flow_derived_reads($config), array_keys($derived)))) {
                continue;
            }

            $known = $out + (array) $values;

            if ($config['rule'] === 'calculate') {
                $formula = function_exists('ws_flow_variables_fill_numbers') ? ws_flow_variables_fill_numbers(strtr($config['a'], $words), $known) : strtr($config['a'], $words);
                $out[$id] = array('value' => ws_flow_derived_value($config, $formula, '', $known, '', array_keys($out)));
            } else {
                $a = ws_flow_derived_fill(strtr($config['a'], $words), $known);
                $b = ws_flow_derived_fill(strtr($config['b'], $words), $known);
                $c = ws_flow_derived_fill(strtr($config['c'], $words), $known);
                $out[$id] = array('value' => ws_flow_derived_value($config, $a, $b, array(), $c));
            }
            unset($derived[$id]);
            $added = true;
        }

        if (!$added) {
            foreach (array_keys($derived) as $id) {
                $out[$id] = array('value' => '');
            }

            break;
        }
    }

    return $out;
}

/**
 * "Try this box" for a constants box or a derived value box, which run
 * nothing: the constants' values, or the value the derived box works out
 * from the values given (ws_flow_pure_values() with a chosen run's). Null
 * for another kind. Pure.
 *
 * @param array $node   the box
 * @param array $values box id => key => text, the value boxes' included
 * @return array|null said, outcome, texts
 */
function ws_flow_value_try($node, $values)
{
    $kind = (string) ($node['kind'] ?? '');
    $own = (array) ($values[(string) ($node['id'] ?? '')] ?? array());

    if ($kind === 'constants') {
        $texts = array();

        foreach ($own as $key => $value) {
            $texts[] = array('key' => (string) $key, 'text' => $key . ': ' . $value);
        }

        return array(
            'said'    => empty($texts) ? lang('The box gives no value yet.') : lang('Gives the same values in every run.'),
            'outcome' => '',
            'texts'   => $texts,
        );
    }

    if ($kind !== 'value') {
        return null;
    }

    $value = (string) ($own['value'] ?? '');

    return array(
        'said'    => ($value === '')
            ? lang('Works out an empty value: an input has no value or is not what the rule reads.')
            : lang(array('string' => 'Works out “{var:1}”.', 'vars' => $value)),
        'outcome' => '',
    );
}
