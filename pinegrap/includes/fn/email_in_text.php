<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// E-mail addresses in the texts a page takes from its content into its head
// and its feed: the protection that hides the mail links of the page body
// (EMAIL_PROTECTION) covers these copies as well.
//
// Loaded by get_page_content.php and get_page.php through require_once.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Whether a page hides the e-mail addresses of its content: the protection
 * is on (EMAIL_PROTECTION, on unless set to false), the page is not the body
 * of an e-mail and not open in the page editor.
 *
 * @param bool   $email the page is drawn as an e-mail
 * @param string $mode  the mode the page is drawn in ('edit' for the editor)
 * @return bool
 */
function pg_email_protection_on($email, $mode)
{
    return (!defined('EMAIL_PROTECTION') || EMAIL_PROTECTION) && !$email && ($mode !== 'edit');
}

/**
 * The pattern of an e-mail address in a plain text. What the first two lines
 * match is passed over: a web address up to its query (an @ in its path is a
 * profile or a version), and a handle (@name, @name@server). A name and each
 * part of a domain keep to one script, so an address written without spaces
 * inside a Chinese or Japanese sentence is found alone.
 *
 * @return string
 */
function pg_email_text_pattern()
{
    $other = '(?!\p{Latin})[\p{L}\p{M}]';
    $name = '(?:[\p{Latin}\p{N}_](?:[\p{Latin}\p{M}\p{N}._%+\-\'&\~]){0,63}|' . $other . '(?:' . $other . '|[\p{N}._%+\-]){0,63}|"[^"@\r\n]{1,62}")';
    // Atomic: a label of digits fits both scripts and is tried once.
    $label = '(?>[\p{Latin}\p{M}\p{N}\-]{1,63}(?=\.)|(?:' . $other . '|[\p{N}\-]){1,63}(?=\.))';
    // A run of more labels than a domain can have is left out first: walking
    // it uses up the stack of the older PCRE of PHP 7.1 and 7.2, and the whole
    // text would be lost.
    $domain = '(?:(?!(?:[^.\s@]{1,63}+\.){128})(?:' . $label . '\.)+(?:xn--[a-z0-9\-]+|[\p{Latin}\p{M}]{2,63}|(?:' . $other . '){2,63})|\[[0-9a-f.:]{3,45}\])';

    return '~(?:[a-z][a-z0-9+.\-]*://[^\s"\'<>,;|?，。、；]*'
        . '|(?<![\p{L}\p{M}\p{N}._%+\-"])@[\p{L}\p{M}\p{N}._\-]+(?:@[\p{L}\p{M}\p{N}.\-]+)?)(*SKIP)(*FAIL)'
        . '|mailto:\s*[^\s<>"\'()\[\]]+'
        . '|' . $name . '@' . $domain
        // An address the text was cut in the middle of.
        . '|' . $name . '@[\p{L}\p{M}\p{N}.\-]*(?=\x{2026}\s*$)~iu';
}

/**
 * A plain text without the e-mail addresses in it. An ellipsis stands where
 * an address stood: it says in every language that something is left out, and
 * has no direction of its own. Brackets that held nothing but the address go
 * with it, addresses in a row leave one ellipsis, and a full stop after it is
 * taken in. A text without an address comes back byte for byte; one that held
 * nothing else comes back empty.
 *
 * @param string $text
 * @return string
 */
function pg_text_without_email($text)
{
    $text = (string) $text;

    if ((strpos($text, '@') === false) && (stripos($text, 'mailto:') === false)) {
        return $text;
    }

    $clean = $text;

    if (!preg_match('//u', $clean)) {
        $clean = (string) mb_convert_encoding($clean, 'UTF-8', 'UTF-8');
    }

    // A noncharacter marks the places, so an ellipsis of the author's own is
    // told apart from one put in here.
    $mark = "\u{FDD0}";
    $clean = preg_replace(pg_email_text_pattern(), $mark, str_replace($mark, '', $clean), -1, $count);

    if ($clean === null) {
        return '';
    }

    if ($count === 0) {
        return $text;
    }

    // Spaces and the invisible marks of the writing direction.
    $gap = '[\s\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]*';

    $clean = preg_replace(array(
        '~' . $mark . '(?:' . $gap . '[,;/|،؛、，；]?' . $gap . $mark . ')+~u',
        '~\s*(?:\(' . $gap . $mark . $gap . '\)|\[' . $gap . $mark . $gap . '\]|<' . $gap . $mark . $gap . '>|\{' . $gap . $mark . $gap . '\}|（' . $gap . $mark . $gap . '）|【' . $gap . $mark . $gap . '】)~u',
        '~["\'«»“”„‘’‹›「]' . $gap . $mark . $gap . '["\'«»“”‘’‹›」]~u',
        '~' . $mark . '\s?(?:\x{2026}|\.{1,3})(?=\s|$)~u',
    ), array($mark, '', $mark, $mark), $clean);

    $clean = trim(str_replace($mark, "\u{2026}", (string) $clean));

    return preg_match('~[\p{L}\p{N}]~u', $clean) ? $clean : '';
}

