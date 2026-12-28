<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - which way the money of a bank statement's line went.
 *
 * Three things say it: a plus or a minus, whose meaning a person confirms
 * (one bank writes a purchase on a card as a plus, the next as a minus); a
 * column of letters or words beside amounts without a sign (D/C, B/A, S/H),
 * or such a letter in the amount's own cell (bank_letters.php); or a
 * money-out and a money-in column. The file's running balance, where
 * it has one, is the witness: reckoned from the chosen columns it has to
 * give the file's own on every line, or the lines are not taken in.
 *
 * Pure: reads the rows it is given and writes nothing. Loaded by
 * bank_guess.php and by a statement read through its Direction column, never
 * by the ERP's bootstrap.php.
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
require_once(__DIR__ . '/bank_letters.php');

// More different values than this, or longer ones, are no direction: a
// description chosen by mistake is not stored value by value.
if (!defined('ERP_BANK_DIRECTION_VALUES')) {
    define('ERP_BANK_DIRECTION_VALUES', 8);
}

if (!defined('ERP_BANK_DIRECTION_LENGTH')) {
    define('ERP_BANK_DIRECTION_LENGTH', 24);
}

/**
 * What a direction cell is known by: its folded word, or its sign. An empty
 * cell is a value of its own: a bank may mark the payments only.
 *
 * @param string $cell
 * @return string
 */
function erp_bank_direction_key($cell)
{
    $cell = trim((string) $cell);

    if (preg_match('/^\(?[-−–—]\)?$/u', $cell) === 1) {
        return '-';
    }

    $key = trim(erp_bank_heading_fold($cell));

    return ($key !== '') ? $key : $cell;
}

/**
 * The form field a direction value's side is posted in. The column is part
 * of it, so an answer given for one column is not read for another.
 *
 * @param int    $column
 * @param string $key  erp_bank_direction_key()'s
 * @return string
 */
function erp_bank_direction_field($column, $key)
{
    return 'side_' . (int) $column . '_' . substr(md5((string) $key), 0, 12);
}

/**
 * The words of a direction column and of an amount's own cell, folded: every
 * whole heading that names a money-out or a money-in column, and what is
 * written only in a cell.
 *
 * @return array  word => out | in
 */
function erp_bank_direction_words()
{
    static $words = null;

    if ($words !== null) {
        return $words;
    }

    require_once(__DIR__ . '/bank_guess.php');

    $words = array('-' => 'out', '+' => 'in')
        + array_fill_keys(explode('|', 'dr|db|dt|deb|wn|outgoing|outflow|sent|expense|giden|cikis|odeme|sortant|debiteur|saliente|usc|minus|negative|negatif|negativ|negativo|negatief|eksi|moins|menos|meno|min|расходная'), 'out')
        + array_fill_keys(explode('|', 'cr|kr|ct|cred|alac|incoming|inflow|received|income|gelen|giris|tahsilat|entrant|crediteur|entrante|ent|plus|positive|pozitif|positiv|positif|positivo|positief|arti|mas|piu|mais|приходная'), 'in');

    foreach (erp_bank_heading_words()['money'] as $list) {
        if (($list[0] === 'debit') || ($list[0] === 'credit')) {
            $words += array_fill_keys(array_map(function ($word) {
                return ltrim($word, '=*');
            }, $list[1]), ($list[0] === 'debit') ? 'out' : 'in');
        }
    }

    return $words;
}

/**
 * The letters banks pair up, money out first. One letter means different
 * things in different pairs (the A of B/A is money in, the A of Af/Bij money
 * out; the C of Cargo/Abono is money out), so a letter is read by its pair.
 *
 * @return array  list of [out, in, words that start the pair's heading]
 */
function erp_bank_direction_pairs()
{
    return array(
        array('d', 'c', ''),    // debit / credit, dare e credito
        array('b', 'a', ''),    // borç / alacak
        array('s', 'h', ''),    // Soll / Haben
        array('d', 'h', ''),    // debe / haber
        array('d', 'a', ''),    // dare / avere
        array('d', 'k', ''),    // debet / kredit
        array('c', 'a', ''),    // cargo / abono
        array('u', 'e', ''),    // uscita / entrata
        array('s', 'e', ''),    // sortie / entrée
        array('w', 'm', ''),    // winien / ma
        array('c', 'g', ''),    // çıkan / giren
        array('w', 'd', ''),    // withdrawal / deposit
        array('o', 'i', ''),    // out / in
        array('a', 'b', 'af'),  // af / bij
    );
}

/**
 * Whether a heading is a direction column's. Pure.
 *
 * @param string $heading
 * @return bool
 */
