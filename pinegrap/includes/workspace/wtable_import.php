<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a CSV or spreadsheet file brought into a workflow table: a new
 * table whose columns are the file's header row, each with a type guessed
 * from its values, or rows added to a table the person may write, the
 * file's columns matched to the table's by name.
 *
 * The first part needs no database: reading the file, the header names, the
 * guess of a column's type and options, the matching by name, and turning
 * one typed value into what the store's cell check takes. A value it cannot
 * read is handed over as written, so that the store refuses it with its own
 * code. The second part writes: the table and its columns through the
 * store's own functions, and every row through ws_wtable_row_create(), so
 * the row limit, the cell checks and the rights stay the store's alone.
 * Rows brought in this way announce no webhook each (one listing tells a
 * receiver more than thousands of events).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// How a cell is read as a date or a number.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_cell.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/csv_row_read.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/markdown.php');

/**
 * The column types an import guesses or lets the person choose; a list is
 * never guessed, only chosen.
 */
function ws_wtable_import_types()
{
    return array('text', 'number', 'money', 'date', 'status', 'checkbox', 'list');
}

/**
 * A value of the file as the items of a list, as the download writes a
 * list cell (ws_wtable_export_list_text()): one a line when the value holds
 * a line break (the older downloads and items holding a comma), else split
 * at a comma followed by a space; a comma alone ("2,5") stays in its item.
 * Empty items dropped. Pure.
 *
 * @param string $text
 * @return string[]
 */
function ws_wtable_import_list_items($text)
{
    $text = (string) $text;
    $items = preg_match('/[\r\n]/', $text) ? preg_split('/\r\n|\r|\n/', $text) : preg_split('/,[ \t]+/', $text);

    return array_values(array_filter(array_map('trim', $items), 'strlen'));
}

/**
 * The column names of a file's header row: an empty name is "Column N", a
 * name met before gets " 2", " 3"..., each cut to the store's name length.
 *
 * @param array $header
 * @return string[]
 */
function ws_wtable_import_names($header)
{
    $most = ws_wtable_limits()['name'];
    $names = array();
    $seen = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

    foreach (array_values((array) $header) as $i => $name) {
        $name = trim(preg_replace('/\s+/u', ' ', (string) $name));
        $name = ($name === '') ? lang(array('string' => 'Column {var:1}', 'vars' => $i + 1)) : $name;
        $name = mb_substr($name, 0, $most - 4);
        $base = $name;
        $n = 1;

        while (isset($seen[ws_fold($name)])) {
            $name = $base . ' ' . (++$n);
        }

        $seen[ws_fold($name)] = true;
        $names[] = $name;
    }

    return $names;
}

/**
 * A number as written in a file, as the store takes it ("1234.5"), or null
 * (pg_import_cell_number(); (200,00) and 200,00- are negative,
 * pg_import_cell_minus()). A lone mark before three digits groups thousands
 * when the site does not write decimals with it, as ws_calc_number() reads it.
 *
 * @param string $text
 * @return string|null
 */
function ws_wtable_import_number($text)
{
    // A small figure as a spreadsheet saves it to a CSV: 0,00004 as 4E-05.
    if (preg_match('/^[-+]?[1-9](?:[.,][0-9]+)?E-[0-9]{2}$/', trim((string) $text))) {
        return ltrim(pg_sheet_small_number_text(str_replace(',', '.', trim((string) $text))), '+');
    }

    $text = pg_import_cell_minus($text);

    return pg_import_cell_number($text, ws_calc_decimal_comma() ? '.' : ',');
}

/**
 * An amount of money as written in a file: the number, and the currency its
 * sign or code names ('' for none), or null when it is no amount.
 *
 * @param string $text
 * @return array|null amount (as ws_wtable_import_number()), currency
 */
function ws_wtable_import_money($text)
{
    $signs = array('₺' => 'TRY', 'TL' => 'TRY', '$' => 'USD', '€' => 'EUR', '£' => 'GBP');
    $text = pg_import_cell_minus($text);
    $currency = '';
    $minus = '';

    // A sign before the currency (-$12.50, -₺12,50) belongs to the amount.
    if (preg_match('/^([-+])\s*([^-+0-9.,\s].*)$/u', $text, $parts)) {
        $minus = $parts[1];
        $text = $parts[2];
    }

    if (preg_match('/^(.*?)\s*\b([A-Z]{3})$/u', $text, $parts) || preg_match('/^([A-Z]{3})\b\s*(.*)$/u', $text, $parts)) {
        $code = preg_match('/^[A-Z]{3}$/', $parts[1]) ? $parts[1] : $parts[2];
        $text = preg_match('/^[A-Z]{3}$/', $parts[1]) ? $parts[2] : $parts[1];
        $currency = $code;
    } else {
        foreach ($signs as $sign => $code) {
            $at = mb_strpos($text, $sign);

            if (($at === 0) || (($at !== false) && ($at === mb_strlen($text) - mb_strlen($sign)))) {
                $text = trim(str_replace($sign, '', $text));
                $currency = $code;
                break;
            }
        }
    }

    $amount = ws_wtable_import_number($minus . $text);

    return ($amount === null) ? null : array('amount' => $amount, 'currency' => $currency);
}

/**
 * Is a code one of ws_wtable_import_currencies()? The site's own currencies
 * are read only for a code whose sign the import does not know.
 *
 * @param string $code
 * @return bool
 */
function ws_wtable_import_currency_known($code)
{
    return in_array($code, array('TRY', 'USD', 'EUR', 'GBP'), true) || (($code !== '') && in_array($code, ws_wtable_import_currencies(), true));
}

/**
 * Does an amount name another currency than its column's? A column without
 * one is in the site's currency. Three letters that are no currency
 * ("100 NET") name none.
 *
 * @param string $named  the amount's currency, '' for none
 * @param string $column the column's currency, '' for the site's
 * @return bool
 */
function ws_wtable_import_other_currency($named, $column)
{
    $named = strtoupper((string) $named);
    $column = strtoupper(((string) $column !== '') ? (string) $column : (defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : ''));

    return ($named !== '') && ($column !== '') && ($named !== $column) && ws_wtable_import_currency_known($named);
}

/**
 * A date as written in a file, day and month in the site's order, with an
 * optional time (pg_import_cell_date()).
 *
 * @param string $text
 * @return array|null date (YYYY-MM-DD), time (HH:MM, '' for none)
 */
function ws_wtable_import_date($text)
{
    return pg_import_cell_date($text);
}

/**
 * Does a file column read dates when it fills a column of this type: a date
 * column, and at least one cell with something in it? The step before the
 * import then names the date order (pg_import_cell_date_order_text()). Pure.
 *
 * @param string   $type   the type of the column it fills
 * @param string[] $values the file column's cells
 * @return bool
 */
function ws_wtable_import_reads_dates($type, $values)
{
    return ((string) $type === 'date') && (trim(implode('', array_map('strval', (array) $values))) !== '');
}

/**
 * A tick as written in a file: yes or no in any panel language
 * (pg_yes_no_words()), true or false as a spreadsheet writes them in those
 * languages, x, ✓, and 1 or 0 when $digits is set. Null when it is none of
 * them.
 *
 * @param string $text
 * @param bool   $digits
 * @return bool|null
 */
function ws_wtable_import_checkbox($text, $digits = true)
{
    // DOĞRU and YANLIŞ are what Turkish Excel writes for TRUE and FALSE,
    // WAHR, VERDADERO and VRAI the German, Spanish and French ones;
    // mb_strtolower() makes YANLIŞ "yanliş" (I lowers to a dotted i).
    $words = pg_yes_no_words() + array('true' => true, 'false' => false, 'doğru' => true, 'yanlış' => false, 'yanliş' => false,
        'wahr' => true, 'falsch' => false, 'verdadero' => true, 'falso' => false, 'vrai' => true, 'faux' => false,
        'x' => true, '✓' => true, '✔' => true);
    $key = mb_strtolower(trim((string) $text));

    if (isset($words[$key])) {
        return $words[$key];
    }

    if ($digits && (($key === '1') || ($key === '0'))) {
        return ($key === '1');
    }

    return null;
}

/**
 * Is a value written as a code rather than a quantity: a leading + or 0
 * before a digit (a phone number, a postal code), or digits grouped by
 * spaces other than in thousands (532 123 45 67)? Read as a number it
 * would lose the zero and the spacing. A code in brackets or with a minus
 * behind, (0212), is one too. Pure.
 *
 * @param string $text
 * @return bool
 */
function ws_wtable_import_code_like($text)
{
    $text = trim(str_replace(array("\u{00A0}", "\u{2009}", "\u{202F}", "\u{2212}"), array(' ', ' ', ' ', '-'), (string) $text));
    $text = preg_replace(array('/^\((.*)\)$/', '/-$/'), '$1', $text);
    $text = trim($text);

    if (preg_match('/^(?:\+|0[0-9])/', $text)) {
        return true;
    }

    return (bool) preg_match('/[0-9] +[0-9]/', $text) && !preg_match('/^-?[0-9]{1,3}(?: [0-9]{3})+(?:[.,][0-9]+)?$/', $text);
}

