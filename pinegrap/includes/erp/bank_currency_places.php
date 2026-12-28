<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - a bank statement's currency where it is named away from the lines.
 *
 * Some banks name it in the heading of the amounts, "Amount (USD)", some
 * above the table, "Currency: EUR", and some only in the number format of a
 * workbook's cells. The nearest place speaks: the line's own cells, then the
 * heading of its amount, then the lines above the table. What a place leaves open ($,
 * USD/EUR, a balance in dollars) is asked. Everything here only reads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(__DIR__ . '/bank_currency.php');

/**
 * Signs and words with the currencies they can stand for.
 *
 * @return array  sign or folded word => string[] codes
 */
function erp_bank_currency_shares()
{
    static $shares = null;

    if ($shares === null) {
        $shares = array();

        foreach (array(
            '$|dollar|dollars|dolar|dolari' => 'USD AUD BBD BMD BND BSD BZD CAD FJD GYD HKD JMD KYD LRD NAD NZD SBD SGD SRD TTD TWD XCD ARS CLP COP CUP DOP MXN UYU BRL',
            'us$' => 'USD', 'c$|ca$' => 'CAD', 'a$|au$' => 'AUD', 'nz$' => 'NZD', 'hk$' => 'HKD', 's$' => 'SGD', 'nt$' => 'TWD', 'r$' => 'BRL',
            '£|pound|pounds|pfund|livre|sterlin' => 'GBP EGP FKP GIP LBP SDG SHP SSP SYP',
            '¥|yen|yuan' => 'JPY CNY',
            'lira|lirasi' => 'TRY LBP SYP',
            'kr|krone|kroner|krona|kronor|kron' => 'SEK NOK DKK ISK',
            'frank|franken|franc|francs|frangi' => 'CHF XAF XOF XPF BIF CDF DJF GNF KMF RWF',
            'peso|pesos' => 'ARS CLP COP CUP DOP MXN PHP UYU',
            'lei' => 'RON MDL', 'sfr|fr' => 'CHF', '€|euro|euros|avro' => 'EUR', '₺|tl|ytl' => 'TRY', 'sterling' => 'GBP',
            '₽' => 'RUB', '₴' => 'UAH', '₹' => 'INR', '₩' => 'KRW KPW', '₪' => 'ILS', '₫' => 'VND', '₸' => 'KZT', '₼' => 'AZN', '₾' => 'GEL', '₦' => 'NGN', '₱' => 'PHP', '฿' => 'THB', '₿' => 'XBT',
            'zl|zloty' => 'PLN', 'kc' => 'CZK', 'ft|forint' => 'HUF', 'лв' => 'BGN', 'грн' => 'UAH', 'руб' => 'RUB BYN',
        ) as $words => $codes) {
            $shares += array_fill_keys(explode('|', $words), explode(' ', $codes));
        }
    }

    return $shares;
}

/**
 * The currencies one word or sign can stand for.
 *
 * A code that is a short word as well (ALL, TOP, STD) is none here.
 *
 * @param string $word
 * @return string[]  codes, none for a word that is no currency
 */
function erp_bank_currency_of_word($word)
{
    $word = mb_strtolower(trim((string) $word));
    $shares = erp_bank_currency_shares();

    if (isset($shares[$word])) {
        return $shares[$word];
    }

    $word = trim(erp_bank_heading_fold($word));
    $code = in_array($word, array('all', 'top', 'cup', 'pen', 'mop', 'std'), true) ? '' : erp_bank_currency_code($word);

    return $shares[$word] ?? (isset(erp_bank_currency_names()[$word]) ? array(erp_bank_currency_names()[$word]) : (($code !== '') ? array($code) : array()));
}

/**
 * Every currency a text names, each as the codes it can stand for.
 *
 * @param string $text
 * @param bool   $loose  a word counts in any letter case; else only a code in
 *                       capitals, TL and a sign
 * @return array  string[] per word or sign
 */
