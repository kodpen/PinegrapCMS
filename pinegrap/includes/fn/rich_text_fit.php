<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A rich text printed on the site stays as wide as its place: what can be
 * wider than a phone (a picture, a video, a table, a long word) is marked
 * where the text is printed, and a page that prints a mark gets the rules.
 *
 * Loaded by the files that print a rich text, not with every request.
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
 * A rich text with the elements that can be too wide marked (data-pg-fit),
 * for printing only: what is stored is never marked. A text marked before is
 * not marked again. Pure.
 *
 * @param string $html
 * @return string
 */
function pg_rich_text_fit($html)
{
    $html = (string) $html;

    if ((strpos($html, '<') === false) || (strpos($html, ' data-pg-fit="') !== false)) {
        return $html;
    }

    $wide = 'img|iframe|video|embed|object|table|pre';
    $blocks = '';

    // A word longer than a phone's line, as an address written out is: the
    // blocks that hold the text may break it.
    if (preg_match('/[^\s<>]{30}/u', strip_tags($html))) {
        $blocks = '|p|div|li|dt|dd|h[1-6]|blockquote|figcaption';
    }

    $skip = '<!--.*?-->|<(script|style|textarea|template)\b.*?</\1\s*>';
    $marked = preg_replace_callback('~(?:' . $skip . ')(*SKIP)(*F)|<(' . $wide . $blocks . ')(?=[\s/>])(?:[^>"\']|"[^"]*"|\'[^\']*\')*>~is', function ($match) use ($wide) {
        $name = strtolower($match[2]);
        list($kind, $ratio) = ($name === 'img') ? _pg_rich_text_fit_image($match[0]) : array(in_array($name, explode('|', $wide), true) ? '' : 'word', '');
        $tag = $match[0];

        if ($ratio !== '') {
            $style = pg_img_tag_attrs($tag)['style'];
            $tag = substr_replace($tag, '--pg-fit:' . $ratio . ';', $style[2], 0);
        }

        return substr_replace($tag, ' data-pg-fit="' . $kind . '"', 1 + strlen($match[2]), 0);
    }, $html);

    // A text past the regular expression limits is printed as written.
    return is_string($marked) ? $marked : $html;
}

/**
 * How a picture's height follows when its place is narrower than it:
 * 'attr' a width and a height in attributes, the height follows the file's
 * proportions; 'style' a height written beside the width, in px, where one of
 * them is a style: the picture keeps the shape the writer gave it ($ratio);
 * 'height' a height alone: the picture is not squashed; '' nothing to do. Pure.
 *
 * @param string $tag
 * @return array kind, ratio ('' but for 'style')
 */
function _pg_rich_text_fit_image($tag)
{
    $attrs = pg_img_tag_attrs($tag);
    $style = isset($attrs['style']) ? $attrs['style'] : array('', '', 0);
    $size = array();
    $styled = false;

    foreach (array('width', 'height') as $side) {
        $value = isset($attrs[$side]) ? trim($attrs[$side][0]) : '';

        if (preg_match_all('/(?:^|;)\s*' . $side . '\s*:\s*([^;]*)/i', $style[0], $written)) {
            $value = trim(end($written[1]));
            $styled = $styled || ($value !== '');
            $value = preg_match('/px$/i', $value) ? $value : 'auto';
        }

        $size[] = preg_match('/^([0-9]+(?:\.[0-9]+)?)(?:px)?$/i', $value, $number) ? (float) $number[1] : (($value === '') ? 0 : -1);
    }

    list($width, $height) = $size;

    if ($height <= 0 || $width < 0) {
        return array('', '');
    }

    if ($width == 0) {
        return array('height', '');
    }

    if ($styled && ($style[1] !== '')) {
        return array('style', $width . '/' . $height);
    }

    // A picture that fits any phone keeps the size its attributes give it.
    return array(($width > 320) ? 'attr' : '', '');
}

/**
 * The rules that read the marks. They stand in a cascade layer and have no
 * specificity, so every rule of the site's own stylesheets outranks them but
 * the one that undoes a height written in a picture's style.
 *
 * In a table cell a width in per cent would let the cell shrink a picture
 * that fits, so the window of a phone is the limit there, and a wider window
 * sets none; a code block there, which would widen the cell, wraps. 'typed'
 * stands on the element whose stored text the designer's Preview draws by
 * itself (style_designer_recordedit.js).
 *
 * @return string
 */
function pg_rich_text_fit_head()
{
    return '<style data-pg-fit-rules>@layer pg-fit{'
        . ':where([data-pg-fit]){max-width:100%}'
        . ':where([data-pg-fit=word],[data-pg-fit=typed]){overflow-wrap:break-word;overflow-wrap:anywhere}'
        . ':where(:is(td,th) :is(img,iframe,video,embed,object)[data-pg-fit]){max-width:none}'
        . '@media (max-width:767.98px){:where(:is(td,th) :is(img,iframe,video,embed,object)[data-pg-fit]){max-width:80vw}'
        . ':where(:is(td,th) pre[data-pg-fit]){white-space:pre-wrap}}'
        . ':where(pre[data-pg-fit]){overflow-x:auto}'
        . ':where(img[data-pg-fit=attr]){height:auto}'
        . ':where(img[data-pg-fit=height]){object-fit:contain}'
        . ':where(img[data-pg-fit=style]){height:auto!important;aspect-ratio:var(--pg-fit)}'
        . ':where([data-pg-fit=typed] :is(img,table)){max-width:100%}'
        . ':where([data-pg-fit=typed] :is(td,th) img){max-width:80vw}'
        . ':where([data-pg-fit=typed] img[width][height]){height:auto}'
        . ':where([data-pg-fit=typed] img[style*="width"][style*="height"]){height:auto!important}'
        . '}</style>';
}

/**
 * A finished page with the rules its marks need at the start of its head; an
 * e-mail, which takes no stylesheet of a layer, with the marks taken out.
 *
 * @param string $content
 * @param bool   $email
 * @return string
 */
function pg_rich_text_fit_page($content, $email = false)
{
    if ($email) {
        return (string) preg_replace(array('~(<[a-z][a-z0-9]*) data-pg-fit="[a-z]*"~i', '~--pg-fit:[0-9./]+;~'), array('$1', ''), $content);
    }

    if (strpos($content, '<style data-pg-fit-rules>') !== false) {
        return $content;
    }

    // The first <head>, not one a comment holds.
    $placed = preg_replace('~<!--.*?-->(*SKIP)(*F)|<head\b[^>]*>(?:\s*<meta\s[^>]*charset[^>]*>)?~is', '$0' . pg_rich_text_fit_head(), $content, 1);

    return is_string($placed) ? $placed : $content;
}