/**
 * pg_text_without_email() for a text that names something and may not be
 * empty (a list entry, a question, a feed item): the ellipsis alone when
 * the text was nothing but an address.
 *
 * @param string $text
 * @return string
 */
function pg_name_without_email($text)
{
    $clean = pg_text_without_email($text);

    return (($clean === '') && (trim((string) $text) !== '')) ? "\u{2026}" : $clean;
}

/**
 * A title or a description the page's head takes from the content, without
 * the addresses in it. A text with an address is drawn in the page's language
 * first: the pass over the finished page finds a translation by the stored
 * text, which no longer stands there. Without one the text is left as it is.
 *
 * @param string $text
 * @param bool   $hide pg_email_protection_on()
 * @return string
 */
function pg_head_text_without_email($text, $hide)
{
    $text = (string) $text;

    if (!$hide) {
        return $text;
    }

    $shown = defined('FRONTEND_LANGUAGE') ? (string) pg_tr_text($text, 'text', 'seo') : $text;

    if ((pg_text_without_email($text) === $text) && (pg_text_without_email($shown) === $shown)) {
        return $text;
    }

    return pg_text_without_email($shown);
}

/**
 * A structured data block without the e-mail addresses in its texts. The
 * fields that give an address on purpose (email, contactPoint, organizer) and
 * the addresses of pages and pictures stay, and so does a value that equals
 * one of $typed, a text the shop wrote for search engines itself.
 *
 * @param mixed $data  a JSON-LD array, or a part of one
 * @param bool  $hide  pg_email_protection_on()
 * @param array $typed texts left as they are
 * @return mixed
 */
function pg_jsonld_without_email($data, $hide, $typed = array())
{
    if (!$hide || !is_array($data)) {
        return $data;
    }

    $given = array('email', 'contactPoint', 'organizer');
    $links = array('@context', '@type', '@id', 'url', 'item', 'image', 'sameAs', 'cssSelector');

    foreach ($data as $key => $value) {
        if (in_array($key, $given, true) || (is_string($value) && in_array($key, $links, true))) {
            continue;
        }

        if (is_array($value)) {
            $data[$key] = pg_jsonld_without_email($value, $hide, $typed);
        } elseif (is_string($value) && !in_array($value, $typed, true)) {
            $data[$key] = pg_name_without_email($value);
        }
    }

    return $data;
}

/**
 * A piece of HTML without the e-mail addresses in it: a mail link leaves its
 * words, and the texts and worded attributes go through
 * pg_name_without_email(). Without an address it comes back byte for byte.
 *
 * @param string $html
 * @return string
 */
function pg_html_without_email($html)
{
    $html = (string) $html;

    if ((strpos($html, '@') === false) && (stripos($html, 'mailto:') === false)) {
        return $html;
    }

    $clean = function ($text) {
        $plain = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $shown = pg_name_without_email($plain);

        if ($shown === $plain) {
            return $text;
        }

        // The spaces that part the text from the elements beside it stay.
        preg_match('~^\s*~', $text, $lead);
        preg_match('~\s*$~', $text, $trail);

        return $lead[0] . h(trim($shown)) . $trail[0];
    };

    $html = (string) preg_replace('~<a\b[^>]*\shref\s*=\s*["\']?\s*mailto:[^>]*>(.*?)</a\s*>~is', '$1', $html);
    $parts = preg_split('~(<[^>]*>)~', $html, -1, PREG_SPLIT_DELIM_CAPTURE);

    foreach ($parts as $i => $part) {
        if (strpos($part, '@') === false) {
            continue;
        }

        $parts[$i] = ($i % 2 === 0) ? $clean($part) : preg_replace_callback('~(\s(?:alt|title|aria-label)=")([^"]*)(")~i', function ($m) use ($clean) {
            return $m[1] . $clean($m[2]) . $m[3];
        }, $part);
    }

    return implode('', $parts);
}

/**
 * The items of a page's RSS feed without the e-mail addresses in their
 * titles, descriptions, authors, categories and full texts.
 *
 * @param string $items the <item> elements
 * @param bool   $hide  pg_email_protection_on()
 * @return string
 */
function pg_feed_items_without_email($items, $hide)
{
    $items = (string) $items;

    if (!$hide || ((strpos($items, '@') === false) && (stripos($items, 'mailto:') === false))) {
        return $items;
    }

    $items = preg_replace_callback('~(<(title|description|category|dc:creator)>)([^<]*)(</\2>)~', function ($m) {
        $plain = html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $shown = pg_name_without_email($plain);

        return ($shown === $plain) ? $m[0] : $m[1] . h($shown) . $m[4];
    }, $items);

    return (string) preg_replace_callback('~(<content:encoded><!\[CDATA\[)(.*?)(\]\]></content:encoded>)~s', function ($m) {
        return $m[1] . pg_html_without_email($m[2]) . $m[3];
    }, (string) $items);
}