function erp_bank_currency_mentions($text, $loose)
{
    $found = array();

    preg_match_all('/(?<!\p{L})\p{Lu}{1,2}\$|\p{Sc}|\p{L}+/u', (string) $text, $words);

    foreach ($words[0] as $word) {
        if (!$loose && (preg_match('/\p{L}/u', $word) === 1) && (preg_match('/^(?:[A-Z]{3}|TL|\p{Lu}{1,2}\$)$/u', $word) !== 1)) {
            continue;
        }

        $codes = erp_bank_currency_of_word($word);

        if ($codes) {
            $found[] = $codes;
        }
    }

    return $found;
}

/**
 * What the currencies a place names say to a bank account.
 *
 * @param array  $mentions  erp_bank_currency_mentions()'s
 * @param string $own       the bank account's, in capitals
 * @return string|null  $own; the code of another one; '' when nothing is
 *                      named; null when it is not certain
 */
function erp_bank_currency_verdict($mentions, $own)
{
    if (!$mentions) {
        return '';
    }

    $fits = array_filter($mentions, function ($codes) use ($own) {
        return in_array($own, $codes, true);
    });

    if (count($fits) === count($mentions)) {
        return $own;
    }

    $codes = array_values(array_unique(array_merge(...array_values($mentions))));

    return (count($codes) === 1) ? $codes[0] : null;
}

/**
 * The currencies the heading of an amount column names: a sign, what stands
 * in brackets, a code in capitals, or its first or last words.
 *
 * @param string $heading
 * @return array  erp_bank_currency_mentions()'s
 */
function erp_bank_heading_mentions($heading)
{
    // "AmountUSD": a code in capitals right behind small letters.
    $heading = (string) preg_replace('/(?<=\p{Ll})(?=(?:[A-Z]{3}|TL)(?!\p{L}))/u', ' ', (string) $heading);
    $found = array();

    preg_match_all('/[(\[]([^()\[\]]*)[)\]]/u', $heading, $brackets);

    foreach ($brackets[1] as $text) {
        $name = trim(erp_bank_heading_fold($text));
        $found = array_merge($found, isset(erp_bank_currency_names()[$name]) ? array(array(erp_bank_currency_names()[$name])) : erp_bank_currency_mentions($text, true));
    }

    $rest = (string) preg_replace('/[(\[][^()\[\]]*[)\]]/u', ' ', $heading);
    $words = array_values(array_filter(preg_split('/[^\p{L}]+/u', $rest), 'strlen'));

    // "Tutar ABD Doları": a name of more than one word at the end.
    foreach (array(3, 2) as $length) {
        $name = trim(erp_bank_heading_fold(implode(' ', array_slice($words, -$length))));

        if ((count($words) >= $length) && isset(erp_bank_currency_names()[$name])) {
            return array_merge($found, array(array(erp_bank_currency_names()[$name])));
        }
    }

    // In a heading all in capitals only the first and the last word can be a
    // code; the others are words of a language.
    $capitals = ($rest === mb_strtoupper($rest)) && (count($words) > 1);
    $found = array_merge($found, erp_bank_currency_mentions($capitals ? (string) preg_replace('/\p{L}{2,}/u', ' ', $rest) : $rest, false));

    if ($capitals) {
        $found = array_merge($found, erp_bank_currency_mentions($words[0], false));
    }

    if (count($words) > 1) {
        $found = array_merge($found, erp_bank_currency_mentions(end($words), true));
    }

    return $found;
}

/**
 * What a text above the table is about: the currency, the account or its
 * balance.
 *
 * @param string $label
 * @return string  currency | account | '' for anything else
 */
function erp_bank_title_label($label)
{
    $folded = erp_bank_heading_fold($label);

    // A rate names a currency that is not the statement's.
    if (preg_match('/ (?:kur|kuru|kurlari|kurs|rate|rates|exchange|cours|cambio|tasso|wechselkurs) /u', $folded) === 1) {
        return '';
    }

    $currency = erp_bank_heading_currency($label);

    if ($currency === 'no') {
        return '';
    }

    if (($currency !== '') || (preg_match('/\p{L}(?:wahrung|waehrung) /u', $folded) === 1)) {
        return 'currency';
    }

    return (preg_match('/ (?:hesa[pb]\p{L}*|account|accounts|\p{L}*konto\p{L}*|compte|cuenta|conto|conta|rekening|счет|счета|bakiye\p{L}*|\p{L}*balance|\p{L}*saldo|solde) /u', $folded) === 1) ? 'account' : '';
}