/**
 * Do all the filled cells of a column read as numbers or amounts? Brackets
 * and a minus behind count as a sign only beside a cell written without
 * them: (12), (13) alone are the numbers of notes. Pure but for $read.
 *
 * @param string[] $values the filled cells
 * @param callable $read   ws_wtable_import_number() or ws_wtable_import_money()
 * @return bool
 */
function ws_wtable_import_all_read($values, $read)
{
    $plain = false;

    foreach ((array) $values as $value) {
        if ($read($value) === null) {
            return false;
        }

        $plain = $plain || !preg_match('/\(|[0-9]\D*[-\x{2212}]\D*$/u', (string) $value);
    }

    return $plain;
}

/**
 * The type a column's values suggest, with the options it is made with.
 * Every non-empty value must read as the type: a tick word, a date, an
 * amount with a currency, a number (both by ws_wtable_import_all_read()) not
 * written as a code (ws_wtable_import_code_like()) and inside the number column's range
 * (under 10^15); few labels repeated make a status;
 * anything else is text. People and record links are never guessed.
 *
 * @param string[]   $values
 * @param array|null $known the site's currency codes, null reads them
 * @return array type, options
 */
function ws_wtable_import_guess($values, $known = null)
{
    $filled = array();

    foreach ((array) $values as $value) {
        if (trim((string) $value) !== '') {
            $filled[] = trim((string) $value);
        }
    }

    if (empty($filled)) {
        return array('type' => 'text', 'options' => array());
    }

    $all = function ($read) use ($filled) {
        foreach ($filled as $value) {
            if ($read($value) === null) {
                return false;
            }
        }

        return true;
    };

    if ($all(function ($value) { return ws_wtable_import_checkbox($value, false); })) {
        return array('type' => 'checkbox', 'options' => array());
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

    foreach (array('date', 'money', 'number', 'status') as $type) {
        if ($type === 'money') {
            $marked = array();

            foreach ($filled as $value) {
                $money = ws_wtable_import_money($value);

                if ($money && ($money['currency'] !== '')) {
                    $marked[$money['currency']] = true;
                }
            }

            // Three letters that are no currency are a unit or a shelf mark
            // ("3 PCS", "823 ROW"): text keeps them.
            if ((count($marked) === 1) && !ws_wtable_import_currency_used((string) key($marked), $known)) {
                continue;
            }

            // Amounts in two currencies are no one column's money: text
            // keeps both.
            if ((count($marked) !== 1) || !ws_wtable_import_all_read($filled, 'ws_wtable_import_money')) {
                continue;
            }
        } elseif (($type === 'date') && !$all('ws_wtable_import_date')) {
            continue;
        } elseif (($type === 'number') && (!ws_wtable_import_all_read($filled, 'ws_wtable_import_number') || array_filter($filled, 'ws_wtable_import_code_like')
            || array_filter($filled, function ($value) { return abs((float) ws_wtable_import_number($value)) >= 1e15; }))) {
            // A figure the number column refuses (out_of_range), an order
            // or card number of 16 digits, keeps the column text.
            continue;
        } elseif ($type === 'status') {
            $labels = array_unique(array_map('ws_fold', $filled));

            if ((count($filled) < 4) || (count($labels) > 10) || (count($labels) * 2 > count($filled))) {
                continue;
            }

            foreach ($filled as $value) {
                if (mb_strlen($value) > ws_wtable_limits()['status_label']) {
                    continue 2;
                }
            }
        }

        return array('type' => $type, 'options' => ws_wtable_import_options($type, $filled));
    }

    return array('type' => 'text', 'options' => array());
}

/**
 * How many decimals a figure of ws_wtable_import_number() is written with;
 * the 0 the download closes 1.234 with (ws_wtable_export_figure()) is not
 * one of them. Pure.
 *
 * @param string $number
 * @return int
 */
function ws_wtable_import_decimals($number)
{
    $at = strpos($number, '.');
    $decimals = ($at === false) ? 0 : strlen($number) - $at - 1;

    return (($decimals === 4) && (substr($number, -1) === '0')) ? 3 : $decimals;
}

/**
 * The options a column of a type is made with, from its values: a number's
 * decimals (the most written, 0-6), money's currency (the first named, else
 * the heading's) with 2 decimals, or 3 when an amount is written with
 * exactly three, whether a date keeps a time, a status's choices (each label
 * once, in the order met), a list of numbers when every item is one.
 *
 * @param string   $type
 * @param string[] $values
 * @param string   $currency the currency the column's heading names, '' for none
 * @return array
 */
function ws_wtable_import_options($type, $values, $currency = '')
{
    $values = array_filter(array_map('trim', array_map('strval', (array) $values)), 'strlen');

    switch ($type) {
        case 'list':
            $items = array();

            foreach ($values as $value) {
                $items = array_merge($items, ws_wtable_import_list_items($value));
            }

            return array('of' => ws_wtable_import_all_read($items, 'ws_wtable_import_number') ? 'number' : 'text');

        case 'number':
            $decimals = 0;

            foreach ($values as $value) {
                $decimals = max($decimals, min(6, ws_wtable_import_decimals((string) ws_wtable_import_number($value))));
            }

            return array('decimals' => $decimals);

        case 'money':
            $named = '';
            $decimals = 0;

            foreach ($values as $value) {
                $money = ws_wtable_import_money($value);
                $named = ($money && ($named === '')) ? $money['currency'] : $named;
                $decimals = max($decimals, $money ? ws_wtable_import_decimals(rtrim($money['amount'], '0')) : 0);
            }

            return array('decimals' => ($decimals === 3) ? 3 : 2, 'currency' => ($named !== '') ? $named : (string) $currency);

        case 'date':
            foreach ($values as $value) {
                $date = ws_wtable_import_date($value);

                if ($date && ($date['time'] !== '') && ($date['time'] !== '00:00')) {
                    return array('time' => true);
                }
            }

            return array('time' => false);

        case 'status':
            $labels = array();

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

            foreach ($values as $value) {
                $labels[ws_fold($value)] = isset($labels[ws_fold($value)]) ? $labels[ws_fold($value)] : $value;
            }

            return array('choices' => ws_wtable_screen_status_choices(implode("\n", $labels)));
    }

    return array();
}

/**
 * One value of the file as the store's cell check takes it for a column:
 * a number, money in minor units (rounded, never cut), a date in the
 * column's form, a status's key by its label, a tick, a colleague by
 * name or user name ($people), a record link from kind:id, a list as
 * ws_wtable_import_list_items() splits it (numbers read as a number column
 * reads them). A value it cannot read is given as written, so that the
 * store answers with its own code.
 *
 * @param array  $column type, options
 * @param string $text
 * @param array  $people name or user name folded (ws_fold()) => user id;
 *                       under WS_WTABLE_LINKS_KEY, by row link column id,
 *                       the linked rows by their text folded and #N
 *                       (ws_wtable_import_people())
 * @return mixed
 */
function ws_wtable_import_cell($column, $text, $people = array())
{
    $type = (string) ($column['type'] ?? '');
    $options = (array) ($column['options'] ?? array());
    $text = trim((string) $text);

    if ($text === '') {
        return null;
    }

    switch ($type) {
        case 'number':
            $number = ws_wtable_import_number($text);

            return ($number === null) ? $text : $number;

        case 'money':
            $money = ws_wtable_import_money($text);

            if ($money === null) {
                return $text;
            }

            // An amount in another currency would keep its figure and change
            // its worth: the store refuses it (currency_other).
            if (ws_wtable_import_other_currency($money['currency'], $options['currency'] ?? '')) {
                return array('currency' => $money['currency']);
            }

            $minor = round((float) $money['amount'] * pow(10, (int) ($options['decimals'] ?? 2)));

            // Past the store's range the range's edge is handed over as a
            // float, which the cell check refuses (out_of_range): cast to an
            // integer the amount would wrap to another one.
            return (abs($minor) >= 1e15) ? (($minor < 0) ? -1e15 : 1e15) : (int) $minor;

        case 'date':
            // Zeros only are how other systems write "no date".
            if (pg_date_input_zero($text)) {
                return null;
            }

            $date = ws_wtable_import_date($text);

            if ($date === null) {
                return $text;
            }

            if (!empty($options['time'])) {
                return $date['date'] . ' ' . (($date['time'] !== '') ? $date['time'] : '00:00');
            }

            return (($date['time'] === '') || ($date['time'] === '00:00')) ? $date['date'] : $text;

        case 'status':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

            foreach ((array) ($options['choices'] ?? array()) as $choice) {
                if ((ws_fold((string) $choice['label']) === ws_fold($text)) || ((string) $choice['key'] === $text)) {
                    return (string) $choice['key'];
                }
            }

            return $text;

        case 'checkbox':
            $tick = ws_wtable_import_checkbox($text);

            return ($tick === null) ? $text : $tick;

        case 'person':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

            return $people[ws_fold($text)] ?? (ctype_digit($text) ? (int) $text : $text);

        case 'link':
            return ws_wtable_screen_cell_from_form($column, $text);

        // A row link by the text the download writes (the linked row's key
        // or first text) or by #N; what matches no row stays as written, so
        // the store refuses it (not_row).
        case 'row':
            $rows = (array) ($people[WS_WTABLE_LINKS_KEY][(string) ($column['id'] ?? '')] ?? array());
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

            $folded = ws_fold($text);

            return $rows[$folded] ?? ($rows['#' . ltrim($folded, '#')] ?? $text);

        case 'list':
            $items = ws_wtable_import_list_items($text);

            if (ws_wtable_list_of($column) === 'number') {
                foreach ($items as $place => $item) {
                    $number = ws_wtable_import_number($item);
                    $items[$place] = ($number === null) ? $item : $number;
                }
            }

            return $items;
    }

    return $text;
}

/**
 * A heading as the download writes a money column's: its name, then its
 * currency in brackets (ws_wtable_export_sheet(), "Price (EUR)"). Null for
 * any other heading. Pure.
 *
 * @param string $name
 * @return array|null name, currency (three capitals)
 */
function ws_wtable_import_heading($name)
{
    if (!preg_match('/^(.*\S)\s*\(\s*([A-Za-z]{3})\s*\)$/us', trim((string) $name), $parts)) {
        return null;
    }

    return array('name' => $parts[1], 'currency' => strtoupper($parts[2]));
}

/**
 * Whether three letters beside a figure are a currency: one a country uses
 * (includes/install/countries.php, ISO 4217) or one the site keeps.
 *
 * @param string     $code
 * @param array|null $known the site's codes, null reads them
 * @return bool
 */
function ws_wtable_import_currency_used($code, $known = null)
{
    static $world = null;

    if ($world === null) {
        $path = PG_FUNCTIONS_DIR . '/includes/install/countries.php';
        $data = is_file($path) ? include $path : array();
        $world = array_merge(array('TRY', 'USD', 'EUR', 'GBP'), array_keys((array) ($data['currencies'] ?? array())));
    }

    return in_array($code, $world, true) || in_array($code, ($known === null) ? ws_wtable_import_currencies() : (array) $known, true);
}

/**
 * The currencies a heading may name: those whose sign the import reads
 * (ws_wtable_import_money()) and the site's own, so that "Price (NET)" or
 * "Fiyat (KDV)" names none.
 *
 * @return string[]
 */
function ws_wtable_import_currencies()
{
    static $codes = null;

    if ($codes === null) {
        $codes = array('TRY', 'USD', 'EUR', 'GBP');

        foreach (function_exists('db_values') ? (array) db_values("SELECT code FROM currencies") : array() as $code) {
            $codes[] = strtoupper(trim((string) $code));
        }

        $codes = array_values(array_unique(array_filter($codes, 'strlen')));
    }

    return $codes;
}

/**
 * The file's columns matched to a table's by name, case, dotted or dotless i
 * and spaces aside (ws_fold());
 * each table column takes one file column, a formula column none.
 *
 * A heading no column is called is read as a money column's download
 * heading (ws_wtable_import_heading()): "Price (EUR)" is the money column
 * Price in EUR. In another currency, or with none, that column is left
 * alone and the reason is told: the amounts would change their worth.
 *
 * @param string[]      $names   the file's column names
 * @param array         $columns column id => column (name, type, options)
 * @param string[]|null $known   the currencies a reason is told for, null for ws_wtable_import_currencies()
 * @return array map (file column index => column id), unmatched (names),
 *               reasons (file column index => column, currency (the file's), column_currency)
 */
function ws_wtable_import_match($names, $columns, $known = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

    $key = function ($name) {
        return ws_fold(trim(preg_replace('/\s+/u', ' ', (string) $name)));
    };

    $names = array_values((array) $names);
    $by_name = array();
    $money = array();

    foreach ((array) $columns as $id => $column) {
        if (ws_wtable_type_stores((string) $column['type']) && !isset($by_name[$key($column['name'])])) {
            $by_name[$key($column['name'])] = (int) $id;
        }

        if ((string) $column['type'] === 'money') {
            $money[$key($column['name'])][(int) $id] = strtoupper((string) ($column['options']['currency'] ?? ''));
        }
    }

    $map = array();
    $reasons = array();

    foreach ($names as $i => $name) {
        $id = $by_name[$key($name)] ?? 0;

        if (($id > 0) && !in_array($id, $map, true)) {
            $map[$i] = $id;
        }
    }

    // After every heading found by its whole name, so that a column really
    // called "Price (EUR)" is taken first.
    foreach ($names as $i => $name) {
        $heading = isset($map[$i]) ? null : ws_wtable_import_heading($name);
        $named = $heading ? ($money[$key($heading['name'])] ?? array()) : array();

        if (empty($named)) {
            continue;
        }

        $same = array_keys($named, $heading['currency'], true);

        foreach ($same as $id) {
            if (!in_array($id, $map, true)) {
                $map[$i] = $id;
                break;
            }
        }

        if (empty($same) && in_array($heading['currency'], ($known === null) ? ws_wtable_import_currencies() : $known, true)) {
            $id = (int) key($named);
            $reasons[$i] = array('column' => (string) $columns[$id]['name'], 'currency' => $heading['currency'], 'column_currency' => $named[$id]);
        }
    }

    ksort($map);

    return array('map' => $map, 'unmatched' => array_values(array_diff_key($names, $map)), 'reasons' => $reasons);
}

/**
 * Why a heading was not matched, in words (reasons of
 * ws_wtable_import_match()). Pure but for lang().
 *
 * @param array $reason column, currency, column_currency
 * @return string
 */
function ws_wtable_import_reason_text($reason)
{
    return ($reason['column_currency'] !== '')
        ? lang(array('string' => 'Not matched: the file is in {var:1}, the column {var:2} is in {var:3}.', 'vars' => array($reason['currency'], $reason['column'], $reason['column_currency'])))
        : lang(array('string' => 'Not matched: the file is in {var:1}, the column {var:2} has no currency.', 'vars' => array($reason['currency'], $reason['column'])));
}

/**
 * The cells of one file row for a table: column id => value for the store,
 * by the map of ws_wtable_import_match().
 *
 * @param array $row     the file row's values
 * @param array $map     file column index => column id
 * @param array $columns column id => column
 * @param array $people  as ws_wtable_import_cell()
 * @return array
 */
function ws_wtable_import_row_cells($row, $map, $columns, $people = array())
{
    $cells = array();

    foreach ((array) $map as $i => $id) {
        if (isset($columns[$id])) {
            $cells[$id] = ws_wtable_import_cell($columns[$id], (string) ($row[$i] ?? ''), $people);
        }
    }

    return $cells;
}

/**
 * The cells a file row fills, of ws_wtable_import_row_cells(): a value,
 * or an unticked box whose field the file wrote (no, 0), so that a keyed
 * import lays it over the row and unticks it; an empty field fills
 * nothing. Pure.
 *
 * @param array $row   the file row's values
 * @param array $map   file column index => column id
 * @param array $cells column id => value
 * @return array column id => value
 */
function ws_wtable_import_filled($row, $map, $cells)
{
    $written = array();

    foreach ((array) $map as $i => $id) {
        if (trim((string) ($row[$i] ?? '')) !== '') {
            $written[$id] = true;
        }
    }

    $filled = array();

    foreach ((array) $cells as $id => $value) {
        if (($value !== null) && (($value !== false) || isset($written[$id]))) {
            $filled[$id] = $value;
        }
    }

    return $filled;
}

/**
 * A file's bytes as UTF-8 text when they start with a UTF-16 byte order
 * mark (FF FE little-endian, FE FF big-endian), the mark left out; null
 * for any other bytes. Pure.
 *
 * @param string $bytes
 * @return string|null
 */
function ws_wtable_import_utf16($bytes)
{
    $bytes = (string) $bytes;
    $mark = substr($bytes, 0, 2);

    if (($mark !== "\xFF\xFE") && ($mark !== "\xFE\xFF")) {
        return null;
    }

    // NULs are dropped: no value holds one, and a UTF-32 file (FF FE 00 00)
    // read as UTF-16 leaves one after every character.
    $text = (string) @mb_convert_encoding(substr($bytes, 2), 'UTF-8', ($mark === "\xFF\xFE") ? 'UTF-16LE' : 'UTF-16BE');

    return str_replace("\0", '', $text);
}

/**
 * A CSV or spreadsheet file as a table of trimmed values, blank lines
 * dropped: a spreadsheet through the product import's reader, a CSV with
 * the separator its first line uses most, a file not in UTF-8 read in the
 * code page of the site's own language (pg_csv_utf8_handle()). Reads one line
 * more than $max so that a longer file is told (more).
 *
 * The one reader of a table file: the bulk product drafts read through it
 * too (ws_bulk_file_table()), capped at a product card's rows.
 *
 * A .tsv is read as a CSV: its first line's tabs name the separator. A
 * CSV in UTF-16 is read from a UTF-8 copy (ws_wtable_import_utf16()).
 *
 * $encoding is the character set a person picked for a CSV or .tsv; one it
 * cannot be in is refused before a row is read (pg_csv_utf8_handle()).
 *
 * Every cell, the header's too and whatever the file's kind, loses the
 * formula guard of a CSV export (pg_csv_formula_unguard()): a guarded CSV
 * saved as a workbook keeps the apostrophe in its cells.
 *
 * @param string $path
 * @param string $file_name the name the person's machine gave it
 * @param int    $max       lines to keep, header included
 * @param int    $sheet     a workbook's worksheet, 0 for the first
 * @param string $encoding  'utf-8' or one of pg_office_csv_sets(), '' for none; a workbook has no use for it
 * @return array ok, error, table, more, set (pg_csv_read_state(), null for a workbook)
 */
function ws_wtable_import_file_table($path, $file_name, $max, $sheet = 0, $encoding = '')
{
    $fail = function ($error, $set = null) {
        return array('ok' => false, 'error' => $error, 'table' => array(), 'more' => false, 'set' => $set);
    };

    if (!preg_match('/\.(csv|tsv|xlsx|xlsm|xls|ods)$/i', (string) $file_name)) {
        return $fail(lang('Import a CSV, Excel or OpenDocument file.'));
    }

    $csv = (string) $path;
    $spreadsheet = !preg_match('/\.(csv|tsv)$/i', (string) $file_name);

    if ($spreadsheet) {
        require_once(PG_FUNCTIONS_DIR . '/import_products_f.php');

        $error = '';
        // Where a lone dot before three digits groups thousands, a number
        // cell of 1.234 comes as 1,234, or it would be read as 1234.
        $csv = pg_products_import_to_csv($path, $file_name, $error, max(0, (int) $sheet), function_exists('ws_calc_decimal_comma') && ws_calc_decimal_comma());

        if ($csv === '') {
            return $fail(($error !== '') ? $error : lang('The file could not be read.'));
        }
    }

    // A CSV saved as UTF-16 (Excel's "Unicode Text", many exporters) is
    // read from a UTF-8 copy: fgetcsv() and the encoding check would take
    // its bytes for Windows-1254 and fill every value with NULs.
    $copy = $spreadsheet;
    $encoding = $spreadsheet ? '' : (string) $encoding;
    $utf16 = '';

    if (pg_csv_picked_set($encoding) === null) {
        return $fail(pg_csv_open_message('set'), pg_csv_read_state('', 'pick', 'set'));
    }

    if (!$spreadsheet && (($head = @file_get_contents($csv, false, null, 0, 2)) !== false)
        && (ws_wtable_import_utf16($head) !== null)) {
        // Its mark says the set, whatever was picked.
        $utf16 = ($head === "\xFF\xFE") ? 'utf-16le' : 'utf-16be';
        $encoding = '';
        $text = ws_wtable_import_utf16((string) @file_get_contents($csv));
        $csv = (string) @tempnam(sys_get_temp_dir(), 'pg_wtcsv_');

        if (($text === null) || ($csv === '') || (@file_put_contents($csv, $text) !== strlen($text))) {
            ($csv !== '') && @unlink($csv);

            return $fail(lang('The file could not be read.'));
        }

        $copy = true;
    }

    $handle = @fopen($csv, 'rb');

    // A CSV that is not UTF-8 is read in the code page its bytes and the
    // site's own language say, told from the whole file, as one value of it
    // says nothing; or in the set picked for it.
    $set = pg_csv_read_state();

    if ($handle) {
        $handle = pg_csv_utf8_handle($handle, $encoding, $set);
    }

    if (!$handle) {
        $copy && @unlink($csv);

        return $fail(($set['error'] === 'letters') ? pg_csv_open_message('letters', $set) : lang('The file could not be read.'), $set);
    }

    $set = ($utf16 !== '') ? pg_csv_read_state($utf16, 'mark') : ($spreadsheet ? null : $set);

    // The first line with values names the separator: a blank one above the
    // header (a report's export) would name none.
    do {
        $first = fgets($handle);
    } while (($first !== false) && (trim($first, " \t\r\n\xEF\xBB\xBF") === ''));

    $first = (string) $first;
    $first = (strpos($first, "\xEF\xBB\xBF") === 0) ? substr($first, 3) : $first;
    // Only the marks between the values count: a quoted name may hold any.
    $first = (string) preg_replace('/"(?:[^"]|"")*"/', '', $first);
    $counts = array(';' => substr_count($first, ';'), ',' => substr_count($first, ','), "\t" => substr_count($first, "\t"));
    arsort($counts);
    $separator = (string) key($counts);
    rewind($handle);

    // The BOM is skipped before the parser sees it: left in, a quoted first
    // name ("Name") would not start with its quote and keep both quotes.
    if (fread($handle, 3) !== "\xEF\xBB\xBF") {
        rewind($handle);
    }

    $table = array();
    $more = false;

    while (($row = pg_csv_row_read($handle, $separator, count($table ? $table[0] : array()))) !== false) {
        $row = array_map('trim', array_map('strval', (array) $row));
        // Off again is the apostrophe a CSV download puts before a heading or
        // text that starts like a formula, so +90 532... comes back as stored.
        $row = array_map('trim', array_map('pg_csv_formula_unguard', $row));

        if (implode('', $row) === '') {
            continue;
        }

        if (count($table) >= $max) {
            $more = true;
            break;
        }

        $table[] = $row;
    }

    fclose($handle);

    if ($copy) {
        @unlink($csv);
    }

    if (empty($table)) {
        return $fail(lang('The file was empty.'));
    }

    return array('ok' => true, 'error' => '', 'table' => $table, 'more' => $more, 'set' => $set);
}

/* ---------------------------------------------------------------------------
   A note's tables
   --------------------------------------------------------------------------- */

/**
 * The tables a note's text holds, read the way ws_render_body() draws them:
 * a row of cells, the row of dashes under it, then every row that follows;
 * a table inside a code fence is code. Each row has the drawn table's
 * column count (at most 12), cells padded or cut to it. A "::: Title" line
 * right above a table names it.
 *
 * @param string $body the note's text
 * @param int    $max  rows to keep per table, header included
 * @return array list of title, line (0-based, of the header), table, more
 */
function ws_wtable_import_note_tables($body, $max = 5001)
{
    $lines = preg_split('/\r\n|\r|\n/', (string) $body);
    $count = count($lines);
    $row_pattern = '/^\s*\|.*\|\s*$/';
    $tables = array();

    for ($i = 0; $i < $count; $i++) {
        if (ws_code_fence_open($lines[$i]) !== null) {
            $open = $lines[$i];
            $i++;

            while (($i < $count) && !ws_code_fence_close($lines[$i], $open)) {
                $i++;
            }

            continue;
        }

        $alignments = (($i + 1) < $count) ? ws_table_alignments($lines[$i + 1]) : null;

        if (!preg_match($row_pattern, $lines[$i]) || ($alignments === null)) {
            continue;
        }

        $header = ws_table_cells($lines[$i]);
        $columns = min(12, max(count($header), count($alignments)));
        $fit = function ($cells) use ($columns) {
            return array_slice(array_pad($cells, $columns, ''), 0, $columns);
        };
        $table = array($fit($header));
        $more = false;
        $j = $i + 2;

        while (($j < $count) && preg_match($row_pattern, $lines[$j])) {
            if (count($table) >= $max) {
                $more = true;
            } else {
                $table[] = $fit(ws_table_cells($lines[$j]));
            }

            $j++;
        }

        $title = ($i > 0) ? ws_block_title_line($lines[$i - 1]) : null;
        $tables[] = array('title' => (string) $title, 'line' => $i, 'table' => $table, 'more' => $more);
        $i = $j - 1;
    }

    return $tables;
}

/**
 * One cell of a note's table as plain text: a person's tag becomes their
 * name ($names, else the user id, which a person column takes too), a
 * record's tag its kind:id (what a record link column takes), a link its
 * words, and the bold, italic, strike, highlight and code marks around the
 * whole cell go.
 *
 * @param string $text
 * @param array  $names user id => name
 * @return string
 */
function ws_wtable_import_note_cell($text, $names = array())
{
    $text = preg_replace_callback('/<([@#])([a-z_]+):([0-9]{1,10})>/', function ($match) use ($names) {
        if ($match[1] === '@') {
            return ($match[2] === 'user') ? (string) ($names[(int) $match[3]] ?? $match[3]) : '';
        }

        return $match[2] . ':' . $match[3];
    }, (string) $text);

    $text = preg_replace('/\[([^\]]*|' . pg_markdown_words_nested() . ')\]\([^)\s]*\)/u', '$1', $text);
    $text = trim($text);

    while (preg_match('/^(\*\*|__|~~|==|`|\*|_)(\S(?:.*\S)?)\1$/us', $text, $match)) {
        $text = trim($match[2]);
    }

    return $text;
}

/**
 * A note's table as a file import reads it: the header, then the rows with
 * each cell as plain text (ws_wtable_import_note_cell()) and a formula's
 * worked-out value in place of its source (empty on an error).
 *
 * @param array $table  rows of cells as written, header first
 * @param array $names  user id => name
 * @param array $scope  the note's calculation names (ws_calc_body_scope())
 * @return array[]
 */
function ws_wtable_import_note_rows($table, $names = array(), $scope = array())
{
    $table = array_values((array) $table);
    $grid = (function_exists('ws_calc_has_formula') && ws_calc_has_formula($table)) ? ws_calc_grid($table, $scope) : array();
    $out = array();

    foreach ($table as $r => $row) {
        foreach (array_values((array) $row) as $c => $cell) {
            if (!empty($grid[$r][$c]['formula'])) {
                $value = $grid[$r][$c]['value'];
                $cell = (($grid[$r][$c]['error'] !== '') || ($value === null)) ? ''
                    : (is_numeric($value) ? rtrim(rtrim(sprintf('%.10F', (float) $value), '0'), '.') : (string) $value);
            }

            $out[$r][$c] = ($r === 0) ? ws_wtable_import_note_cell($cell) : ws_wtable_import_note_cell($cell, $names);
        }
    }

    return $out;
}

/**
 * The notes a person may read whose text holds a table, each table one
 * choice: own notes and notes shared with them by name, as the notes list
 * reads them. The list carries only an excerpt, so the whole text of the
 * listed notes holding a '|' is read in one query, the first 50 of them in
 * the list's order.
 *
 * @param array $viewer
 * @return array list of note (id), block (index), label
 */
function ws_wtable_import_note_choices($viewer)
{
    if (!function_exists('ws_notes_list')) {
        return array();
    }

    $list = ws_notes_list($viewer);
    $notes = array_merge((array) $list['mine'], (array) $list['shared']);
    $ids = array();

    foreach ($notes as $note) {
        if (empty($note['lock_closed'])) {
            $ids[] = (int) $note['id'];
        }
    }

    $bodies = array();

    if (!empty($ids)) {
        $in = implode(',', $ids);

        foreach ((array) db_items("SELECT id, body FROM ws_notes WHERE id IN (" . $in . ") AND body LIKE '%|%'
            ORDER BY FIELD(id, " . $in . ") LIMIT 50") as $row) {
            $bodies[(int) $row['id']] = (string) $row['body'];
        }
    }

    return ws_wtable_import_note_choices_from($notes, $bodies);
}

/**
 * The choices of ws_wtable_import_note_choices() from the listed notes
 * (rows of ws_notes_list(): id, title) and their whole texts by note id; a
 * note without a text there is not offered.
 *
 * @param array $notes
 * @param array $bodies note id => text
 * @return array list of note (id), block (index), label
 */
function ws_wtable_import_note_choices_from($notes, $bodies)
{
    $choices = array();

    foreach ($notes as $note) {
        // Behind the reader's closed notes lock: not offered, as its tables'
        // headers are its text (note_lock.php).
        if (!empty($note['lock_closed'])) {
            continue;
        }

        $body = (string) ($bodies[(int) $note['id']] ?? '');

        if (strpos($body, '|') === false) {
            continue;
        }

        $tables = ws_wtable_import_note_tables($body, 2);
        $note_title = trim((string) ($note['title'] ?? ''));
        $note_title = ($note_title !== '') ? $note_title : lang('Untitled note');

        foreach ($tables as $index => $table) {
            $label = ($table['title'] !== '') ? $table['title'] : implode(', ', array_filter($table['table'][0], 'strlen'));
            $choices[] = array(
                'note'  => (int) $note['id'],
                'block' => $index,
                'label' => mb_strimwidth($note_title . ((count($tables) > 1 || $label !== '') ? ' — ' . $label : ''), 0, 120, '…'),
            );
        }
    }

    return $choices;
}

/**
 * Read one table of a note the person may read, as a file import's read:
 * the note through ws_note_access(), never changed.
 *
 * @param array $viewer
 * @param int   $note_id
 * @param int   $block   the table's index in the note
 * @param int   $max     rows to keep, header included
 * @return array ok, error, table, more, name (the note's title, or the table's)
 */
function ws_wtable_import_note_read($viewer, $note_id, $block, $max)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'table' => array(), 'more' => false, 'name' => '');
    };

    $note = function_exists('ws_note') ? ws_note((int) $note_id) : null;

    if (!$note || (ws_note_access($viewer, $note) === '')) {
        return $fail(lang('That note could not be found.'));
    }

    // Behind the person's closed notes lock (note_lock.php).
    if (function_exists('ws_note_lock_closed') && ws_note_lock_closed($viewer, $note)) {
        return $fail(lang('This note is locked. Open it with your PIN.'));
    }

    $tables = ws_wtable_import_note_tables((string) $note['body'], $max);

    if (!isset($tables[(int) $block])) {
        return $fail(lang('That table is no longer in the note.'));
    }

    $chosen = $tables[(int) $block];
    $names = array();

    foreach ((array) ws_team_members() as $person) {
        $names[(int) $person['id']] = (string) $person['name'];
    }

    $scope = function_exists('ws_calc_body_scope') ? ws_calc_body_scope(preg_split('/\r\n|\r|\n/', (string) $note['body']))['all'] : array();
    $name = ($chosen['title'] !== '') ? $chosen['title'] : trim((string) $note['title']);

    return array(
        'ok'    => true,
        'error' => '',
        'table' => ws_wtable_import_note_rows($chosen['table'], $names, $scope),
        'more'  => $chosen['more'],
        'name'  => ($name !== '') ? $name : lang('Untitled note'),
    );
}

