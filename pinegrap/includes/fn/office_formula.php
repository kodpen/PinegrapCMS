<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Simple spreadsheet formulas, read and worked out the way Excel works them
 * out. Pure functions: no file, no database, no request.
 *
 * A simple formula holds numbers, cell references and ranges of its own sheet
 * ("A1", "$A$1", "A1:B9"), the operators + - * / ^, the comparisons
 * = <> < > <= >=, a percent sign after a value, brackets, a leading minus or
 * plus, and the functions of pg_office_formula_functions() with the number of
 * arguments pg_office_formula_arity() allows. A function may be typed with its
 * English name or, for a panel language that has them, its local name;
 * arguments are parted by "," or ";". Its result is a number, or a cell's
 * value as it is: a formula whose result would be a truth value (a comparison,
 * AND, OR or NOT at its top) is not simple. Anything else (another function,
 * another sheet, a name, TRUE, FALSE, a text constant, a whole column, an
 * array formula) is not a simple formula either: the reader answers null and
 * the caller keeps the formula as it is.
 *
 * The reader gives a tree; from the tree come the cells the formula reads,
 * its text as Excel stores it (English names, commas, no leading "=") and its
 * value from the sheet's cell values. Values follow Excel: an empty cell is 0
 * in arithmetic, a text that reads as a number is that number, any other text
 * is #VALUE!, a division by zero is #DIV/0!, the first error met is passed
 * on, and the functions leave text, logical values and empty cells of a
 * reference out.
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
 * Excel's limits a formula keeps: characters of its text, levels of brackets
 * and functions inside each other, arguments of one function.
 */
define('PG_OFFICE_FORMULA_MAX_LENGTH', 8192);
define('PG_OFFICE_FORMULA_MAX_DEPTH', 64);
define('PG_OFFICE_FORMULA_MAX_ARGUMENTS', 255);

/* ---------------------------------------------------------------------------
   Function names
   --------------------------------------------------------------------------- */

/**
 * The simple functions, English name => entry, in the order the grid's
 * "Functions" list shows them. An entry holds its names per language
 * (names: language => local name, Turkish as Excel's Turkish spells it), its
 * group in the list (count, condition, number), an example (a simple formula
 * with English names) and one translated line of what it does. Every other
 * list of the functions (the names per language, the grid's list, its hint,
 * the browser's twin) is read from here.
 *
 * @return array
 */
function pg_office_formula_functions()
{
    return array(
        'SUM' => array(
            'names' => array('tr' => 'TOPLA'),
            'group' => 'count',
            'example' => '=SUM(B2:B9)',
            'help' => lang('Adds the numbers.'),
        ),
        'AVERAGE' => array(
            'names' => array('tr' => 'ORTALAMA'),
            'group' => 'count',
            'example' => '=AVERAGE(B2:B9)',
            'help' => lang('The average of the numbers.'),
        ),
        'MIN' => array(
            'names' => array('tr' => "M\xC4\xB0N"),
            'group' => 'count',
            'example' => '=MIN(B2:B9)',
            'help' => lang('The smallest number.'),
        ),
        'MAX' => array(
            'names' => array('tr' => 'MAK'),
            'group' => 'count',
            'example' => '=MAX(B2:B9)',
            'help' => lang('The largest number.'),
        ),
        'COUNT' => array(
            'names' => array('tr' => 'SAY'),
            'group' => 'count',
            'example' => '=COUNT(B2:B9)',
            'help' => lang('Counts the cells that hold a number.'),
        ),
        'PRODUCT' => array(
            'names' => array('tr' => "\xC3\x87ARPIM"),
            'group' => 'count',
            'example' => '=PRODUCT(B2:B9)',
            'help' => lang('Multiplies the numbers.'),
        ),
        'MEDIAN' => array(
            'names' => array('tr' => 'ORTANCA'),
            'group' => 'count',
            'example' => '=MEDIAN(B2:B9)',
            'help' => lang('The middle number.'),
        ),
        'IF' => array(
            'names' => array('tr' => "E\xC4\x9EER"),
            'group' => 'condition',
            'example' => '=IF(B2>100,B2*0.9,B2)',
            'help' => lang('One value when the condition holds, another when it does not.'),
        ),
        'IFERROR' => array(
            'names' => array('tr' => "E\xC4\x9EERHATA"),
            'group' => 'condition',
            'example' => '=IFERROR(B2/C2,0)',
            'help' => lang('The value, or the second value when the first is an error.'),
        ),
        'AND' => array(
            'names' => array('tr' => 'VE'),
            'group' => 'condition',
            'example' => '=IF(AND(B2>0,C2>0),1,0)',
            'help' => lang('True when every condition holds.'),
        ),
        'OR' => array(
            'names' => array('tr' => 'YADA'),
            'group' => 'condition',
            'example' => '=IF(OR(B2>0,C2>0),1,0)',
            'help' => lang('True when one of the conditions holds.'),
        ),
        'NOT' => array(
            'names' => array('tr' => "DE\xC4\x9E\xC4\xB0L"),
            'group' => 'condition',
            'example' => '=IF(NOT(B2>0),0,B2)',
            'help' => lang('True when the condition does not hold.'),
        ),
        'ROUND' => array(
            'names' => array('tr' => 'YUVARLA'),
            'group' => 'number',
            'example' => '=ROUND(B2/3,2)',
            'help' => lang('Rounds to the digits given.'),
        ),
        'ROUNDUP' => array(
            'names' => array('tr' => 'YUKARIYUVARLA'),
            'group' => 'number',
            'example' => '=ROUNDUP(B2,0)',
            'help' => lang('Rounds away from zero to the digits given.'),
        ),
        'ROUNDDOWN' => array(
            'names' => array('tr' => "A\xC5\x9EA\xC4\x9EIYUVARLA"),
            'group' => 'number',
            'example' => '=ROUNDDOWN(B2,0)',
            'help' => lang('Rounds toward zero to the digits given.'),
        ),
        'ABS' => array(
            'names' => array('tr' => 'MUTLAK'),
            'group' => 'number',
            'example' => '=ABS(B2-C2)',
            'help' => lang('The number without its sign.'),
        ),
        'SQRT' => array(
            'names' => array('tr' => "KAREK\xC3\x96K"),
            'group' => 'number',
            'example' => '=SQRT(B2)',
            'help' => lang('The square root of the number.'),
        ),
        'POWER' => array(
            'names' => array('tr' => 'KUVVET'),
            'group' => 'number',
            'example' => '=POWER(B2,2)',
            'help' => lang('The number raised to a power.'),
        ),
        'MOD' => array(
            'names' => array('tr' => 'MOD'),
            'group' => 'number',
            'example' => '=MOD(B2,2)',
            'help' => lang('The remainder of a division, with the sign of the divisor.'),
        ),
    );
}

