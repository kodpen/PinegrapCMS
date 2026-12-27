<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A page that has nothing to be drawn in: no page style of its own, none on
 * its folder or above, and no layout made in the Page Design Studio. Visitors
 * are answered with an empty page. Create Page and Edit Page say so, and so
 * does the page itself to a person who may edit it.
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
 * Whether a page has nothing to be drawn in. Pure.
 *
 * @param int    $page_style   page.page_style
 * @param int    $folder_style get_style() of the page's folder
 * @param string $tree_code    page.page_tree_code
 * @return bool
 */
function pg_page_form_design_missing($page_style, $folder_style, $tree_code)
{
    return ((int) $page_style === 0) && ((int) $folder_style === 0) && (trim((string) $tree_code) === '');
}

/**
 * pg_page_form_design_missing() for a stored page. The folders are read only
 * when the page names no style itself.
 *
 * @param int $page_id
 * @param int $page_style  page.page_style; NULL and '' count as 0
 * @param int $page_folder page.page_folder
 * @return bool
 */
function pg_page_design_missing_stored($page_id, $page_style, $page_folder)
{
    return pg_page_form_design_missing(
        $page_style,
        ((int) $page_style !== 0) ? 0 : get_style($page_folder),
        pg_schema_has('page', 'page_tree_code') ? (string) db_value("SELECT page_tree_code FROM page WHERE page_id = '" . (int) $page_id . "'") : '');
}

/**
 * The sentence for such a page on Edit Page, where Create Page ends too.
 *
 * @param bool $may_choose the person sees the page style pickers (a manager
 *                         or above)
 * @return string plain text
 */
function pg_page_form_design_missing_text($may_choose = true)
{
    if (!$may_choose) {
        return pg_page_no_design_text(false);
    }

    return lang('This page has no page style, so visitors see an empty page. Choose a page style here, or make the page in the Page Design Studio instead: open your design there and press "Add Page".');
}

/**
 * The sentence on the empty page itself. Pure but for the language.
 *
 * @param bool $may_choose the person may choose a page style; a basic user,
 *                         who may not, reads who to ask
 * @return string plain text
 */
function pg_page_no_design_text($may_choose)
{
    return $may_choose
        ? lang('This page has no page style, so visitors see an empty page.')
        : lang('This page has no page style, so visitors see an empty page. Ask a manager or an administrator to choose one for the page or its folder.');
}

/**
 * Whether the page just drawn says that it has no design: only on the page
 * view of a person who has the editor toolbar and may edit this page, never
 * in an e-mail preview, and only when the render found no style. $missing is
 * asked last, so any other request reads nothing. Pure.
 *
 * @param bool     $toolbar     the editor toolbar is drawn
 * @param bool     $edit_access the person may edit the page
 * @param bool     $email       the page is drawn as an e-mail
 * @param mixed    $style_id    the style the page was drawn with, 0 or '' for none
 * @param callable $missing     pg_page_design_missing_stored() of the page
 * @return bool
 */
function pg_page_no_design_told($toolbar, $edit_access, $email, $style_id, $missing)
{
    if (!$toolbar || !$edit_access || $email || ((int) $style_id !== 0)) {
        return false;
    }

    return (bool) call_user_func($missing);
}

/**
 * The document that says it. The empty page has no document of its own, so
 * this one brings the language, the title and the phone width along. The
 * colours are the button box's (--pg-sp-*, seo.php), with its light set as
 * the fallback; light or dark follows the person's system. Pure.
 *
 * @param string $title     the page's title or name
 * @param string $text      pg_page_no_design_text()
 * @param string $url       the page's settings, '' for no link
 * @param string $link_text
 * @param string $drawn     what the render gave for the page: no markup to
 *                          see, but scripts
 * @param string $language  the panel's language code
 * @return string HTML
 */
function pg_page_no_design_html($title, $text, $url, $link_text, $drawn, $language)
{
    $css = ':root{color-scheme:light dark}'
        . 'body{margin:0}'
        . '#software_page_no_design{box-sizing:border-box;width:calc(100% - 2rem);max-width:32rem;margin:6rem auto 2rem;padding:1.5rem;'
        . 'background:var(--pg-sp-bg,#fff);color:var(--pg-sp-fg,#212529);border:1px solid var(--pg-sp-border,#00000033);border-radius:8px;'
        . 'font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;font-size:1rem;line-height:1.5;text-align:center;overflow-wrap:anywhere}'
        . '#software_page_no_design p{margin:0}'
        . '#software_page_no_design a{display:inline-block;margin-top:.5rem;padding:.25rem .5rem;color:var(--pg-sp-link,#0d6efd);font-weight:600}';

    return '<!DOCTYPE html><html lang="' . h($language) . '"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex">'
        . '<title>' . h($title) . '</title>'
        . '<style>' . pg_style_tag_css($css) . '</style></head><body>'
        . '<main id="software_page_no_design"><p role="status">' . h($text) . '</p>'
        . (((string) $url !== '') ? '<a href="' . h($url) . '">' . h($link_text) . '</a>' : '')
        . '</main>' . $drawn . '</body></html>';
}

/**
 * get_page.php: a page with no design, drawn for a person who may edit it,
 * says so; every other page comes back as it was. Such an answer is marked
 * drawn for this person and is kept by no cache.
 *
 * @param string $content what get_page_content() gave
 * @param array  $page    page_id, page_folder, title
 * @param array  $view    toolbar, edit_access, email, style_id, role
 * @return string
 */
function pg_page_no_design_inject($content, $page, $view)
{
    $told = pg_page_no_design_told($view['toolbar'], $view['edit_access'], $view['email'], $view['style_id'], function () use ($page) {
        $page_style = db_value("SELECT page_style FROM page WHERE page_id = '" . (int) $page['page_id'] . "'");

        return pg_page_design_missing_stored($page['page_id'], $page_style, $page['page_folder']);
    });

    if (!$told) {
        return $content;
    }

    if (function_exists('pg_page_cache_personal')) {
        pg_page_cache_personal('page_no_design');
    }

    if (!headers_sent()) {
        header('Cache-Control: private, no-store');
    }

    // The pickers of Edit Page are a manager's and above, and so is a
    // folder's style. The link opens the card the pickers stand in, at its
    // first field, so their labels are not under the panel's top bar.
    $may_choose = ((int) $view['role'] < 3);

    return pg_page_no_design_html(
        $page['title'],
        pg_page_no_design_text($may_choose),
        $may_choose ? PATH . SOFTWARE_DIRECTORY . '/edit_page.php?id=' . (int) $page['page_id'] . '#folder' : '',
        lang('Choose a page style'),
        $content,
        lang(array('info' => '')));
}
