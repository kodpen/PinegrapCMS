<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Front-end translation - the "Powered by Google Translate" line of a page
 * that holds Google output nobody has reviewed. pg_tr_render_finalize() reads
 * this file only for such a page, while the switch of Settings › Languages is
 * on.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/course_blocks.php');

/**
 * The line: a link to the address Google's attribution rules name, around the
 * name they ask to be left as it is. It takes the fonts and colours of the
 * page around it, and its own styles stand on it because the site's
 * stylesheet does not know it. Pure.
 *
 * @param string $text     the wording in the page's language
 * @param string $language the wording's language where it is not the page's, else ''
 * @return string
 */
function pg_tr_attribution_html($text, $language = '')
{
    return '<p class="pg-translation-attribution"' . (($language !== '') ? ' lang="' . h($language) . '" dir="ltr"' : '')
        . ' style="clear:both;box-sizing:border-box;width:100%;margin:0;padding:1rem;font-size:.875em;text-align:center">'
        . '<a href="http://translate.google.com" rel="nofollow noopener" style="color:inherit;text-decoration:underline">' . h($text) . '</a></p>' . "\n";
}

/**
 * Where the line stands: behind the page's last <main>, which may lay its
 * parts out side by side, else at the end of the content, before the page's
 * footer (pg_course_blocks_place()). Pure.
 *
 * @param string $content page HTML
 * @return int byte offset, -1 for what is no page (a feed)
 */
function pg_tr_attribution_place($content)
{
    $markup = pg_course_blocks_markup($content);

    if (!preg_match('~<html\b~i', $markup)) {
        return -1;
    }

    $place = pg_course_blocks_place($markup);

    return (int) $place['at'] + ((strtolower(substr($markup, $place['at'], 7)) === '</main>') ? 7 : 0);
}

/**
 * The page with the line, once. A language the software has no words for
 * reads it in English, and the line says so.
 *
 * @param string $content page HTML
 * @return string
 */
function pg_tr_attribution_add($content)
{
    $at = pg_tr_attribution_place($content);

    if ($at < 0) {
        return $content;
    }

    $english = 'Powered by Google Translate';
    $text = lang('Powered by Google Translate');
    $page = strtolower((string) preg_replace('~[-_].*$~', '', pg_tr_language()));

    return substr_replace($content, pg_tr_attribution_html($text, (($text === $english) && ($page !== 'en')) ? 'en' : ''), $at, 0);
}