/**
 * How many arguments a simple function takes and whether a range may be one
 * of them: [fewest, most, ranges]. IF needs both answers, so that its result
 * is never a truth value; IF, IFERROR, NOT and the rounding and arithmetic
 * functions read one value an argument, so a range there (which Excel would
 * intersect or spill) is not simple.
 *
 * @param string $name English name.
 * @return array
 */
function pg_office_formula_arity($name)
{
    switch ($name) {
        case 'IF':
            return array(3, 3, false);
        case 'IFERROR':
        case 'ROUND':
        case 'ROUNDUP':
        case 'ROUNDDOWN':
        case 'POWER':
        case 'MOD':
            return array(2, 2, false);
        case 'NOT':
        case 'ABS':
        case 'SQRT':
            return array(1, 1, false);
    }

    return array(1, PG_OFFICE_FORMULA_MAX_ARGUMENTS, true);
}

/**
 * The simple functions' names in a language, English name => local name,
 * read from pg_office_formula_functions(). English names are always
 * understood; a language without names of its own gets the English ones.
 *
 * @param string $language A software language code ('en', 'tr').
 * @return array
 */
function pg_office_formula_names($language = 'en')
{
    // Asked for each function a formula calls: kept per language, so the
    // help lines are not translated again for every formula of a sheet.
    static $known = array();

    $language = strtolower((string) $language);

    if (!isset($known[$language])) {
        $known[$language] = array();

        foreach (pg_office_formula_functions() as $english => $entry) {
            $known[$language][$english] = isset($entry['names'][$language]) ? $entry['names'][$language] : $english;
        }
    }

    return $known[$language];
}

/**
 * The functions as the grid gets them for its "Functions" list and for the
 * browser's twin (pgOfficeFormula.define()): one row a function with its
 * English name, its name in the language given, its group, its example and
 * its help line.
 *
 * @param string $language A software language code ('en', 'tr').
 * @return array
 */
function pg_office_formula_view_functions($language)
{
    $names = pg_office_formula_names($language);
    $rows = array();

    foreach (pg_office_formula_functions() as $english => $entry) {
        $rows[] = array(
            'name' => $english,
            'local' => $names[$english],
            'group' => $entry['group'],
            'example' => $entry['example'],
            'help' => $entry['help'],
        );
    }

    return $rows;
}

/**
 * A typed function name folded for comparison: upper case, the Turkish dotted
 * and dotless i read as I, so "min", "MİN" and "mın" are one name, and the
 * other Turkish letters read without their marks (ğ G, ş S, ç C, ö O, ü U),
 * so the calculator's unaccented spelling "EGER" is "EĞER".
 *
 * @param string $name
 * @return string
 */
function pg_office_formula_name_key($name)
{
    $name = str_replace(
        array("\xC4\xB1", "\xC4\xB0", "\xC4\x9F", "\xC4\x9E", "\xC5\x9F", "\xC5\x9E", "\xC3\xA7", "\xC3\x87", "\xC3\xB6", "\xC3\x96", "\xC3\xBC", "\xC3\x9C"),
        array('I', 'I', 'G', 'G', 'S', 'S', 'C', 'C', 'O', 'O', 'U', 'U'),
        (string) $name
    );

    return strtoupper($name);
}

/**
 * The English name of a typed function name, or null when it is not one of
 * the simple functions in English or in the language given.
 *
 * @param string $name
 * @param string $language
 * @return string|null
 */
function pg_office_formula_function($name, $language = 'en')
{
    $key = pg_office_formula_name_key($name);

    foreach (pg_office_formula_names('en') as $english => $unused) {
        if ($key === $english) {
            return $english;
        }
    }

    foreach (pg_office_formula_names($language) as $english => $local) {
        if ($key === pg_office_formula_name_key($local)) {
            return $english;
        }
    }

    return null;
}

/* ---------------------------------------------------------------------------
   Reading a formula
   --------------------------------------------------------------------------- */

/**
 * A formula's text as tokens, or null when it holds a character or a word no
 * simple formula holds. Each token is [kind, text]: number, word, op
 * (+ - * / ^), compare (= <> < > <= >=), percent, open, close, colon,
 * separator (, or ;).
 *
 * @param string $text
 * @return array|null
 */
function pg_office_formula_tokens($text)
{
    $tokens = array();
    $length = strlen($text);
    $position = 0;

    while ($position < $length) {
        $character = $text[$position];

        if (($character === ' ') || ($character === "\t") || ($character === "\n") || ($character === "\r")) {
            $position++;
            continue;
        }

        if (preg_match('/\G(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)(?:[eE][+-]?[0-9]+)?/', $text, $match, 0, $position)) {
            $tokens[] = array('number', $match[0]);
            $position += strlen($match[0]);
            continue;
        }

        if (preg_match('/\G[A-Za-z_$\x80-\xFF][A-Za-z0-9_.$\x80-\xFF]*/', $text, $match, 0, $position)) {
            $tokens[] = array('word', $match[0]);
            $position += strlen($match[0]);
            continue;
        }

        if (preg_match('/\G(?:<>|<=|>=)/', $text, $match, 0, $position)) {
            $tokens[] = array('compare', $match[0]);
            $position += 2;
            continue;
        }

        $kinds = array(
            '+' => 'op', '-' => 'op', '*' => 'op', '/' => 'op', '^' => 'op', '=' => 'compare', '<' => 'compare', '>' => 'compare',
            '%' => 'percent', '(' => 'open', ')' => 'close', ':' => 'colon', ',' => 'separator', ';' => 'separator',
        );

        if (!isset($kinds[$character])) {
            return null;
        }

        $tokens[] = array($kinds[$character], $character);
        $position++;
    }

    return $tokens;
}

/**
 * A formula a person typed, read the way the site writes figures, as the
 * text the reader takes (pg_office_formula_parse()). Where the decimal is a
 * comma, a comma between two digits of a figure is its decimal comma (one a
 * figure, as Excel reads it on a Turkish system), so "B2*1,5" is "B2*1.5";
 * any other comma, ";" and a comma followed by a space part arguments, and a
 * digit inside a word ("A1,2") starts no figure. Where the decimal is a
 * point, or for a stored formula, the text is read as it is.
 *
 * @param string $text
 * @param bool   $decimal_comma the site writes its decimal with a comma
 * @return string
 */