/* ---------------------------------------------------------------------------
   A sheet posted in a channel ("Save as data" in its preview window)
   --------------------------------------------------------------------------- */

/**
 * Is this file a sheet a channel's preview window offers to save as data:
 * an Excel workbook (.xlsx, .xls), an OpenDocument one (.ods), a .csv or a
 * .tsv. Pure.
 *
 * @param string $name the file's name
 * @return bool
 */
function ws_wtable_import_sheet_name($name)
{
    return (bool) preg_match('/\.(xlsx|xls|ods|csv|tsv)$/i', (string) $name);
}

/**
 * Does the preview window of a channel's file show "Save as data": a sheet,
 * for someone who may post in the channel and make a table there. Pure.
 *
 * @param string $name     the file's name
 * @param bool   $can_post ws_can_post_channel()
 * @param bool   $can_make the channel takes a table from them (ws_wtable_home_writable())
 * @return bool
 */
function ws_wtable_import_file_offered($name, $can_post, $can_make)
{
    return ws_wtable_import_sheet_name($name) && $can_post && $can_make;
}

/**
 * The worksheet the import reads for the sheet the preview window shows: the
 * preview lists a workbook's chart and dialog sheets as tabs too, the import
 * counts worksheets only (pg_products_import_xlsx_sheet_part()). -1 when the
 * tab shown has no cells; the index as given when the list is unknown. Pure.
 *
 * @param array $types the workbook's sheets' types in order (pg_office_xlsx_sheets())
 * @param int   $shown the tab's index in the preview
 * @return int
 */
