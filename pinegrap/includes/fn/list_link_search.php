<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A filter a link brought to a list that keeps its filters in the session,
 * and that the list has no field for: the words a list was opened with, or
 * what its dates are read by. The list shows each as a pressed chip, which
 * takes it off, and an empty list names the search that narrows it.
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
 * The searched words as they stand inside a sentence: direction isolates
 * around them, so a right-to-left name keeps the punctuation beside it in
 * place, and one of the other direction the same on a right-to-left panel.
 * Pure.
 *
 * @param string $words
 * @return string plain text
 */
function pg_list_link_words($words)
{
    return "\u{2068}" . $words . "\u{2069}";
}

/**
 * A chip for a filter in force; pressing it takes the filter off. Pure.
 *
 * @param string $icon  Bootstrap icon name without 'bi-'
 * @param string $label plain text
 * @param string $title plain text, what a press does
 * @param string $url   raw address that takes the filter off
 * @return string markup
 */
function pg_list_link_chip($icon, $label, $title, $url)
{
    return '<a class="pg-button pg-button-quiet pg-button-sm active" role="button" aria-pressed="true" title="' . h($title) . '" href="' . h($url) . '">'
        . '<i class="bi bi-' . h($icon) . '" aria-hidden="true"></i>' . h($label) . '<i class="bi bi-x" aria-hidden="true"></i></a>';
}

/**
 * The chip of the search a link brought. Pure but for lang().
 *
 * @param string $words the words the list is searched for
 * @param string $url   raw address that takes the search off
 * @return string markup, '' without a search
 */
function pg_list_link_search_chip($words, $url)
{
    if ((string) $words === '') {
        return '';
    }

    // Long words are cut here and not by the style sheet: an ellipsis drawn by
    // the browser cuts a right-to-left name at its beginning.
    return pg_list_link_chip('search',
        lang(array('string' => 'Search: {var:1}', 'vars' => array(pg_list_link_words(mb_strimwidth($words, 0, 32, '…', 'UTF-8'))))),
        lang(array('string' => 'Clear the search “{var:1}”', 'vars' => array(pg_list_link_words($words)))),
        $url);
}

/**
 * The empty place of a list a link's search narrows: which search it is, and
 * the way to take it off. Pure but for lang().
 *
 * @param string $words the words the list is searched for
 * @param string $url   raw address that takes the search off
 * @return string markup, '' without a search
 */
function pg_list_link_search_empty($words, $url)
{
    if ((string) $words === '') {
        return '';
    }

    return h(lang('No records found.')) . ' <span class="text-break">'
        . h(lang(array('string' => 'The search “{var:1}” narrows this list.', 'vars' => array(pg_list_link_words($words))))) . '</span>'
        . ' <a class="pg-button pg-button-quiet pg-button-sm ms-2" href="' . h($url) . '">' . h(lang('Clear the search')) . '</a>';
}
