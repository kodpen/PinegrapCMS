<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - which column of a bank statement is which.
 *
 * The column screen (erp_bank_statement.php) opens with its choices made:
 * the columns remembered from the bank account's last statement, or a guess
 * from this file. The guess reads the headings (a word list of many
 * languages, compared without case and marks) and the values together: a
 * heading never makes a column of texts the date, and the running balance
 * proves which column holds the amounts and which way the money went. What
 * is not certain is left for the person to choose. Everything here only
 * reads: a line is stored by erp_bank_statement_build(), with the columns
 * the person sent.
 *
 * Only the column screen needs this file, so the screen loads it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * A heading as the word lists hold it: lower case, letters without their
 * marks, every other sign a space, one space at either end so that a whole
 * word is found with its spaces. Pure; needs no intl extension.
 *
 * @param string $text
 * @return string
 */
function erp_bank_heading_fold($text)
{
    // A mark of its own after its letter, as a file saved on a Mac may have it.
    $text = (string) preg_replace('/\p{Mn}+/u', '', pg_list_search_fold((string) $text));
    $text = strtr($text, array(
        'ş' => 's', 'ș' => 's', 'ś' => 's', 'š' => 's', 'ß' => 'ss', 'ç' => 'c', 'ć' => 'c', 'č' => 'c', 'ğ' => 'g',
        'ö' => 'o', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ő' => 'o', 'ø' => 'o',
        'ü' => 'u', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ű' => 'u', 'ů' => 'u',
        'ä' => 'a', 'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'å' => 'a', 'ą' => 'a', 'ă' => 'a', 'æ' => 'ae',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'ę' => 'e', 'ě' => 'e', 'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ñ' => 'n', 'ń' => 'n', 'ň' => 'n', 'ł' => 'l', 'ľ' => 'l', 'ř' => 'r', 'ť' => 't', 'ț' => 't', 'ţ' => 't', 'ď' => 'd', 'đ' => 'd',
        'ź' => 'z', 'ż' => 'z', 'ž' => 'z', 'ý' => 'y', 'œ' => 'oe',
        'ά' => 'α', 'έ' => 'ε', 'ή' => 'η', 'ί' => 'ι', 'ό' => 'ο', 'ύ' => 'υ', 'ώ' => 'ω', 'ς' => 'σ', 'й' => 'и', 'ё' => 'е',
    ));

    return ' ' . trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text)) . ' ';
}

/**
 * The words banks head their columns with, folded (erp_bank_heading_fold()).
 *
 * Within a group the lists are asked in their order and the first that knows
 * the heading names it. A word counts wherever it stands as a whole word;
 * '=word' only as the whole heading (short words such as "in" or "ma" mean
 * something else inside a longer one); '*word' also as the end of a longer
 * word (Buchungsdatum).
 *
 * @return array  group => list of [name, words]
 */
