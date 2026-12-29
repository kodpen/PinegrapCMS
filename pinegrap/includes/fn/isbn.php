<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The two numbers of one book: the ten-digit ISBN printed in it before 2007,
 * whose last sign may be an X, and the EAN under its bars, which begins with
 * 978. A product search asks for both, so either finds the book.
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
 * The other number of the book a code names: the 978 number of a ten-digit
 * ISBN, the ten-digit ISBN (with a small x) of a 978 number. '' for a code
 * that is neither, told by its check digit; a 979 number has no ten-digit
 * twin. Pure.
 *
 * @param string $code a code without its signs (pg_list_search_code())
 * @return string
 */
function pg_isbn_twin($code)
{
    $code = strtolower((string) $code);

    if (preg_match('/^[0-9]{9}[0-9x]$/D', $code)) {
        $body = substr($code, 0, 9);

        return (pg_isbn_check_digit($body) === $code[9]) ? '978' . $body . pg_isbn_check_digit('978' . $body) : '';
    }

    if (preg_match('/^978[0-9]{10}$/D', $code)) {
        $body = substr($code, 3, 9);

        return (pg_isbn_check_digit('978' . $body) === $code[12]) ? $body . pg_isbn_check_digit($body) : '';
    }

    return '';
}

/**
 * The check digit of the nine digits of a ten-digit ISBN ('x' for ten) or of
 * the twelve of an EAN. Pure.
 *
 * @param string $body
 * @return string
 */
function pg_isbn_check_digit($body)
{
    $ten = (strlen($body) === 9);
    $sum = 0;

    foreach (str_split($body) as $at => $digit) {
        $sum += (int) $digit * ($ten ? (10 - $at) : (($at % 2) ? 3 : 1));
    }

    $check = $ten ? ((11 - $sum % 11) % 11) : ((10 - $sum % 10) % 10);

    return ($check === 10) ? 'x' : (string) $check;
}
