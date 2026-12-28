<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the letter in a bank statement's amount cell (800,00 D, 1.250,00 CR)
 * and on its running balance (200,00 DR).
 *
 * Some banks write no minus and no direction column: the way the money went
 * stands beside the number itself. What is no currency beside a number is
 * such a letter. It is mapped by a person, as the values of a direction
 * column are (bank_side.php, whose words and pairs guess both), and an amount
 * with a letter nobody mapped is never read as its bare number.
 *
 * Pure: reads the rows it is given and writes nothing. Loaded by bank_side.php
 * and by erp_bank_line_read() for an amount with a letter, never by the ERP's
 * bootstrap.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(__DIR__ . '/bank_side.php');

/**
 * What currencies are written as beside an amount, folded
 * (erp_bank_heading_fold()).
 *
 * 'sure' is a currency wherever it stands. 'alone' may be something else as
 * well (kr is a krona and a "kredit", R a rand and a reversal): it is a
 * currency where every amount has it and no other letter stands beside one,
 * otherwise it is asked. The single letters of the direction pairs (D, C, B,
 * A, S, H and so on) are in neither: they are always asked.
 *
 * @return array ['sure' => array word => true, 'alone' => array word => true]
 */
function erp_bank_currency_words()
{
    static $words = null;

    if ($words === null) {
        $words = array(
            // The codes of ISO 4217 with the ones the euro and the new lira
            // replaced, then names and abbreviations.
            'sure' => 'aed afn all amd ang aoa ars aud awg azn bam bbd bdt bgn bhd bif bmd bnd bob brl bsd btn bwp byn byr bzd cad cdf chf clf clp cnh cny cop crc cuc cup cve czk djf dkk dop dzd egp ern etb eur fjd fkp gbp gel ghs gip gmd gnf gtq gyd hkd hnl hrk htg huf idr ils inr iqd irr isk jmd jod jpy kes kgs khr kmf kpw krw kwd kyd kzt lak lbp lkr lrd lsl ltl lvl lyd mad mdl mga mkd mmk mnt mop mro mru mur mvr mwk mxn myr mzn nad ngn nio nok npr nzd omr pab pen pgk php pkr pln pyg qar rol ron rsd rub rur rwf sar sbd scr sdg sek sgd shp skk sle sll sos srd ssp std stn svc syp szl thb tjs tmt tnd top trl try ttd twd tzs uah ugx usd uyu uzs ved vef ves vnd vuv wst xaf xag xau xcd xof xpf yer zar zmw zwl'
                . ' ats bef dem eek esp fim frf grd iep itl nlg pte'
                . ' tl ytl lira lirasi euro euros dollar dollars dolar sterling franken frank frs sfr zl zloty kc kcs ft forint lei leu lek kn kuna din manat ks'
                . ' rs rm rp ksh tsh ush shs dhs usdt gs'
                . ' руб рублеи рубль рубля грн лв лев ден дин км сом сум тг тенге евро ευρω'
                . ' دإ رس جم دك دم دج دت رق دب رع دا لل لس دع ريال درهم دينار جنيه שח 元 圆 圓 円 원 บาท',
            'alone' => 'kr dt da dh br bs bd jd kd sr qr ro le ll nt sp fr fc id ls lt lv ms mt nu rf sh tk vt us f l p q r t р',
        );

        foreach ($words as $kind => $list) {
            $words[$kind] = array_fill_keys(explode(' ', $list), true);
        }
    }

    return $words;
}

/**
 * The letters beside an amount that are no currency.
 *
 * @param string $text  the cell
 * @return array ['key' => folded, '' for none, 'label' => as written]
 */