function ws_wtable_import_worksheet_at($types, $shown)
{
    $shown = max(0, (int) $shown);

    if (empty($types)) {
        return $shown;
    }

    if (($types[$shown] ?? '') !== 'worksheet') {
        return -1;
    }

    return count(array_filter(array_slice(array_values($types), 0, $shown), function ($type) {
        return $type === 'worksheet';
    }));
}

/**
 * The tables "Save as data" may add rows to: those the person may write, as
 * reached (ws_wtables_reached(), the latest changed first), at most $limit.
 * Pure.
 *
 * @param array[] $tables ws_wtables rows with access
 * @param int     $limit
 * @return array[] id, name
 */
function ws_wtable_import_file_targets($tables, $limit = 50)
{
    $out = array();

    foreach ((array) $tables as $table) {
        if ((count($out) < $limit) && ws_wtable_may((string) ($table['access'] ?? ''), 'write')) {
            $out[] = array('id' => (int) $table['id'], 'name' => (string) $table['name']);
        }
    }

    return $out;
}

/**
 * The sheet of a channel's file read as an uploaded file is: the message
 * must be one the person reads, in a channel they may post in and make a
 * table in, and its file a sheet.
 *
 * @param array $viewer
 * @param int   $message_id
 * @param int   $sheet the tab the preview window shows, 0 for the first
 * @param int   $max   rows to keep, header included
 * @param string $encoding the character set picked above a .csv's sheet, '' for none
 * @return array ok, error, table, more, set, name (the file's), channel_id
 */
