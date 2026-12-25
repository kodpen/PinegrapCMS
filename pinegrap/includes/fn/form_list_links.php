<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The links of a form list view's layout that hold only ^^field^^ variables:
 * marked before the values are written, and taken out when nothing came to
 * show in them, so the keyboard does not stop on an empty link.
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

// Marks the links of a form list's layout that hold nothing but ^^field^^
// variables, before the values are written, so pg_form_list_drop_blank_links()
// can tell them from every other link of the item. A link with a class, a
// style, an id, a name or a label of its own may show or mean something
// without a value, and an anchor without href takes no focus: both stay as
// they are.
function pg_form_list_mark_field_links($content)
{
    $marked = preg_replace(
        '~<a(?=\s[^>]*\bhref\s*=)(?![^>]*\s(?:class|style|id|name|aria-label)\s*=)([^>]*>(?:\s|&nbsp;)*(?:\^\^[^^<>]+\^\^(?:%%[^%<>]*%%)?(?:\s|&nbsp;)*)+</a>)~i',
        '<a data-pg-field-link$1',
        $content
    );

    return ($marked === null) ? $content : $marked;
}

// Takes out the marked links whose fields came out blank (a post without a
// picture, a video the rich text filter removed): such a link has no size and
// no name, and the keyboard stopped on it. The mark leaves the other links.
function pg_form_list_drop_blank_links($content)
{
    $dropped = preg_replace_callback('~<a data-pg-field-link[^>]*>(.*?)</a>~is', function ($link) {
        // An image or a line shows without text; a link of the value's own
        // would be cut in the middle.
        if (preg_match('~<(?:a|img|picture|svg|video|audio|iframe|object|embed|canvas|input|button|hr)\b~i', $link[1])) {
            return $link[0];
        }

        $text = html_entity_decode(strip_tags($link[1]), ENT_QUOTES, 'UTF-8');

        return (trim(str_replace("\xC2\xA0", ' ', $text)) === '') ? '' : $link[0];
    }, $content);

    return str_replace('<a data-pg-field-link', '<a', ($dropped === null) ? $content : $dropped);
}
