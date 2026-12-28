<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - which currency a bank statement's lines are in.
 *
 * A bank account is kept in one currency. A line that names another one, in
 * the statement's Currency column or beside the amount in its own cell, is
 * left out, counted and named; it is never converted and never taken in one
 * to one. A column's empty cell is the bank account's currency. What a sign
 * or a word leaves open ($, Dollar, kr) is asked. Everything here only reads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(__DIR__ . '/bank_letters.php');

/**
 * Names that are one currency's alone, folded (erp_bank_heading_fold()). A
 * name several share (Dollar, Lira, Pound, Krone) is not among them.
 *
 * @return array  name => code of ISO 4217
 */
function erp_bank_currency_names()
{
    static $names = null;

    if ($names === null) {
        $names = array();

        foreach (array(
            'TRY' => 'tl|ytl|turk lirasi|yeni turk lirasi|turkish lira|new turkish lira|turkische lira|tuerkische lira|livre turque|lira turca',
            'EUR' => 'euro|euros|avro|ευρω|евро',
            'USD' => 'us dollar|us dollars|u s dollar|usa dollar|united states dollar|american dollar|amerikan dolari|abd dolari|amerikanischer dollar|dollar us|dollar americain|dolar estadounidense|dollaro usa|доллар сша',
            'GBP' => 'sterling|sterlin|ingiliz sterlini|pound sterling|british pound|pfund sterling|britisches pfund|livre sterling|libra esterlina|sterlina',
            'CHF' => 'swiss franc|swiss francs|isvicre frangi|schweizer franken|franc suisse|franco suizo|franco svizzero',
            'JPY' => 'japanese yen|japon yeni|japanischer yen',
            'PLN' => 'zloty|polnischer zloty',
            'RUB' => 'russian ruble|russian rouble|rus rublesi|russischer rubel|российскии рубль',
        ) as $code => $list) {
            $names += array_fill_keys(explode('|', $list), $code);
        }
    }

    return $names;
}

/**
 * The currency a cell of a Currency column names. Pure.
 *
 * A code in capitals or not, also one that was replaced (TRL is TRY, as beside
 * an amount), a sign or a name one currency has alone, or several of them that
 * agree: "TRY - Türk Lirası", "EUR (€)".
 *
 * @param string $cell
 * @param string $own   the bank account's currency
 * @return string|null  three capitals, '' for an empty cell, null when the
 *                      cell does not say it for certain
 */