function ws_wtable_import_message_read($viewer, $message_id, $sheet, $max, $encoding = '')
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'table' => array(), 'more' => false, 'name' => '', 'channel_id' => 0);
    };

    $message = ws_message((int) $message_id);
    $channel = $message ? ws_channel($message['channel_id']) : null;

    if (!$message || !$channel || !ws_can_read_channel($viewer, $channel) || ((int) $message['deleted_at'] > 0) || ((int) $message['file_id'] <= 0)) {
        return $fail(lang('That message could not be found.'));
    }

    $name = (string) $message['file_name'];

    if (!ws_wtable_import_file_offered($name, ws_can_post_channel($viewer, $channel), ws_wtable_home_writable($viewer, (int) $channel['id']) !== null)) {
        return $fail(lang('Import a CSV, Excel or OpenDocument file.'));
    }

    // The file may be in the object store: the reader gets a copy.
    $path = pg_file_reader_path((string) db_value("SELECT name FROM files WHERE id = '" . (int) $message['file_id'] . "'"));

    if ($path === '') {
        return $fail(lang('The file could not be read.'));
    }

    if (preg_match('/\.xlsx$/i', $name)) {
        pg_office_load();
        $zip = pg_office_open($path, $error);
        $types = $zip ? array_column(pg_office_xlsx_sheets($zip, $refused), 'type') : array();

        if ($zip) {
            $zip->close();
        }

        $sheet = ws_wtable_import_worksheet_at($types, $sheet);

        if ($sheet < 0) {
            return $fail(lang('This sheet holds no cells to import.'));
        }
    }

    return ws_wtable_import_file_table($path, $name, $max, $sheet, $encoding) + array('name' => $name, 'channel_id' => (int) $channel['id']);
}

