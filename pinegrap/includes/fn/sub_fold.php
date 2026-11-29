<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The folded sub-row: a part inside an opened row (a code field, a rarely
 * changed group) folded under its name, with its state ("Empty", "2 lines")
 * and a chevron, inside an edge. A native details element: it opens without
 * a script, the browser keeps it open across a search for text inside it,
 * and pgSettingsFoldReveal() opens it around a field it reveals. Pure but
 * for h(). The look: the "Folded sub-row" block of backend.src.css; the
 * example: the Design examples screen's "Folded sub-row".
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
 * One folded sub-row.
 *
 * @param string $name  plain text, the part's name
 * @param string $state plain text, its state in a few words; '' for none
 * @param string $body  HTML shown when it is open
 * @param string $id    the details element's id, '' for none
 * @param bool   $open  drawn open
 * @return string HTML
 */
function pg_sub_fold($name, $state, $body, $id = '', $open = false)
{
    return '<details class="pg-sub-fold"' . (((string) $id !== '') ? ' id="' . h($id) . '"' : '') . ($open ? ' open' : '') . '>'
        . '<summary class="pg-sub-fold-head"><span class="pg-sub-fold-name">' . h($name) . '</span>'
        . (((string) $state !== '') ? '<span class="pg-sub-fold-state">' . h($state) . '</span>' : '')
        . '<i class="bi bi-chevron-down pg-sub-fold-chevron" aria-hidden="true"></i></summary>'
        . '<div class="pg-sub-fold-body">' . $body . '</div>'
        . '</details>';
}
