<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An e-mail address or phone number as a person pastes it or a link carries
 * it, read as the one they meant: the invisible marks a contact card, a web
 * page or a messaging app puts around it, the capital İ of a Turkish
 * keyboard, and the + a query string turns into a space.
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
 * Text without the characters that draw nothing (direction marks, zero-width
 * characters, the soft hyphen, the byte order mark) and without spaces of
 * any kind at its ends. Text that is not UTF-8 comes back as it is.
 *
 * @param string $text
 * @return string
 */
function pg_pasted_text_bare($text)
{
    $bare = preg_replace(array('/\p{Cf}+/u', '/^[\s\p{Z}]+|[\s\p{Z}]+$/u'), '', (string) $text);

    return is_string($bare) ? $bare : (string) $text;
}

/**
 * A pasted e-mail address without its invisible marks, in plain letters where
 * it was typed in full-width ones (pg_full_width_plain()), and with İ read as I:
 * no mailbox the site can write to has either. Anything that is not one
 * address (a sentence, a name) comes back unchanged. A dotless ı and a space
 * inside are left for the validation to refuse, as what was meant is a
 * guess.
 * Its domain comes in the one spelling it is stored in
 * (pg_email_one_spelling()).
 *
 * @param string $text
 * @return string
 */
function pg_email_address_pasted($text)
{
    $text = (string) $text;
    // Typed with a Japanese or Chinese input method still on.
    $plain = pg_full_width_plain($text);

    if (strpos($plain, '@') === false) {
        return $text;
    }

    // JavaScript makes İ lower case as an i followed by a combining dot
    // (U+0307), which the panel's e-mail boxes post.
    $address = str_replace(array('İ', "i\xCC\x87", "I\xCC\x87"), array('I', 'i', 'I'), pg_pasted_text_bare($plain));

    return preg_match('/^[^\s@]+@[^\s@]+$/D', $address) ? pg_email_pasted_spelling($text, $address) : $text;
}

/**
 * An address already freed of its marks, in its one spelling. A joiner inside
 * a Persian or an Indic domain is a letter of its name: dropped with the
 * marks, the address would be another firm's. So where the text has one the
 * domain is read from it first.
 *
 * @param string $text    as typed
 * @param string $address the same without its marks
 * @return string
 */
function pg_email_pasted_spelling($text, $address)
{
    if (preg_match('/[\x{200C}\x{200D}].*$/u', $text) && preg_match('/[@\x{FF20}]([^@\x{FF20}]+)$/uD', $text, $match)) {
        $domain = pg_email_domain_ascii(trim((string) preg_replace('/(?![\x{200C}\x{200D}])\p{Cf}/u', '', $match[1])));

        if (preg_match('/^[\x21-\x7E]+$/D', $domain)) {
            return substr($address, 0, strpos($address, '@') + 1) . $domain;
        }
    }

    return pg_email_one_spelling($address);
}

/**
 * An e-mail address from a query string. A + that was not encoded arrives as
 * a space, and an address holds no space, so one space before the @ is the +
 * it was.
 *
 * @param mixed $text
 * @return string
 */
function pg_email_address_from_query($text)
{
    $text = is_scalar($text) ? trim((string) $text) : '';

    if (preg_match('/^[^\s@]+ [^\s@]+@[^\s@]+$/D', $text)) {
        $text = str_replace(' ', '+', $text);
    }

    return pg_email_address_pasted($text);
}

/**
 * A typed list of e-mail addresses, whatever stands between them, with every
 * address in its one spelling (pg_email_one_spelling()).
 *
 * @param mixed $text
 * @return string
 */
function pg_email_list_spelling($text)
{
    $text = is_scalar($text) ? (string) $text : '';

    if (preg_match('/[\x80-\xFF]/', $text) !== 1) {
        return $text;
    }

    return (string) preg_replace_callback('/[^\s,;<>"@]+@[^\s,;<>"@]+/', function ($match) {
        return pg_email_one_spelling($match[0]);
    }, $text);
}

/**
 * A text as an SQL literal that db_q() can take in its query too: a ? in it,
 * which the part before the @ may hold, would count as a placeholder there.
 * Escaped with escape(), the one get_file.php has.
 *
 * @param string $text
 * @return string
 */