function pg_office_formula_typed($text, $decimal_comma)
{
    $text = (string) $text;

    if (!$decimal_comma || (strpos($text, ',') === false)) {
        return $text;
    }

    $out = '';
    $length = strlen($text);
    $position = 0;

    while ($position < $length) {
        $character = $text[$position];
        $before = ($position > 0) ? $text[$position - 1] : '';

        // A figure starts at a digit that does not go on a word, a cell
        // reference or a figure already read.
        if (($character >= '0') && ($character <= '9') && !(($before !== '') && preg_match('/[A-Za-z0-9_.$\x80-\xFF]/', $before))
            && preg_match('/\G([0-9]+),(?=[0-9])/', $text, $match, 0, $position)) {
            $out .= $match[1] . '.';
            $position += strlen($match[0]);
            preg_match('/\G[0-9]*/', $text, $digits, 0, $position);
            $out .= $digits[0];
            $position += strlen($digits[0]);
            continue;
        }

        $out .= $character;
        $position++;
    }

    return $out;
}

/**
 * A cell reference word as a cell node, or null when it is not one inside a
 * sheet's grid (16384 columns, 1048576 rows).
 *
 * @param string $word
 * @return array|null
 */
function pg_office_formula_cell_node($word)
{
    if (!preg_match('/^(\$?)([A-Za-z]{1,3})(\$?)([1-9][0-9]{0,6})$/', $word, $match)) {
        return null;
    }

    $letters = strtoupper($match[2]);
    $column = 0;

    for ($index = 0; $index < strlen($letters); $index++) {
        $column = ($column * 26) + (ord($letters[$index]) - 64);
    }

    $row = (int) $match[4];

    if (($column > 16384) || ($row > 1048576)) {
        return null;
    }

    return array(
        'type' => 'cell',
        'row' => $row,
        'column' => $column - 1,
        'absolute_column' => ($match[1] === '$'),
        'absolute_row' => ($match[3] === '$'),
    );
}

/**
 * A formula's text as a tree, or null when it is not a simple formula. A
 * leading "=" is allowed. Function names are understood in English and in
 * the language given.
 *
 * Nodes: number (value), cell (row 1-based, column 0-based, absolute_row,
 * absolute_column), range (from, to: cells), unary (op, operand), binary
 * (op, left, right), group (inner: a bracketed part), function (name in
 * English, arguments). A range stands only as a function's argument.
 *
 * @param string $text
 * @param string $language
 * @return array|null
 */
function pg_office_formula_parse($text, $language = 'en')
{
    $text = trim((string) $text);

    if (($text !== '') && ($text[0] === '=')) {
        $text = substr($text, 1);
    }

    if (($text === '') || (strlen($text) > PG_OFFICE_FORMULA_MAX_LENGTH)) {
        return null;
    }

    $tokens = pg_office_formula_tokens($text);

    if (!$tokens) {
        return null;
    }

    $state = array('tokens' => $tokens, 'position' => 0, 'depth' => 0, 'language' => (string) $language);
    $tree = pg_office_formula_parse_compare($state);

    if (($tree === null) || ($state['position'] !== count($tokens))) {
        return null;
    }

    if (!pg_office_formula_ranges_placed($tree, false) || !pg_office_formula_gives_number($tree)) {
        return null;
    }

    return $tree;
}

/**
 * Whether a tree's result is a number or a cell's value, not a truth value:
 * a comparison, AND, OR or NOT at its top (also in brackets, after a leading
 * plus, or as an answer of IF or IFERROR there) would give TRUE or FALSE.
 *
 * @param array $node
 * @return bool
 */
function pg_office_formula_gives_number($node)
{
    $node = pg_office_formula_reference($node);

    if ($node['type'] === 'binary') {
        return !in_array($node['op'], array('=', '<>', '<', '>', '<=', '>='), true);
    }

    if ($node['type'] !== 'function') {
        return true;
    }

    switch ($node['name']) {
        case 'AND':
        case 'OR':
        case 'NOT':
            return false;
        case 'IF':
            return pg_office_formula_gives_number($node['arguments'][1]) && pg_office_formula_gives_number($node['arguments'][2]);
        case 'IFERROR':
            return pg_office_formula_gives_number($node['arguments'][0]) && pg_office_formula_gives_number($node['arguments'][1]);
    }

    return true;
}

/**
 * The next token's kind and text, or [null, null] at the end.
 *
 * @param array $state
 * @return array
 */
function pg_office_formula_peek($state)
{
    return isset($state['tokens'][$state['position']]) ? $state['tokens'][$state['position']] : array(null, null);
}

/**
 * Comparisons, the lowest of all operators, left to right.
 *
 * @param array $state
 * @return array|null
 */
function pg_office_formula_parse_compare(&$state)
{
    $left = pg_office_formula_parse_sum($state);

    while ($left !== null) {
        list($kind, $text) = pg_office_formula_peek($state);

        if ($kind !== 'compare') {
            break;
        }

        $state['position']++;
        $right = pg_office_formula_parse_sum($state);

        if ($right === null) {
            return null;
        }

        $left = array('type' => 'binary', 'op' => $text, 'left' => $left, 'right' => $right);
    }

    return $left;
}

/**
 * Additions and subtractions, left to right.
 *
 * @param array $state
 * @return array|null
 */
function pg_office_formula_parse_sum(&$state)
{
    $left = pg_office_formula_parse_product($state);

    while ($left !== null) {
        list($kind, $text) = pg_office_formula_peek($state);

        if (($kind !== 'op') || (($text !== '+') && ($text !== '-'))) {
            break;
        }

        $state['position']++;
        $right = pg_office_formula_parse_product($state);

        if ($right === null) {
            return null;
        }

        $left = array('type' => 'binary', 'op' => $text, 'left' => $left, 'right' => $right);
    }

    return $left;
}

/**
 * Multiplications and divisions, left to right.
 *
 * @param array $state
 * @return array|null
 */
function pg_office_formula_parse_product(&$state)
{
    $left = pg_office_formula_parse_power($state);

    while ($left !== null) {
        list($kind, $text) = pg_office_formula_peek($state);

        if (($kind !== 'op') || (($text !== '*') && ($text !== '/'))) {
            break;
        }

        $state['position']++;
        $right = pg_office_formula_parse_power($state);

        if ($right === null) {
            return null;
        }

        $left = array('type' => 'binary', 'op' => $text, 'left' => $left, 'right' => $right);
    }

    return $left;
}

/**
 * Powers, left to right as in Excel (2^3^2 is 64); a leading minus binds
 * closer than ^ (-2^2 is 4).
 *
 * @param array $state
 * @return array|null
 */
function pg_office_formula_parse_power(&$state)
{
    $left = pg_office_formula_parse_unary($state);

    while ($left !== null) {
        list($kind, $text) = pg_office_formula_peek($state);

        if (($kind !== 'op') || ($text !== '^')) {
            break;
        }

        $state['position']++;
        $right = pg_office_formula_parse_unary($state);

        if ($right === null) {
            return null;
        }

        $left = array('type' => 'binary', 'op' => $text, 'left' => $left, 'right' => $right);
    }

    return $left;
}

