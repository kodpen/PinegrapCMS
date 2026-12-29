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

require_once(__DIR__ . '/bank_dates.php');
require_once(__DIR__ . '/bank_side.php');
require_once(__DIR__ . '/bank_currency_places.php');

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

    if (erp_bank_date_worded($text) !== '') {
        return true;
    }

    return (preg_match('/^\d{1,4}[-.\/]\d{1,2}[-.\/]\d{2,4}(?:[T\s,]+\d{1,2}[:.]\d{2}[\d:.]*\s*(?:[ap]m|z|[+-]\d{2}:?\d{2})?)?$/iu', $text) === 1)
        && ((erp_bank_date($text) !== '') || (erp_bank_date($text, 'mdy') !== '') || (erp_bank_date($text, 'ymd') !== '') || (erp_bank_date($text, 'ydm') !== ''));
}

/**
 * Whether a cell is an amount and nothing more: a number with its separators,
 * a sign, brackets, a currency, a letter that says which way the money went.
 * A long number, or one that starts with a zero, is a reference.
 *
 * @param string $text
 * @return bool
 */
function erp_bank_cell_is_money($text)
{
    $text = trim((string) $text);
    $sign = '(?:\([-−–—]\)|[-+−–—(])?';
    $end = '(?:[-−–—)]|\([-−–—]\))?';
    $currency = '(?:\p{L}{0,3}\p{Sc}|\p{L}{1,3}\.?|\p{L}\.\p{L}\.)?';
    $number = '(?:\d{1,3}(?:[.,\'’\s]\d{3})+(?:[.,]\d{1,4})?|\d{1,2}(?:,\d{2})+,\d{3}(?:\.\d{1,4})?|\d+(?:[.,]\d{1,4})?|[.,]\d{1,2})';

    if ((preg_match('/^\D*0\d/u', $text) === 1) || (preg_match_all('/\d/', $text) > 13)) {
        return false;
    }

    if (preg_match('/^' . $sign . '\s*' . $currency . '\s*' . $sign . '\s*' . $number . '\s*' . $end . '\s*' . $currency . '\s*' . $end . '$/u', $text) === 1) {
        return true;
    }

    // 1.250,00 EUR CR, 800,00 (Borç): words around one number, all known.
    return (strlen($text) <= 60) && (preg_match('/\d/', $text) === 1) && (preg_match('/^\D*' . $number . '[^\d,]*$/u', $text) === 1) && (preg_match('/\p{L}/u', $text) === 1)
        && erp_bank_letters_known($text);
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
        // 1,23,456 in India: pairs above the thousands.
        if (preg_match('/^\d{1,2}(?:,\d{2})+,\d{3}$/', $digits) === 1) {
            return 'point';
        }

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
 * Whether a column's dates are written day first, month first or, with a
 * two-digit year, year first, by all of its cells together.
 *
 * A part that can be no month settles it (23/04/2026), then the lines'
 * running order: a statement's days go one way, so a reading that jumps back
 * and forth is not the file's, nor is a two-digit year that changes from line
 * to line where another reading keeps the days together. What is left with
 * two readings is open.
 *
 * Dates written with points are day first, and any date with a year of four
 * digits in front has the month next. A value that contradicts it (09.23.2026,
 * 2026.23.09) is not read another way in silence: the order is open.
 *
 * @param array $rows
 * @param int   $column
 * @return array ['order' => dmy | mdy | ymd | ydm | '', 'open' => bool, 'orders' => string[],
 *               'against' => string, 'usual' => bool]
 *               'open': a cell reads as two different days; with an empty order
 *               only a person can say, out of 'orders'. 'against' is the first
 *               cell that contradicts the usual reading; 'usual': the order is
 *               the points' own, and the file could be read another way
 */
function erp_bank_date_order($rows, $column)
{
    $readings = array('dmy' => array(), 'mdy' => array(), 'ymd' => array());
    $points = true;
    $open = false;
    $against = '';
    $readable = array();

    foreach ((array) $rows as $cells) {
        $cell = trim((string) (((array) $cells)[$column] ?? ''));

        if (preg_match('/^\d{4}[-.\/]\d{1,2}[-.\/]\d{1,2}(?!\d)/', $cell) === 1) {
            if ((erp_bank_date($cell) === '') && (erp_bank_date($cell, 'ydm') !== '')) {
                $against = ($against === '') ? $cell : $against;
                $readable['ydm'] = true;
            }

            continue;
        }

        if (preg_match('/^\d{1,2}([-.\/])\d{1,2}[-.\/](\d{4}|\d{2}(?!\d))/', $cell, $m) !== 1) {
            continue;
        }

        $days = array();

        foreach (array_keys($readings) as $order) {
            $days[$order] = (($order === 'ymd') && (strlen($m[2]) === 4)) ? '' : erp_bank_date($cell, $order);
        }

        $known = array_unique(array_filter($days, 'strlen'));

        // Not a date in any order.
        if (!$known) {
            continue;
        }

        foreach ($days as $order => $day) {
            $readings[$order][] = $day;
        }

        $open = $open || (count($known) > 1);
        $points = $points && ($m[1] === '.');
        $readable += array_filter($days, 'strlen');

        if (($m[1] === '.') && ($days['dmy'] === '')) {
            $against = ($against === '') ? $cell : $against;
        }
    }

    if ($against !== '') {
        return array('order' => '', 'open' => true, 'orders' => array_keys($readable), 'against' => $against, 'usual' => false);
    }

    $readings = array_filter($readings, function ($days) {
        return $days && !in_array('', $days, true);
    });

    // The same days whichever way they are read ask nothing.
    if (!$open || !$readings) {
        return array('order' => ((count($readings) === 1) ? (string) key($readings) : ''), 'open' => $open, 'orders' => array_keys($readings), 'against' => '', 'usual' => false);
    }

    $gaps = array();
    $steady = array_filter($readings, function ($days) {
        $rising = $days;
        sort($rising);

        return ($days === $rising) || ($days === array_reverse($rising));
    });
    $left = $steady ? $steady : $readings;

    foreach ($left as $order => $days) {
        $gaps[$order] = 0;

        for ($at = 1; $at < count($days); $at++) {
            $gaps[$order] = max($gaps[$order], abs(strtotime($days[$at] . ' UTC') - strtotime($days[$at - 1] . ' UTC')) / 86400);
        }
    }

    // The part that changes from line to line is not the year.
    if (isset($gaps['ymd']) && (count($gaps) > 1)) {
        $others = min(array_diff_key($gaps, array('ymd' => 0)));

        if (($gaps['ymd'] >= 300) && ($others < 300)) {
            unset($left['ymd']);
        } elseif (($gaps['ymd'] < 300) && ($others >= 300)) {
            $left = array('ymd' => $left['ymd']);
        }
    }

    // With points the day stands first; days a year apart that way are
    // asked about, not turned round.
    if ($points) {
        $usual = (array_keys($left) !== array('ymd'));

        return array('order' => $usual ? 'dmy' : '', 'open' => true, 'orders' => array_keys($readings), 'against' => '', 'usual' => $usual);
    }

    return array('order' => (count($left) === 1) ? (string) key($left) : '', 'open' => true, 'orders' => array_keys($readings), 'against' => '', 'usual' => false);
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
    $day = erp_bank_date($cell) . erp_bank_date($cell, 'mdy');

    return ($day !== '') ? $day : trim((string) $cell);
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
 * @param array   $amounts   row => kurus, signed
 * @param array   $balances  row => kurus, null for an empty cell
 * @param array[] $orders    erp_bank_row_orders()'s
 * @param int     $least     how many lines have to agree
 * @return int  1 when it does, -1 when it moves the other way round, 0 when
 *              it does not follow them, there are too few lines to tell, or
 *              it can be read both ways
 */
function erp_bank_balance_proof($amounts, $balances, $orders, $least = 2)
{
    $proven = array(1 => 0, -1 => 0);

    foreach ($orders as $order) {
        $same = 0;
        $opposite = 0;
        $seen = 0;

        for ($place = 1; $place < count($order); $place++) {
            $at = $order[$place];
            $before = $order[$place - 1];

            if (($amounts[$at] == 0) || ($balances[$at] === null) || ($balances[$before] === null)) {
                continue;
            }

            $moved = $balances[$at] - $balances[$before];
            $seen++;
            $same += ($moved == $amounts[$at]) ? 1 : 0;
            $opposite += ($moved == -$amounts[$at]) ? 1 : 0;
        }

        foreach (array(1 => $same, -1 => $opposite) as $way => $count) {
            if (($count >= $least) && ($count >= 0.8 * $seen)) {
                $proven[$way] = max($proven[$way], $count);
            }
        }
    }

    return ($proven[1] > $proven[-1]) ? 1 : (($proven[1] < $proven[-1]) ? -1 : 0);
}

/**
 * The amount columns: one signed column, or a money-out and a money-in one,
 * with the balance beside them.
 *
 * What a plus means in one column is said by the running balance alone. A
 * minus somewhere does not say it (a purchase on a card is a plus at one bank
 * and a minus at the next), and the balance of a credit card is a debt, so
 * there, as in a file without a balance, the meaning is left open.
 *
 * @param array $rows
 * @param array $profiles
 * @param array $headings
 * @param bool  $card      whether the statement is a credit card's
 * @param int   $date      the date column, -1 when it is not known
 * @return array ['amount' => int, 'debit' => int, 'credit' => int, 'balance' => int,
 *               'sign' => plus_in | plus_out | '', 'why' => '' | no_minus | two_ways | card]
 *               -1 for a column not known; 'why' says what kept the amounts, or
 *               the meaning of a plus, from being certain
 */
function erp_bank_guess_amounts($rows, $profiles, $headings, $card = false, $date = -1)
{
    $result = array('amount' => -1, 'debit' => -1, 'credit' => -1, 'balance' => -1, 'sign' => '', 'why' => '');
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
    $lettered = array('date' => $date, 'date_order' => ($date >= 0) ? erp_bank_date_order($rows, $date)['order'] : '', 'decimal' => $mark['mark']);

    foreach ($kinds as $column => $kind) {
        $minus[$column] = false;
        $plus[$column] = false;
        // A letter beside the number is read as its words say, so that the
        // balance can prove the columns; which way it goes is asked later. A
        // money-out or a money-in column says it by itself.
        $values = (($kind === 'debit') || ($kind === 'credit')) ? array() : erp_bank_letter_values($rows, array('amount' => $column) + $lettered);
        $sides = erp_bank_letter_guess($rows, $lettered, $values, $headings[$column] ?? '');
        $said = array_unique(array_intersect($sides, array('in', 'out')));

        if ((count($said) === 1) && isset($values[''])) {
            $sides[''] = (reset($said) === 'in') ? 'out' : 'in';
        }

        foreach ($rows as $at => $cells) {
            $value = erp_bank_amount((string) ($cells[$column] ?? ''), $mark['mark']);
            $side = $values ? ($sides[erp_bank_amount_letter((string) ($cells[$column] ?? ''))['key']] ?? '') : '';

            if (($value !== null) && (($side === 'in') || ($side === 'out'))) {
                $value = erp_bank_side_amount($value, $side);
            }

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
    // signs, but for a payment taken back under a heading of its own. A line
    // in neither (an opening balance) is passed over; without two headings
    // they have to be few.
    $splits = function ($out, $in, $named = false) use ($money, $rows, $minus, $plus) {
        $neither = 0;

        if (!$named && (($minus[$out] && $plus[$out]) || ($minus[$in] && $plus[$in]))) {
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
    // An amount of a pair without its column's usual sign is taken back.
    $usual = array_map(function ($values) {
        $signs = array_count_values(array_map(function ($value) {
            return ($value < 0) ? 'minus' : (($value > 0) ? 'plus' : '');
        }, $values));

        return (($signs['minus'] ?? 0) > ($signs['plus'] ?? 0)) ? -1 : 1;
    }, $money);
    $series = function ($amount, $out, $in) use ($money, $rows, $usual) {
        $signed = array();

        foreach ($rows as $at => $cells) {
            $signed[$at] = ($amount >= 0)
                ? (float) $money[$amount][$at]
                : (($in >= 0) ? $usual[$in] * (float) $money[$in][$at] : 0) - (($out >= 0) ? $usual[$out] * (float) $money[$out][$at] : 0);
        }

        return $signed;
    };
    $orders = array();

    foreach (($date >= 0) ? array('dmy', 'mdy', 'ymd') : array('') as $order) {
        $days = array_map(function ($cells) use ($date, $order) {
            return ($order !== '') ? erp_bank_date((string) ($cells[$date] ?? ''), $order) : '';
        }, $rows);

        // An order that cannot read a cell is not the file's.
        if (($order === '') || !in_array('', $days, true)) {
            foreach (erp_bank_row_orders($days) as $list) {
                $orders[implode(',', $list)] = $list;
            }
        }
    }

    $orders = $orders ? $orders : erp_bank_row_orders(array_fill(0, count($rows), ''));
    // Which way the balance says the money went, and which column it is.
    $prove = function ($amount, $out, $in) use ($series, $money, $kinds, $balances, $card, $orders) {
        if ($card) {
            return array(0, -1);
        }

        $signed = $series($amount, $out, $in);

        foreach ($balances ? $balances : array_keys($kinds, '', true) as $column) {
            if (!in_array($column, array($amount, $out, $in), true) && (($proof = erp_bank_balance_proof($signed, $money[$column], $orders, $balances ? 1 : 2)) !== 0)) {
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
            $result['sign'] = 'plus_in';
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

    $result['amount'] = $column;

    if (isset($against[$column])) {
        $result['sign'] = 'plus_out';
        $result['balance'] = $against[$column];
    } elseif ($card) {
        $result['why'] = 'card';
    } elseif (!$minus[$column]) {
        $result['why'] = 'no_minus';
    }

    return $result;
}

/**
 * Guess which column of a statement is which. Pure.
 *
 * Lines of another currency than the bank account's are left out, so their
 * amounts and balances prove nothing of the others.
 *
 * @param array $rows  erp_bank_statement_rows()'s
 * @param bool  $card  whether the statement is a credit card's
 * @param string $currency the bank account's, '' when it is not known
 * @return array  the keys of erp_bank_statement_build()'s mapping, -1 for a
 *                column that is not certain and '' for a date order or a
 *                decimal mark the file leaves open, with 'balance' (its
 *                column or -1), 'why' (erp_bank_guess_amounts()) and
 *                'currency_seen' (erp_bank_guess_currency())
 */
function erp_bank_guess($rows, $card = false, $currency = '')
{
    $rows = array_values(array_map(function ($cells) {
        return array_map('strval', array_values((array) $cells));
    }, (array) $rows));

    $guess = erp_bank_guess_columns($rows, $card);
    $without = erp_bank_rows_without_others($rows, $currency);

    // "Amount (USD)" beside "Amount (TRY)": the bank account's own is taken.
    if ($without !== null) {
        $beside = erp_bank_guess_columns($without, $card);
        $columns = erp_bank_amount_columns($beside);

        if ($columns && !array_filter($columns, function ($column) use ($rows) {
            return in_array(erp_bank_heading_kind($rows[0][$column] ?? '', 'money'), array(null, 'other', 'balance'), true);
        })) {
            $rows = $without;
            $guess = $beside;
        }
    }

    $own = erp_bank_own_body($rows, $guess, $currency);

    if (!$own['others'] || !array_filter($own['rows'], 'erp_bank_cells_are_movement')) {
        return $guess;
    }

    return array_intersect_key($guess, array('header' => true, 'currency' => true, 'currency_seen' => true))
        + erp_bank_guess_columns(array_merge($guess['header'] ? array($rows[0]) : array(), $own['rows']), $card);
}

/**
 * The guess over all of the rows given, whatever currency they are in.
 *
 * @param array $rows
 * @param bool  $card
 * @return array  erp_bank_guess()'s
 */
function erp_bank_guess_columns($rows, $card)
{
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

    $date = erp_bank_guess_date($lines, $profiles, $headings);
    $guess = array('header' => $header, 'date' => $date) + erp_bank_guess_amounts($lines, $profiles, $headings, $card, $date);
    $guess += erp_bank_guess_formats($rows, $guess);
    $values = erp_bank_letter_values($lines, $guess);
    $guess['letters'] = erp_bank_letter_guess($lines, $guess, $values, $headings[erp_bank_letter_column($guess)] ?? '', $card);

    // The letters beside the amounts say it, or one still has to be mapped.
    if (erp_bank_letters_direct($values, $guess['letters']) || array_diff_key(erp_bank_letters_asked($values), $guess['letters'])) {
        $guess['sign'] = '';
        $guess['why'] = '';
    }

    $guess += erp_bank_letters_direct($values, $guess['letters']) ? array('direction' => -1, 'directions' => array()) : erp_bank_guess_direction($lines, $guess, $headings, $card);

    if ($guess['direction'] >= 0) {
        $guess['sign'] = '';
        $guess['why'] = '';
        unset($profiles[$guess['direction']]);
    }

    $guess += erp_bank_guess_currency($lines, $profiles, $headings, $guess);
    unset($profiles[$guess['currency']]);

    return $guess + array('currencies' => array()) + array('description' => erp_bank_guess_description($lines, $profiles, $headings));
}

/**
 * The direction column beside a single amount column: few short values that
 * are all known words, or a heading that says so. Not taken where the
 * balance already says what the signs of the amounts mean.
 *
 * @param array $rows
 * @param array $guess     date, amount, balance, sign, decimal, date_order
 * @param array $headings
 * @param bool  $card
 * @return array ['direction' => int, 'directions' => array key => out | in]
 */
function erp_bank_guess_direction($rows, $guess, $headings, $card = false)
{
    $none = array('direction' => -1, 'directions' => array());
    $found = array();
    $signed = false;

    if (($guess['amount'] < 0) || ($guess['date'] < 0)) {
        return $none;
    }

    foreach ($rows as $cells) {
        $signed = $signed || (erp_bank_amount((string) ($cells[$guess['amount']] ?? ''), $guess['decimal']) < 0);
    }

    if ($signed && ($guess['sign'] !== '')) {
        return $none;
    }

    $width = $rows ? max(array_map('count', $rows)) : 0;

    for ($column = 0; $column < $width; $column++) {
        if (in_array($column, array($guess['date'], $guess['amount'], $guess['balance']), true)) {
            continue;
        }

        $heading = (string) ($headings[$column] ?? '');
        $mapping = array('direction' => $column) + $guess;
        $values = erp_bank_direction_values($rows, $mapping);
        $filled = array_filter(array_map('strval', array_keys($values)), 'strlen');

        if (!$filled || !erp_bank_direction_fits($values) || preg_grep('/\d/', $filled)) {
            continue;
        }

        $named = erp_bank_heading_is_direction($heading);

        if ($named || !array_diff($filled, array_map('strval', array_keys(erp_bank_direction_read($filled, $heading))))) {
            $found[$named ? 'named' : 'read'][] = array('direction' => $column, 'directions' => erp_bank_direction_guess($rows, $mapping, $values, $heading, $card));
        }
    }

    $found = $found['named'] ?? ($found['read'] ?? array());

    return (count($found) === 1) ? $found[0] : $none;
}

/**
 * The date order and the decimal mark of the columns chosen, by the whole
 * column.
 *
 * @param array $rows
 * @param array $mapping  date, amount, debit, credit, balance
 * @return array ['date_order' => dmy | mdy | ymd | '', 'decimal' => comma | point | '',
 *               'date_open' => bool, 'decimal_open' => bool, 'date_orders' => string[],
 *               'date_against' => string, 'date_usual' => bool]
 *               the open ones: only a person can say, the date order out of
 *               'date_orders'; the last two are erp_bank_date_order()'s
 */
function erp_bank_guess_formats($rows, $mapping)
{
    $date = (int) ($mapping['date'] ?? -1);
    $order = ($date >= 0) ? erp_bank_date_order($rows, $date) : array('order' => '', 'open' => false, 'orders' => array(), 'against' => '', 'usual' => false);
    $columns = erp_bank_amount_columns($mapping);

    // The balance helps to tell the mark; it is no question of its own.
    $asked = erp_bank_decimal_mark($rows, $columns);
    $balance = (int) ($mapping['balance'] ?? -1);
    $mark = ($balance >= 0) ? erp_bank_decimal_mark($rows, array_unique(array_merge($columns, array($balance)))) : $asked;

    return array(
        'date_order' => $order['order'],
        'decimal' => $asked['open'] ? $mark['mark'] : '',
        'date_open' => $order['open'] && ($order['order'] === ''),
        'date_orders' => $order['orders'],
        'date_against' => $order['against'],
        'date_usual' => $order['usual'],
        'decimal_open' => $asked['open'] && ($mark['mark'] === ''),
    );
}

/**
 * A statement's rows without its heading row.
 *
 * @param array $rows
 * @param array $mapping
 * @return array
 */
function erp_bank_body($rows, $mapping)
{
    return array_slice(array_values((array) $rows), !empty($mapping['header']) ? 1 : 0);
}

/**
 * The heading over a column, '' where the file has none.
 *
 * @param array $rows
 * @param array $mapping
 * @param int   $column
 * @return string
 */
function erp_bank_heading($rows, $mapping, $column)
{
    $rows = array_values((array) $rows);

    return (!empty($mapping['header']) && isset($rows[0])) ? trim((string) (((array) $rows[0])[$column] ?? '')) : '';
}

/**
 * What a file's headings are known by when the next file comes: a mark for
 * each, not its text, since a row taken for the headings may hold a name.
 *
 * @param array $rows
 * @param array $mapping  with 'header'
 * @return string[]  column => mark, '' for an empty heading; none for a file without headings
 */
function erp_bank_heading_marks($rows, $mapping)
{
    $rows = array_values((array) $rows);

    if (empty($mapping['header']) || !isset($rows[0])) {
        return array();
    }

    return array_map(function ($heading) {
        $heading = trim(erp_bank_heading_fold((string) $heading));

        return ($heading === '') ? '' : substr(md5($heading), 0, 12);
    }, array_values((array) $rows[0]));
}

/**
 * Whether a heading allows what its column is remembered as. Pure.
 *
 * @param string $name     date | description | amount | debit | credit | direction | balance | currency
 * @param string $heading
 * @return bool|null  null for a heading that says nothing of it
 */
function erp_bank_heading_allows($name, $heading)
{
    $money = erp_bank_heading_kind($heading, 'money');
    $date = erp_bank_heading_kind($heading, 'date');
    $text = erp_bank_heading_kind($heading, 'text');
    $currency = erp_bank_heading_currency($heading);
    $allowed = array(
        'date' => $date !== null,
        'description' => ($text !== null) && ($text > 0),
        'direction' => erp_bank_heading_is_direction($heading),
        'currency' => ($currency === 'yes') || ($currency === 'may'),
    );

    if ($allowed[$name] ?? ($money === $name)) {
        return true;
    }

    // "Type", "Reference": a column of texts that a person may have taken.
    if (($text === 0) && ($currency === '') && in_array($name, array('description', 'direction'), true)) {
        return null;
    }

    return (($money === null) && ($date === null) && ($text === null) && ($currency === '') && !$allowed['direction']) ? null : false;
}

/**
 * Whether a file's headings name the remembered columns otherwise: "Balance"
 * over what was Money in. The columns are then read anew, all of them.
 *
 * A heading that is the last file's own stands for what the person chose
 * under it, whatever it says; a file without headings, or with ones no list
 * knows, says nothing against it.
 *
 * @param array $stored  the last statement's mapping, 'headings' where it has them
 * @param array $rows
 * @param array $guess   erp_bank_guess()'s for this file
 * @return bool
 */
function erp_bank_headings_against($stored, $rows, $guess)
{
    $marks = erp_bank_heading_marks($rows, $guess);
    $last = (array) ($stored['headings'] ?? array());

    if (!array_filter($marks) || ($marks === $last)) {
        return false;
    }

    foreach (array('date', 'description', 'amount', 'debit', 'credit', 'direction', 'balance', 'currency') as $name) {
        $column = (int) ($stored[$name] ?? -1);

        if (($column < 0) || (($marks[$column] ?? '') === '') || ($marks[$column] === ($last[$column] ?? ''))) {
            continue;
        }

        $allowed = erp_bank_heading_allows($name, erp_bank_heading($rows, $guess, $column));

        if ($allowed === false) {
            return true;
        }

        // A new word here, while the last file's own stands elsewhere.
        if (($last[$column] ?? '') !== '' && in_array($last[$column], $marks, true)) {
            return true;
        }
    }

    // Letters beside the amounts that the last file had no column for.
    return ((int) ($stored['amount'] ?? -1) >= 0) && ((int) ($stored['direction'] ?? -1) < 0) && ($guess['direction'] >= 0)
        && erp_bank_heading_is_direction(erp_bank_heading($rows, $guess, $guess['direction']))
        && (($marks[$guess['direction']] ?? '') !== ($last[$guess['direction']] ?? ''));
}

/**
 * The choices the column screen opens with.
 *
 * The columns the bank account's last statement was taken in with come
 * first, as long as they read a line of this file and its headings do not
 * name them otherwise (erp_bank_headings_against()); otherwise they are
 * guessed. How this file writes its dates and decimals is read from the file
 * wherever it says so, whatever is remembered.
 *
 * What is remembered of the side the money went is tried against this
 * file's running balance; where it no longer fits it is read anew from the
 * balance, or asked again.
 *
 * @param array  $stored  erp_bank_statement_mapping()'s
 * @param array  $rows
 * @param bool   $card    whether the statement is a credit card's
 * @param string $currency the bank account's, '' when it is not known
 * @return array  the mapping, with 'why', 'date_open', 'decimal_open',
 *                'remembered' (bool), 'refit' (bool: remembered, but it did not
 *                follow the balance), 'reread' (bool: something was remembered, but
 *                the headings name the columns otherwise), 'guessed' (names of the columns and
 *                formats that were guessed), 'directions_guessed' and
 *                'letters_guessed' (keys), and 'sign_asked' (bool: a person
 *                said what a plus means, no balance did)
 */
function erp_bank_screen_mapping($stored, $rows, $card = false, $currency = '')
{
    $guess = erp_bank_guess($rows, $card, $currency);
    $remembered = (int) ($stored['date'] ?? -1) >= 0;

    if ($remembered) {
        $reads = false;
        $formats = erp_bank_guess_formats($rows, $stored);
        // Which side a line falls on is asked below, not here.
        $tried = array('letters' => false, 'direction' => -1, 'sign' => 'plus_in') + $stored;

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

    $reread = $remembered && erp_bank_headings_against($stored, $rows, $guess);
    $remembered = $remembered && !$reread;

    $fresh = array('separator' => erp_bank_csv_separator_key($stored['separator'] ?? 'auto'), 'named' => (array) ($stored['named'] ?? array())) + $guess
        + array('minus' => '', 'remembered' => false, 'reread' => $reread, 'refit' => false, 'sign_asked' => false, 'guessed' => array(), 'directions_guessed' => array_map('strval', array_keys($guess['directions'])),
            'letters_guessed' => array_map('strval', array_keys($guess['letters'])));

    foreach (array('date', 'description', 'amount', 'debit', 'credit', 'direction', 'balance', 'currency') as $name) {
        if ($fresh[$name] >= 0) {
            $fresh['guessed'][] = $name;
        }
    }

    foreach (array('date_order', 'decimal', 'sign') as $name) {
        if ($fresh[$name] !== '') {
            $fresh['guessed'][] = $name;
        }
    }

    if (!$remembered) {
        return $fresh;
    }

    $mapping = array('remembered' => true, 'guessed' => array(), 'directions_guessed' => array(), 'letters_guessed' => array(), 'why' => '') + $fresh;

    foreach (array('date', 'description', 'amount', 'debit', 'credit', 'direction') as $name) {
        $mapping[$name] = (int) ($stored[$name] ?? -1);
    }

    // A balance left out last time is looked for again: it is what tells
    // that a remembered choice no longer fits.
    $mapping['balance'] = ((int) ($stored['balance'] ?? -1) >= 0) ? (int) $stored['balance'] : $guess['balance'];

    // The balance is no balance when the person took it for something else.
    if (in_array($mapping['balance'], array($mapping['date'], $mapping['description'], $mapping['amount'], $mapping['debit'], $mapping['credit'], $mapping['direction']), true)) {
        $mapping['balance'] = -1;
    }

    // So is a Currency column: the last file may have had none, and one that
    // holds something else in this file is not it.
    $mapping['currency'] = (int) ($stored['currency'] ?? -1);
    $mapping['currencies'] = (array) ($stored['currencies'] ?? array());

    if (($mapping['currency'] < 0) || ($mapping['currency'] >= max(array_map('count', $rows))) || in_array($mapping['currency'], array($mapping['date'], $mapping['amount'], $mapping['debit'], $mapping['credit']), true)
        || !erp_bank_currency_fits(erp_bank_currency_asked($rows, $mapping, $currency))) {
        $mapping['currency'] = $guess['currency'];
    }

    $mapping = erp_bank_guess_formats($rows, $mapping) + $mapping;
    // Columns stored without the meaning of a plus were taken in before the
    // date order and the side were asked: they answer neither question.
    $asked = array_key_exists('sign', $stored);

    // An answer goes before what dates with points usually are.
    if (($mapping['date_open'] || $mapping['date_usual']) && $asked && in_array($stored['date_order'] ?? '', $mapping['date_orders'], true)) {
        $mapping['date_order'] = $stored['date_order'];
        $mapping['date_open'] = false;
    }

    if ($mapping['decimal_open'] && in_array($stored['decimal'] ?? '', array('comma', 'point'), true)) {
        $mapping['decimal'] = $stored['decimal'];
        $mapping['decimal_open'] = false;
    }

    $mapping['sign'] = in_array($stored['sign'] ?? '', array('plus_in', 'plus_out'), true) ? $stored['sign'] : '';
    $mapping['sign_asked'] = ($mapping['sign'] !== '') && !empty($stored['sign_asked']);

    $mapping['letters'] = array_key_exists('letters', $stored) ? (array) $stored['letters'] : null;
    $mapping['minus'] = in_array($stored['minus'] ?? '', array('repeat', 'turn'), true) ? $stored['minus'] : '';
    $mapping['directions'] = (array) ($stored['directions'] ?? array());

    $found = ($mapping['currency'] >= 0) && ($mapping['currency'] !== (int) ($stored['currency'] ?? -1));
    $mapping = erp_bank_remembered_side($mapping, $fresh, $rows, $card, $currency);

    if ($found && !in_array('currency', $mapping['guessed'], true)) {
        $mapping['guessed'][] = 'currency';
    }

    return $mapping;
}

/**
 * The remembered side of the money, tried on this file.
 *
 * @param array $mapping  the remembered choices
 * @param array $fresh    the guess for this file
 * @param array $rows
 * @param bool  $card
 * @param string $currency the bank account's
 * @return array  one of the two, completed
 */
function erp_bank_remembered_side($mapping, $fresh, $rows, $card, $currency = '')
{
    $body = erp_bank_own_body($rows, $mapping, $currency)['rows'];
    $known = $mapping['letters'];
    $mapping['letters'] = (array) $known;
    $values = erp_bank_letter_values($body, $mapping);
    $letters = erp_bank_letter_guess($body, $mapping, $values, erp_bank_heading($rows, $mapping, erp_bank_letter_column($mapping)), $card);

    if ($known === null) {
        // Columns stored before letters were read.
        $mapping['letters'] = $letters;
        $mapping['letters_guessed'] = array_map('strval', array_keys($letters));
    } else {
        // A letter the last file did not hold is asked, the others stand.
        $mapping['letters'] = erp_bank_letters_settled($values, array_intersect_key($mapping['letters'], $values));
    }

    $by_letters = erp_bank_letters_direct($values, $mapping['letters']);
    $guess_sides = function ($mapping, $known) use ($body, $rows, $card) {
        $values = erp_bank_direction_values($body, $mapping);
        $guess = erp_bank_direction_guess($body, $mapping, $values, erp_bank_heading($rows, $mapping, $mapping['direction']), $card);
        $mapping['directions'] = array_intersect_key($known, $values);
        $mapping['directions_guessed'] = array_map('strval', array_keys(array_diff_key($guess, $mapping['directions'])));
        $mapping['directions'] += $guess;

        return $mapping;
    };

    if ($mapping['amount'] < 0) {
        $mapping['back'] = erp_bank_pair_back($body, $mapping, $card);
        $check = erp_bank_balance_check($body, $mapping, $card);

        return (($check !== null) && ($check['line'] !== null)) ? array('refit' => true) + $fresh : $mapping;
    }

    // A meaning the last file's balance gave was never asked: without a
    // balance to try it on, it is no answer.
    if (!$mapping['sign_asked'] && !erp_bank_balance_there($body, $mapping)) {
        $mapping['sign'] = '';
    }

    if ($mapping['direction'] >= 0) {
        // A value the last file did not hold is guessed, the others stand.
        $mapping = $guess_sides($mapping, $mapping['directions']);
    } elseif ($by_letters) {
        $mapping['sign'] = '';
        $mapping['sign_asked'] = false;
    } elseif ($mapping['sign'] === '') {
        $mapping['sign'] = erp_bank_sign_guess($body, $mapping, $card);
        $mapping['guessed'] = ($mapping['sign'] !== '') ? array('sign') : array();

        return $mapping;
    }

    $checked = erp_bank_mapping_check($mapping, $rows, $card, $currency);

    if (($checked['balance'] === null) || ($checked['balance']['line'] === null)) {
        return $mapping;
    }

    $mapping['refit'] = true;

    if (($mapping['direction'] < 0) && $by_letters) {
        $mapping['letters'] = $letters;
        $mapping['letters_guessed'] = array_map('strval', array_keys($letters));
        $checked = erp_bank_mapping_check($mapping, $rows, $card, $currency);

        if (($checked['balance'] === null) || ($checked['balance']['line'] !== null)) {
            $mapping['letters'] = erp_bank_letters_settled($values, array());
            $mapping['letters_guessed'] = array();
        }

        return $mapping;
    }

    if ($mapping['direction'] < 0) {
        $mapping['sign'] = erp_bank_sign_guess($body, $mapping, $card);
        $mapping['guessed'] = ($mapping['sign'] !== '') ? array('sign') : array();

        return $mapping;
    }

    $mapping = $guess_sides($mapping, array());
    $checked = erp_bank_mapping_check($mapping, $rows, $card, $currency);

    if (($checked['balance'] === null) || ($checked['balance']['line'] !== null)) {
        $mapping['directions'] = array();
        $mapping['directions_guessed'] = array();
    }

    return $mapping;
}

/**
 * The choices a person sent, with what the file itself settles filled in,
 * what is still missing, and whether the running balance follows them.
 *
 * A date order or a decimal mark left at "Choose" is taken from the column;
 * where the column reads both ways it is asked, never assumed: 3/4 would be
 * booked a month off, 1,234 a thousand times too large. So is the side the
 * money went: what a plus means and what each value of a direction column
 * says.
 *
 * @param array $mapping  erp_bank_statement_build()'s, 'date_order', 'decimal',
 *                        'sign' and 'minus' '' where nothing was chosen
 * @param array $rows
 * @param bool  $card     whether the statement is a credit card's
 * @param string $currency the bank account's; lines of another one are left
 *                        out (erp_bank_own_rows()), a file with no other line
 *                        is refused; '' tells nothing of it
 * @return array ['mapping' => array, 'errors' => array field => sentence,
 *               'balance' => erp_bank_balance_check()'s over the lines kept, null while
 *               something is missing; its 'counts' (bool) says that it follows
 *               the lines left out as well,
 *               'others' => array currency => lines left out]
 */
function erp_bank_mapping_check($mapping, $rows, $card = false, $currency = '')
{
    $errors = array();
    $mapping += array('direction' => -1, 'balance' => -1, 'sign' => '', 'minus' => '', 'directions' => array(), 'letters' => array(), 'sign_asked' => false, 'currency' => -1, 'currencies' => array());
    $guess = erp_bank_guess($rows, false, $currency);
    // The balance beside the chosen columns tells the mark as well.
    $formats = erp_bank_guess_formats($rows, (($mapping['balance'] >= 0) ? array() : array('balance' => $guess['balance'])) + $mapping);

    foreach (array('date_order' => array('dmy', 'mdy', 'ymd', 'ydm'), 'decimal' => array('comma', 'point')) as $name => $known) {
        if (!in_array($mapping[$name] ?? '', $known, true)) {
            $mapping[$name] = $formats[$name];
        }
    }

    if (($mapping['date_order'] === '') && $formats['date_open']) {
        $errors['date_order'] = ($formats['date_against'] !== '') ? erp_bank_date_against($formats['date_against']) : lang('Every date in this column can be read more than one way: the file does not say which part is the day, the month or the year. Choose how the bank writes them.');
    }

    if (($mapping['decimal'] === '') && $formats['decimal_open']) {
        $errors['decimal'] = lang('An amount such as 1,234 can be read two ways, and no other amount in the file settles it. Choose which mark the decimals stand behind.');
    }

    $all = erp_bank_body($rows, $mapping);
    $asked = erp_bank_currency_asked($rows, $mapping, $currency);
    $answers = array();

    if (!erp_bank_currency_fits($asked) || (($mapping['currency'] >= 0) && in_array($mapping['currency'], array($mapping['date'], $mapping['amount'], $mapping['debit'], $mapping['credit']), true))) {
        $errors['col_currency'] = lang('This column does not hold currencies. Choose the column that names the currency of each amount, such as EUR, or none.');
        $mapping['currency'] = -1;
        $asked = array();
    }

    foreach ($asked as $key => $value) {
        $answer = $mapping['currencies'][$key] ?? '';

        if (in_array($answer, array('own', 'other'), true)) {
            $answers[$key] = $answer;
        } else {
            $vars = array(erp_bank_direction_label($value['label']), strtoupper(trim((string) $currency)));
            $errors[erp_bank_currency_field(($value['place'] === 'column') ? $mapping['currency'] : -1, $key)] = ($value['place'] === 'column')
                ? lang(array('string' => 'Choose whether {var:1} in the currency column is {var:2}, the currency of the bank account.', 'vars' => $vars))
                : lang(array('string' => 'The file says {var:1}. Choose whether its amounts are in {var:2}, the currency of the bank account.', 'vars' => $vars));
        }
    }

    $mapping['currencies'] = $answers;

    // Taken in, 1.250,00 USD would be booked as 1.250,00 of the account's own.
    $own = erp_bank_own_body($rows, $mapping, $currency);
    $body = $own['rows'];

    if ($own['others'] && !array_filter($body, function ($cells) use ($mapping) {
        return erp_bank_row_is_line($cells, $mapping);
    })) {
        return array('mapping' => $mapping, 'errors' => array($own['field'] => erp_bank_no_own_line($own['others'], $currency)), 'balance' => null, 'others' => $own['others']);
    }

    $by_direction = ($mapping['amount'] >= 0) && ($mapping['direction'] >= 0);
    $values = erp_bank_letter_values($body, $mapping);
    $letters = array();

    if (!erp_bank_direction_fits(erp_bank_letters_asked($values))) {
        $errors[($mapping['amount'] >= 0) ? 'col_amount' : (($mapping['debit'] >= 0) ? 'col_debit' : 'col_credit')] = lang('The amounts chosen have words beside them that are neither a currency nor a direction. Choose the column that holds the amounts.');
        $values = array();
    }

    foreach ($values as $key => $value) {
        $side = $value['currency'] ? 'none' : ($mapping['letters'][$key] ?? '');

        if (in_array($side, ((string) $key === '') ? array('in', 'out') : array('in', 'out', 'none'), true)) {
            $letters[$key] = $side;
        } else {
            $errors[erp_bank_direction_field(erp_bank_letter_column($mapping), $key)] = ((string) $key === '')
                ? lang('Choose whether an amount without a letter is money in or money out.')
                : lang(array('string' => 'Choose whether {var:1} beside an amount is money in or money out.', 'vars' => erp_bank_direction_label($value['label'])));
        }
    }

    $mapping['letters'] = $letters;
    $by_letters = erp_bank_letters_direct($values, $letters);

    if ($by_letters && $by_direction) {
        $errors['col_direction'] = lang('The amounts carry a letter of their own that says the direction. Leave the Direction column empty.');
    }

    if (!$by_direction) {
        $mapping['direction'] = -1;
        $mapping['directions'] = array();
        $mapping['minus'] = $by_letters ? $mapping['minus'] : '';
    }

    if (($mapping['amount'] < 0) || $by_direction || $by_letters) {
        $mapping['sign_asked'] = false;
    }

    if ($by_direction) {
        $mapping['sign'] = '';
        $values = erp_bank_direction_values($body, $mapping);

        if (!erp_bank_direction_fits($values) || in_array($mapping['direction'], array($mapping['amount'], $mapping['date']), true)) {
            $errors['col_direction'] = lang('This column does not hold directions. Choose the column of letters or words beside the amounts, such as D and C.');
            $mapping['directions'] = array();
        } else {
            $sides = array();

            foreach ($values as $key => $value) {
                $side = $mapping['directions'][$key] ?? '';

                if (in_array($side, array('in', 'out'), true)) {
                    $sides[$key] = $side;
                } else {
                    $errors[erp_bank_direction_field($mapping['direction'], $key)] = lang(array('string' => 'Choose whether {var:1} in the direction column is money in or money out.', 'vars' => erp_bank_direction_label($value['label'])));
                }
            }

            $mapping['directions'] = $sides;
        }
    } elseif ($by_letters) {
        $mapping['sign'] = 'letters';
    }

    if ($by_direction || $by_letters) {
        $minus = $errors ? '' : erp_bank_direction_minus($body, $mapping);

        if (($minus === 'open') && !in_array($mapping['minus'], array('repeat', 'turn'), true)) {
            $minus = erp_bank_minus_guess($body, $mapping, $card);

            if ($minus === '') {
                $errors['minus'] = lang('Some amounts have a minus beside a direction, and the file does not say what it means. Choose it.');
            }
        }

        $mapping['minus'] = ($minus === 'open') ? $mapping['minus'] : $minus;
    } elseif (($mapping['amount'] >= 0) && !in_array($mapping['sign'], array('plus_in', 'plus_out'), true)) {
        $mapping['sign'] = erp_bank_sign_guess($body, $mapping, $card);

        if ($mapping['sign'] === '') {
            $errors['amount_sign'] = lang('Choose what a plus in the amount column means.');
        }
    } elseif ($mapping['amount'] < 0) {
        $mapping['sign'] = '';
    }

    $mapping['back'] = erp_bank_pair_back($body, $mapping, $card);
    $balance = $errors ? null : erp_bank_balance_check($body, $mapping, $card);

    if (($balance !== null) && ($balance['line'] !== null) && $own['others']) {
        $whole = erp_bank_balance_check($all, array('back' => erp_bank_pair_back($all, $mapping, $card)) + $mapping, $card);
        $balance['counts'] = ($whole !== null) && ($whole['line'] === null);
    }

    return array('mapping' => $mapping, 'errors' => $errors, 'balance' => $balance, 'others' => $own['others']);
}

/**
 * Why a date's usual reading does not hold, with the cell that says so.
 *
 * @param string $cell
 * @return string
 */
function erp_bank_date_against($cell)
{
    return lang(array(
        'string' => '"{var:1}" in the date column is not written the usual way: day first, or year, month and day. Choose how the bank writes its dates.',
        'vars' => mb_substr((string) $cell, 0, 20),
    ));
}

/**
 * The choices a person sent, without the ones that are only what the
 * running balance said when no balance is chosen that can be compared: with
 * nothing to try them on, they are asked.
 *
 * @param array    $mapping
 * @param array    $rows
 * @param bool     $sign_guessed  the meaning of a plus was filled in, not chosen
 * @param string[] $marks         the form fields still marked as guessed
 * @param string   $currency      the bank account's
 * @return array
 */
function erp_bank_unproven_answers($mapping, $rows, $sign_guessed, $marks, $currency = '')
{
    $mapping['sign_asked'] = ($mapping['sign'] !== '') && !$sign_guessed;

    $body = erp_bank_own_body($rows, $mapping, $currency)['rows'];

    if (erp_bank_balance_there($body, $mapping)) {
        return $mapping;
    }

    if ($sign_guessed) {
        $mapping['sign'] = '';
    }

    $alone = array('balance' => -1) + $mapping;
    $values = erp_bank_letter_values($body, $mapping);
    $words = array(
        'directions' => erp_bank_direction_guess($body, $alone, erp_bank_direction_values($body, $mapping), erp_bank_heading($rows, $mapping, $mapping['direction'])),
        'letters' => erp_bank_letter_guess($body, $alone, $values, erp_bank_heading($rows, $mapping, erp_bank_letter_column($mapping))),
    );

    foreach ($words as $name => $said) {
        $column = ($name === 'letters') ? erp_bank_letter_column($mapping) : $mapping['direction'];

        foreach (array_keys($mapping[$name]) as $key) {
            if (in_array(erp_bank_direction_field($column, $key), (array) $marks, true) && (($said[$key] ?? '') !== $mapping[$name][$key])) {
                unset($mapping[$name][$key]);
            }
        }
    }

    return $mapping;
}

/**
 * What a minus beside a direction means, by the running balance.
 *
 * @param array $body
 * @param array $mapping
 * @param bool  $card
 * @return string  repeat | turn, '' when the file does not say
 */
function erp_bank_minus_guess($body, $mapping, $card)
{
    $found = array();

    foreach (array('repeat', 'turn') as $minus) {
        $check = erp_bank_balance_check($body, array('minus' => $minus) + $mapping, $card);

        if (($check !== null) && ($check['line'] === null)) {
            $found[] = $minus;
        }
    }

    return (count($found) === 1) ? $found[0] : '';
}

/**
 * A direction value as the screen names it.
 *
 * @param string $label
 * @return string
 */
function erp_bank_direction_label($label)
{
    return ($label === '') ? lang('(empty)') : '"' . $label . '"';
}

/**
 * Why the running balance holds the taking in, or ''.
 *
 * @param array|null $check     erp_bank_balance_check()'s
 * @param string     $currency
 * @param array      $others    erp_bank_mapping_check()'s
 * @return string
 */
function erp_bank_balance_refusal($check, $currency, $others = array())
{
    if (($check === null) || ($check['line'] === null)) {
        return '';
    }

    if (!empty($check['counts'])) {
        return lang(array(
            'string' => 'The running balance counts the lines in another currency as well: {var:1}. They are left out, so it does not check the others. If the currency column is not the one of these amounts, choose none; otherwise choose no running balance.',
            'vars' => erp_bank_others_text($others),
        ));
    }

    return lang(array(
        'string' => 'The running balance does not follow these choices. It starts to differ at {var:1}: by the lines the balance would be {var:2}, the file says {var:3}. Correct the choices, or choose no running balance if that column is not one.',
        'vars' => array(
            prepare_form_data_for_output($check['line']['date'], 'date', false) . ' ' . mb_substr($check['line']['description'], 0, 80),
            erp_money_out_currency($check['expected'], (string) $currency),
            erp_money_out_currency($check['found'], (string) $currency),
        ),
    ));
}

/**
 * The first lines of a statement as the choices read them.
 *
 * @param array $rows
 * @param array $mapping  erp_bank_statement_build()'s
 * @param int   $limit    how many lines are shown
 * @param string $currency the bank account's
 * @return array ['lines' => [erp_bank_line_read()], 'read' => int, 'left' => int]
 *               'read' and 'left' count the whole file; the lines of another
 *               currency are left out
 */
function erp_bank_preview($rows, $mapping, $limit = 6, $currency = '')
{
    $own = erp_bank_own_body($rows, $mapping, $currency)['rows'];
    $rows = erp_bank_body($rows, $mapping);
    $lines = array();
    $read = 0;

    foreach ($own as $cells) {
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