function erp_bank_heading_words()
{
    static $words = null;

    if ($words !== null) {
        return $words;
    }

    $words = array(
        'money' => array(
            // Not the money that moved: a fee, a rate, an amount in another
            // currency, a number that only counts.
            array('other', 'fee|fees|commission|commissions|charges|komisyon|masraf|masrafi|gebuhr|gebuhren|gebuehr|gebuehren|frais|comision|comisiones|commissione|commissioni|comissao|kosten|prowizja|oplata|rate|kur|kurs|kurz|wechselkurs|umrechnungskurs|taux|tasa|cambio|tasso|koers|wisselkoers|tax|vat|kdv|bsmv|original|ursprungsbetrag|ursprunglich|foreign|instructed|doviz tutari|auslagenersatz|number|numero|nummer|numer|numara|numarasi|no|nr|ref|reference|referans|id|iban|code|kod|kodu|code postal'),
            // Money out and money in as one column.
            array('amount', 'in out|out in|af bij|soll haben|debit credit|credit debit|borc alacak|cargo abono|cargos abonos|debe haber|dare avere|debito credito|debet credit|debet kredit'),
            array('balance', 'balance|bakiye|bakiyesi|kalan|*saldo|solde|kontostand|zustatek|zostatok|egyenleg|=sold|sold final|sold contabil|остаток|баланс|υπολοιπο'),
            array('debit', 'debit|debits|debet|debito|debitos|debiti|money out|paid out|withdrawal|withdrawals|withdrawn|=out|=soll|sollbetrag|sollumsatz|umsatz soll|betrag soll|belastung|belastungen|ausgang|ausgange|ausgaben|auszahlung|auszahlungen|depense|depenses|retrait|retraits|sortie|sorties|cargo|cargos|=debe|retiro|retiros|egreso|egresos|=dare|addebito|addebiti|uscita|uscite|saida|saidas|levantamentos|uitgaven|=af|bedrag af|obciazenie|obciazenia|wyplata|wyplaty|=winien|wydatki|borc|borc tutari|cikan|cekilen|gider|uttag|ut fra konto|ut av konto|terheles|дебет|списание|расход|χρεωση|χρεωσεισ'),
            array('credit', 'credit|credits|kredit|credito|creditos|crediti|money in|paid in|deposit|deposits|=in|=haben|habenbetrag|habenumsatz|umsatz haben|betrag haben|gutschrift|gutschriften|eingang|eingange|einnahmen|einzahlung|einzahlungen|recette|recettes|depot|depots|entree|entrees|abono|abonos|=haber|ingreso|ingresos|deposito|depositos|=avere|accredito|accrediti|entrata|entrate|versamenti|entrada|entradas|ontvangsten|inkomsten|=bij|bedrag bij|uznanie|uznania|wplata|wplaty|=ma|wplywy|alacak|giren|yatan|gelir|insattning|insattningar|inn pa konto|jovairas|кредит|зачисление|приход|поступление|πιστωση|πιστωσεισ'),
            array('amount', 'amount|amt|value|tutar|tutari|meblag|*betrag|*umsatz|umsatze|montant|importe|monto|cantidad|importo|=valor|valor r|valor eur|quantia|montante|*bedrag|kwota|belopp|belob|belop|summa|castka|suma|osszeg|iznos|maara|сумма|ποσο'),
        ),
        // The day the bank booked the line comes before the day it was made,
        // and both before a plain "Date"; the value date is the last resort.
        'date' => array(
            array(0, 'value|value date|valeur|valor|valuta|valutadatum|valutadag|wertstellung|wertstellungsdatum|wert|rentedatum|data waluty|effective'),
            array(4, 'booking date|posting date|posted|post date|date posted|booked|buchungstag|buchungsdatum|buchung|date comptable|date de comptabilisation|fecha contable|data contabile|data contabilizzazione|data registrazione|data lancamento|data de lancamento|data do lancamento|boekdatum|boekingsdatum|data ksiegowania|muhasebe tarihi|bokforingsdag|bokforingsdatum|bokforingsdato|bogforingsdato|datum zauctovani|konyveles datuma'),
            array(3, 'transaction date|date of transaction|trans date|islem tarihi|hareket tarihi|date operation|date d operation|date de l operation|date de transaction|fecha operacion|fecha de operacion|fecha de la operacion|fecha movimiento|data operazione|data movimento|data operacao|data da operacao|transactiedatum|data operacji|data transakcji|transaktionsdatum|transaktionsdag|umsatzdatum'),
            array(2, 'date|tarih|tarihi|*datum|fecha|data|dato|paivamaara|pvm|дата|ημερομηνια'),
        ),
        'text' => array(
            array(5, 'description|details|narrative|narration|particulars|aciklama|aciklamasi|verwendungszweck|zahlungsgrund|libelle|concepto|descripcion|causale|descrizione|descricao|historico|omschrijving|mededeling|mededelingen|tytul|tytul operacji|opis|popis|beskrivning|beskrivelse|forklaring|=text|=tekst|leiras|kozlemeny|descriere|selite|viesti|назначение платежа|описание|αιτιολογια|περιγραφη'),
            array(3, 'buchungstext|memo|islem|transaction|operation|payee|beneficiary|empfanger|empfaenger|begunstigter|beguenstigter|auftraggeber|name|naam|nom|nombre|nome|nazwa'),
            // A column of texts that says nothing about the line itself.
            array(0, 'currency|para birimi|doviz|doviz cinsi|wahrung|waehrung|devise|moneda|divisa|moeda|valuta|waluta|account|konto|kontonummer|compte|cuenta|conto|conta|rekening|hesap|iban|bic|swift|reference|referans|referenz|referencia|riferimento|ref|number|nummer|numara|numarasi|no|nr|id|code|kod|kodu|branch|sube|kanal|channel|time|saat|status|state|type|typ|art|tip|tipi|tipo'),
        ),
    );

    foreach ($words as $group => $lists) {
        foreach ($lists as $index => $list) {
            $words[$group][$index][1] = explode('|', $list[1]);
        }
    }

    return $words;
}

/**
 * What a heading calls its column within one group of the word lists. Pure.
 *
 * @param string $heading
 * @param string $group    money | date | text
 * @return string|int|null  the list's name, null for a heading no list knows
 */