/* ---------------------------------------------------------------------------
   Writes
   --------------------------------------------------------------------------- */

/**
 * The team by name and user name folded (ws_fold()), for person cells, and
 * the rows each row link column may point at (ws_wtable_link_import_rows()).
 *
 * @param array|null $viewer  who imports
 * @param array      $columns the table's columns
 * @return array
 */
function ws_wtable_import_people($viewer = null, $columns = array())
{
    $people = array();

    foreach ((array) ws_team_members() as $person) {
        foreach (array('name', 'username') as $key) {
            if (isset($person[$key]) && ((string) $person[$key] !== '')) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

                $people[ws_fold((string) $person[$key])] = (int) $person['id'];
            }
        }
    }

    if (is_array($viewer)) {
        $people[WS_WTABLE_LINKS_KEY] = ws_wtable_link_import_rows($viewer, $columns);
    }

    return $people;
}

/**
 * The columns of a file row whose figure has more decimals than they keep,
 * so that the store rounds it: read as ws_wtable_import_cell() reads them.
 * Pure.
 *
 * @param array $row     the file's row
 * @param array $map     file column index => column id
 * @param array $columns column id => column
 * @return string[] the columns' names
 */
function ws_wtable_import_rounded($row, $map, $columns)
{
    $names = array();

    foreach ($map as $index => $column_id) {
        $column = $columns[$column_id] ?? array();
        $decimals = ws_wtable_screen_decimals_kept($column);
        $text = trim((string) ($row[$index] ?? ''));

        if (($decimals === null) || ($text === '')) {
            continue;
        }

        if ($column['type'] === 'money') {
            $money = ws_wtable_import_money($text);
            $figure = ($money === null) ? null : $money['amount'];
        } else {
            $figure = ws_wtable_import_number($text);
        }

        if (($figure !== null) && ws_wtable_screen_figure_rounds((float) $figure, $decimals)) {
            $names[] = (string) $column['name'];
        }
    }

    return $names;
}

/**
 * The figures an import rounded, in words. Pure but for lang().
 *
 * @param array $rounded column name => how many figures
 * @return string
 */
function ws_wtable_import_rounded_text($rounded)
{
    $counts = array();

    foreach ((array) $rounded as $name => $count) {
        $counts[] = $name . ' (' . (int) $count . ')';
    }

    return lang(array('string' => 'Figures with more decimals than their column keeps were rounded: {var:1}. How many a column keeps is its Decimals, under Columns.', 'vars' => implode(', ', $counts)));
}

/**
 * Add the file's rows to a table, each through ws_wtable_row_create() as
 * one person's add, none announced. A refused row is reported with its
 * number (the header is row 1) and its cells' codes by column name; at the row limit the rest
 * is reported as one too_many_rows line.
 *
 * @param array $viewer
 * @param array $table ws_wtable()
 * @param array $rows  the file's rows, header left out
 * @param array $map   file column index => column id
 * @return array added, updated (rows changed by their key), refused (list of line, error, errors), refused_count, erased (rows of the kept file left out for an erasure, when there are any), rounded (column name => figures its decimals rounded, when there are any)
 */
function ws_wtable_import_rows($viewer, $table, $rows, $map)
{
    $columns = ws_wtable_columns((int) $table['id']);
    $people = ws_wtable_import_people($viewer, $columns);
    $report = array('added' => 0, 'updated' => 0, 'refused' => array(), 'refused_count' => 0);

    // A table with a key matches file rows to its rows by key: a row whose
    // key the table holds changes that row (the file's filled cells laid
    // over it) instead of adding another.
    $key = ws_wtable_key_column($columns);
    $keyed = array();

    foreach ($key ? ws_wtable_key_rows((int) $table['id']) : array() as $stored) {
        $value = ws_wtable_key_value($key, $stored['cells'][(string) $key['id']] ?? null);

        if ($value !== null) {
            $keyed[$value] = (int) $stored['id'];
        }
    }

    $refuse = function ($line, $error, $errors) use (&$report) {
        $report['refused_count']++;

        if (count($report['refused']) < 100) {
            $report['refused'][] = array('line' => $line, 'error' => $error, 'errors' => $errors);
        }
    };

    ws_wtable_row_announce_quiet(true);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_erased_marks.php');
    $mark = ws_wtable_import_mark_path();
    $held = false;

    foreach (array_values($rows) as $i => $row) {
        if ($held) {
            fclose($held);
        }

        // Held until the row is written: an erasure finds it whole or it is
        // not written.
        $held = ($mark !== '') ? pg_import_mark_hold($mark) : false;

        if (($mark !== '') && (($row === array()) || pg_import_marked(pg_import_marks_read($mark), $row))) {
            $report['erased'] = ($report['erased'] ?? 0) + 1;
            continue;
        }

        $cells = ws_wtable_import_row_cells($row, $map, $columns, $people);
        $filled = ws_wtable_import_filled($row, $map, $cells);

        if (empty($filled)) {
            continue;
        }

        $value = $key ? ws_wtable_key_value($key, $cells[(string) $key['id']] ?? null) : null;
        $stored = (($value !== null) && isset($keyed[$value])) ? ws_wtable_row((int) $table['id'], $keyed[$value]) : null;

        if ($stored) {
            $result = ws_wtable_row_update($viewer, $table, $stored, array('cells' => $filled, 'revision' => (int) $stored['revision']));
        } else {
            $result = ws_wtable_row_create($viewer, $table, array('cells' => $cells));
        }

        if ($result['ok']) {
            $report[$stored ? 'updated' : 'added']++;

            foreach (ws_wtable_import_rounded($row, $map, $columns) as $name) {
                $report['rounded'][$name] = ($report['rounded'][$name] ?? 0) + 1;
            }

            if (!$stored && ($value !== null)) {
                $keyed[$value] = (int) $result['row_id'];
            }

            continue;
        }

        if ($result['error'] === 'too_many_rows') {
            $refuse($i + 2, 'too_many_rows', array());
            $report['refused_count'] += count($rows) - $i - 1;
            break;
        }

        $errors = array();

        foreach ((array) ($result['errors'] ?? array()) as $id => $code) {
            $errors[(string) ($columns[$id]['name'] ?? $id)] = (string) $code;
        }

        $refuse($i + 2, (string) $result['error'], $errors);

        if (!in_array($result['error'], array('cells_invalid'), true)) {
            $report['refused_count'] += count($rows) - $i - 1;
            break;
        }
    }

    if ($held) {
        fclose($held);
    }

    ws_wtable_row_announce_quiet(false);

    return $report;
}

/**
 * What an import would do, without writing: the table or its columns
 * refused first (ok false, as the store refuses), else the columns it would
 * make or fill, the rows it would add and every row refused, as
 * ws_wtable_import_rows() would report them. The panel's import and the
 * API's import route both ask it before they write.
 *
 * @param array      $viewer
 * @param array|null $table  ws_wtable() with rows added to it, null for a new table
 * @param array      $read   names (the source's column names), rows (header left out), channel (a new table's, optional)
 * @param array      $choice map (source index => column id) for a table; name and plan (list of index, name, type) for a new one
 * @return array ok, error, field, status; columns (source, column_id, name, type, new), rows, updated, refused, refused_count
 */