/**
 * The currencies named above the table of a statement.
 *
 * Only what names one is given back, never the rest of the title: the name
 * and the address of the account's holder stand there as well.
 *
 * @param array $rows  the file's rows from its first one on
 * @return array  each ['text' => as the screen names it, 'mentions' => erp_bank_currency_mentions()'s,
 *                'sure' => bool, the text says that it is the statement's]
 */
function erp_bank_title_currencies($rows)
{
    $rows = array_values((array) $rows);
    $kept = erp_bank_rows_from_heading($rows);
    $title = array_slice($rows, 0, count($rows) - count($kept));

    // A file without headings: the last line above stands in their place.
    if ($kept && !erp_bank_cells_are_movement($kept[0]) && (count(array_filter(array_map('trim', array_map('strval', (array) $kept[0])), 'strlen')) === 1)) {
        $title[] = $kept[0];
    }

    $found = array();

    foreach ($title as $cells) {
        $cells = array_values(array_filter(array_map('trim', array_map('strval', (array) $cells)), 'strlen'));

        for ($index = 0; $index < count($cells); $index++) {
            $parts = array_map('trim', (array) preg_split('/\s*[:=]\s*/u', $cells[$index], 2));
            $label = $parts[0];
            $value = $parts[1] ?? '';
            $kind = erp_bank_title_label($label);

            if ($kind === '') {
                continue;
            }

            $own = erp_bank_currency_mentions($label, false);

            // "Currency" in one cell, "EUR" in the next.
            if (($value === '') && !$own && isset($cells[$index + 1])) {
                $value = $cells[++$index];
            }

            $said = erp_bank_currency_read($value);
            $mentions = $said ? array(array($said)) : array_merge($own, erp_bank_currency_mentions($value, $kind === 'currency'));

            if ($mentions) {
                $text = ($value === '') ? $label : rtrim($label, " :=") . ': ' . (($said || ($kind === 'currency')) ? $value : implode('/', array_unique(array_map('current', $mentions))));
                $found[mb_strtolower($text)] = array('text' => mb_substr($text, 0, 60), 'mentions' => $mentions, 'sure' => (bool) $said || ($kind === 'currency'));
            }
        }
    }

    return array_slice(array_values($found), 0, 10);
}

/**
 * What the lines above the table say to a bank account.
 *
 * @param array  $named  erp_bank_title_currencies()'s
 * @param string $own    the bank account's, in capitals
 * @return array ['said' => erp_bank_currency_verdict()'s, 'label' => string, the text that says it]
 */
function erp_bank_title_verdict($named, $own)
{
    $is_own = array('sure' => false, 'other' => false);
    $others = array('sure' => array(), 'other' => array());

    foreach ((array) $named as $entry) {
        $said = erp_bank_currency_verdict((array) ($entry['mentions'] ?? array()), $own);
        $rank = !empty($entry['sure']) ? 'sure' : 'other';

        if ($said === $own) {
            $is_own[$rank] = true;
        } elseif ($said !== '') {
            $others[$rank][] = array('said' => $said, 'label' => (string) ($entry['text'] ?? ''));
        }
    }

    // One place that says it outright, and none against it.
    if (($is_own['sure'] && !$others['sure']) || ($is_own['other'] && !$others['sure'])) {
        return array('said' => $own, 'label' => '');
    }

    $first = $others['sure'][0] ?? ($others['other'][0] ?? null);

    if ($first === null) {
        return array('said' => '', 'label' => '');
    }

    $codes = array_unique(array_map('strval', array_column($others['sure'], 'said')));
    $certain = $others['sure'] && !$is_own['sure'] && !$is_own['other'] && (count($codes) === 1);

    return array('said' => $certain ? $first['said'] : null, 'label' => $first['label']);
}

/**
 * What is named above the table of a kept statement.
 *
 * @param string|null $raw_rows
 * @param mixed       $separator_key  a name from erp_bank_csv_separators()
 * @return array  erp_bank_title_currencies()'s
 */
