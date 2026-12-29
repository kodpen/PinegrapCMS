<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The rule of the editor's Overline text decoration. The Decoration list
 * writes a class for each choice; Bootstrap 5.3 has a rule for the other
 * three and none for text-decoration-overline. Loaded by
 * get_page_content.php only for a page that holds the class.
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
 * The line alone, so a colour or a thickness the design gives the class
 * stays. Twin: _SD_OVERLINE in assets/js/style_designer.src.js.
 *
 * @return string CSS
 */
function pg_overline_text_css()
{
    return '.text-decoration-overline{text-decoration-line:overline!important}'; /* @pg-site-output */
}

/**
 * pg_overline_text_css() at the end of the head of a page with an element
 * of that class; any other page is left as it is.
 *
 * @param string $content page HTML
 * @return string
 */
function pg_overline_text_inject($content)
{
    if (!preg_match('/\sclass="(?:[^"]*\s)?text-decoration-overline(?=[\s"])/', $content)) return $content; /* @pg-site-output */
    if (strpos($content, 'id="pg-overline-css"') !== false) return $content;

    $style = '<style id="pg-overline-css">' . pg_overline_text_css() . '</style>' . "\n";
    $head = stripos($content, '</head>');
    return ($head !== false) ? substr_replace($content, $style, $head, 0) : $style . $content;
}