function erp_bank_heading_kind($heading, $group)
{
    $heading = erp_bank_heading_fold($heading);
    $lists = erp_bank_heading_words();

    if (trim($heading) === '') {
        return null;
    }

    $held = function ($words) use ($heading) {
        foreach ($words as $word) {
            if ($word[0] === '=') {
                $found = ($heading === ' ' . substr($word, 1) . ' ');
            } elseif ($word[0] === '*') {
                $found = (strpos($heading, substr($word, 1) . ' ') !== false);
            } else {
                $found = (strpos($heading, ' ' . $word . ' ') !== false);
            }

            if ($found) {
                return true;
            }
        }

        return false;
    };

    $kind = null;

    foreach ($lists[$group] as $list) {
        if (!$held($list[1])) {
            continue;
        }

        // "Paid in / paid out" names both ways: one column of amounts.
        if (($group === 'money') && ($list[0] === 'debit') && $held($lists['money'][4][1])) {
            return 'amount';
        }

        $kind = $list[0];
        break;
    }

    return $kind;
}

/**
 * Whether a cell is a date and nothing more: a time may follow, a text may
 * not ("05.03.2026 card payment" is a description).
 *
 * @param string $text
 * @return bool
 */
function erp_bank_cell_is_date($text)
{
    $text = trim((string) $text);

    return (preg_match('/^\d{1,4}[-.\/]\d{1,2}[-.\/]\d{2,4}(?:[T\s,]+\d{1,2}[:.]\d{2}[\d:.]*\s*(?:[ap]m|z|[+-]\d{2}:?\d{2})?)?$/iu', $text) === 1)
        && ((erp_bank_date($text) !== '') || (erp_bank_date($text, 'mdy') !== ''));
}

/**
 * Whether a cell is an amount and nothing more: a number with its separators,
 * a sign, brackets, a currency. A long number, or one that starts with a
 * zero, is a reference.
 *
 * @param string $text
 * @return bool
 */
function erp_bank_cell_is_money($text)
{
    $text = trim((string) $text);
    $sign = '[-+−(]?';
    $currency = '(?:\p{L}{0,3}\p{Sc}|\p{L}{1,3}\.?|\p{L}\.\p{L}\.)?';
    $number = '(?:\d{1,3}(?:[.,\'’\s]\d{3})+(?:[.,]\d{1,4})?|\d+(?:[.,]\d{1,4})?|[.,]\d{1,2})';

    return (preg_match('/^' . $sign . '\s*' . $currency . '\s*' . $sign . '\s*' . $number . '\s*[-−)]?\s*' . $currency . '\s*[-−)]?$/u', $text) === 1)
        && (preg_match('/^\D*0\d/u', $text) !== 1)
        && (preg_match_all('/\d/', $text) <= 13);
}

/**
 * How one amount is written: which mark its decimals stand behind.
 *
 * @param string $text
 * @return string  comma | point; 'open' when it reads both ways (1,234);
 *                 '' when it says nothing (250)
 */
function erp_bank_amount_mark($text)
{
    $digits = erp_bank_amount_digits($text);
    $commas = substr_count($digits, ',');
    $points = substr_count($digits, '.');

    if (($commas + $points) === 0) {
        return '';
    }

    $comma_last = ((int) strrpos(' ' . $digits, ',') > (int) strrpos(' ' . $digits, '.'));

    if (($commas > 0) && ($points > 0)) {
        return (($comma_last ? $commas : $points) === 1) ? ($comma_last ? 'comma' : 'point') : '';
    }

    // One separator more than once groups the thousands; the other one
    // is then the decimals'.
    if (($commas + $points) > 1) {
        return (preg_match('/^\d{1,3}(?:[.,]\d{3})+$/', $digits) === 1) ? ($comma_last ? 'point' : 'comma') : '';
    }

    if (preg_match('/^[1-9]\d{0,2}[.,]\d{3}$/', $digits) === 1) {
        return 'open';
    }

    return (preg_match('/\d$/', $digits) === 1) ? ($comma_last ? 'comma' : 'point') : '';
}

/**
 * The mark the decimals of a statement's amounts stand behind, by all of
 * the cells together.
 *
 * @param array $rows
 * @param int[] $columns  the columns that hold amounts
 * @return array ['mark' => comma | point | '', 'open' => bool]  'open': a cell
 *               reads both ways; with an empty mark only a person can say
 */
function erp_bank_decimal_mark($rows, $columns)
{
    $found = array('comma' => 0, 'point' => 0, 'open' => 0, '' => 0);

    foreach ((array) $rows as $cells) {
        foreach ($columns as $column) {
            $found[erp_bank_amount_mark((string) (((array) $cells)[$column] ?? ''))]++;
        }
    }

    $mark = '';

    if (($found['comma'] > 0) !== ($found['point'] > 0)) {
        $mark = ($found['comma'] > 0) ? 'comma' : 'point';
    }

    return array('mark' => $mark, 'open' => $found['open'] > 0);
}

/**
 * Whether a column's dates are written day first or month first, by all of
 * its cells together. A day above the twelfth settles it. Without one, dates
 * written with points are day first: no country writes the month first with
 * points.
 *
 * @param array $rows
 * @param int   $column
 * @return array ['order' => dmy | mdy | '', 'open' => bool]  'open': a cell
 *               reads as two different days; with an empty order only a
 *               person can say
 */