function erp_bank_heading_is_direction($heading)
{
    if (preg_match('/^\s*[+\-−]\s*\/\s*[+\-−]\s*$/u', (string) $heading) === 1) {
        return true;
    }

    $heading = erp_bank_heading_fold($heading);

    foreach (array('d c', 'c d', 'dc', 'cd', 'dr cr', 'cr dr', 'debit credit', 'credit debit', 'dbit crdt', 'cdtdbtind', 'b a', 'a b', 'borc alacak', 'alacak borc',
        's h', 'soll haben', 'd h', 'debe haber', 'd a', 'dare avere', 'cargo abono', 'af bij', 'bij af', 'debito credito', 'credito debito', 'debet kredit', 'debet credit',
        'wn ma', 'direction', 'sign', 'yon', 'yonu', 'isaret', 'sens', 'richtung', 'vorzeichen', 'segno', 'signo', 'sinal', 'strona', 'znak', 'in out', 'out in') as $word) {
        if (strpos($heading, ' ' . $word . ' ') !== false) {
            return true;
        }
    }

    return false;
}

/**
 * Which way each value of a direction column says the money went, by its
 * word, or by the pair of letters the column holds. A letter alone in its
 * column is read when every pair that has it agrees, or by the heading.
 *
 * @param string[] $keys     erp_bank_direction_key()'s
 * @param string   $heading
 * @return array  key => out | in, only for the values known
 */
function erp_bank_direction_read($keys, $heading = '')
{
    $words = erp_bank_direction_words();
    $sides = array();
    $letters = array();

    foreach ($keys as $key) {
        $key = (string) $key;

        if (isset($words[$key])) {
            $sides[$key] = $words[$key];
        } elseif (preg_match('/^\p{L}$/u', $key) === 1) {
            $letters[] = $key;
        }
    }

    if (!$letters) {
        return $sides;
    }

    $heading = trim(erp_bank_heading_fold($heading));
    $initials = array_map(function ($word) {
        return mb_substr($word, 0, 1);
    }, array_slice(explode(' ', $heading), 0, 2));
    sort($initials);
    $by_heading = array();
    $by_letters = array();

    foreach (erp_bank_direction_pairs() as $pair) {
        if (($pair[2] !== '') && (preg_match('/\b' . $pair[2] . '\b/', $heading) !== 1)) {
            continue;
        }

        $both = array($pair[0], $pair[1]);
        $held = array_values(array_intersect($letters, $both));
        $read = array();
        sort($both);

        foreach ($held as $letter) {
            $read[$letter] = ($letter === $pair[0]) ? 'out' : 'in';
        }

        if ($both === $initials) {
            $by_heading[] = $read;
        }

        // Both letters of the pair, or the only letter there is.
        if ($held && (count($held) === min(2, count($letters)))) {
            $by_letters[] = $read;
        }
    }

    // "Af/Bij" starts with the letters of "Alacak/Borç" and is the one named.
    $found = $by_heading ? array_slice($by_heading, -1) : $by_letters;

    foreach ($letters as $letter) {
        $said = array_unique(array_column($found, $letter));

        if (count($said) === 1) {
            $sides[$letter] = reset($said);
        }
    }

    return $sides;
}

/**
 * The values a direction column holds on the lines that would be taken in.
 *
 * @param array $rows     without the heading row
 * @param array $mapping  erp_bank_statement_build()'s
 * @return array  key => ['label' => the cell as written, 'lines' => int]
 */
function erp_bank_direction_values($rows, $mapping)
{
    $column = (int) ($mapping['direction'] ?? -1);
    $values = array();

    if (($column < 0) || ((int) ($mapping['amount'] ?? -1) < 0)) {
        return $values;
    }

    foreach ((array) $rows as $cells) {
        if (erp_bank_line_read($cells, array('letters' => false, 'direction' => -1, 'sign' => 'plus_in') + $mapping) === null) {
            continue;
        }

        $cell = trim((string) (((array) $cells)[$column] ?? ''));
        $key = erp_bank_direction_key($cell);

        if (!isset($values[$key])) {
            $values[$key] = array('label' => $cell, 'lines' => 0);
        }

        $values[$key]['lines']++;
    }

    return $values;
}

/**
 * Whether the values can be those of a direction column: few and short, no
 * word with a number in it, and not another one on every line.
 *
 * @param array $values  erp_bank_direction_values()'s
 * @return bool
 */