function erp_bank_statement_named($raw_rows, $separator_key)
{
    $raw = json_decode((string) $raw_rows, true);

    if (is_array($raw) && isset($raw['csv']) && is_array($raw['csv'])) {
        return erp_bank_title_currencies(erp_bank_csv_split($raw['csv'], erp_bank_csv_separator_char($separator_key)));
    }

    return (is_array($raw) && isset($raw['named']) && is_array($raw['named'])) ? $raw['named'] : array();
}

/**
 * The lines of a file in the bank account's currency, by every place that
 * names one.
 *
 * @param array  $rows      with the heading row
 * @param array  $mapping   'named' holds what stands above the table
 * @param string $currency  the bank account's
 * @return array  erp_bank_own_rows()'s
 */
function erp_bank_own_body($rows, $mapping, $currency)
{
    return erp_bank_own_rows(erp_bank_body($rows, $mapping), erp_bank_with_headings($rows, $mapping), $currency);
}

/**
 * The currencies of a file a person is asked for.
 *
 * @param array  $rows      with the heading row
 * @param array  $mapping
 * @param string $currency  the bank account's
 * @return array  erp_bank_currency_values()'s
 */
function erp_bank_currency_asked($rows, $mapping, $currency)
{
    return erp_bank_currency_values(erp_bank_body($rows, $mapping), erp_bank_with_headings($rows, $mapping), $currency);
}

/**
 * The mapping with the headings of its amount columns.
 *
 * @param array $rows
 * @param array $mapping
 * @return array  'over': column => heading
 */
function erp_bank_with_headings($rows, $mapping)
{
    $mapping['over'] = array();

    foreach (erp_bank_amount_columns($mapping) as $column) {
        $mapping['over'][$column] = erp_bank_heading($rows, $mapping, $column);
    }

    return $mapping;
}

/**
 * What the sign beside an amount, or the heading over it, says to a bank
 * account where the cell names no currency for certain.
 *
 * @param string $cell
 * @param string $heading
 * @param string $own
 * @return array ['said' => erp_bank_currency_verdict()'s, 'label' => string]
 */
function erp_bank_amount_verdict($cell, $heading, $own)
{
    if (preg_match('/(?<!\p{L})\p{Lu}{0,2}\p{Sc}/u', (string) $cell, $sign) === 1) {
        return array('said' => erp_bank_currency_verdict(erp_bank_currency_mentions($sign[0], true), $own), 'label' => $sign[0]);
    }

    return array('said' => erp_bank_currency_verdict(erp_bank_heading_mentions($heading), $own), 'label' => mb_substr(trim((string) $heading), 0, 60));
}

/**
 * The rows without the columns whose heading names another currency, so that
 * the guess finds the amounts of the bank account's own beside them.
 *
 * @param array  $rows
 * @param string $currency  the bank account's
 * @return array|null  null when no heading names one
 */
function erp_bank_rows_without_others($rows, $currency)
{
    $own = strtoupper(trim((string) $currency));
    $foreign = array();

    if (($own === '') || !$rows || erp_bank_cells_are_movement($rows[0])) {
        return null;
    }

    foreach ($rows[0] as $column => $heading) {
        if ((erp_bank_heading_kind($heading, 'money') !== null) && !in_array(erp_bank_currency_verdict(erp_bank_heading_mentions($heading), $own), array('', $own), true)) {
            $foreign[$column] = '';
        }
    }

    return $foreign ? array_map(function ($cells) use ($foreign) {
        return array_replace($cells, array_intersect_key($foreign, $cells));
    }, $rows) : null;
}

/**
 * A currency of a cell's number format as it is written beside the number.
 *
 * @param string $text  pg_sheet_format_currency()'s
 * @return string  a code, a sign several currencies have, '' for anything else
 */
function erp_bank_format_currency($text)
{
    $text = trim((string) $text);
    $mentions = erp_bank_currency_mentions($text, true);

    if ((count($mentions) !== 1) || (preg_match('/^(?:\p{Lu}{0,2}\p{Sc}|\p{L}{2,4}\.?)$/u', $text) !== 1)) {
        return '';
    }

    // A word several currencies have would be taken for a letter that says
    // the direction.
    return (count($mentions[0]) === 1) ? $mentions[0][0] : ((preg_match('/\p{Sc}/u', $text) === 1) ? $text : '');
}