function erp_bank_date_order($rows, $column)
{
    $day_first = 0;
    $month_first = 0;
    $points = 0;
    $open = 0;

    foreach ((array) $rows as $cells) {
        $cell = trim((string) (((array) $cells)[$column] ?? ''));

        if (preg_match('/^(\d{1,2})([-.\/])(\d{1,2})[-.\/]\d{2,4}/', $cell, $m) !== 1) {
            continue;
        }

        $dmy = erp_bank_date($cell);
        $mdy = erp_bank_date($cell, 'mdy');

        if ($dmy === $mdy) {
            continue;
        }

        if ($mdy === '') {
            $day_first++;
        } elseif ($dmy === '') {
            $month_first++;
        } else {
            $open++;
            $points += ($m[2] === '.') ? 1 : 0;
        }
    }

    $order = '';

    if (($day_first > 0) !== ($month_first > 0)) {
        $order = ($day_first > 0) ? 'dmy' : 'mdy';
    } elseif (($day_first === 0) && ($open > 0) && ($points === $open)) {
        $order = 'dmy';
    }

    return array('order' => $order, 'open' => $open > 0);
}

/**
 * What the cells of one column are.
 *
 * @param array $rows    rows with a dated amount
 * @param int   $column
 * @return array  filled, dates, money, texts (cells), letters (their mean
 *                length), fraction (an amount has decimals, a sign or a
 *                currency)
 */
function erp_bank_column_profile($rows, $column)
{
    $profile = array('filled' => 0, 'dates' => 0, 'money' => 0, 'texts' => 0, 'letters' => 0, 'fraction' => false);
    $length = 0;

    foreach ($rows as $cells) {
        $cell = trim((string) ($cells[$column] ?? ''));

        if (preg_match('/^[-–—]*$/u', $cell) === 1) {
            continue;
        }

        $profile['filled']++;

        if (erp_bank_cell_is_date($cell)) {
            $profile['dates']++;
        } elseif (erp_bank_cell_is_money($cell)) {
            $profile['money']++;
            $profile['fraction'] = $profile['fraction'] || (preg_match('/[.,]\d{1,2}(?!\d)|[^\d\s.,\'’]/u', $cell) === 1);
        } elseif (preg_match('/\p{L}/u', $cell) === 1) {
            $profile['texts']++;
            $length += mb_strlen($cell);
        }
    }

    $profile['letters'] = ($profile['texts'] > 0) ? $length / $profile['texts'] : 0;

    return $profile;
}

/**
 * The date column: the one column of dates, or of several the one its
 * heading ranks first; columns that hold the same days are one.
 *
 * @param array $rows
 * @param array $profiles  column => erp_bank_column_profile()
 * @param array $headings  column => heading text
 * @return int  -1 when it is not certain
 */
function erp_bank_guess_date($rows, $profiles, $headings)
{
    $ranks = array();

    foreach ($profiles as $column => $profile) {
        if (($profile['dates'] > 0) && ($profile['dates'] >= 0.9 * $profile['filled']) && ($profile['filled'] >= 0.9 * count($rows))) {
            $rank = erp_bank_heading_kind($headings[$column] ?? '', 'date');
            $ranks[$column] = ($rank === null) ? 1 : $rank;
        }
    }

    if (!$ranks) {
        return -1;
    }

    return erp_bank_guess_one_of(array_keys($ranks, max($ranks), true), $rows, 'erp_bank_cell_day');
}

/**
 * The day part of a date cell: two columns of one day differ only in the time.
 *
 * @param string $cell
 * @return string
 */
function erp_bank_cell_day($cell)
{
    return (string) preg_replace('/[T\s,].*$/su', '', trim((string) $cell));
}

/**
 * The first of several columns when all of them hold the same values.
 *
 * @param int[]    $columns
 * @param array    $rows
 * @param callable $read     what of a cell is compared
 * @return int  -1 when they differ, or there is none
 */
function erp_bank_guess_one_of($columns, $rows, $read)
{
    if (!$columns) {
        return -1;
    }

    $first = array_shift($columns);

    foreach ($columns as $column) {
        foreach ($rows as $cells) {
            if ($read((string) ($cells[$first] ?? '')) !== $read((string) ($cells[$column] ?? ''))) {
                return -1;
            }
        }
    }

    return $first;
}

/**
 * The description column: the text column its heading ranks first; between
 * equals the one with clearly the longest texts.
 *
 * @param array $rows
 * @param array $profiles
 * @param array $headings
 * @return int  -1 when it is not certain
 */
