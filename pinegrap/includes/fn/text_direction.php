<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Direction of a page written from right to left (Arabic, Hebrew, Persian,
 * Urdu): which languages those are, the dir attribute, and what the page's
 * last pass (pg_tr_finalize()) adds for them:
 *
 *   - Bootstrap's own right-to-left file in place of the usual one,
 *   - assets/css/pg_rtl.css: the software's own texts take the direction of
 *     their first letter, and icons that point sideways are mirrored,
 *   - a left-to-right mark before a telephone number and a signed amount,
 *     which the browser would otherwise show turned round ("4567 123 50 971+",
 *     "$36.50-"),
 *   - the card number and its expiry date typed from left to right,
 *   - Arabic digits taken by a number box.
 *
 * A page read from left to right passes unchanged, byte for byte.
 *
 * And the numbers an Arabic or Persian keyboard, or a Japanese or Chinese
 * input method, types (pg_posted_digits()).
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
 * Whether a language is written from right to left. A region ("ar-AE") is
 * read as its language.
 *
 * @param string $code
 * @return bool
 */
function pg_tr_language_rtl($code)
{
    $code = (string) $code;

    if ($code === '') {
        return false;
    }

    pg_tr_load();
    $known = pg_tr_known_languages();
    $row = isset($known[$code]) ? $known[$code] : (isset($known[strtolower(strtok($code, '-'))]) ? $known[strtolower(strtok($code, '-'))] : null);

    return is_array($row) && ((int) $row[5] === 1);
}

/**
 * The dir attribute an element in a language needs, with a leading space: ''
 * for a language written from left to right, and where the element's
 * attributes name a direction already.
 *
 * @param string $code
 * @param string $attrs the element's attributes as written
 * @return string
 */
function pg_tr_dir_attr($code, $attrs = '')
{
    return (pg_tr_language_rtl($code) && !preg_match('~\sdir\s*=~i', (string) $attrs)) ? ' dir="rtl"' : '';
}

/**
 * A page drawn from right to left loads Bootstrap's own right-to-left file in
 * place of the usual one: the usual file writes its start and end as left and
 * right (me-2 is margin-right), so on such a page every margin, input group,
 * list and drawer would stand on the wrong side. Only the address of
 * Bootstrap 5 at jsdelivr is known to have the other file beside it; a design
 * that already links a right-to-left file is left as it is. Called for a page
 * whose <html> says rtl (pg_tr_rtl_page()).
 *
 * @param string $content the assembled page
 * @return string
 */
function pg_tr_bootstrap_rtl($content)
{
    $content = (string) $content;

    if (preg_match('~<link\b[^>]*/bootstrap\.rtl(?:\.min)?\.css~i', $content)) {
        return $content;
    }

    return (string) preg_replace_callback('~<link\b[^>]*\shref=(["\'])https://cdn\.jsdelivr\.net/npm/bootstrap@5[^/"\']*/dist/css/bootstrap(?:\.min)?\.css\1[^>]*>~i', function ($match) {
        // The hash of the usual file would refuse the other one.
        $link = preg_replace('~\sintegrity\s*=\s*(?:"[^"]*"|\'[^\']*\')~i', '', $match[0]);

        return preg_replace('~/bootstrap((?:\.min)?\.css)~i', '/bootstrap.rtl$1', $link, 1);
    }, $content);
}

/**
 * A plain text with a left-to-right mark (U+200E) before what the browser
 * would turn round between right-to-left words: a telephone number written in
 * groups, and a number with a sign before it. The mark is invisible, and the
 * digits after it read in the order they were written. A currency written in
 * right-to-left letters keeps its own order. Also used for text inside HTML,
 * so the currency may be an entity (&#8378;).
 *
 * @param string $text
 * @return string the text as it came when it is not UTF-8
 */
