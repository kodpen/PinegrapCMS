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
 * inside a Chinese or Japanese sentence is found alone. Every repeated group
 * is bounded. The label is called by its name, as PCRE1 writes a bounded group
 * out once a round and would find the pattern too large.
 *
 * @return string
 */
function pg_email_text_pattern()
{
    $other = '(?!\p{Latin})[\p{L}\p{M}]';
    $name = '(?:[\p{Latin}\p{N}_](?:[\p{Latin}\p{M}\p{N}._%+\-\'&\~]){0,63}+|' . $other . '(?:' . $other . '|[\p{N}._%+\-]){0,63}+|"[^"@\r\n]{1,62}")';
    // Atomic: a label of digits fits both scripts and is tried once.
    $label = '(?>[\p{Latin}\p{M}\p{N}\-]{1,63}(?=\.)|(?:' . $other . '|[\p{N}\-]){1,63}(?=\.))';
    $domain = '(?:(?&label){1,126}(?:xn--[a-z0-9\-]+|[\p{Latin}\p{M}]{2,63}|(?:' . $other . '){2,63})|\[[0-9a-f.:]{3,45}\])';

    return '~(?(DEFINE)(?<label>' . $label . '\.))'
        . '(?:[a-z][a-z0-9+.\-]{0,30}+://[^\s"\'<>,;|?，。、；]*'
        . '|(?<![\p{L}\p{M}\p{N}._%+\-"])@[\p{L}\p{M}\p{N}._\-]+(?:@[\p{L}\p{M}\p{N}.\-]+)?)(*SKIP)(*FAIL)'
        . '|mailto:\s*[^\s<>"\'()\[\]]+'
        . '|' . $name . '@' . $domain
        // An address the text was cut in the middle of.
        . '|' . $name . '@[\p{L}\p{M}\p{N}.\-]*(?=\x{2026}\s*$)~iu';
}

/**
 * A text with $mark in the place of every word that holds an @ or a mail
 * link, for a text the pattern has no answer for. Coarser than the pattern: a
 * handle goes as well.
 *
 * @param string $text
 * @param string $mark
 * @return string
 */