/**
 * A leading minus or plus, which in Excel binds closer than ^, * and /.
 *
 * @param array $state
 * @return array|null
 */
function pg_office_formula_parse_unary(&$state)
{
    list($kind, $text) = pg_office_formula_peek($state);

    if (($kind === 'op') && (($text === '-') || ($text === '+'))) {
        $state['position']++;

        if (++$state['depth'] > PG_OFFICE_FORMULA_MAX_DEPTH) {
            return null;
        }

        $operand = pg_office_formula_parse_unary($state);
        $state['depth']--;

        return ($operand === null) ? null : array('type' => 'unary', 'op' => $text, 'operand' => $operand);
    }

    $node = pg_office_formula_parse_primary($state);

    // A percent sign after a value divides it by 100 (50% is 0.5); it may
    // stand more than once (50%% is 0.005), each a level of the tree.
    $levels = 0;

    while ($node !== null) {
        list($kind) = pg_office_formula_peek($state);

        if ($kind !== 'percent') {
            break;
        }

        if ($state['depth'] + (++$levels) > PG_OFFICE_FORMULA_MAX_DEPTH) {
            return null;
        }

        $state['position']++;
        $node = array('type' => 'percent', 'operand' => $node);
    }

    return $node;
}

/**
 * A number, a cell, a range, a bracketed part or a function call.
 *
 * @param array $state
 * @return array|null
 */
function pg_office_formula_parse_primary(&$state)
{
    list($kind, $text) = pg_office_formula_peek($state);

    if ($kind === 'number') {
        $state['position']++;
        $value = (float) $text;

        return is_finite($value) ? array('type' => 'number', 'value' => $value) : null;
    }

    if ($kind === 'open') {
        $state['position']++;

        if (++$state['depth'] > PG_OFFICE_FORMULA_MAX_DEPTH) {
            return null;
        }

        $inner = pg_office_formula_parse_compare($state);
        $state['depth']--;
        list($kind) = pg_office_formula_peek($state);

        if (($inner === null) || ($kind !== 'close')) {
            return null;
        }

        $state['position']++;

        return array('type' => 'group', 'inner' => $inner);
    }

    if ($kind !== 'word') {
        return null;
    }

    $state['position']++;
    list($next) = pg_office_formula_peek($state);

    if ($next === 'open') {
        return pg_office_formula_parse_call($state, $text);
    }

    $cell = pg_office_formula_cell_node($text);

    if ($cell === null) {
        return null;
    }

    if ($next !== 'colon') {
        return $cell;
    }

    $state['position']++;
    list($kind, $text) = pg_office_formula_peek($state);
    $to = ($kind === 'word') ? pg_office_formula_cell_node($text) : null;

    if ($to === null) {
        return null;
    }

    $state['position']++;

    return array('type' => 'range', 'from' => $cell, 'to' => $to);
}

/**
 * A function call, its name read and the next token its opening bracket.
 *
 * @param array $state
 * @param string $name
 * @return array|null
 */
function pg_office_formula_parse_call(&$state, $name)
{
    $english = pg_office_formula_function($name, $state['language']);

    if (($english === null) || (++$state['depth'] > PG_OFFICE_FORMULA_MAX_DEPTH)) {
        return null;
    }

    $state['position']++;
    $arguments = array();

    list($fewest, $most) = pg_office_formula_arity($english);

    while (true) {
        $argument = pg_office_formula_parse_compare($state);

        if (($argument === null) || (count($arguments) >= $most)) {
            return null;
        }

        $arguments[] = $argument;
        list($kind) = pg_office_formula_peek($state);
        $state['position']++;

        if ($kind === 'close') {
            break;
        }

        if ($kind !== 'separator') {
            return null;
        }
    }

    if (count($arguments) < $fewest) {
        return null;
    }

    $state['depth']--;

    return array('type' => 'function', 'name' => $english, 'arguments' => $arguments);
}

/**
 * Whether every range of a tree stands as the argument of a function that
 * takes ranges (pg_office_formula_arity()), alone or in brackets: elsewhere
 * Excel would intersect it or spill it.
 *
 * @param array $node
 * @param bool $argument Whether the node is an argument that may be a range.
 * @return bool
 */
function pg_office_formula_ranges_placed($node, $argument)
{
    switch ($node['type']) {
        case 'range':
            return $argument;
        case 'group':
            return pg_office_formula_ranges_placed($node['inner'], $argument);
        case 'unary':
        case 'percent':
            return pg_office_formula_ranges_placed($node['operand'], false);
        case 'binary':
            return pg_office_formula_ranges_placed($node['left'], false) && pg_office_formula_ranges_placed($node['right'], false);
        case 'function':
            list(, , $ranges) = pg_office_formula_arity($node['name']);

            foreach ($node['arguments'] as $child) {
                if (!pg_office_formula_ranges_placed($child, $ranges)) {
                    return false;
                }
            }
    }

    return true;
}

/* ---------------------------------------------------------------------------
   What a formula reads, and its text
   --------------------------------------------------------------------------- */

/**
 * The cells a formula reads, as areas [first row, first column, last row,
 * last column] in the order they are written, each once. A single cell is
 * an area of one cell.
 *
 * @param array $node A tree from pg_office_formula_parse().
 * @return array
 */
function pg_office_formula_cells($node)
{
    $areas = array();
    pg_office_formula_collect_cells($node, $areas);

    return array_values($areas);
}

/**
 * Adds a tree's areas to a list keyed by the area.
 *
 * @param array $node
 * @param array $areas
 * @return void
 */
function pg_office_formula_collect_cells($node, &$areas)
{
    switch ($node['type']) {
        case 'cell':
            $area = array($node['row'], $node['column'], $node['row'], $node['column']);
            break;
        case 'range':
            $area = pg_office_formula_area($node);
            break;
        case 'group':
            pg_office_formula_collect_cells($node['inner'], $areas);
            return;
        case 'unary':
        case 'percent':
            pg_office_formula_collect_cells($node['operand'], $areas);
            return;
        case 'binary':
            pg_office_formula_collect_cells($node['left'], $areas);
            pg_office_formula_collect_cells($node['right'], $areas);
            return;
        case 'function':
            foreach ($node['arguments'] as $child) {
                pg_office_formula_collect_cells($child, $areas);
            }
            return;
        default:
            return;
    }

    $areas[implode(',', $area)] = $area;
}

/**
 * A range node's area, top left first whichever corner was typed first.
 *
 * @param array $node
 * @return array [first row, first column, last row, last column]
 */
function pg_office_formula_area($node)
{
    return array(
        min($node['from']['row'], $node['to']['row']),
        min($node['from']['column'], $node['to']['column']),
        max($node['from']['row'], $node['to']['row']),
        max($node['from']['column'], $node['to']['column']),
    );
}