function pg_rtl_text_marks($text)
{
    $text = (string) $text;

    if (!preg_match('~[0-9]~', $text)) {
        return $text;
    }

    $before = '(?<=^|[\s(\[>:\x{00A0};])';
    $gap = '(?:[ \x{00A0}.-]|&nbsp;|\)[ -]?|[ ]\()';
    // "+971 50 123 4567", "00971 4 ...", "050 123 4567", "(04) 123 4567",
    // "800 1234": seven digits or more in two groups or more.
    $phone = $before . '(?=(?:[^0-9<]{0,6}[0-9]){7})(?:\+[0-9]{1,4}|\(?0[0-9]{1,5}|800)(?:' . $gap . '[0-9]{1,8}){1,6}(?![0-9/:])';
    $signed = $before . '(?=[+\x{2212}-](?:(?:[$\x{20A0}-\x{20CF}\x{00A2}-\x{00A5}]|[A-Z]{2,3}|&#[0-9]+;)(?:[ \x{00A0}]|&nbsp;)?)?[0-9])';

    $marked = preg_replace('~' . $phone . '~u', "\u{200E}$0", $text);
    $marked = ($marked === null) ? null : preg_replace('~' . $signed . '~u', "\u{200E}", $marked);

    return ($marked === null) ? $text : $marked;
}

/**
 * pg_rtl_text_marks() for the texts of an HTML document or a part of one:
 * attributes, scripts, styles and text boxes keep what they hold.
 *
 * @param string $html
 * @return string
 */
function pg_rtl_html_marks($html)
{
    $html = (string) $html;

    $marked = preg_replace_callback('~<(script|style|textarea|svg)\b.*?</\1\s*+>(*SKIP)(*FAIL)|<!--.*?-->(*SKIP)(*FAIL)|<(?:"[^"]*"|\'[^\']*\'|[^\'">])*+>(*SKIP)(*FAIL)|[^<]++~is', function ($match) {
        return pg_rtl_text_marks($match[0]);
    }, $html);

    return ($marked === null) ? $html : $marked;
}

/**
 * A customer's name or address in a line of another direction: with
 * right-to-left letters in it, it is set apart in a <bdi>, or the browser
 * lays the digits and Latin letters beside it out as part of it ("3B" at the
 * end of an Arabic street comes out as a 3 and a B at the two ends of the
 * line). Any other value comes back as it was.
 *
 * @param string $html escaped text, or markup of a line's part
 * @return string
 */
function pg_rtl_isolate($html)
{
    $html = (string) $html;

    return preg_match('~[\x{0590}-\x{08FF}\x{FB1D}-\x{FDFF}\x{FE70}-\x{FEFC}]~u', $html) ? '<bdi>' . $html . '</bdi>' : $html;
}

/**
 * Whether a document's <html> says dir="rtl".
 *
 * @param string $html
 * @return bool
 */
function pg_html_says_rtl($html)
{
    return (bool) preg_match('~<html\b[^>]*\sdir\s*=\s*["\']?rtl\b~i', (string) $html);
}

/**
 * The address of the stylesheet of a page read from right to left. The page
 * links it, and so do the designer's canvas and preview.
 *
 * @return string
 */
function pg_rtl_sheet_url()
{
    return (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : '')
        . '/assets/css/pg_rtl.css?v=' . (int) @filemtime(PG_FUNCTIONS_DIR . '/assets/css/pg_rtl.css');
}

/**
 * The text containers of pg_rtl.css for the <style> of an e-mail, which can
 * load no file of the site. Only the selectors every mail program that reads
 * a <style> knows: a tag, a class, one inside the other. A mail program that
 * reads none, or not unicode-bidi, shows the text as it did.
 *
 * @return string
 */