function pg_text_email_words_marked($text, $mark)
{
    $apart = " \t\r\n\f\v<>()[]";
    $out = '';

    for ($at = 0, $length = strlen($text); $at < $length;) {
        $word = substr($text, $at, strcspn($text, $apart, $at));
        $at += strlen($word);
        $space = substr($text, $at, strspn($text, $apart, $at));
        $at += strlen($space);

        $out .= ((strpos($word, '@') !== false) || (stripos($word, 'mailto:') !== false)) ? $mark : $word;
        $out .= $space;
    }

    return $out;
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
    $clean = str_replace($mark, '', $clean);
    $marked = preg_replace(pg_email_text_pattern(), $mark, $clean);

    // Null: no answer from the pattern.
    if ($marked === null) {
        $marked = pg_text_email_words_marked($clean, $mark);
    }

    if (strpos($marked, $mark) === false) {
        return $text;
    }

    // Spaces and the invisible marks of the writing direction.
    $gap = '[\s\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]*+';

    $tidy = array(
        '~' . $mark . '(?:' . $gap . '[,;/|،؛、，；]?' . $gap . $mark . ')++~u' => $mark,
        '~(?<!\s)\s*+(?:\(' . $gap . $mark . $gap . '\)|\[' . $gap . $mark . $gap . '\]|<' . $gap . $mark . $gap . '>|\{' . $gap . $mark . $gap . '\}|（' . $gap . $mark . $gap . '）|【' . $gap . $mark . $gap . '】)~u' => '',
        '~["\'«»“”„‘’‹›「]' . $gap . $mark . $gap . '["\'«»“”‘’‹›」]~u' => $mark,
        '~' . $mark . '\s?(?:\x{2026}|\.{1,3})(?=\s|$)~u' => $mark,
    );

    foreach ($tidy as $pattern => $replacement) {
        $tidied = preg_replace($pattern, $replacement, $marked);
        $marked = ($tidied === null) ? $marked : $tidied;
    }

    $clean = trim(str_replace($mark, "\u{2026}", $marked));

    return (preg_match('~[\p{L}\p{N}]~u', $clean) === 0) ? '' : $clean;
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
 * A piece of HTML with $on_text applied to the texts that hold an @ and
 * $on_tag to the tags. String functions find the parts, whatever the length.
 *
 * @param string        $html
 * @param callable|null $on_text null: the texts stay
 * @param callable      $on_tag
 * @return string
 */
function pg_html_parts_changed($html, $on_text, $on_tag)
{
    $out = '';

    for ($at = 0, $length = strlen($html); $at < $length;) {
        $open = strpos($html, '<', $at);

        // A sign before anything but a name is a character of the text.
        while (($open !== false) && !preg_match('~^[a-z/!?]~i', substr($html, $open + 1, 1))) {
            $open = strpos($html, '<', $open + 1);
        }

        $close = ($open === false) ? false : strpos($html, '>', $open);
        $text = ($close === false) ? substr($html, $at) : substr($html, $at, $open - $at);
        $tag = ($close === false) ? '' : substr($html, $open, $close - $open + 1);
        $at += strlen($text) + strlen($tag);

        $out .= (($on_text === null) || (strpos($text, '@') === false)) ? $text : $on_text($text);
        $out .= ($tag === '') ? '' : $on_tag($tag);
    }

    return $out;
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
        $space = " \t\r\n\f\v";
        $rest = ltrim($text, $space);

        return substr($text, 0, strlen($text) - strlen($rest)) . h(trim($shown)) . substr($rest, strlen(rtrim($rest, $space)));
    };

    // The mail links go first, so an address half inside one is whole again.
    $in_mail_link = false;

    $html = pg_html_parts_changed($html, null, function ($tag) use (&$in_mail_link) {
        if (preg_match('~^<a[\s/>]~i', $tag)) {
            $in_mail_link = (stripos($tag, 'mailto:') !== false)
                && (preg_match('~^<a\b[^>]*\shref\s*=\s*["\']?\s*mailto:~i', $tag) !== 0);

            return $in_mail_link ? '' : $tag;
        }

        if ($in_mail_link && preg_match('~^</a[\s>]~i', $tag)) {
            $in_mail_link = false;

            return '';
        }

        return $tag;
    });

    return pg_html_parts_changed($html, $clean, function ($tag) use ($clean) {
        if (strpos($tag, '@') === false) {
            return $tag;
        }

        $worded = preg_replace_callback('~(\s(?:alt|title|aria-label)=")([^"]*)(")~i', function ($m) use ($clean) {
            return $m[1] . $clean($m[2]) . $m[3];
        }, $tag);

        return ($worded === null) ? pg_text_email_words_marked($tag, '') : $worded;
    });
}

/**
 * A text with $change applied to what stands between each $open and the next
 * $close.
 *
 * @param string   $text
 * @param string   $open
 * @param string   $close
 * @param callable $change
 * @return string
 */
function pg_text_between_changed($text, $open, $close, $change)
{
    $out = '';
    $at = 0;

    while (($start = strpos($text, $open, $at)) !== false) {
        $start += strlen($open);
        $end = strpos($text, $close, $start);

        if ($end === false) {
            break;
        }

        $out .= substr($text, $at, $start - $at) . $change(substr($text, $start, $end - $start)) . $close;
        $at = $end + strlen($close);
    }

    return $out . substr($text, $at);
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

    foreach (array('title', 'description', 'category', 'dc:creator') as $name) {
        $items = pg_text_between_changed($items, '<' . $name . '>', '</' . $name . '>', function ($text) {
            if (strpos($text, '<') !== false) {
                return $text;
            }

            $plain = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $shown = pg_name_without_email($plain);

            return ($shown === $plain) ? $text : h($shown);
        });
    }

    return pg_text_between_changed($items, '<content:encoded><![CDATA[', ']]></content:encoded>', 'pg_html_without_email');
}