/**
 * Whether a formula reads a cell.
 *
 * @param array $node A tree from pg_office_formula_parse().
 * @param int $row 1-based.
 * @param int $column 0-based.
 * @return bool
 */
function pg_office_formula_reads($node, $row, $column)
{
    foreach (pg_office_formula_cells($node) as $area) {
        if (($row >= $area[0]) && ($row <= $area[2]) && ($column >= $area[1]) && ($column <= $area[3])) {
            return true;
        }
    }

    return false;
}

/**
 * A number as a formula writes it: whole numbers below 1E+15 without a
 * point, others with up to 15 significant digits, as Excel shows them.
 *
 * @param float $value
 * @return string
 */
function pg_office_formula_number_text($value)
{
    $value = (float) $value;

    if (($value === floor($value)) && (abs($value) < 1e15)) {
        return sprintf('%.0f', $value);
    }

    $text = sprintf('%.15G', $value);

    if (strpos($text, 'E') !== false) {
        list($mantissa, $exponent) = explode('E', $text);
        $mantissa = (strpos($mantissa, '.') !== false) ? rtrim(rtrim($mantissa, '0'), '.') : $mantissa;
        $sign = ($exponent[0] === '-') ? '-' : '+';

        // Excel writes the exponent with two digits at least: 1.5E-07.
        return $mantissa . 'E' . $sign . str_pad(ltrim($exponent, '+-'), 2, '0', STR_PAD_LEFT);
    }

    return (strpos($text, '.') !== false) ? rtrim(rtrim($text, '0'), '.') : $text;
}

/**
 * A tree as a formula's text without the leading "=": as Excel stores it
 * (English names, commas, upper-case references, no spaces) by default, or
 * with the language's function names for showing it to a person. Shown on a
 * site whose decimal is a comma, a figure takes the decimal comma and
 * arguments are parted by "; " (=YUVARLA(B2*1,5; 2)), the way
 * pg_office_formula_typed() reads it back.
 *
 * @param array  $node
 * @param string $language
 * @param bool   $decimal_comma
 * @return string
 */
function pg_office_formula_text($node, $language = 'en', $decimal_comma = false)
{
    switch ($node['type']) {
        case 'number':
            $figure = pg_office_formula_number_text($node['value']);

            return $decimal_comma ? str_replace('.', ',', $figure) : $figure;
        case 'cell':
            return ($node['absolute_column'] ? '$' : '') . pg_office_xlsx_column_name($node['column'])
                . ($node['absolute_row'] ? '$' : '') . $node['row'];
        case 'range':
            return pg_office_formula_text($node['from'], $language, $decimal_comma) . ':' . pg_office_formula_text($node['to'], $language, $decimal_comma);
        case 'group':
            return '(' . pg_office_formula_text($node['inner'], $language, $decimal_comma) . ')';
        case 'unary':
            return $node['op'] . pg_office_formula_text($node['operand'], $language, $decimal_comma);
        case 'percent':
            return pg_office_formula_text($node['operand'], $language, $decimal_comma) . '%';
        case 'binary':
            return pg_office_formula_text($node['left'], $language, $decimal_comma) . $node['op'] . pg_office_formula_text($node['right'], $language, $decimal_comma);
        case 'function':
            $names = pg_office_formula_names($language);
            $parts = array();

            foreach ($node['arguments'] as $child) {
                $parts[] = pg_office_formula_text($child, $language, $decimal_comma);
            }

            return $names[$node['name']] . '(' . implode($decimal_comma ? '; ' : ',', $parts) . ')';
    }

    return '';
}

/* ---------------------------------------------------------------------------
   Working a formula out
   --------------------------------------------------------------------------- */

/**
 * An error value, as a cell holds it.
 *
 * @param string $code '#DIV/0!', '#VALUE!', '#REF!', '#NUM!' …
 * @return array
 */
function pg_office_formula_error($code)
{
    return array('error' => (string) $code);
}

/**
 * Whether a value is an error value.
 *
 * @param mixed $value
 * @return bool
 */
function pg_office_formula_is_error($value)
{
    return is_array($value) && isset($value['error']);
}

/**
 * A formula's value from the values of its sheet's cells.
 *
 * The cells are [row => [column => value]] (row 1-based, column 0-based;
 * cells left out are empty), each value a number, a text, a logical value,
 * null (empty) or an error value [error => code]. A formula cell is given
 * with the value it was worked out to.
 *
 * The value is a number (float), or, for a formula that is one reference
 * (=A1, also in brackets or after a leading plus) or whose IF or IFERROR
 * gives one, that cell's text or logical value as it is (an empty cell is 0),
 * or an error value: #VALUE! for a text that does not read as a number in
 * arithmetic, #DIV/0! for a division by zero or an AVERAGE of no numbers,
 * #NUM! for a result too large for a number, or the first error met in a
 * cell read.
 *
 * @param array $tree A tree from pg_office_formula_parse().
 * @param array $cells
 * @return float|string|bool|array
 */
function pg_office_formula_value($tree, $cells)
{
    $value = pg_office_formula_result($tree, $cells);

    if ($value === null) {
        return 0.0;
    }

    return (is_int($value) || is_float($value)) ? pg_office_formula_finite((float) $value) : $value;
}

/**
 * A node without the brackets around it.
 *
 * @param array $node
 * @return array
 */
function pg_office_formula_ungroup($node)
{
    while ($node['type'] === 'group') {
        $node = $node['inner'];
    }

    return $node;
}

/**
 * A node without the brackets and the leading pluses around it: Excel's
 * leading plus does nothing, so =+A1 and =(+A1) are still one reference.
 *
 * @param array $node
 * @return array
 */
function pg_office_formula_reference($node)
{
    $node = pg_office_formula_ungroup($node);

    while (($node['type'] === 'unary') && ($node['op'] === '+')) {
        $node = pg_office_formula_ungroup($node['operand']);
    }

    return $node;
}

/**
 * One cell's value from the cells given, null when it is empty.
 *
 * @param array $cells
 * @param int $row
 * @param int $column
 * @return mixed
 */
function pg_office_formula_cell_value($cells, $row, $column)
{
    if (!isset($cells[$row]) || !is_array($cells[$row]) || !array_key_exists($column, $cells[$row])) {
        return null;
    }

    $value = $cells[$row][$column];

    return ($value === '') ? null : $value;
}

/**
 * A number, or #NUM! when it is too large for one.
 *
 * @param float $value
 * @return float|array
 */
function pg_office_formula_finite($value)
{
    if (!is_finite($value)) {
        return pg_office_formula_error('#NUM!');
    }

    // A negative zero is written by Excel as 0.
    return ($value == 0) ? 0.0 : $value;
}