function erp_bank_currency_read($cell, $own = '')
{
    $cell = (string) preg_replace('/^[\s\x{00A0}\x{FEFF}]+|[\s\x{00A0}\x{FEFF}]+$/u', '', (string) $cell);

    if ($cell === '') {
        return '';
    }

    $cell = (string) preg_replace('/(?<!\p{L})US\s?\$|\$\s?US(?!\p{L})/ui', ' USD ', $cell);
    $found = array();

    // Signs stand by themselves; the words between them are one name each.
    foreach (preg_split('/(\p{Sc})|[()\[\]\/|,;:–—-]+/u', $cell, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $part) {
        if (trim($part) === '') {
            continue;
        }

        if (preg_match('/^\p{Sc}$/u', $part) === 1) {
            // Other pounds are written £ as well.
            $found[] = (($part === '£') && erp_bank_is_pound($own)) ? '' : erp_bank_amount_currency($part);
            continue;
        }

        $name = trim(erp_bank_heading_fold($part));
        $words = explode(' ', $name);
        $names = erp_bank_currency_names();

        if (isset($names[$name])) {
            $found[] = $names[$name];
        } elseif (count($words) > 1) {
            // "TRY Türk Lirası": the code before or behind the name.
            $first = array_shift($words);
            $behind = $names[implode(' ', $words)] ?? null;
            $words = explode(' ', $name);
            $last = array_pop($words);
            $before = $names[implode(' ', $words)] ?? null;

            $found[] = (($behind !== null) && ($behind === erp_bank_currency_code($first))) ? $behind
                : ((($before !== null) && ($before === erp_bank_currency_code($last))) ? $before : '');
        } else {
            $found[] = erp_bank_currency_code($name);
        }
    }

    $found = array_values(array_unique($found));

    return ((count($found) === 1) && ($found[0] !== '')) ? $found[0] : null;
}

/**
 * The currency of a code of three letters.
 *
 * @param string $word  folded
 * @return string  '' when it is no code
 */
function erp_bank_currency_code($word)
{
    return (preg_match('/^[a-z]{3}$/', (string) $word) === 1) ? erp_bank_amount_currency($word) : '';
}

/**
 * Whether a currency is a pound other than sterling, written £ as well.
 *
 * @param string $currency
 * @return bool
 */
function erp_bank_is_pound($currency)
{
    return in_array($currency, array('EGP', 'FKP', 'GIP', 'LBP', 'SDG', 'SHP', 'SSP', 'SYP'), true);
}

/**
 * What a value of the Currency column is known by when it is asked.
 *
 * @param string $cell
 * @return string
 */
function erp_bank_currency_key($cell)
{
    return trim(mb_strtolower((string) preg_replace('/[\s\x{00A0}\x{FEFF}]+/u', ' ', (string) $cell)));
}

/**
 * The form field the answer for a value of the Currency column is posted in.
 *
 * @param int    $column
 * @param string $key  erp_bank_currency_key()'s
 * @return string
 */
function erp_bank_currency_field($column, $key)
{
    return 'side_c' . (int) $column . '_' . substr(md5((string) $key), 0, 12);
}

/**
 * The currency of one row, the nearest place to the amount first: the row's
 * own cells (the Currency column and the amount's cell, another currency in
 * either is enough), then the amount's heading, then what stands above the
 * table, then the bank account's own.
 *
 * @param array  $cells
 * @param array  $mapping   with 'currency' (column), 'currencies' (key => own | other),
 *                          'over' (column => heading) and 'named' (erp_bank_title_currencies())
 * @param string $own       the bank account's, in capitals
 * @return array ['other' => string, the other currency's name, '' for the account's own,
 *               'field' => string, the form field of the column that says it,
 *               'asked' => array key => ['label' => string, 'place' => column | file],
 *               what only a person can say]
 */
function erp_bank_row_currency($cells, $mapping, $own)
{
    $cells = (array) $cells;
    $column = (int) ($mapping['currency'] ?? -1);
    $asked = array();
    $silent = true;
    $judge = function ($said, $label, $place) use (&$asked, &$silent, $mapping) {
        if ($said === null) {
            $key = erp_bank_currency_key($label);
            $asked[$key] = array('label' => trim($label), 'place' => $place);
            $said = ((((array) ($mapping['currencies'] ?? array()))[$key] ?? '') === 'other') ? trim($label) : '';
            $silent = false;
        }

        $silent = $silent && ($said === '');

        return $said;
    };
    $other = function ($said, $field) use (&$asked) {
        return array('other' => $said, 'field' => $field, 'asked' => $asked);
    };

    if ($column >= 0) {
        $cell = (string) ($cells[$column] ?? '');
        $said = $judge(erp_bank_currency_read($cell, $own), $cell, 'column');

        if (($said !== '') && ($said !== $own)) {
            return $other($said, 'col_currency');
        }
    }

    // The line's own cells go before its heading.
    $spoken = !$silent;
    $amount = 'amount';

    foreach (((int) ($mapping['amount'] ?? -1) >= 0) ? array('amount') : array('debit', 'credit') as $name) {
        $at = (int) ($mapping[$name] ?? -1);
        $cell = ($at >= 0) ? (string) ($cells[$at] ?? '') : '';

        if (erp_bank_amount($cell) === null) {
            continue;
        }

        $amount = $name;
        $said = erp_bank_amount_currency($cell);

        // Other pounds are written £ as well.
        if (($said === 'GBP') && (strpos($cell, '£') !== false) && erp_bank_is_pound($own)) {
            $said = $own;
        }

        if ($said === '') {
            $verdict = erp_bank_amount_verdict($cell, $spoken ? '' : (string) (((array) ($mapping['over'] ?? array()))[$at] ?? ''), $own);
            $said = $judge($verdict['said'], $verdict['label'], 'file');
        } else {
            $silent = false;
        }

        if (($said !== '') && ($said !== $own)) {
            return $other($said, 'col_' . $name);
        }
    }

    if ($silent && !empty($mapping['named'])) {
        $verdict = erp_bank_title_verdict($mapping['named'], $own);
        $said = $judge($verdict['said'], $verdict['label'], 'file');

        if (($said !== '') && ($said !== $own)) {
            return $other($said, 'col_' . $amount);
        }
    }

    return $other('', '');
}

/**
 * A row's day and amount as they are written, before a side is known.
 *
 * @param array $cells
 * @param array $mapping
 * @return bool
 */
function erp_bank_row_is_line($cells, $mapping)
{
    return erp_bank_line_read($cells, array('letters' => false, 'direction' => -1, 'sign' => 'plus_in') + $mapping) !== null;
}

/**
 * A statement's rows without the ones of another currency.
 *
 * A row that is no line (an opening balance, a total) goes with its currency
 * as well, but only lines are counted.
 *
 * @param array  $rows      without the heading row
 * @param array  $mapping
 * @param string $currency  the bank account's, '' when it is not known: every row is kept
 * @return array ['rows' => the rows kept, 'others' => array currency => lines left out,
 *               'field' => string, the form field of the column that named the first of them]
 */
function erp_bank_own_rows($rows, $mapping, $currency)
{
    $own = strtoupper(trim((string) $currency));
    $kept = array();
    $others = array();
    $field = '';

    if ($own === '') {
        return array('rows' => array_values((array) $rows), 'others' => $others, 'field' => $field);
    }

    foreach ((array) $rows as $cells) {
        $said = erp_bank_row_currency($cells, $mapping, $own);

        if ($said['other'] === '') {
            $kept[] = $cells;
        } elseif (erp_bank_row_is_line($cells, $mapping)) {
            $others[$said['other']] = ($others[$said['other']] ?? 0) + 1;
            $field = ($field === '') ? $said['field'] : $field;
        }
    }

    arsort($others);

    return array('rows' => $kept, 'others' => $others, 'field' => $field);
}

/**
 * What a person is asked for on the lines that would be taken in: values of
 * the Currency column, a sign beside the amounts, a heading or a text above
 * the table that leaves the currency open.
 *
 * @param array  $rows      without the heading row
 * @param array  $mapping   erp_bank_row_currency()'s
 * @param string $currency  the bank account's
 * @return array  key => ['label' => as written, 'place' => column | file, 'lines' => int]
 */
function erp_bank_currency_values($rows, $mapping, $currency)
{
    $own = strtoupper(trim((string) $currency));
    $values = array();

    foreach (($own !== '') ? (array) $rows : array() as $cells) {
        $asked = erp_bank_row_currency($cells, $mapping, $own)['asked'];

        if (!$asked || !erp_bank_row_is_line($cells, $mapping)) {
            continue;
        }

        foreach ($asked as $key => $value) {
            $values[$key] = $values[$key] ?? $value + array('lines' => 0);
            $values[$key]['lines']++;
        }
    }

    return $values;
}

/**
 * Whether the values asked for can be those of a Currency column: a
 * description or an amount column chosen by mistake is not asked value by
 * value. A number of three digits may be a currency's.
 *
 * @param array $values  erp_bank_currency_values()'s
 * @return bool
 */
function erp_bank_currency_fits($values)
{
    $values = array_filter($values, function ($value) {
        return ($value['place'] ?? 'column') === 'column';
    });

    foreach ($values as $value) {
        if ((mb_strlen($value['label']) > 40) || ((preg_match('/\d/', $value['label']) === 1) && (preg_match('/^\d{3}$/', $value['label']) !== 1))) {
            return false;
        }
    }

    return count($values) <= 8;
}

/**
 * Whether a heading names the currency of the amounts.
 *
 * @param string $heading
 * @return string  yes; no for the currency an amount was converted from; may
 *                 for one that can be either; '' for a heading without the word
 */
function erp_bank_heading_currency($heading)
{
    $heading = erp_bank_heading_fold($heading);
    $words = 'currency|currencies|ccy|cur|curr|para birimi|para cinsi|doviz|doviz cinsi|doviz kodu|doviz turu|birim|birimi|wahrung|waehrung|wahrungskurzel|wahrungscode|devise|moneda|divisa|moeda|valuta|waluta|valuutta|mena|penznem|deviza|munt|muntsoort|валюта|νομισμα';

    if (preg_match('/ (?:' . $words . ') /u', $heading) !== 1) {
        return '';
    }

    if (preg_match('/ (?:original|orijinal|originale|origen|origine|ursprung\p{L}*|foreign|instructed|fremd\p{L}*) /u', $heading) === 1) {
        return 'no';
    }

    return (preg_match('/ (?:transaction|islem|transaktion\p{L}*|operation|operacion) /u', $heading) === 1) ? 'may' : 'yes';
}

/**
 * The Currency column: the one column whose every value is a currency, or
 * whose heading says it is. Beside a second one (the balance's own currency)
 * it is the one right behind the amounts.
 *
 * @param array $rows      rows with a dated amount
 * @param array $profiles  column => erp_bank_column_profile()
 * @param array $headings
 * @param array $guess     the columns guessed so far
 * @return array ['currency' => int, -1 when it is not certain,
 *               'currency_seen' => int[], the columns that may be it]
 */
function erp_bank_guess_currency($rows, $profiles, $headings, $guess)
{
    $found = array();
    $taken = array_merge(array($guess['date'], $guess['balance']), erp_bank_amount_columns($guess));

    foreach ($profiles as $column => $profile) {
        $heading = erp_bank_heading_currency($headings[$column] ?? '');

        if (($profile['filled'] === 0) || in_array($column, $taken, true) || ($heading === 'no')) {
            continue;
        }

        $asked = array();
        $known = 0;

        foreach ($rows as $cells) {
            $cell = (string) ($cells[$column] ?? '');
            $said = erp_bank_currency_read($cell);

            if ($said === null) {
                $asked[erp_bank_currency_key($cell)] = array('label' => trim($cell));
            } elseif ($said !== '') {
                $known++;
            }
        }

        if ($asked ? (($heading !== '') && erp_bank_currency_fits($asked)) : ($known > 0)) {
            $found[$column] = $heading;
        }
    }

    // Right behind an amount in another currency it is that amount's.
    $certain = array_filter(array_keys($found), function ($column) use ($found, $headings, $profiles, $taken) {
        return ($found[$column] !== 'may')
            && (in_array($column - 1, $taken, true) || (($profiles[$column - 1]['money'] ?? 0) === 0) || (erp_bank_heading_kind($headings[$column - 1] ?? '', 'money') !== 'other'));
    });
    $behind = array_values(array_filter($certain, function ($column) use ($guess) {
        return in_array($column - 1, erp_bank_amount_columns($guess), true);
    }));
    $named = array_values(array_filter($certain, function ($column) use ($found) {
        return $found[$column] === 'yes';
    }));
    $column = -1;

    foreach (array($behind, $named, array_values($certain)) as $columns) {
        if ($columns) {
            $column = erp_bank_guess_one_of($columns, $rows, 'erp_bank_currency_read');
            break;
        }
    }

    return array('currency' => $column, 'currency_seen' => array_keys($found));
}

/**
 * The currencies left out with their lines, as the screen names them.
 *
 * @param array $others  currency => lines
 * @return string  USD (2), EUR (1)
 */
function erp_bank_others_text($others)
{
    $texts = array();

    foreach ($others as $name => $lines) {
        $texts[] = mb_substr((string) $name, 0, 40) . ' (' . (int) $lines . ')';
    }

    return implode(', ', $texts);
}

/**
 * How many lines are left out for their currency, and which they are in.
 *
 * @param array  $others    currency => lines
 * @param string $currency  the bank account's
 * @return string  '' when there is none
 */
function erp_bank_others_sentence($others, $currency)
{
    return $others ? lang(array(
        'string' => '{var:1} line(s) in another currency are left out, because the bank account is kept in {var:2}: {var:3}.',
        'vars' => array(array_sum($others), strtoupper(trim((string) $currency)), erp_bank_others_text($others)),
    )) : '';
}

/**
 * Why a file without a line in the bank account's currency is refused.
 *
 * @param array  $others    currency => lines
 * @param string $currency  the bank account's
 * @return string
 */
function erp_bank_no_own_line($others, $currency)
{
    return lang(array(
        'string' => 'No line of this file is in {var:1}, the currency of the bank account. The lines are in: {var:2}. Take the statement into the account it belongs to, or choose the columns that hold the amounts in {var:1}.',
        'vars' => array(strtoupper(trim((string) $currency)), erp_bank_others_text($others)),
    ));
}