function erp_bank_amount_letter($text)
{
    static $read = array();

    $text = (string) $text;

    if (preg_match('/\p{L}/u', $text) !== 1) {
        return array('key' => '', 'label' => '');
    }

    // Signs that carry a letter: S/ 800.00 and B/. 800.00 stand before the
    // number, US$ and R$ on either side of it. A letter before another sign
    // (D€) is no currency of its own.
    $text = (string) preg_replace('/(?<!\p{L})[SB]\/\.?(?=[\s(−-]*\d)|(?<!\p{L})(?:US|CA?|AU?|NZ|HK|NT|SG?|R|MX|BZ|J|TT|FJ|CLP?|COL|ARS?|RD|Z)\$|\$(?:US|CA|AU|NZ)(?!\p{L})/ui', ' ', $text);
    // T.L., C.R. and the shekel's quoted letters are one word.
    $text = (string) preg_replace('/(?<=\p{L})[."\x{05F4}](?=\p{L})/u', '', $text);
    $around = trim((string) preg_replace('/[^\p{L}\p{M}]+/u', ' ', $text));

    // A statement repeats a handful of them.
    if (isset($read[$around])) {
        return $read[$around];
    }

    $currencies = erp_bank_currency_words();
    $found = array();

    foreach (explode(' ', $around) as $word) {
        $key = trim(erp_bank_heading_fold($word));

        if (($key !== '') && !isset($currencies['sure'][$key])) {
            $found[$key] = $word;
        }
    }

    // "100,00 kr D": beside another letter it is the currency.
    foreach ((count($found) > 1) ? array_keys($found) : array() as $key) {
        if ((count($found) > 1) && isset($currencies['alone'][$key])) {
            unset($found[$key]);
        }
    }

    $letter = array('key' => implode(' ', array_map('strval', array_keys($found))), 'label' => implode(' ', $found));

    if (count($read) < 500) {
        $read[$around] = $letter;
    }

    return $letter;
}

/**
 * The currency an amount names beside it: a code of ISO 4217, or a sign or a
 * word one currency has alone (€, £, ₺, TL). $, kr and the like stand for
 * several and say nothing.
 *
 * @param string $text  the cell
 * @return string  three capitals, '' when it names none
 */
function erp_bank_amount_currency($text)
{
    static $said = array(
        // Signs and words, and the codes another one replaced.
        '€' => 'EUR', '£' => 'GBP', '₺' => 'TRY', 'tl' => 'TRY', 'ytl' => 'TRY', 'trl' => 'TRY', 'lirasi' => 'TRY', 'euro' => 'EUR', 'euros' => 'EUR', 'sterling' => 'GBP',
        'byr' => 'BYN', 'rol' => 'RON', 'rur' => 'RUB', 'mro' => 'MRU', 'std' => 'STN', 'vef' => 'VES', 'ves' => 'VES', 'sll' => 'SLE', 'cnh' => 'CNY',
        // Three letters that are a short word for a currency, not its code.
        'kcs' => '', 'frs' => '', 'sfr' => '', 'lei' => '', 'leu' => '', 'lek' => '', 'din' => '', 'ksh' => '', 'tsh' => '', 'ush' => '', 'shs' => '', 'dhs' => '',
    );

    if (preg_match('/[€£₺]/u', (string) $text, $sign) === 1) {
        return $said[$sign[0]];
    }

    if (preg_match_all('/\p{L}+/u', (string) $text, $words) < 1) {
        return '';
    }

    $currencies = erp_bank_currency_words();

    foreach ($words[0] as $word) {
        $word = trim(erp_bank_heading_fold($word));

        if (isset($said[$word])) {
            return $said[$word];
        }

        if (isset($currencies['sure'][$word]) && (preg_match('/^[a-z]{3}$/', $word) === 1)) {
            return strtoupper($word);
        }
    }

    return '';
}

/**
 * The amount columns that name another currency than the bank account's.
 *
 * @param array  $rows      without the heading row
 * @param array  $mapping
 * @param string $currency  the bank account's, '' when it is not known
 * @return array  amount | debit | credit => the other currency
 */