function erp_bank_direction_fits($values)
{
    foreach ($values as $value) {
        if ((mb_strlen($value['label']) > ERP_BANK_DIRECTION_LENGTH) || (preg_match('/\p{L}.*\d|\d.*\p{L}/su', $value['label']) === 1)) {
            return false;
        }
    }

    return (count($values) <= 4) || ((count($values) <= ERP_BANK_DIRECTION_VALUES) && (count($values) < array_sum(array_column($values, 'lines'))));
}

/**
 * Which way each value says the money went: the running balance's word
 * where it has one, else the value's own (erp_bank_direction_read()).
 *
 * @param array  $rows     without the heading row
 * @param array  $mapping  with 'balance'
 * @param array  $values   erp_bank_direction_values()'s
 * @param string $heading
 * @param bool   $card     a credit card's balance is a debt and tells nothing
 * @return array  key => out | in
 */
function erp_bank_direction_guess($rows, $mapping, $values, $heading, $card = false)
{
    $column = (int) $mapping['direction'];

    return erp_bank_sides_by_balance($rows, $mapping, function ($cells) use ($column) {
        return erp_bank_direction_key((string) ($cells[$column] ?? ''));
    }, $card) + erp_bank_direction_read(array_map('strval', array_keys($values)), $heading);
}

/**
 * Which way each value beside the amounts says the money went, by how the
 * running balance moved on its lines.
 *
 * @param array    $rows     without the heading row
 * @param array    $mapping  with 'balance'
 * @param callable $key_of   the value of a row's cells
 * @param bool     $card     a credit card's balance is a debt and tells nothing
 * @return array  key => out | in, only for the values it tells
 */
function erp_bank_sides_by_balance($rows, $mapping, $key_of, $card = false)
{
    $entries = $card ? array() : erp_bank_balance_entries($rows, $mapping, true);
    $found = array();
    $best = 0;

    foreach ($entries ? erp_bank_row_orders(array_column($entries, 'day')) : array() as $order) {
        $said = array();
        $matched = 0;
        $seen = 0;

        foreach ($order as $at => $index) {
            $entry = $entries[$index];
            $before = ($at > 0) ? $entries[$order[$at - 1]] : null;

            if (($before === null) || ($entry['line'] === null) || ($entry['balance'] === null) || ($before['balance'] === null)) {
                continue;
            }

            $seen++;
            $moved = $entry['balance'] - $before['balance'];

            if (abs($moved) == abs($entry['line']['amount'])) {
                $matched++;
                $said[$key_of($entry['cells'])][($moved > 0) ? 'in' : 'out'] = true;
            }
        }

        if (($matched < 0.8 * $seen) || ($matched < $best) || ($matched === 0)) {
            continue;
        }

        $said = array_map('key', array_filter($said, function ($ways) {
            return count($ways) === 1;
        }));

        // Two orders that prove as much and say different things prove nothing.
        $found = ($matched > $best) ? $said : array_intersect_assoc($found, $said);
        $best = $matched;
    }

    return $found;
}

/**
 * What a minus means in a file that has a direction column, or a letter
 * beside the amount, as well: it repeats the direction (D -800,00) or turns it round (a payment taken
 * back, D -20,00 among payments without a minus).
 *
 * @param array $rows     without the heading row
 * @param array $mapping  with 'directions', or 'letters' and the sign 'letters'
 * @return string  repeat | turn, '' when no amount has a minus, open when the
 *                 file does not say
 */
function erp_bank_direction_minus($rows, $mapping)
{
    $signs = array('in' => array(), 'out' => array());

    foreach ((array) $rows as $cells) {
        $line = erp_bank_line_read($cells, array('letters' => false, 'direction' => -1, 'sign' => 'plus_in') + $mapping);
        $side = ($line !== null) ? erp_bank_line_side($cells, $mapping) : '';

        if ($side !== '') {
            $signs[$side][($line['amount'] < 0) ? '-' : '+'] = true;
        }
    }

    $written = function ($side) use ($signs) {
        ksort($signs[$side]);

        return implode('', array_keys($signs[$side]));
    };
    $in = $written('in');
    $out = $written('out');

    if ((strpos($in, '-') === false) && (strpos($out, '-') === false)) {
        return '';
    }

    if (($out === '-') && (($in === '+') || ($in === ''))) {
        return 'repeat';
    }

    return ((($in === '+-') && ($out !== '-')) || (($out === '+-') && ($in !== '-'))) ? 'turn' : 'open';
}

/**
 * The side a row's direction cell was given.
 *
 * @param array $cells
 * @param array $mapping  with 'direction' and 'directions'
 * @return string  in | out, '' when its value has none
 */
