<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The pages of one save of the Page Design Studio, read together before they
 * are written: one of them is the home page, and one the editor left as it
 * is brings nothing that waits in its tab. Loaded by the save
 * (includes/designer_screen.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

/**
 * The pages of one save with one home page among them: a page set as the
 * homepage in the editor wins over the page that was it, which its own tab
 * still sends as the home page. Written after the new one, that page took
 * the flag back. Pure.
 *
 * @param array $pages  the pages as posted (page_id, page_home, unchanged)
 * @param array $stored ids of the pages that are the home page now
 * @param array $left   page_id => true for the pages the save leaves unwritten
 * @return array the pages
 */
function pg_page_home_one_of_save($pages, $stored, $left = array())
{
    $stored = array_map('intval', (array) $stored);
    $homes  = array();
    $new    = null;

    foreach ($pages as $i => $page) {
        $page_id = (is_array($page) && isset($page['page_id'])) ? (int) $page['page_id'] : 0;

        if (!is_array($page) || !empty($page['unchanged']) || isset($left[$page_id])
            || !isset($page['page_home']) || !in_array($page['page_home'], array(1, '1', true), true)) {
            continue;
        }

        $homes[] = $i;

        if (!in_array($page_id, $stored, true)) {
            $new = $i;
        }
    }

    if ($new !== null) {
        foreach ($homes as $i) {
            if ($i !== $new) $pages[$i]['page_home'] = 0;
        }
    }

    return $pages;
}