/**
 * A value as a number for arithmetic, the way Excel converts it: empty is 0,
 * TRUE 1 and FALSE 0, a text that reads as a number ("12", " 1.5 ", "-3e2",
 * "50%") that number, any other text #VALUE!; an error stays the error. Only
 * ASCII white space is passed over: a no-break space is not a space here,
 * as in Excel.
 *
 * @param mixed $value
 * @return float|array
 */
function pg_office_formula_number($value)
{
    if (pg_office_formula_is_error($value)) {
        return $value;
    }

    if ($value === null) {
        return 0.0;
    }

    if (is_bool($value)) {
        return $value ? 1.0 : 0.0;
    }

    if (is_int($value) || is_float($value)) {
        return (float) $value;
    }

    if (is_string($value) && preg_match('/^[ \t\n\x0B\f\r]*([+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)(?:[eE][+-]?[0-9]+)?)[ \t\n\x0B\f\r]*(%?)[ \t\n\x0B\f\r]*$/', $value, $match)) {
        $number = (float) $match[1];

        return pg_office_formula_finite(($match[2] === '%') ? $number / 100 : $number);
    }

    return pg_office_formula_error('#VALUE!');
}

/**
 * A node's value as a number or an error.
 *
 * @param array $node
 * @param array $cells
 * @return float|array
 */
function pg_office_formula_evaluate($node, $cells)
{
    return pg_office_formula_number(pg_office_formula_result($node, $cells));
}

/**
 * A node's value as Excel passes it on: a number, a text, a logical value, an
 * error value, or null for a reference to an empty cell. A cell gives its
 * value as it is and a leading plus does nothing, as in Excel; arithmetic,
 * a leading minus and the percent sign give a number, a comparison a logical
 * value.
 *
 * @param array $node
 * @param array $cells
 * @return float|string|bool|array|null
 */
function pg_office_formula_result($node, $cells)
{
    switch ($node['type']) {
        case 'number':
            return (float) $node['value'];
        case 'cell':
            return pg_office_formula_cell_value($cells, $node['row'], $node['column']);
        case 'group':
            return pg_office_formula_result($node['inner'], $cells);
        case 'unary':
            if ($node['op'] === '+') {
                return pg_office_formula_result($node['operand'], $cells);
            }

            $operand = pg_office_formula_evaluate($node['operand'], $cells);

            return pg_office_formula_is_error($operand) ? $operand : pg_office_formula_finite(-$operand);
        case 'percent':
            $operand = pg_office_formula_evaluate($node['operand'], $cells);

            return pg_office_formula_is_error($operand) ? $operand : pg_office_formula_finite($operand / 100);
        case 'binary':
            return pg_office_formula_binary($node, $cells);
        case 'function':
            return pg_office_formula_call($node, $cells);
    }

    // A range outside a function's arguments is refused by the reader.
    return pg_office_formula_error('#VALUE!');
}

/**
 * An operator's value: + - * / ^ over numbers, a comparison over the values
 * as they are. The first error met, left to right, is the value.
 *
 * @param array $node
 * @param array $cells
 * @return float|bool|array
 */
function pg_office_formula_binary($node, $cells)
{
    $compare = in_array($node['op'], array('=', '<>', '<', '>', '<=', '>='), true);
    $left = $compare ? pg_office_formula_result($node['left'], $cells) : pg_office_formula_evaluate($node['left'], $cells);

    if (pg_office_formula_is_error($left)) {
        return $left;
    }

    $right = $compare ? pg_office_formula_result($node['right'], $cells) : pg_office_formula_evaluate($node['right'], $cells);

    if (pg_office_formula_is_error($right)) {
        return $right;
    }

    switch ($node['op']) {
        case '+':
            return pg_office_formula_finite($left + $right);
        case '-':
            return pg_office_formula_finite($left - $right);
        case '*':
            return pg_office_formula_finite($left * $right);
        case '/':
            return ($right == 0) ? pg_office_formula_error('#DIV/0!') : pg_office_formula_finite($left / $right);
        case '^':
            return pg_office_formula_power($left, $right);
    }

    $order = pg_office_formula_compare($left, $right);

    switch ($node['op']) {
        case '=':
            return $order === 0;
        case '<>':
            return $order !== 0;
        case '<':
            return $order < 0;
        case '>':
            return $order > 0;
        case '<=':
            return $order <= 0;
    }

    return $order >= 0;
}

/**
 * A power as Excel gives it: 0^0 is #NUM!, 0 to a negative power #DIV/0!, a
 * negative base to a fraction (no real root) or a result too large #NUM!.
 *
 * @param float $base
 * @param float $exponent
 * @return float|array
 */
function pg_office_formula_power($base, $exponent)
{
    if ($base == 0) {
        if ($exponent == 0) {
            return pg_office_formula_error('#NUM!');
        }

        if ($exponent < 0) {
            return pg_office_formula_error('#DIV/0!');
        }
    }

    $value = pow((float) $base, (float) $exponent);

    return is_nan($value) ? pg_office_formula_error('#NUM!') : pg_office_formula_finite($value);
}

/**
 * Two values in Excel's order: -1, 0 or 1. Numbers come before texts and
 * texts before logical values; an empty cell is 0 beside a number, the empty
 * text beside a text and FALSE beside a logical value. Numbers are compared
 * as Excel shows them, to 15 significant digits (0.1+0.2 equals 0.3); texts
 * without regard to the case of the letters A to Z.
 *
 * @param mixed $left Not an error value.
 * @param mixed $right Not an error value.
 * @return int
 */
function pg_office_formula_compare($left, $right)
{
    if (($left === null) && ($right === null)) {
        return 0;
    }

    $blanks = array(0 => 0.0, 1 => '', 2 => false);
    $left_rank = pg_office_formula_compare_rank($left);
    $right_rank = pg_office_formula_compare_rank($right);

    if ($left === null) {
        $left = $blanks[$right_rank];
        $left_rank = $right_rank;
    } elseif ($right === null) {
        $right = $blanks[$left_rank];
        $right_rank = $left_rank;
    }

    if ($left_rank !== $right_rank) {
        return ($left_rank < $right_rank) ? -1 : 1;
    }

    if ($left_rank === 0) {
        $left = (float) sprintf('%.15G', (float) $left);
        $right = (float) sprintf('%.15G', (float) $right);
    } elseif ($left_rank === 1) {
        $upper = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $lower = 'abcdefghijklmnopqrstuvwxyz';
        $left = strcmp(strtr($left, $upper, $lower), strtr($right, $upper, $lower));
        $right = 0;
    } else {
        $left = (int) $left;
        $right = (int) $right;
    }

    return ($left < $right) ? -1 : (($left > $right) ? 1 : 0);
}