function erp_bank_direction_side($cells, $mapping)
{
    $key = erp_bank_direction_key((string) (((array) $cells)[(int) $mapping['direction']] ?? ''));
    $side = ((array) ($mapping['directions'] ?? array()))[$key] ?? '';

    return in_array($side, array('in', 'out'), true) ? $side : '';
}

/**
 * The side a row of a single amount column was given, by its direction cell
 * or by the letter beside its amount.
 *
 * @param array $cells
 * @param array $mapping
 * @return string  in | out, '' when it has none
 */
function erp_bank_line_side($cells, $mapping)
{
    if ((string) ($mapping['sign'] ?? '') !== 'letters') {
        return erp_bank_direction_side($cells, $mapping);
    }

    $letters = (array) ($mapping['letters'] ?? array());
    $side = erp_bank_letter_side((string) (((array) $cells)[(int) $mapping['amount']] ?? ''), $letters);

    // An amount without a letter among ones that have it is a value as well.
    if ($side === '') {
        $side = $letters[''] ?? '';
    }

    return in_array($side, array('in', 'out'), true) ? $side : '';
}

/**
 * The orders the rows can have been written in, oldest line first: down the
 * file or up it, by their days; and, for a bank that sorts the days one way
 * and the lines of a day the other, with each day's lines turned round.
 *
 * @param string[] $days  Y-m-d per row, '' where it is not known
 * @return array  list of lists of row indexes
 */
function erp_bank_row_orders($days)
{
    $days = array_values($days);
    $down = array_keys($days);
    $rises = false;
    $falls = false;
    $last = '';

    foreach ($days as $day) {
        if ($day === '') {
            continue;
        }

        $rises = $rises || (($last !== '') && ($day > $last));
        $falls = $falls || (($last !== '') && ($day < $last));
        $last = $day;
    }

    if ($rises === $falls) {
        return array($down, array_reverse($down));
    }

    $runs = array();

    foreach ($down as $index) {
        if (($index > 0) && ($days[$index] === $days[$index - 1])) {
            $runs[count($runs) - 1][] = $index;
        } else {
            $runs[] = array($index);
        }
    }

    $runs = $rises ? $runs : array_reverse($runs);
    $plain = array();
    $turned = array();

    foreach ($runs as $run) {
        $plain = array_merge($plain, $rises ? $run : array_reverse($run));
        $turned = array_merge($turned, $rises ? array_reverse($run) : $run);
    }

    return ($plain === $turned) ? array($plain) : array($plain, $turned);
}

/**
 * The rows a balance is followed through: the lines, and a dated row without
 * an amount that holds a balance (an opening balance).
 *
 * @param array $rows     without the heading row
 * @param array $mapping  with 'balance'
 * @param bool  $bare     the amounts as they are written, before a side is known
 * @return array  list of ['line' => erp_bank_line_read() | null, 'balance' => kurus | null, 'day' => Y-m-d, 'cells' => array]
 */
function erp_bank_balance_entries($rows, $mapping, $bare = false)
{
    $column = (int) ($mapping['balance'] ?? -1);
    $entries = array();

    if ($column < 0) {
        return $entries;
    }

    $rows = array_values((array) $rows);
    $balances = erp_bank_balances(array_map(function ($cells) use ($column) {
        return (string) (((array) $cells)[$column] ?? '');
    }, $rows), $mapping);
    $read = $bare ? array('letters' => false, 'direction' => -1, 'sign' => 'plus_in') + $mapping : $mapping;

    foreach ($rows as $at => $cells) {
        $cells = (array) $cells;
        $line = erp_bank_line_read($cells, $read);
        $balance = $balances[$at];
        $day = ($line !== null) ? $line['date'] : erp_bank_date((string) ($cells[(int) ($mapping['date'] ?? -1)] ?? ''), (string) ($mapping['date_order'] ?? ''));

        if (($line !== null) || (($day !== '') && ($balance !== null))) {
            $entries[] = array('line' => $line, 'balance' => $balance, 'day' => $day, 'cells' => $cells);
        }
    }

    return $entries;
}

/**
 * Whether the file's running balance follows the lines the choices read, on
 * every line.
 *
 * The first line needs an opening balance above it to be checked; a line
 * without a balance is carried to the next that has one. On a credit card
 * the balance is a debt at one bank and a negative sum at the next, so there
 * it may move with the lines or against them, but the same way all along.
 *
 * @param array $rows     without the heading row
 * @param array $mapping
 * @param bool  $card
 * @return array|null  ['checked' => int, 'line' => null | the first line that differs,
 *                     'expected' => kurus, 'found' => kurus]; null without a balance to compare
 */