function erp_bank_guess_description($rows, $profiles, $headings)
{
    $ranks = array();

    foreach ($profiles as $column => $profile) {
        $rank = erp_bank_heading_kind($headings[$column] ?? '', 'text');
        $rank = ($rank === null) ? 1 : $rank;

        // A column of short words (EUR, a type's letters) is a text only when
        // its heading says so.
        if (($rank > 0) && ($profile['texts'] > 0) && (($rank === 5) || (($profile['texts'] >= 0.3 * count($rows)) && ($profile['letters'] >= 5)))
            && (($profile['dates'] + $profile['money']) < $profile['texts'])) {
            $ranks[$column] = $rank;
        }
    }

    if (!$ranks) {
        return -1;
    }

    $lengths = array();

    foreach (array_keys($ranks, max($ranks), true) as $column) {
        $lengths[$column] = $profiles[$column]['letters'] * $profiles[$column]['texts'];
    }

    arsort($lengths);
    $columns = array_keys($lengths);
    $lengths = array_values($lengths);

    return (!isset($lengths[1]) || ($lengths[0] >= 1.5 * $lengths[1])) ? $columns[0] : -1;
}

/**
 * Whether a running balance moves by the amounts: from each line to the
 * next, or to the one before where the newest line stands first.
 *
 * @param array $amounts   row => kurus, signed
 * @param array $balances  row => kurus, null for an empty cell
 * @return int  1 when it does, -1 when it moves the other way round, 0 when
 *              it does not follow them or there are too few lines to tell
 */
function erp_bank_balance_proof($amounts, $balances)
{
    $last = count($amounts) - 1;
    $best = 0;
    $proof = 0;

    foreach (array(1, -1) as $step) {
        $same = 0;
        $opposite = 0;
        $seen = 0;

        for ($at = 0; $at <= $last; $at++) {
            $before = $at - $step;

            if (($before < 0) || ($before > $last) || ($amounts[$at] == 0) || ($balances[$at] === null) || ($balances[$before] === null)) {
                continue;
            }

            $moved = $balances[$at] - $balances[$before];
            $seen++;
            $same += ($moved == $amounts[$at]) ? 1 : 0;
            $opposite += ($moved == -$amounts[$at]) ? 1 : 0;
        }

        foreach (array(1 => $same, -1 => $opposite) as $way => $count) {
            if (($count >= 2) && ($count >= 0.8 * $seen) && ($count > $best)) {
                $best = $count;
                $proof = $way;
            }
        }
    }

    return $proof;
}

/**
 * The amount columns: one signed column, or a money-out and a money-in one,
 * with the balance beside them.
 *
 * One column is taken only when the file tells which way its money went: a
 * minus somewhere in it, or a running balance that agrees. On a credit
 * card's statement neither tells it (a purchase is a plus at one bank and a
 * minus at the next, and the balance is a debt), so only a money-out and a
 * money-in heading are believed there.
 *
 * @param array $rows
 * @param array $profiles
 * @param array $headings
 * @param bool  $card      whether the statement is a credit card's
 * @return array ['amount' => int, 'debit' => int, 'credit' => int, 'balance' => int,
 *               'why' => '' | no_minus | two_ways | card]  -1 for a column not known;
 *               'why' says what kept the amounts from being certain
 */