function pg_rtl_mail_css()
{
    static $css = null;

    if ($css === null) {
        $sheet = (string) preg_replace('~/\*.*?\*/~s', '', (string) @file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_rtl.css'));
        $list = array();

        foreach (explode(',', (string) strstr($sheet, '{', true)) as $selector) {
            $selector = trim($selector);

            if (preg_match('~^[a-z0-9._ -]+$~i', $selector) && !preg_match('~pg-cc|^button$~', $selector)) {
                $list[] = $selector;
            }
        }

        $css = $list ? implode(',', $list) . '{unicode-bidi:plaintext}html,body{text-align:right}' : '';
    }

    return $css;
}

/**
 * Markup put at the start of a document's <head>, so that whatever the design
 * says about the same element comes after it.
 *
 * @param string $html
 * @param string $markup
 * @return string the document as it came when it has no <head>
 */
function pg_rtl_head_start($html, $markup)
{
    return (string) preg_replace_callback('~<head\b[^>]*>~i', function ($match) use ($markup) {
        return $match[0] . $markup;
    }, $html, 1);
}

/**
 * The last pass of a page whose <html> says dir="rtl"; any other page comes
 * back as it was.
 *
 * @param string $content the assembled page
 * @param bool   $mail    an e-mail, which carries the rules for texts itself
 * @return string
 */
function pg_tr_rtl_page($content, $mail = false)
{
    if (!pg_html_says_rtl($content)) {
        return $content;
    }

    $content = pg_rtl_html_marks(pg_tr_bootstrap_rtl($content));
    $content = pg_rtl_head_start($content, $mail
        ? '<style>' . pg_rtl_mail_css() . '</style>'
        : '<link rel="stylesheet" href="' . h(pg_rtl_sheet_url()) . '">');

    // Groups of digits typed with spaces between them ("4242 4242", "12 / 28")
    // would stand in the opposite order. A browser does this for a telephone
    // and an e-mail field by itself.
    if (preg_match('~\bname=["\']card_number["\']|\bautocomplete=["\']cc-~i', $content)) {
        $content = preg_replace('~</head>~i', '<style>input[name="card_number"],input[name="expiration"],input[autocomplete^="cc-n"],input[autocomplete^="cc-e"]{direction:ltr}</style></head>', $content, 1);
    }

    // A number box takes 0-9 alone and drops what an Arabic keyboard types
    // without a word: the digit is typed again as the box reads it.
    if (preg_match('~<input\b[^>]*\stype=["\']?number\b~i', $content)) {
        $script = '<script>document.addEventListener("beforeinput",function(e){var d=e.data,t=e.target;'
            . 'if(!d||!t||t.type!=="number"||!/[\u0660-\u0669\u06F0-\u06F9]/.test(d))return;e.preventDefault();'
            . 'document.execCommand("insertText",false,d.replace(/[\u0660-\u0669\u06F0-\u06F9]/g,function(c){return c.charCodeAt(0)&15}))},true);</script>';
        $at = strripos($content, '</body>');
        $content = ($at === false) ? $content : substr_replace($content, $script, $at, 0);
    }

    return $content;
}

/**
 * An e-mail drawn from a designed page, written from right to left: the same
 * pass as the page, and the direction on <body> too, since a mail program may
 * throw <html> away and keep what is inside it.
 *
 * @param string $html
 * @return string
 */
function pg_tr_rtl_mail($html)
{
    if (!pg_html_says_rtl($html)) {
        return $html;
    }

    $marked = pg_tr_rtl_page($html, true);

    return (string) preg_replace('~<body\b(?![^>]*\sdir\s*=)~i', '<body dir="rtl"', $marked, 1);
}

/**
 * A visitor's posted values with the digits of an Arabic or Persian keyboard
 * (٠-٩, ۰-۹) written as 0-9, where the whole value is a number: a telephone
 * number, a postcode, a quantity, a code, the answer to the sum of a CAPTCHA.
 * Every check behind them reads 0-9 alone. A text with a word in it keeps the
 * digits it was typed with, and so does a password.
 *
 * @param array $post
 * @return array
 */
function pg_posted_digits(array $post)
{
    foreach ($post as $key => $value) {
        if (is_array($value)) {
            $post[$key] = pg_posted_digits($value);
        } elseif (is_string($value) && preg_match('~\xEF\xBC~', $value) && !preg_match('~pass|token~i', (string) $key)
            && preg_match('~^(?=.*[\x{FF10}-\x{FF19}])[0-9\x{FF10}-\x{FF19}\x{FF08}\x{FF09}\x{FF0B}-\x{FF0F}\x{FF1A}\x{2010}-\x{2015}\x{2212}\x{30FC}\x{3000}\s+().,/:-]+$~Du', $value)) {
            // Full-width digits; between them the dash is often the long sound
            // mark or the minus sign, which stand on the same key.
            $post[$key] = trim((string) preg_replace('~[\x{2010}-\x{2015}\x{2212}\x{30FC}]~u', '-', pg_full_width_plain($value)));
        } elseif (is_string($value) && preg_match('~[\xD9\xDB]~', $value) && !preg_match('~pass|token~i', (string) $key)
            && preg_match('~^(?=.*[\x{0660}-\x{0669}\x{06F0}-\x{06F9}])[0-9\x{0660}-\x{0669}\x{06F0}-\x{06F9}\x{066B}\x{066C}\x{200E}\x{200F}\x{061C}\s+().,/:-]+$~Du', $value)) {
            $post[$key] = strtr($value, array(
                '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
                '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
                '٫' => '.', '٬' => ',',
            ));
        }
    }

    return $post;
}