/**
 * A value's place in Excel's order of kinds: 0 a number (or an empty cell),
 * 1 a text, 2 a logical value.
 *
 * @param mixed $value
 * @return int
 */
function pg_office_formula_compare_rank($value)
{
    if (is_bool($value)) {
        return 2;
    }

    return is_string($value) ? 1 : 0;
}

/**
 * A value as a condition: a number is true unless 0, an empty cell false, a
 * logical value itself; a text is #VALUE! and an error stays the error.
 *
 * @param mixed $value
 * @return bool|array
 */
function pg_office_formula_condition($value)
{
    if (pg_office_formula_is_error($value)) {
        return $value;
    }

    if (($value === null) || is_bool($value)) {
        return (bool) $value;
    }

    if (is_int($value) || is_float($value)) {
        return $value != 0;
    }

    return pg_office_formula_error('#VALUE!');
}

/**
 * What a function's argument hands over: the area of a reference (a cell or
 * a range, bracketed or not, or the one IF chooses, as Excel's IF passes a
 * reference on) as [area => [first row, first column, last row, last column]],
 * or any other argument's value as [value => value].
 *
 * @param array $node
 * @param array $cells
 * @return array
 */
function pg_office_formula_target($node, $cells)
{
    $node = pg_office_formula_ungroup($node);

    if ($node['type'] === 'cell') {
        return array('area' => array($node['row'], $node['column'], $node['row'], $node['column']));
    }

    if ($node['type'] === 'range') {
        return array('area' => pg_office_formula_area($node));
    }

    if (($node['type'] === 'function') && ($node['name'] === 'IF')) {
        $condition = pg_office_formula_condition(pg_office_formula_result($node['arguments'][0], $cells));

        if (pg_office_formula_is_error($condition)) {
            return array('value' => $condition);
        }

        return pg_office_formula_target($node['arguments'][$condition ? 1 : 2], $cells);
    }

    return array('value' => pg_office_formula_result($node, $cells));
}

/**
 * A function's value.
 *
 * IF works out its condition and only the answer it chooses, which it gives
 * as it is (a cell as =A1 gives it); IFERROR gives its second argument when
 * the first is an error value; NOT turns a condition round. AND and OR are
 * worked out by pg_office_formula_logical(), the rounding and arithmetic
 * functions by pg_office_formula_arithmetic().
 *
 * For the others (SUM, AVERAGE, MIN, MAX, COUNT, PRODUCT, MEDIAN) a
 * reference argument gives its numbers only: text, logical values and empty
 * cells are left out. Any other argument is worked out and counts as one
 * number. An error met is the function's value, but COUNT counts past it.
 * With no number PRODUCT is 0 and MEDIAN #NUM!.
 *
 * @param array $node
 * @param array $cells
 * @return float|string|bool|array|null
 */
function pg_office_formula_call($node, $cells)
{
    $arguments = $node['arguments'];

    switch ($node['name']) {
        case 'IF':
            $condition = pg_office_formula_condition(pg_office_formula_result($arguments[0], $cells));

            if (pg_office_formula_is_error($condition)) {
                return $condition;
            }

            return pg_office_formula_result($arguments[$condition ? 1 : 2], $cells);
        case 'IFERROR':
            $value = pg_office_formula_result($arguments[0], $cells);

            if (pg_office_formula_is_error($value)) {
                $value = pg_office_formula_result($arguments[1], $cells);
            }

            // Its result is a value, not a reference: an empty cell is 0.
            return ($value === null) ? 0.0 : $value;
        case 'NOT':
            $condition = pg_office_formula_condition(pg_office_formula_result($arguments[0], $cells));

            return pg_office_formula_is_error($condition) ? $condition : !$condition;
        case 'AND':
        case 'OR':
            return pg_office_formula_logical($node, $cells);
        case 'ROUND':
        case 'ROUNDUP':
        case 'ROUNDDOWN':
        case 'ABS':
        case 'SQRT':
        case 'POWER':
        case 'MOD':
            return pg_office_formula_arithmetic($node, $cells);
    }

    $count = ($node['name'] === 'COUNT');
    $numbers = array();

    foreach ($arguments as $argument) {
        $target = pg_office_formula_target($argument, $cells);

        if (isset($target['area'])) {
            foreach (pg_office_formula_area_values($cells, $target['area']) as $value) {
                if (pg_office_formula_is_error($value)) {
                    if (!$count) {
                        return $value;
                    }
                } elseif (is_int($value) || is_float($value)) {
                    $numbers[] = (float) $value;
                }
            }

            continue;
        }

        $value = pg_office_formula_number($target['value']);

        if (pg_office_formula_is_error($value)) {
            if (!$count) {
                return $value;
            }

            continue;
        }

        $numbers[] = $value;
    }

    switch ($node['name']) {
        case 'COUNT':
            return (float) count($numbers);
        case 'SUM':
            return pg_office_formula_finite(array_sum($numbers));
        case 'AVERAGE':
            if (!$numbers) {
                return pg_office_formula_error('#DIV/0!');
            }

            return pg_office_formula_finite(array_sum($numbers) / count($numbers));
        case 'MIN':
            return $numbers ? min($numbers) : 0.0;
        case 'MAX':
            return $numbers ? max($numbers) : 0.0;
        case 'PRODUCT':
            $product = $numbers ? 1.0 : 0.0;

            foreach ($numbers as $one) {
                $product *= $one;
            }

            return pg_office_formula_finite($product);
        case 'MEDIAN':
            if (!$numbers) {
                return pg_office_formula_error('#NUM!');
            }

            sort($numbers);
            $middle = (int) floor(count($numbers) / 2);

            return pg_office_formula_finite((count($numbers) % 2) ? $numbers[$middle] : ($numbers[$middle - 1] + $numbers[$middle]) / 2);
    }

    return pg_office_formula_error('#VALUE!');
}

/**
 * ROUND, ROUNDUP, ROUNDDOWN, ABS, SQRT, POWER or MOD: each argument worked
 * out as one number, as arithmetic converts it; the first error met is the
 * value. SQRT of a negative number is #NUM!; POWER is the value of ^; MOD
 * takes the divisor's sign (MOD(-7,3) is 2) and a divisor of 0 is #DIV/0!.
 *
 * @param array $node
 * @param array $cells
 * @return float|array
 */