function erp_bank_other_currency($rows, $mapping, $currency)
{
    $currency = strtoupper(trim((string) $currency));
    $other = array();

    foreach (($currency === '') ? array() : (((int) $mapping['amount'] >= 0) ? array('amount') : array('debit', 'credit')) as $name) {
        foreach (((int) $mapping[$name] >= 0) ? $rows : array() as $cells) {
            $cell = (string) (((array) $cells)[(int) $mapping[$name]] ?? '');
            $said = (erp_bank_amount($cell) !== null) ? erp_bank_amount_currency($cell) : '';

            // Other pounds are written £ as well.
            if (($said === 'GBP') && (strpos($cell, '£') !== false) && in_array($currency, array('EGP', 'FKP', 'GIP', 'LBP', 'SDG', 'SHP', 'SSP', 'SYP'), true)) {
                continue;
            }

            if (($said !== '') && ($said !== $currency)) {
                $other[$name] = $said;
                break;
            }
        }
    }

    return $other;
}

/**
 * Which way an amount's letter says the money went.
 *
 * @param string $text     the cell
 * @param array  $letters  the choices, key => in | out | none (a currency)
 * @return string|null  in | out, '' without a letter or beside a currency;
 *                      null for a letter nobody mapped
 */
function erp_bank_letter_side($text, $letters)
{
    $key = erp_bank_amount_letter($text)['key'];

    if ($key === '') {
        return '';
    }

    $side = $letters[$key] ?? '';

    return ($side === 'none') ? '' : (in_array($side, array('in', 'out'), true) ? $side : null);
}

/**
 * The columns an amount is read from.
 *
 * @param array $mapping
 * @return int[]
 */
function erp_bank_amount_columns($mapping)
{
    $columns = array();

    foreach (((int) ($mapping['amount'] ?? -1) >= 0) ? array('amount') : array('debit', 'credit') as $name) {
        if ((int) ($mapping[$name] ?? -1) >= 0) {
            $columns[] = (int) $mapping[$name];
        }
    }

    return $columns;
}

/**
 * The letters beside the amounts and the running balance of the lines that
 * would be taken in.
 *
 * '' stands for the amounts of a single column without a letter, where others
 * have one that is no currency: a bank may mark the payments only.
 *
 * @param array $rows     without the heading row
 * @param array $mapping  with 'letters'
 * @return array  key => ['label' => as written, 'lines' => int, 'amount' => bool (stands
 *                on an amount), 'balance' => bool (on a balance), 'currency' => bool (told from the file, not asked)]
 */
