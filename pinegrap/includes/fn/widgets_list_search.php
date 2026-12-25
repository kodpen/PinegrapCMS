<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The search box of a form data list beside the form's own fields: the
 * columns of the record itself a list may name in search_fields (the
 * reference code, the record's number, the sender, the order's number), and
 * how the typed text is read for each.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * The record columns among a list's search_fields. A field of the form with
 * the same name wins, as such a list already searches it. Pure.
 *
 * @param array $search_fields    the list's search_fields
 * @param array $form_field_names names of the form's fields found among them
 * @param bool  $payment          whether forms has the fee columns
 *                                (pg_form_payment_ready())
 * @return string[]
 */
function pg_sw_list_search_columns($search_fields, $form_field_names, $payment)
{
    $taken = array();
    foreach ((array)$form_field_names as $name) {
        $taken[mb_strtolower(trim((string)$name), 'UTF-8')] = true;
    }

    $known = array('reference_code', 'submitted_form_id', 'submitter_name', 'submitter');
    if ($payment) $known[] = 'order_number';

    $columns = array();
    foreach ((array)$search_fields as $name) {
        if (!is_scalar($name)) continue;
        $name = trim((string)$name);
        if (in_array($name, $known, true) && !isset($taken[$name]) && !in_array($name, $columns, true)) $columns[] = $name;
    }

    return $columns;
}

/**
 * Typed text without what only its writing adds: invisible marks and
 * blanks go, full-width letters and digits and the Arabic and Persian digits
 * become plain ones. '' for text that is not UTF-8. Pure.
 *
 * @param string $text
 * @return string
 */
function _pg_sw_list_search_plain($text)
{
    $text = preg_replace('/[\p{Cf}\p{Z}\s]+/u', '', (string)$text);
    if (!is_string($text)) return '';

    $digits = array();
    for ($i = 0; $i < 10; $i++) {
        $digits["\xD9" . chr(0xA0 + $i)] = (string)$i;
        $digits["\xDB" . chr(0xB0 + $i)] = (string)$i;
    }

    return strtr(mb_convert_kana($text, 'a', 'UTF-8'), $digits);
}

/**
 * Typed text as a reference code or a part of one: 3 to 10 of 0-9 and A-Z.
 * Hyphens, dots, slashes and # between them go; ı and İ, which a Turkish
 * keyboard gives, are I. '' for text that can be no part of a code, and for
 * one or two characters, which stand in too many codes. Pure.
 *
 * @param string $text
 * @return string
 */
function pg_sw_list_search_code($text)
{
    $code = preg_replace('/[\p{Pd}\x{2212}.\/#:_]+/u', '', _pg_sw_list_search_plain($text));
    $code = strtoupper(str_replace(array("i\xCC\x87", 'ı', 'İ'), 'I', (string)$code));

    return preg_match('/^[0-9A-Z]{3,10}$/D', $code) ? $code : '';
}

/**
 * Typed text as a record's or an order's number, '' when it is none. Pure.
 *
 * @param string $text
 * @return string
 */
function pg_sw_list_search_number($text)
{
    $number = ltrim(_pg_sw_list_search_plain($text), '#');

    return preg_match('/^[1-9][0-9]{0,17}$/D', $number) ? $number : '';
}

/**
 * The conditions that find a record by its own columns, to be joined with OR
 * beside the one of the form's fields. Empty when the text can be in none
 * of the columns.
 *
 * A whole code is compared, four characters or more are looked for anywhere
 * in it, as the panel's Forms screen does, and three only at its end. A
 * number is found whole: 12 is not 1284. The sender is read with
 * subqueries, so the count and the rows need no join of their own.
 *
 * @param string[] $columns pg_sw_list_search_columns()'s answer
 * @param string   $query   the typed text
 * @return string[]
 */