function erp_bank_balance_check($rows, $mapping, $card = false)
{
    $entries = erp_bank_balance_entries($rows, $mapping);
    $best = null;
    $fewest = -1;

    foreach ($entries ? erp_bank_row_orders(array_column($entries, 'day')) : array() as $order) {
        foreach ($card ? array(1, -1) : array(1) as $way) {
            $result = array('checked' => 0, 'line' => null, 'expected' => 0, 'found' => 0);
            $running = null;
            $wrong = 0;

            foreach ($order as $index) {
                $entry = $entries[$index];

                if ($entry['line'] === null) {
                    $running = ($running === null) ? $entry['balance'] : $running;
                    continue;
                }

                $running = ($running === null) ? null : $running + $way * $entry['line']['amount'];

                if ($entry['balance'] === null) {
                    continue;
                }

                if ($running !== null) {
                    $result['checked']++;

                    if ($running != $entry['balance']) {
                        $wrong++;

                        if ($result['line'] === null) {
                            $result = array('line' => $entry['line'], 'expected' => $running, 'found' => $entry['balance']) + $result;
                        }
                    }
                }

                $running = $entry['balance'];
            }

            if (($result['checked'] > 0) && (($fewest < 0) || ($wrong < $fewest))) {
                $best = $result;
                $fewest = $wrong;
            }
        }
    }

    return $best;
}

/**
 * Whether the file has a running balance a line can be checked against: two
 * of them, one on a line.
 *
 * @param array $rows     without the heading row
 * @param array $mapping  with 'balance'
 * @return bool
 */
function erp_bank_balance_there($rows, $mapping)
{
    $held = array_filter(erp_bank_balance_entries($rows, $mapping, true), function ($entry) {
        return $entry['balance'] !== null;
    });

    return (count($held) > 1) && (bool) array_filter(array_column($held, 'line'));
}

/**
 * What a plus means in a single amount column, by the running balance: the
 * one meaning that gives it on every line.
 *
 * @param array $rows     without the heading row
 * @param array $mapping  with 'balance'
 * @param bool  $card     a credit card's balance is a debt and tells nothing
 * @return string  plus_in | plus_out, '' when the file does not say
 */
function erp_bank_sign_guess($rows, $mapping, $card = false)
{
    $found = array();

    foreach ($card ? array() : array('plus_in', 'plus_out') as $sign) {
        $check = erp_bank_balance_check($rows, array('sign' => $sign, 'direction' => -1) + $mapping);

        if (($check !== null) && ($check['line'] === null)) {
            $found[] = $sign;
        }
    }

    return (count($found) === 1) ? $found[0] : '';
}

/**
 * Which sign of a money-out and a money-in column stands for money taken
 * back. A bank that writes a payment without a minus puts one before the
 * payment it takes back, and the other way round; a column of one sign takes
 * nothing back. The sign fewer amounts have is the one taken back, a minus
 * where both are as many, unless the running balance follows another reading.
 *
 * @param array $rows     without the heading row
 * @param array $mapping  with 'debit', 'credit' and their letters
 * @param bool  $card
 * @return array  debit | credit => minus | plus, '' for a column that takes nothing back
 */
function erp_bank_pair_back($rows, $mapping, $card = false)
{
    $back = array('debit' => '', 'credit' => '');

    if ((int) ($mapping['amount'] ?? -1) >= 0) {
        return $back;
    }

    $tries = array(array());

    foreach (array_keys($back) as $name) {
        $column = (int) ($mapping[$name] ?? -1);
        $found = array('minus' => 0, 'plus' => 0);

        foreach (($column >= 0) ? $rows : array() as $cells) {
            $cell = (string) (((array) $cells)[$column] ?? '');
            $sum = erp_bank_amount($cell, (string) ($mapping['decimal'] ?? ''));

            // A letter beside the amount says its side by itself.
            if ($sum && (erp_bank_letter_side($cell, (array) ($mapping['letters'] ?? array())) === '')) {
                $found[($sum < 0) ? 'minus' : 'plus']++;
            }
        }

        $signs = array('');

        if (($found['minus'] > 0) && ($found['plus'] > 0)) {
            $signs = ($found['minus'] <= $found['plus']) ? array('minus', 'plus', '') : array('plus', 'minus', '');
        }

        $more = array();

        foreach ($tries as $try) {
            foreach ($signs as $sign) {
                $more[] = $try + array($name => $sign);
            }
        }

        $tries = $more;
    }

    foreach ((count($tries) > 1) ? $tries : array() as $try) {
        $check = erp_bank_balance_check($rows, array('back' => $try) + $mapping, $card);

        if (($check === null) || ($check['line'] === null)) {
            return $try;
        }
    }

    return $tries[0];
}