function erp_bank_letter_values($rows, $mapping)
{
    $amounts = erp_bank_amount_columns($mapping);
    $balance = (int) ($mapping['balance'] ?? -1);
    $given = (array) ($mapping['letters'] ?? array());
    $values = array();
    // The letters of each place: the amounts' and the balance's.
    $places = array('amount' => array(), 'balance' => array());
    $bare = array('letters' => false, 'direction' => -1, 'sign' => 'plus_in') + $mapping;

    foreach ($amounts ? (array) $rows : array() as $cells) {
        $cells = (array) $cells;
        $line = erp_bank_line_read($cells, $bare);

        // An opening balance has a day and no amount.
        if (($line === null) && (($balance < 0) || (erp_bank_date((string) ($cells[(int) ($mapping['date'] ?? -1)] ?? ''), (string) ($mapping['date_order'] ?? '')) === ''))) {
            continue;
        }

        $here = array();

        foreach (($line !== null) ? $amounts : array() as $column) {
            $cell = (string) ($cells[$column] ?? '');

            if ((count($amounts) > 1) && (preg_match('/\d/', $cell) !== 1)) {
                continue;
            }

            $letter = erp_bank_amount_letter($cell);
            $places['amount'][$letter['key']] = true;
            $here[$letter['key']] = array($letter['label'], true);
        }

        $letter = ($balance >= 0) ? erp_bank_amount_letter((string) ($cells[$balance] ?? '')) : array('key' => '');

        if (($balance >= 0) && (trim((string) ($cells[$balance] ?? '')) !== '')) {
            $places['balance'][$letter['key']] = true;

            if (($letter['key'] !== '') && !isset($here[$letter['key']])) {
                $here[$letter['key']] = array($letter['label'], false);
            }
        }

        foreach ($here as $key => $found) {
            if (!isset($values[$key])) {
                $values[$key] = array('label' => $found[0], 'lines' => 0, 'amount' => false, 'balance' => false, 'currency' => false);
            }

            $values[$key]['lines']++;
            $values[$key]['amount'] = $values[$key]['amount'] || $found[1];
        }
    }

    $alone = erp_bank_currency_words()['alone'];

    foreach (array_keys($values) as $key) {
        $key = (string) $key;
        $values[$key]['balance'] = isset($places['balance'][$key]);
        $side = $given[$key] ?? '';
        $values[$key]['currency'] = isset($alone[$key]) && ($side !== 'in') && ($side !== 'out')
            && (!isset($places['amount'][$key]) || (count($places['amount']) === 1)) && (!isset($places['balance'][$key]) || (count($places['balance']) === 1));
    }

    if (isset($values['']) && ((count($amounts) !== 1) || ((int) ($mapping['amount'] ?? -1) < 0) || !erp_bank_letters_direct($values, $given))) {
        unset($values['']);
    }

    return $values;
}

/**
 * Whether the letters of a single amount column say which way the money
 * went: one of them is no currency, or nobody said yet what it is.
 *
 * @param array $values   erp_bank_letter_values()'s
 * @param array $letters  the choices
 * @return bool
 */
function erp_bank_letters_direct($values, $letters)
{
    foreach ($values as $key => $value) {
        if (((string) $key !== '') && $value['amount'] && !$value['currency'] && (($letters[$key] ?? '') !== 'none')) {
            return true;
        }
    }

    return false;
}

/**
 * Whether the running balance is signed by letters beside a single amount
 * column. Both then follow each other either way round: the balance finds a
 * wrong line, and does not prove which letter is money in.
 *
 * @param array $values   erp_bank_letter_values()'s
 * @param array $mapping  with 'amount' and 'letters'
 * @return bool
 */
function erp_bank_letters_on_balance($values, $mapping)
{
    foreach ((int) ($mapping['amount'] ?? -1) >= 0 ? $values : array() as $key => $value) {
        if (((string) $key !== '') && $value['balance'] && in_array($mapping['letters'][$key] ?? '', array('in', 'out'), true)) {
            return true;
        }
    }

    return false;
}

/**
 * The values a person is asked for.
 *
 * @param array $values  erp_bank_letter_values()'s
 * @return array
 */
function erp_bank_letters_asked($values)
{
    return array_filter($values, function ($value) {
        return !$value['currency'];
    });
}

/**
 * The form field column a letter's answer is posted under: the amounts'
 * first one, so an answer given for one column is not read for another.
 *
 * @param array $mapping
 * @return int
 */
function erp_bank_letter_column($mapping)
{
    $columns = erp_bank_amount_columns($mapping);

    return $columns ? $columns[0] : -1;
}

/**
 * The choices with the currencies the file tells by itself filled in.
 *
 * @param array $values   erp_bank_letter_values()'s
 * @param array $letters  the choices
 * @return array
 */
function erp_bank_letters_settled($values, $letters)
{
    foreach ($values as $key => $value) {
        if ($value['currency']) {
            $letters[$key] = 'none';
        }
    }

    return $letters;
}

/**
 * Which way each letter says the money went: a word or a pair of letters the
 * direction column knows, or the running balance's word where the balance
 * has no letters of its own. One written with the same letters fits them
 * either way round and tells nothing.
 *
 * @param array  $rows     without the heading row
 * @param array  $mapping
 * @param array  $values   erp_bank_letter_values()'s
 * @param string $heading  the amount column's
 * @param bool   $card
 * @return array  key => out | in | none, only for the ones known
 */