function pg_sw_list_search_record_sql($columns, $query)
{
    $code   = pg_sw_list_search_code($query);
    $number = pg_sw_list_search_number($query);
    $sql    = array();

    foreach ($columns as $column) {
        switch ($column) {
            case 'reference_code':
                if ($code === '') break;
                if (strlen($code) === 10) {
                    $sql[] = "forms.reference_code = '$code'";
                } else {
                    $sql[] = "forms.reference_code LIKE '%" . $code . (strlen($code) > 3 ? '%' : '') . "'";
                }
                break;

            case 'submitted_form_id':
                if ($number !== '') $sql[] = "forms.id = '$number'";
                break;

            case 'submitter_name':
                $sql[] = "EXISTS (SELECT 1 FROM contacts contact_q
                                  WHERE contact_q.id = forms.contact_id
                                    AND " . pg_sw_submitter_name_sql('contact_q') . " LIKE '" . e(pg_list_like_pattern($query)) . "')";
                break;

            case 'submitter':
                $sql[] = "EXISTS (SELECT 1 FROM user user_q
                                  WHERE user_q.user_id = forms.user_id
                                    AND user_q.user_username LIKE '" . e(pg_list_like_pattern($query)) . "')";
                break;

            case 'order_number':
                if ($number !== '') {
                    $sql[] = "EXISTS (SELECT 1 FROM orders
                                      WHERE orders.id = forms.order_id
                                        AND orders.order_number = '$number')";
                }
                break;
        }
    }

    return $sql;
}

/**
 * The condition of a list's search box: the whole typed text in one of the
 * columns or, where several words are typed, every word in any of them, as
 * the shop's search reads them (pg_product_search_words()): "Orwell George"
 * finds the title whose author is "Orwell, George". A text in quotes, one
 * word, a day (4. 3. 2027) and more than eight words are looked for whole
 * alone. Pure but for $match.
 *
 * @param string   $query the typed text
 * @param callable $match a text => the conditions that find it, joined with
 *                        OR; none when no column can hold it
 * @param string   $format the page's date format, by which a day is told
 * @return array 'where' => the condition, 'whole' => the one of the whole
 *               text, to list those records first; '' when it is the same
 */
function pg_sw_list_search_conditions($query, $match, $format = '')
{
    // A text that can be in none of the columns finds nothing, not every record.
    $any = function ($text) use ($match) {
        $sql = call_user_func($match, $text);

        return '(' . ($sql ? implode(' OR ', $sql) : '0 = 1') . ')';
    };

    $whole = $any((string) $query);
    $words = (pg_sw_list_search_day($query, $format) === '') ? pg_product_search_words($query) : array();

    if (!$words) {
        return array('where' => $whole, 'whole' => '');
    }

    return array('where' => '(' . $whole . ' OR (' . implode(' AND ', array_map($any, $words)) . '))', 'whole' => $whole);
}

/**
 * A day typed the way the page prints its dates, as the answers store it:
 * 4/3/2027 is 2027-03-04 where the day comes first and 2027-04-03 where the
 * month does. A year typed first is always year, month, day. '' for text
 * that is no whole day. Pure.
 *
 * @param string $text   the typed text
 * @param string $format the page's date format (pg_sw_default_date_format())
 * @return string
 */
function pg_sw_list_search_day($text, $format)
{
    $plain = _pg_sw_list_search_plain($text);
    if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})\.?$/D', $plain, $m)) {
        list(, $year, $month, $day) = $m;
    } elseif (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})\.?$/D', $plain, $m)) {
        $year = $m[3];
        list($day, $month) = (strcspn($format, 'nm') < strcspn($format, 'jd')) ? array($m[2], $m[1]) : array($m[1], $m[2]);
    } else {
        return '';
    }

    return checkdate((int)$month, (int)$day, (int)$year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : '';
}

/**
 * The condition that finds an answer by the typed text, with the one that
 * finds a date, or a date and time, by its day when the text is a day.
 *
 * @param string $found  the condition of the text as typed
 * @param string $column the column that holds the answers
 * @param string $query  the typed text
 * @param string $format the page's date format
 * @return string
 */
function pg_sw_list_search_found($found, $column, $query, $format)
{
    $day = pg_sw_list_search_day($query, $format);

    return ($day === '') ? $found : "($found OR $column LIKE '$day%')";
}