function erp_bank_guess_amounts($rows, $profiles, $headings, $card = false)
{
    $result = array('amount' => -1, 'debit' => -1, 'credit' => -1, 'balance' => -1, 'why' => '');
    $kinds = array();
    $empty = array();

    foreach ($profiles as $column => $profile) {
        $kind = erp_bank_heading_kind($headings[$column] ?? '', 'money');

        if ($kind === 'other') {
            continue;
        }

        if ($profile['filled'] === 0) {
            // A month without money in still has its column.
            if (($kind === 'debit') || ($kind === 'credit')) {
                $empty[$column] = $kind;
            }
        } elseif ($profile['money'] >= 0.95 * $profile['filled']) {
            $kinds[$column] = (string) $kind;
        }
    }

    if (!$kinds) {
        return $result;
    }

    // The first rows prove a balance as well as three thousand do.
    $rows = array_slice($rows, 0, 300);
    $mark = erp_bank_decimal_mark($rows, array_keys($kinds));
    $money = array();
    $minus = array();
    $plus = array();

    foreach ($kinds as $column => $kind) {
        $minus[$column] = false;
        $plus[$column] = false;

        foreach ($rows as $at => $cells) {
            $value = erp_bank_amount((string) ($cells[$column] ?? ''), $mark['mark']);
            $money[$column][$at] = $value;
            $minus[$column] = $minus[$column] || ($value < 0);
            $plus[$column] = $plus[$column] || ($value > 0);
        }

        if (!$minus[$column] && !$plus[$column]) {
            if (($kind === 'debit') || ($kind === 'credit')) {
                $empty[$column] = $kind;
            }
            unset($kinds[$column], $money[$column]);
        }
    }

    $balances = array_keys($kinds, 'balance', true);

    if (count($balances) === 1) {
        $result['balance'] = $balances[0];
    }

    // A pair splits the money: no line stands in both, and neither mixes
    // signs. A line in neither (an opening balance) is passed over; without
    // two headings they have to be few.
    $splits = function ($out, $in, $named = false) use ($money, $rows, $minus, $plus) {
        $neither = 0;

        if (($minus[$out] && $plus[$out]) || ($minus[$in] && $plus[$in])) {
            return false;
        }

        foreach ($rows as $at => $cells) {
            $filled = (((float) $money[$out][$at] != 0) ? 1 : 0) + (((float) $money[$in][$at] != 0) ? 1 : 0);

            if ($filled === 2) {
                return false;
            }

            $neither += ($filled === 0) ? 1 : 0;
        }

        return $named || ($neither <= 0.2 * count($rows));
    };
    $series = function ($amount, $out, $in) use ($money, $rows) {
        $signed = array();

        foreach ($rows as $at => $cells) {
            $signed[$at] = ($amount >= 0)
                ? (float) $money[$amount][$at]
                : (($in >= 0) ? abs((float) $money[$in][$at]) : 0) - (($out >= 0) ? abs((float) $money[$out][$at]) : 0);
        }

        return $signed;
    };
    // Which way the balance says the money went, and which column it is.
    $prove = function ($amount, $out, $in) use ($series, $money, $kinds, $balances, $card) {
        if ($card) {
            return array(0, -1);
        }

        $signed = $series($amount, $out, $in);

        foreach ($balances ? $balances : array_keys($kinds, '', true) as $column) {
            if (!in_array($column, array($amount, $out, $in), true) && (($proof = erp_bank_balance_proof($signed, $money[$column])) !== 0)) {
                return array($proof, $column);
            }
        }

        return array(0, -1);
    };

    $unknown = array_keys($kinds, '', true);
    $debits = array_keys($kinds, 'debit', true);
    $credits = array_keys($kinds, 'credit', true);
    $amounts = array_keys($kinds, 'amount', true);

    // 1. A money-out and a money-in heading; one of them the bank named in a
    // word no list knows is found by its values.
    if ((count($debits) <= 1) && (count($credits) <= 1) && ($debits || $credits)) {
        $out = $debits ? $debits[0] : -1;
        $in = $credits ? $credits[0] : -1;

        if (($out >= 0) && ($in >= 0)) {
            $fits = $splits($out, $in, true);
        } else {
            $one = max($out, $in);
            $one_sign = !($minus[$one] && $plus[$one]);
            $fits = $one_sign && !in_array(0.0, array_map('floatval', $money[$one]), true);
            $spare = array_keys($empty, ($out >= 0) ? 'credit' : 'debit', true);

            if (count($spare) === 1) {
                $fits = $one_sign;

                if ($out < 0) {
                    $out = $spare[0];
                } else {
                    $in = $spare[0];
                }
            } elseif (!$fits) {
                $others = array_values(array_filter($unknown, function ($column) use ($splits, $one) {
                    return $splits($one, $column);
                }));

                if (count($others) === 1) {
                    $fits = true;
                    if ($out < 0) {
                        $out = $others[0];
                    } else {
                        $in = $others[0];
                    }
                }
            }
        }

        if ($fits) {
            $proof = $prove(-1, isset($money[$out]) ? $out : -1, isset($money[$in]) ? $in : -1);

            if ($proof[0] >= 0) {
                $result['debit'] = $out;
                $result['credit'] = $in;
                $result['balance'] = ($proof[1] >= 0) ? $proof[1] : $result['balance'];

                return $result;
            }

            $result['why'] = 'two_ways';

            return $result;
        }
    }

    // 2. One column of amounts, by its heading or as the only one left.
    $singles = $amounts;

    if (!$singles && !$debits && !$credits) {
        $singles = array_values(array_filter($unknown, function ($column) use ($profiles) {
            return $profiles[$column]['fraction'];
        }));
    }

    $proven = array();
    $against = array();

    foreach (array_unique(array_merge($singles, ($amounts || $debits || $credits) ? array() : $unknown)) as $column) {
        $proof = $prove($column, -1, -1);

        if ($proof[0] > 0) {
            $proven[$column] = $proof[1];
        } elseif ($proof[0] < 0) {
            $against[$column] = $proof[1];
        }
    }

    if ($proven) {
        $column = erp_bank_guess_one_of(array_keys($proven), $rows, 'erp_bank_amount');

        if ($column >= 0) {
            $result['amount'] = $column;
            $result['balance'] = $proven[$column];

            return $result;
        }
    }

    // 3. No heading at all: two columns the balance, or their signs, tell apart.
    if (!$amounts && !$debits && !$credits) {
        $pairs = array();
        $split = false;

        foreach ($unknown as $out) {
            foreach ($unknown as $in) {
                if (($out === $in) || !$splits($out, $in)) {
                    continue;
                }

                $split = true;
                $proof = $prove(-1, $out, $in);

                if (($proof[0] > 0) || (($proof[0] === 0) && !$card && $minus[$out] && !$minus[$in])) {
                    $pairs[] = array($out, $in, $proof[1]);
                }
            }
        }

        if (count($pairs) === 1) {
            $result['debit'] = $pairs[0][0];
            $result['credit'] = $pairs[0][1];
            $result['balance'] = ($pairs[0][2] >= 0) ? $pairs[0][2] : $result['balance'];

            return $result;
        }

        if ($split) {
            $result['why'] = 'two_ways';

            return $result;
        }
    }

    $column = erp_bank_guess_one_of($singles, $rows, 'erp_bank_amount');

    if ($column < 0) {
        return $result;
    }

    if ($card) {
        $result['why'] = 'card';
    } elseif (!$minus[$column]) {
        $result['why'] = 'no_minus';
    } elseif (!isset($against[$column])) {
        $result['amount'] = $column;
    }

    return $result;
}