function pg_email_sql_literal($text)
{
    $text = (string) $text;

    return (strpos($text, '?') === false) ? "'" . escape($text) . "'" : "_utf8mb4 X'" . bin2hex($text) . "'";
}

/**
 * Every spelling some e-mail addresses may be stored in, lower case: each as
 * pg_email_one_spelling() gives it, and with its domain in letters where it
 * has any (pg_email_domain_spellings()). Pure.
 *
 * @param array $addresses
 * @return string[]
 */
function pg_email_spellings(array $addresses)
{
    $spellings = array();

    foreach ($addresses as $address) {
        $address = rtrim(pg_email_fold(pg_email_one_spelling($address)), ' ');
        $at = strrpos($address, '@');

        foreach (($at === false) ? array($address) : pg_email_domain_spellings(substr($address, $at + 1)) as $end) {
            $spellings[] = ($at === false) ? $end : substr($address, 0, $at + 1) . $end;
        }
    }

    return array_values(array_unique($spellings));
}

/**
 * The condition that a column holds an e-mail address. Every lookup that
 * takes a person or an account by an address is written by this function (or
 * pg_email_addresses_sql() for several addresses). Letter case and the
 * spelling of the domain do not count; an accent does: the column's collation
 * takes münchen.de for munchen.de, so the stored address is compared exactly
 * beside the plain comparison, which uses the index. For any other text, a
 * user name included, it is the plain comparison alone.
 *
 * @param string $column  a trusted column name
 * @param mixed  $address
 * @return string
 */
function pg_email_address_sql($column, $address)
{
    $address = pg_email_one_spelling($address);

    return (strpos($address, '@') === false)
        ? $column . ' = ' . pg_email_sql_literal($address)
        : pg_email_addresses_sql($column, array($address));
}

/**
 * The condition that a column holds one of some e-mail addresses, compared as
 * pg_email_address_sql() says; one that no row meets for an empty list.
 *
 * @param string $column    a trusted column name
 * @param array  $addresses
 * @return string
 */
function pg_email_addresses_sql($column, array $addresses)
{
    $literals = array_map('pg_email_sql_literal', pg_email_spellings($addresses));

    if (!$literals) {
        return '(1 = 0)';
    }

    $one = (count($literals) === 1);
    $exact = array_map(function ($literal) {
        return 'CAST(' . $literal . ' AS BINARY)';
    }, $literals);

    return '(' . $column . ($one ? ' = ' . $literals[0] : ' IN (' . implode(', ', $literals) . ')')
        . ' AND ' . pg_email_address_exact_sql($column) . ($one ? ' = ' . $exact[0] : ' IN (' . implode(', ', $exact) . ')') . ')';
}

/**
 * The condition that two columns hold the same e-mail address, for a join or
 * a subquery: the rule of pg_email_address_sql(), letter case does not count
 * and an accent does. The plain comparison beside the exact one uses the
 * index. A domain is compared as it is stored, which is one spelling
 * (pg_email_one_spelling()). For two columns of one query; a subquery that
 * compares with an outer column asks pg_email_address_outer_sql(). Pure.
 *
 * @param string $column a trusted column name
 * @param string $other  a trusted column name
 * @return string
 */
function pg_email_address_columns_sql($column, $other)
{
    return '(' . $column . ' = ' . $other . ' AND ' . pg_email_address_exact_sql($column) . ' = ' . pg_email_address_exact_sql($other) . ')';
}

/**
 * pg_email_address_columns_sql() inside a subquery that compares with an
 * address of the query around it. It names the outer row's id as well:
 * MariaDB remembers a subquery's answer under the outer columns it names, in
 * their own collation, so by the address alone rené@ would get the answer of
 * rene@. Pure.
 *
 * @param string $column a trusted column name, the subquery's
 * @param string $outer  a trusted column name, the outer query's
 * @param string $id     the outer row's id, a trusted column name; above 0
 * @return string
 */
function pg_email_address_outer_sql($column, $outer, $id)
{
    return '(' . pg_email_address_columns_sql($column, $outer) . ' AND ' . $id . ' > 0)';
}

/**
 * A stored e-mail address as it is compared exactly: its bytes, lower case,
 * without the spaces at its end. No index serves it, so it stands beside a
 * plain comparison, or on both sides of an IN whose subquery is read once.
 * Pure.
 *
 * @param string $column a trusted column name
 * @return string
 */