function ws_wtable_import_check($viewer, $table, $read, $choice)
{
    $names = array_values((array) ($read['names'] ?? array()));
    $rows = array_values((array) ($read['rows'] ?? array()));

    if ($table !== null) {
        if (!ws_wtable_may(ws_wtable_access($viewer, $table), 'write')) {
            return ws_wtable_refusal('not_found', '', 404);
        }

        $columns = ws_wtable_columns((int) $table['id']);
        $map = array();

        foreach ((array) ($choice['map'] ?? array()) as $index => $column_id) {
            if (isset($names[(int) $index], $columns[(int) $column_id]) && ws_wtable_type_stores((string) $columns[(int) $column_id]['type']) && !in_array((int) $column_id, $map, true)) {
                $map[(int) $index] = (int) $column_id;
            }
        }

        $room = max(0, ws_wtable_limits()['rows'] - (int) $table['row_count']);
        $key = ws_wtable_key_column($columns);
        $keys = null;

        if ($key) {
            $keys = array('column' => $key, 'values' => array());

            foreach (ws_wtable_key_rows((int) $table['id']) as $stored) {
                $value = ws_wtable_key_value($key, $stored['cells'][(string) $key['id']] ?? null);

                if ($value !== null) {
                    $keys['values'][$value] = true;
                }
            }
        }
    } else {
        $keys = null;
        $made = ws_wtable_create_check($viewer, array('name' => (string) ($choice['name'] ?? ''), 'description' => '', 'channel_id' => (int) ($read['channel'] ?? 0)));

        if (!$made['ok']) {
            return $made;
        }

        $columns = array();
        $map = array();
        $id = 0;

        foreach ((array) ($choice['plan'] ?? array()) as $column) {
            $index = (int) ($column['index'] ?? -1);

            if (!isset($names[$index])) {
                continue;
            }

            $values = array();

            foreach ($rows as $row) {
                $values[] = (string) ($row[$index] ?? '');
            }

            $type = in_array($column['type'] ?? '', ws_wtable_import_types(), true) ? (string) $column['type'] : 'text';
            $input = array('name' => (string) ($column['name'] ?? ''), 'type' => $type, 'options' => ws_wtable_import_options($type, $values, (string) ($column['currency'] ?? '')));
            $checked = ws_wtable_column_input_check($input);

            if (!$checked['ok']) {
                return $checked + array('column' => (string) $input['name']);
            }

            // Stand-in ids for the columns not made yet: one per kept column.
            $id++;
            $columns[$id] = array('id' => $id, 'name' => $input['name'], 'type' => $type, 'options' => $input['options']);
            $map[$index] = $id;
        }

        if (count($columns) > ws_wtable_limits()['columns']) {
            return ws_wtable_refusal('too_many_columns', '', 409);
        }

        $room = ws_wtable_limits()['rows'];
    }

    if (empty($rows)) {
        return ws_wtable_refusal('no_rows', 'rows');
    }

    if (empty($map)) {
        return ws_wtable_refusal('map_empty', 'map');
    }

    $answer = array('ok' => true, 'error' => '', 'field' => '', 'status' => 200, 'columns' => array());

    foreach ($map as $index => $column_id) {
        $answer['columns'][] = array(
            'source'    => (string) $names[$index],
            'column_id' => ($table !== null) ? (int) $column_id : null,
            'name'      => (string) $columns[$column_id]['name'],
            'type'      => (string) $columns[$column_id]['type'],
            'new'       => ($table === null),
        );
    }

    return array_merge($answer, ws_wtable_import_rows_check($columns, $map, $rows, $room, ws_wtable_import_people($viewer, ($table !== null) ? $columns : array()), $keys));
}

/**
 * The rows an import would add and those it would refuse, checked as the
 * store checks a new row (ws_wtable_row_cells_input()) without writing:
 * empty rows skipped, the rows past $room refused as too_many_rows. On a
 * table with a key ($keys), a row whose key the table or an earlier row
 * holds changes that row as ws_wtable_import_rows() does, taking no room,
 * and a new row without its key is refused (key_empty). Pure.
 *
 * @param array      $columns column id => column
 * @param array      $map     source index => column id
 * @param array      $rows    the source's rows, header left out
 * @param int        $room    rows the table may still take
 * @param array      $people  as ws_wtable_import_cell()
 * @param array|null $keys    column (the key column), values (key value => true, ws_wtable_key_value())
 * @return array rows, updated, refused (first 100: line, error, errors by column name), refused_count
 */
function ws_wtable_import_rows_check($columns, $map, $rows, $room, $people = array(), $keys = null)
{
    $report = array('rows' => 0, 'updated' => 0, 'refused' => array(), 'refused_count' => 0);
    $key = is_array($keys) ? ($keys['column'] ?? null) : null;
    $held = $key ? (array) ($keys['values'] ?? array()) : array();

    $refuse = function ($line, $errors) use (&$report, $columns) {
        $named = array();

        foreach ((array) $errors as $column_id => $code) {
            $named[(string) ($columns[$column_id]['name'] ?? $column_id)] = (string) $code;
        }

        $report['refused_count']++;

        if (count($report['refused']) < 100) {
            $report['refused'][] = array('line' => $line, 'error' => 'cells_invalid', 'errors' => $named);
        }
    };

    foreach ($rows as $i => $row) {
        $cells = ws_wtable_import_row_cells($row, $map, $columns, $people);
        $filled = ws_wtable_import_filled($row, $map, $cells);

        if (empty($filled)) {
            continue;
        }

        $value = $key ? ws_wtable_key_value($key, $cells[(string) $key['id']] ?? null) : null;

        if (($value !== null) && isset($held[$value])) {
            $checked = ws_wtable_row_cells_input($columns, $filled);

            if ($checked['ok']) {
                $report['updated']++;
            } else {
                $refuse($i + 2, $checked['errors']);
            }

            continue;
        }

        $checked = ws_wtable_row_cells_input($columns, $cells);

        if (!$checked['ok']) {
            $refuse($i + 2, $checked['errors']);
            continue;
        }

        if ($key && ($value === null)) {
            $refuse($i + 2, array((string) $key['id'] => 'key_empty'));
            continue;
        }

        // As the store refuses a row: its cells and key first, then the room.
        if ($report['rows'] >= $room) {
            $report['refused_count'] += count($rows) - $i;

            if (count($report['refused']) < 100) {
                $report['refused'][] = array('line' => $i + 2, 'error' => 'too_many_rows', 'errors' => array());
            }

            break;
        }

        $report['rows']++;

        if ($value !== null) {
            $held[$value] = true;
        }
    }

    return $report;
}

/**
 * What each column of a new table is offered as: its name, the type its
 * values suggest (ws_wtable_import_guess()) and the currency its heading
 * names. A column of amounts, or an empty one, whose heading names a
 * currency ("Price (EUR)", as a download writes it) is money in it, called
 * Price; it keeps the whole heading when another column has that name, or
 * when its amounts name another currency.
 *
 * @param string[]      $names the source's column names
 * @param array         $rows  the source's rows, header left out
 * @param string[]|null $known the currencies a heading may name, null for ws_wtable_import_currencies()
 * @return array source index => name, type, currency ('' for none)
 */
function ws_wtable_import_suggest($names, $rows, $known = null)
{
    $names = array_values((array) $names);
    $headings = array();
    $used = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

    foreach ($names as $index => $name) {
        $heading = ws_wtable_import_heading($name);

        if ($heading && in_array($heading['currency'], ($known === null) ? ws_wtable_import_currencies() : $known, true)) {
            $headings[$index] = $heading;
            $name = $heading['name'];
        }

        $used[ws_fold($name)] = ($used[ws_fold($name)] ?? 0) + 1;
    }

    $suggested = array();

    foreach ($names as $index => $name) {
        $values = array();

        foreach ((array) $rows as $row) {
            $values[] = (string) ($row[$index] ?? '');
        }

        $guess = ws_wtable_import_guess($values, $known);
        $column = array('name' => (string) $name, 'type' => $guess['type'], 'currency' => '');

        if (isset($headings[$index])) {
            $currency = $headings[$index]['currency'];
            $amounts = ($guess['type'] === 'number') || (trim(implode('', $values)) === '')
                || (($guess['type'] === 'money') && ($guess['options']['currency'] === $currency));

            foreach (($guess['type'] === 'number') ? $values : array() as $value) {
                // A figure past the money range, which the store refuses.
                $amounts = $amounts && (abs((float) ws_wtable_import_number($value)) < 1e12);
            }

            $column['currency'] = $currency;

            if ($amounts) {
                $column['type'] = 'money';
                $column['name'] = ($used[ws_fold($headings[$index]['name'])] === 1) ? $headings[$index]['name'] : (string) $name;
            }
        }

        $suggested[$index] = $column;
    }

    return $suggested;
}

/**
 * The plan of a new table made from a source: every column kept, under the
 * name and in the type ws_wtable_import_suggest() offers unless $types names
 * another type (ws_wtable_import_types(); '' leaves the column out).
 *
 * @param string[]      $names the source's column names
 * @param array         $rows  the source's rows, header left out
 * @param array         $types source column name => type
 * @param string[]|null $known as ws_wtable_import_suggest()
 * @return array list of index, name, type, and currency when the heading names one
 */