function pg_office_formula_arithmetic($node, $cells)
{
    $numbers = array();

    foreach ($node['arguments'] as $argument) {
        $value = pg_office_formula_evaluate($argument, $cells);

        if (pg_office_formula_is_error($value)) {
            return $value;
        }

        $numbers[] = $value;
    }

    switch ($node['name']) {
        case 'ABS':
            return pg_office_formula_finite(abs($numbers[0]));
        case 'SQRT':
            return ($numbers[0] < 0) ? pg_office_formula_error('#NUM!') : pg_office_formula_finite(sqrt($numbers[0]));
        case 'POWER':
            return pg_office_formula_power($numbers[0], $numbers[1]);
        case 'MOD':
            if ($numbers[1] == 0) {
                return pg_office_formula_error('#DIV/0!');
            }

            // fmod() is exact and takes the sign of the number; Excel's
            // remainder takes the divisor's.
            $rest = fmod($numbers[0], $numbers[1]);

            if (($rest != 0) && (($rest < 0) !== ($numbers[1] < 0))) {
                $rest += $numbers[1];
            }

            return pg_office_formula_finite($rest);
    }

    return pg_office_formula_round($numbers[0], $numbers[1], $node['name']);
}

/**
 * A number rounded to a number of digits as Excel rounds it: ROUND half away
 * from zero, ROUNDUP away from zero, ROUNDDOWN toward zero; negative digits
 * round left of the point, a fraction of a digit is cut off. Excel rounds
 * what it shows, the number's 15 significant digits: 2.675 is held a hair
 * below as a double, yet ROUND(2.675,2) is 2.68.
 *
 * The rounding is done on the decimal text of those 15 digits, never by
 * round(): the browser's twin writes the same text and takes the same steps,
 * so both give the same double.
 *
 * @param float $value
 * @param float $digits
 * @param string $name ROUND, ROUNDUP or ROUNDDOWN.
 * @return float|array
 */
function pg_office_formula_round($value, $digits, $name)
{
    $digits = max(-400.0, min(400.0, (float) $digits));
    $digits = (int) (($digits < 0) ? ceil($digits) : floor($digits));

    if ($value == 0) {
        return 0.0;
    }

    list($shown, $exponent) = pg_office_formula_shown_digits(abs($value));

    // How many of the 15 digits stand at the place 10^-digits or above.
    $kept = $exponent + $digits + 1;

    if ($kept >= 15) {
        $text = $shown . 'E' . ($exponent - 14);
    } else {
        $head = ($kept > 0) ? substr($shown, 0, $kept) : '0';
        $rest = ($kept > 0) ? substr($shown, $kept) : str_repeat('0', -$kept) . $shown;

        if ($name === 'ROUND') {
            $up = ((int) $rest[0] >= 5);
        } else {
            $up = ($name === 'ROUNDUP') && (trim($rest, '0') !== '');
        }

        $text = ($up ? pg_office_formula_digits_up($head) : $head) . 'E' . (-$digits);
    }

    $rounded = (float) $text;

    return pg_office_formula_finite(($value < 0) ? -$rounded : $rounded);
}

/**
 * A positive number's 15 significant digits as Excel shows them and the
 * power of ten of the first: 2.675 gives ['267500000000000', 0]. They are
 * read off the number's 25-digit text, rounded half away from zero on the
 * 16th digit: sprintf() rounds a tie to even and the browser's
 * toExponential() away from zero, so neither rounds to 15 digits itself.
 *
 * @param float $value Above 0.
 * @return array [digits, exponent]
 */
function pg_office_formula_shown_digits($value)
{
    list($mantissa, $exponent) = explode('E', sprintf('%.24E', $value));
    $all = str_replace('.', '', $mantissa);
    $digits = substr($all, 0, 15);
    $exponent = (int) $exponent;

    if ((int) $all[15] >= 5) {
        $digits = pg_office_formula_digits_up($digits);

        if (strlen($digits) > 15) {
            $digits = substr($digits, 0, 15);
            $exponent++;
        }
    }

    return array($digits, $exponent);
}

/**
 * A text of decimal digits plus one in its last place: "129" gives "130",
 * "99" gives "100".
 *
 * @param string $digits
 * @return string
 */
function pg_office_formula_digits_up($digits)
{
    $place = strlen($digits) - 1;

    while (($place >= 0) && ($digits[$place] === '9')) {
        $digits[$place] = '0';
        $place--;
    }

    return ($place < 0) ? '1' . $digits : substr_replace($digits, (string) ((int) $digits[$place] + 1), $place, 1);
}

/**
 * AND (every condition holds) or OR (one holds). A reference argument gives
 * its logical values and numbers (true unless 0), its texts and empty cells
 * left out; any other argument is one condition, a text there #VALUE!. With
 * no condition at all the value is #VALUE!; an error met is the value.
 *
 * @param array $node
 * @param array $cells
 * @return bool|array
 */
function pg_office_formula_logical($node, $cells)
{
    $found = array();

    foreach ($node['arguments'] as $argument) {
        $target = pg_office_formula_target($argument, $cells);
        $values = isset($target['area']) ? pg_office_formula_area_values($cells, $target['area']) : array($target['value']);

        foreach ($values as $value) {
            if (pg_office_formula_is_error($value)) {
                return $value;
            }

            if (is_bool($value)) {
                $found[] = $value;
            } elseif (is_int($value) || is_float($value)) {
                $found[] = ($value != 0);
            } elseif (is_string($value) && !isset($target['area'])) {
                return pg_office_formula_error('#VALUE!');
            }
        }
    }

    if (!$found) {
        return pg_office_formula_error('#VALUE!');
    }

    return ($node['name'] === 'AND') ? !in_array(false, $found, true) : in_array(true, $found, true);
}

/**
 * The values of the cells given inside an area, row by row, left to right;
 * empty cells are left out. Only the cells given are visited, and of those
 * only the rows and columns inside the area when it is the smaller part:
 * a running total down a long sheet reads each row's range at the cost of
 * its own cells, not of the whole sheet.
 *
 * @param array $cells
 * @param array $area [first row, first column, last row, last column]
 * @return array
 */
function pg_office_formula_area_values($cells, $area)
{
    $values = array();

    foreach (pg_office_formula_area_keys($cells, $area[0], $area[2]) as $row) {
        if (!is_array($cells[$row])) {
            continue;
        }

        foreach (pg_office_formula_area_keys($cells[$row], $area[1], $area[3]) as $column) {
            $value = $cells[$row][$column];

            if (($value !== null) && ($value !== '')) {
                $values[] = $value;
            }
        }
    }

    return $values;
}

/**
 * The whole-number keys of a list from the first to the last, in order:
 * counted through when the span is no longer than the list, else picked
 * from the list and sorted.
 *
 * @param array $list
 * @param int   $first
 * @param int   $last
 * @return array
 */
function pg_office_formula_area_keys($list, $first, $last)
{
    $keys = array();

    if (($last - $first) < count($list)) {
        for ($key = $first; $key <= $last; $key++) {
            if (array_key_exists($key, $list)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    foreach ($list as $key => $unused) {
        if (is_int($key) && ($key >= $first) && ($key <= $last)) {
            $keys[] = $key;
        }
    }

    sort($keys);

    return $keys;
}