function erp_bank_letter_guess($rows, $mapping, $values, $heading, $card = false)
{
    $asked = erp_bank_letters_asked($values);
    $keys = array_values(array_filter(array_map('strval', array_keys($asked)), 'strlen'));
    // "Amount (D/C)", "Betrag S/H": the pair stands last.
    $heading = implode(' ', array_slice(array_values(array_filter(explode(' ', trim(erp_bank_heading_fold($heading))), function ($word) {
        return !isset(erp_bank_currency_words()['sure'][$word]);
    })), -2));
    $sides = erp_bank_direction_read($keys, $heading);
    $lettered = array_filter($keys, function ($key) use ($rows, $mapping) {
        foreach ($rows as $cells) {
            if (erp_bank_amount_letter((string) (((array) $cells)[(int) ($mapping['balance'] ?? -1)] ?? ''))['key'] === $key) {
                return true;
            }
        }

        return false;
    });

    if (!$lettered && ((int) ($mapping['amount'] ?? -1) >= 0) && erp_bank_letters_direct($values, array())) {
        $column = (int) $mapping['amount'];
        $said = erp_bank_sides_by_balance($rows, array('letters' => erp_bank_letters_settled($values, array())) + $mapping, function ($cells) use ($column) {
            return erp_bank_amount_letter((string) ($cells[$column] ?? ''))['key'];
        }, $card);
        $sides = array_intersect_key($said, $asked) + $sides;
    }

    return erp_bank_letters_settled($values, $sides);
}

/**
 * An amount with the side its letter was given.
 *
 * @param int    $amount  as erp_bank_amount() reads it
 * @param string $side    in | out
 * @param bool   $turned  a minus beside the letter turns it round
 * @return int
 */
function erp_bank_side_amount($amount, $side, $turned = false)
{
    return (($side === 'out') !== ($turned && ($amount < 0))) ? -abs($amount) : abs($amount);
}

/**
 * The running balances of a list of cells, signed by their letters.
 *
 * A balance without a letter, in a column that marks one side only, is on
 * the other side: 200,00 DR beside 300,00, or 50,00 CR beside a card's debt.
 *
 * @param string[] $cells
 * @param array    $mapping  with 'letters' and 'decimal'
 * @return array  kurus per cell, null where there is none or its letter was
 *                given no side
 */
function erp_bank_balances($cells, $mapping)
{
    $letters = (array) ($mapping['letters'] ?? array());
    $decimal = (string) ($mapping['decimal'] ?? '');
    $sides = array();

    foreach ($cells as $at => $cell) {
        $sides[$at] = erp_bank_letter_side($cell, $letters);
    }

    $only_in = in_array('in', $sides, true) && !in_array('out', $sides, true);
    $balances = array();

    foreach ($cells as $at => $cell) {
        $balance = erp_bank_amount($cell, $decimal);
        $side = $sides[$at];

        if (($side === null) || ($balance === null)) {
            $balances[$at] = null;
        } elseif ($side === '') {
            $balances[$at] = ($only_in && ($balance > 0)) ? -$balance : $balance;
        } else {
            $balances[$at] = ($side === 'out') ? -abs($balance) : $balance;
        }
    }

    return $balances;
}

/**
 * Whether every letter beside a number is a currency or a word that names a
 * direction: 1.250,00 EUR CR and 800,00 TL Borç are amounts, 1.250,00 for
 * the rent is not.
 *
 * @param string $text
 * @return bool
 */
function erp_bank_letters_known($text)
{
    $key = erp_bank_amount_letter($text)['key'];

    return ($key === '') || isset(erp_bank_direction_words()[$key]) || (preg_match('/^\p{L}$/u', $key) === 1);
}