function ws_wtable_import_plan($names, $rows, $types = array(), $known = null)
{
    $plan = array();
    $names = array_values((array) $names);

    foreach (ws_wtable_import_suggest($names, $rows, $known) as $index => $column) {
        $name = $names[$index];

        if (array_key_exists($name, (array) $types)) {
            $type = (string) $types[$name];

            if ($type === '') {
                continue;
            }

            // Kept as another type, the column keeps its currency in its name.
            $column = array('name' => ($type === $column['type']) ? $column['name'] : (string) $name, 'type' => $type, 'currency' => $column['currency']);
        }

        $plan[] = array('index' => $index, 'name' => $column['name'], 'type' => $column['type'])
            + (($column['currency'] !== '') ? array('currency' => $column['currency']) : array());
    }

    return $plan;
}

/**
 * Make a table from a file: the table, then a column per kept file column
 * in the type the person chose, then the rows. A refused table or column
 * stops it, and a table made by then is deleted, so nothing half-made
 * stays.
 *
 * @param array  $viewer
 * @param string $name     the table's name
 * @param array  $plan     list of index (file column), name, type
 * @param array  $rows     the file's rows, header left out
 * @param int    $channel_id the channel the table belongs to, 0 for the person's own
 * @return array ok, error, table_id, report (as ws_wtable_import_rows())
 */
function ws_wtable_import_create($viewer, $name, $plan, $rows, $channel_id = 0)
{
    $made = ws_wtable_create($viewer, array('name' => $name, 'description' => '', 'channel_id' => max(0, (int) $channel_id)));

    if (!$made['ok']) {
        return array('ok' => false, 'error' => $made['error'], 'table_id' => 0, 'report' => array());
    }

    $table = ws_wtable((int) $made['table_id']);
    $map = array();

    foreach ((array) $plan as $column) {
        $values = array();

        foreach ($rows as $row) {
            $values[] = (string) ($row[(int) $column['index']] ?? '');
        }

        $type = in_array($column['type'], ws_wtable_import_types(), true) ? $column['type'] : 'text';
        $result = ws_wtable_column_create($viewer, $table, array('name' => $column['name'], 'type' => $type, 'options' => ws_wtable_import_options($type, $values, (string) ($column['currency'] ?? ''))));

        if (!$result['ok']) {
            ws_wtable_delete_final((int) $table['id']);

            return array('ok' => false, 'error' => $result['error'], 'table_id' => 0, 'report' => array(), 'column' => (string) $column['name']);
        }

        $map[(int) $column['index']] = (int) $result['column_id'];
    }

    $report = ws_wtable_import_rows($viewer, ws_wtable((int) $made['table_id']), $rows, $map);

    return array('ok' => true, 'error' => '', 'table_id' => (int) $made['table_id'], 'report' => $report);
}

/**
 * A read table as the JSON ws_wtable_import_keep() writes, '' when it has
 * none (a value not in UTF-8 makes json_encode() fail, and an empty file
 * kept would show the person nothing at all). Pure.
 *
 * @param array $table
 * @return string
 */
function ws_wtable_import_keep_json($table)
{
    $json = json_encode(array_values((array) $table), JSON_UNESCAPED_UNICODE);

    return (is_string($json) && ($json !== '[]')) ? $json : '';
}

/**
 * Keep a read file between the upload and the confirmation: its table as
 * JSON in the system's temp folder, the path in the person's session. A
 * file kept before is dropped.
 *
 * @param array  $read      ws_wtable_import_file_table()
 * @param string $file_name
 * @param int    $table_id  the table rows are added to, 0 for a new one
 * @param bool   $note      read from a note: $file_name is the name to offer
 * @param int    $channel_id a new table's channel (a channel's file), 0 for none
 * @return bool
 */
function ws_wtable_import_keep($read, $file_name, $table_id, $note = false, $channel_id = 0)
{
    ws_wtable_import_drop();

    $json = ws_wtable_import_keep_json($read['table'] ?? array());

    if ($json === '') {
        return false;
    }

    $path = @tempnam(sys_get_temp_dir(), 'pg_wtimport_');

    if (($path === false) || (@file_put_contents($path, $json) !== strlen($json))) {
        return false;
    }

    $_SESSION['software']['ws_wtable_import'] = array('path' => $path, 'file' => (string) $file_name, 'table' => (int) $table_id, 'more' => !empty($read['more']), 'note' => (bool) $note, 'channel' => max(0, (int) $channel_id), 'set' => $read['set'] ?? null);

    return true;
}

/**
 * The file kept by ws_wtable_import_keep(), or null: file (name), table
 * (id, 0 for a new one), more, note (read from a note), channel (a new
 * table's channel, 0 for the person's own), set (the character set a CSV
 * was read in, pg_csv_read_state()), names (the header), rows.
 *
 * @return array|null
 */
function ws_wtable_import_kept()
{
    $kept = $_SESSION['software']['ws_wtable_import'] ?? null;

    // Only a file this code wrote is read back.
    $path = ws_wtable_import_kept_path(is_array($kept) ? (string) ($kept['path'] ?? '') : '');

    if ($path === '') {
        return null;
    }

    $table = json_decode((string) @file_get_contents($path), true);

    if (!is_array($table) || empty($table)) {
        return null;
    }

    // A row an erasure marked keeps its place and nothing else, so that no
    // choice of a column is made from it either.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_erased_marks.php');
    $marks = pg_import_marks_read(ws_wtable_import_mark_path());

    foreach ($marks ? array_keys($table) : array() as $i) {
        if (($i > 0) && pg_import_marked($marks, (array) $table[$i])) {
            $table[$i] = array();
        }
    }

    return array(
        'file'  => (string) $kept['file'],
        'table' => (int) $kept['table'],
        'more'  => !empty($kept['more']),
        'note'  => !empty($kept['note']),
        'channel' => (int) ($kept['channel'] ?? 0),
        'set'   => $kept['set'] ?? null,
        'names' => ws_wtable_import_names(array_shift($table)),
        'rows'  => $table,
    );
}

/**
 * The mark of erased addresses beside the kept file, '' without one.
 *
 * @return string
 */
function ws_wtable_import_mark_path()
{
    $kept = $_SESSION['software']['ws_wtable_import'] ?? null;
    $path = ws_wtable_import_kept_path(is_array($kept) ? (string) ($kept['path'] ?? '') : '');

    return ($path === '') ? '' : $path . '.erased';
}

/** Forget the kept file and delete it. */
function ws_wtable_import_drop()
{
    $kept = $_SESSION['software']['ws_wtable_import'] ?? null;
    $path = ws_wtable_import_kept_path(is_array($kept) ? (string) ($kept['path'] ?? '') : '');

    if ($path !== '') {
        @unlink($path);
        @unlink($path . '.erased');
    }

    unset($_SESSION['software']['ws_wtable_import']);
}

/**
 * The kept file's real path when it is a file ws_wtable_import_keep()
 * wrote: a file right inside the system's temp folder with a name
 * tempnam() gives our prefix. Else ''.
 *
 * @param string $path as kept in the session
 * @return string
 */
function ws_wtable_import_kept_path($path)
{
    if (($path === '') || !ws_wtable_import_temp_name($path)) {
        return '';
    }

    $real = realpath($path);
    $temp = realpath(sys_get_temp_dir());

    if (($real === false) || ($temp === false) || (dirname($real) !== $temp) || !is_file($real)) {
        return '';
    }

    return $real;
}

/**
 * Whether a path's file name is one tempnam() makes from the prefix
 * 'pg_wtimport_': the whole prefix on most systems; on Windows only its
 * first three characters, then up to four hex digits and .tmp
 * (C:\Windows\Temp\pg_1A2B.tmp). Backslashes count as separators.
 *
 * @param string $path
 * @return bool
 */
function ws_wtable_import_temp_name($path)
{
    $name = pg_basename(str_replace('\\', '/', (string) $path));

    return (strpos($name, 'pg_wtimport_') === 0) || (preg_match('/^pg_[0-9a-f]{1,4}\.tmp$/i', $name) === 1);
}

/**
 * What an import wrote, in words: the rows added, and the rows of the
 * table it changed by their key. Pure but for lang().
 *
 * @param array $report ws_wtable_import_rows()
 * @return string
 */
function ws_wtable_import_report_text($report)
{
    $updated = (int) ($report['updated'] ?? 0);

    if (!empty($report['erased'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_erased_marks.php');
        $erased = pg_import_erased_count_text($report['erased']);
        unset($report['erased']);

        return ws_wtable_import_report_text($report) . ' ' . $erased;
    }

    if (!empty($report['rounded'])) {
        $rounded = ws_wtable_import_rounded_text($report['rounded']);
        unset($report['rounded']);

        return ws_wtable_import_report_text($report) . ' ' . $rounded;
    }

    return ($updated > 0)
        ? lang(array('string' => '{var:1} row{suffix:1} imported and {var:2} row{suffix:2} changed by key.', 'vars' => array((int) $report['added'], $updated), 'suffix' => array(((int) $report['added'] === 1) ? '' : 's', ((int) $updated === 1) ? '' : 's')))
        : (((int) $report['added'] === 1) ? lang('1 row was imported.') : lang(array('string' => '{var:1} rows were imported.', 'vars' => (int) $report['added'])));
}
