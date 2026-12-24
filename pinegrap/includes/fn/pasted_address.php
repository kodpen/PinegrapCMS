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

    return preg_match('/^[^\s@]+@[^\s@]+$/D', $address) ? $address : $text;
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