function pg_email_address_exact_sql($column)
{
    return 'CAST(LOWER(RTRIM(' . $column . ')) AS BINARY)';
}

/**
 * The other spelling of a word typed into a search box that is an e-mail
 * address, a domain or a whole part of one (例え): the xn-- form of letters,
 * the letters of an xn-- form. '' for every other word.
 *
 * @param mixed $text
 * @return string
 */
function pg_email_search_spelling($text)
{
    $text = is_scalar($text) ? trim((string) $text) : '';

    if (!preg_match('/[\x80-\xFF]|xn--/i', $text) || preg_match('/\s/', $text)) {
        return '';
    }

    $at = strrpos($text, '@');
    $head = ($at === false) ? '' : substr($text, 0, $at + 1);
    $domain = ($at === false) ? $text : substr($text, $at + 1);
    $ascii = pg_email_domain_ascii($domain);

    if ($ascii !== $domain) {
        return $head . $ascii;
    }

    $domains = pg_email_domain_spellings($domain);

    return isset($domains[1]) ? $head . $domains[1] : '';
}

/**
 * The conditions a LIKE search adds to find an address in the other spelling
 * (pg_email_search_spelling()): " OR ..." for each column, '' for any other
 * text.
 *
 * @param string[] $columns trusted column names
 * @param mixed    $text    the search box
 * @return string
 */
function pg_email_search_or_sql(array $columns, $text)
{
    $other = pg_email_search_spelling($text);
    $sql = '';

    if ($other !== '') {
        foreach ($columns as $column) {
            $sql .= ' OR ' . $column . ' LIKE ' . pg_email_sql_literal('%' . escape_like($other) . '%');
        }
    }

    return $sql;
}

/**
 * A pasted phone number without its invisible marks, its long dashes as the
 * plain one, its special spaces as a plain space and its full-width digits
 * and signs as plain ones; the long sound mark a Japanese keyboard has in the
 * dash's place ("090ー1234") is a dash between two digits.
 *
 * @param string $text
 * @return string
 */
function pg_phone_number_pasted($text)
{
    $number = preg_replace(array('/[\x{2010}-\x{2015}\x{2212}]|(?<=[0-9])\x{30FC}(?=[0-9])/u', '/[\s\p{Z}]+/u'), array('-', ' '), pg_full_width_plain(pg_pasted_text_bare($text)));

    return is_string($number) ? $number : (string) $text;
}

/**
 * The tel: address that calls a stored phone number, '' when it holds none.
 * The number stands as people write it ("0532 111 22 33", "+90 (212) 555 00
 * 00 ext. 12"): the call goes to the digits before the first letter, comma,
 * semicolon or slash, so neither an extension nor a second number is dialled
 * into it. The zero in brackets after a country code ("+49 (0)171 1234567",
 * "+90 (0532) 111 22 33") is dialled inside the country only and is left out,
 * but not in Italy, San Marino, Ivory Coast, Benin, Gabon and the Congo, whose
 * numbers keep it. Fewer than three digits are no number. Pure.
 *
 * @param mixed $text
 * @return string
 */
function pg_phone_call_address($text)
{
    $number = pg_phone_number_pasted(is_scalar($text) ? (string) $text : '');
    $first = preg_split('/[\p{L},;\/]/u', ltrim($number), 2);
    $number = is_array($first) ? $first[0] : '';
    $number = (string) preg_replace('/^([\s(]*(?:\+|00)[\s.\-]*(?!39|37[89]|22[59]|24[12])[1-9][0-9]{0,2}[\s.\-)]*\(\s*)0/', '$1', $number);
    $digits = (string) preg_replace('/[^0-9]/', '', $number);

    if (strlen($digits) < 3) {
        return '';
    }

    return 'tel:' . (preg_match('/^[\s(]*\+/', $number) ? '+' : '') . $digits;
}

/**
 * A phone number as a link that calls it, for a panel screen that shows one
 * to read; text without a number stays text.
 *
 * @param mixed $number
 * @return string HTML
 */
function pg_phone_call_link($number)
{
    $text = is_scalar($number) ? (string) $number : '';
    $call = pg_phone_call_address($text);

    return ($call !== '') ? '<a class="pg-link-secondary" href="' . h($call) . '">' . h($text) . '</a>' : h($text);
}