/**
 * Guess which column of a statement is which. Pure.
 *
 * @param array $rows  erp_bank_statement_rows()'s
 * @param bool  $card  whether the statement is a credit card's
 * @return array  the keys of erp_bank_statement_build()'s mapping, -1 for a
 *                column that is not certain and '' for a date order or a
 *                decimal mark the file leaves open, with 'balance' (its
 *                column or -1) and 'why' (erp_bank_guess_amounts())
 */
function erp_bank_guess($rows, $card = false)
{
    $rows = array_values(array_map(function ($cells) {
        return array_map('strval', array_values((array) $cells));
    }, (array) $rows));

    // The heading is the row over the first dated amount; a file that opens
    // with one has no headings.
    $header = $rows && !erp_bank_cells_are_movement($rows[0]);
    $headings = $header ? $rows[0] : array();
    $lines = array_values(array_filter($rows, 'erp_bank_cells_are_movement'));
    $width = 0;

    foreach ($lines as $cells) {
        $width = max($width, count($cells));
    }

    $profiles = array();

    for ($column = 0; $column < $width; $column++) {
        $profiles[$column] = erp_bank_column_profile($lines, $column);
    }

    $guess = array('header' => $header) + erp_bank_guess_amounts($lines, $profiles, $headings, $card) + array(
        'date' => erp_bank_guess_date($lines, $profiles, $headings),
        'description' => erp_bank_guess_description($lines, $profiles, $headings),
    );

    return $guess + erp_bank_guess_formats($rows, $guess);
}

/**
 * The date order and the decimal mark of the columns chosen, by the whole
 * column.
 *
 * @param array $rows
 * @param array $mapping  date, amount, debit, credit, balance
 * @return array ['date_order' => dmy | mdy | '', 'decimal' => comma | point | '',
 *               'date_open' => bool, 'decimal_open' => bool]  the last two: only a
 *               person can say
 */
function erp_bank_guess_formats($rows, $mapping)
{
    $date = (int) ($mapping['date'] ?? -1);
    $order = ($date >= 0) ? erp_bank_date_order($rows, $date) : array('order' => '', 'open' => false);
    $columns = array();

    foreach (((int) ($mapping['amount'] ?? -1) >= 0) ? array('amount') : array('debit', 'credit') as $name) {
        if ((int) ($mapping[$name] ?? -1) >= 0) {
            $columns[] = (int) $mapping[$name];
        }
    }

    // The balance helps to tell the mark; it is no question of its own.
    $asked = erp_bank_decimal_mark($rows, $columns);
    $balance = (int) ($mapping['balance'] ?? -1);
    $mark = ($balance >= 0) ? erp_bank_decimal_mark($rows, array_unique(array_merge($columns, array($balance)))) : $asked;

    return array(
        'date_order' => $order['order'],
        'decimal' => $asked['open'] ? $mark['mark'] : '',
        'date_open' => $order['open'] && ($order['order'] === ''),
        'decimal_open' => $asked['open'] && ($mark['mark'] === ''),
    );
}

/**
 * The choices the column screen opens with.
 *
 * The columns the bank account's last statement was taken in with come
 * first, as long as they read a line of this file; otherwise they are
 * guessed. How this file writes its dates and decimals is read from the file
 * wherever it says so, whatever is remembered.
 *
 * @param array  $stored  erp_bank_statement_mapping()'s
 * @param array  $rows
 * @param bool   $card    whether the statement is a credit card's
 * @return array  the mapping, with 'balance', 'why', 'date_open',
 *                'decimal_open', 'remembered' (bool) and 'guessed' (names of
 *                the columns and formats that were guessed)
 */
function erp_bank_screen_mapping($stored, $rows, $card = false)
{
    $guess = erp_bank_guess($rows, $card);
    $remembered = (int) ($stored['date'] ?? -1) >= 0;

    if ($remembered) {
        $reads = false;
        $formats = erp_bank_guess_formats($rows, $stored);
        $tried = $stored;

        if ($formats['date_order'] !== '') {
            $tried['date_order'] = $formats['date_order'];
        }

        foreach ($rows as $cells) {
            if (erp_bank_line_read($cells, $tried) !== null) {
                $reads = true;
                break;
            }
        }

        $remembered = $reads;
    }

    $mapping = array('separator' => erp_bank_csv_separator_key($stored['separator'] ?? 'auto')) + $guess + array('remembered' => $remembered, 'guessed' => array());

    if ($remembered) {
        foreach (array('date', 'description', 'amount', 'debit', 'credit') as $name) {
            $mapping[$name] = (int) ($stored[$name] ?? -1);
        }

        // The balance of the guess is no balance when the person took it
        // for something else.
        if (in_array($mapping['balance'], array($mapping['date'], $mapping['description'], $mapping['amount'], $mapping['debit'], $mapping['credit']), true)) {
            $mapping['balance'] = -1;
        }

        $mapping['why'] = '';
        $mapping = erp_bank_guess_formats($rows, $mapping) + $mapping;

        if ($mapping['date_order'] === '') {
            $mapping['date_order'] = ((string) ($stored['date_order'] ?? '') === 'mdy') ? 'mdy' : 'dmy';
            $mapping['date_open'] = false;
        }

        if ($mapping['decimal_open'] && in_array($stored['decimal'] ?? '', array('comma', 'point'), true)) {
            $mapping['decimal'] = $stored['decimal'];
            $mapping['decimal_open'] = false;
        }

        return $mapping;
    }

    foreach (array('date', 'description', 'amount', 'debit', 'credit') as $name) {
        if ($mapping[$name] >= 0) {
            $mapping['guessed'][] = $name;
        }
    }

    foreach (array('date_order', 'decimal') as $name) {
        if ($mapping[$name] !== '') {
            $mapping['guessed'][] = $name;
        }
    }

    return $mapping;
}

/**
 * The choices a person sent, with what the file itself settles filled in,
 * and what is still missing.
 *
 * A date order or a decimal mark left at "Choose" is taken from the column;
 * where the column reads both ways it is asked, never assumed: 3/4 would be
 * booked a month off, 1,234 a thousand times too large.
 *
 * @param array $mapping  erp_bank_statement_build()'s, 'date_order' and
 *                        'decimal' '' where nothing was chosen
 * @param array $rows
 * @return array ['mapping' => array, 'errors' => array field => sentence]
 */
function erp_bank_mapping_check($mapping, $rows)
{
    $errors = array();
    $columns = erp_bank_guess($rows);
    // The balance beside the chosen columns tells the mark as well.
    $formats = erp_bank_guess_formats($rows, $mapping + array('balance' => $columns['balance']));

    foreach (array('date_order' => array('dmy', 'mdy'), 'decimal' => array('comma', 'point')) as $name => $known) {
        if (!in_array($mapping[$name] ?? '', $known, true)) {
            $mapping[$name] = $formats[$name];
        }
    }

    if (($mapping['date_order'] === '') && $formats['date_open']) {
        $errors['date_order'] = lang('Every date in this column can be read two ways, as day and month or as month and day. Choose how the bank writes them.');
    }

    if (($mapping['decimal'] === '') && $formats['decimal_open']) {
        $errors['decimal'] = lang('An amount such as 1,234 can be read two ways, and no other amount in the file settles it. Choose which mark the decimals stand behind.');
    }

    if ($mapping['date_order'] === '') {
        $mapping['date_order'] = 'dmy';
    }

    return array('mapping' => $mapping, 'errors' => $errors);
}

/**
 * The first lines of a statement as the choices read them.
 *
 * @param array $rows
 * @param array $mapping  erp_bank_statement_build()'s
 * @param int   $limit    how many lines are shown
 * @return array ['lines' => [erp_bank_line_read()], 'read' => int, 'left' => int]
 *               'read' and 'left' count the whole file
 */
function erp_bank_preview($rows, $mapping, $limit = 6)
{
    $rows = array_values((array) $rows);
    $lines = array();
    $read = 0;

    if (!empty($mapping['header'])) {
        array_shift($rows);
    }

    foreach ($rows as $cells) {
        $line = erp_bank_line_read($cells, $mapping);

        if ($line === null) {
            continue;
        }

        $read++;

        if (count($lines) < $limit) {
            $lines[] = $line;
        }
    }

    return array('lines' => $lines, 'read' => $read, 'left' => count($rows) - $read);
}
