<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the Cash Book of a till read without a period (edit_erp_till.php). A
 * till of few movements shows them all; one with more shows its latest and
 * one line with the balance carried forward, and the older ones when they
 * are asked for (assets/js/erp_till_book.js). Every balance is that of the
 * whole book, and what is printed is whole: the script reads the rest before
 * the sheet is made.
 *
 * Loaded by its screen, not by bootstrap.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/** Movements a Cash Book opens with; a till of no more shows them all. */
const ERP_TILL_BOOK_ROWS = 200;

/** Each "Show older" shows this many times what was shown. */
const ERP_TILL_BOOK_STEP = 5;

/**
 * How many movements the book shows. Pure.
 *
 * @param mixed $asked      the address's movements=: a number, or 'all'
 * @param int   $count      how many the till has
 * @param bool  $in_period  a period is asked for: its movements are all shown
 * @return int  0 for all of them
 */
function erp_till_book_shown($asked, $count, $in_period = false)
{
    $shown = (is_string($asked) && preg_match('/^[0-9]{1,9}$/', $asked)) ? max(ERP_TILL_BOOK_ROWS, (int) $asked) : ERP_TILL_BOOK_ROWS;

    return ($in_period || ($asked === 'all') || ((int) $count <= $shown)) ? 0 : $shown;
}

/**
 * The balance before the latest movements of a till: its opening figure and
 * every movement, less those shown. Pure.
 *
 * @param int   $opening    minor units
 * @param int   $sum        every movement of the till, money out taken off
 * @param array $movements  the latest ones: direction and amount
 * @return int
 */
function erp_till_book_carried($opening, $sum, $movements)
{
    return (int) $opening + (int) $sum - erp_till_book_rows(0, $movements)['closing'];
}

/**
 * What stands over a book that is not whole: how many of its movements are shown,
 * and the way to the older ones. Each is a link to the till itself, so it
 * works without the script too. Not printed.
 *
 * @param int    $count  the till's movements
 * @param int    $shown  erp_till_book_shown()
 * @param string $url    the till's address with its id
 * @return string  HTML, '' for a whole one
 */
function erp_till_book_tools_html($count, $shown, $url)
{
    if ((int) $shown < 1) {
        return '';
    }

    $older = (int) $shown * ERP_TILL_BOOK_STEP;
    $link = function ($movements, $label) use ($url) {
        return '<a class="pg-button pg-button-quiet pg-button-sm" href="' . h($url . '&movements=' . $movements) . '#erp_till_older" data-erp-till-more="' . h($movements) . '">' . h($label) . '</a>';
    };
    $written = pg_format_number((int) $count, 0);

    return '
                <div class="erp-paper-off d-flex flex-wrap align-items-center gap-5 px-6 pb-5" id="erp_till_older">
                    <span class="pg-text-meta" role="status" data-failed="' . h(lang('The older movements could not be loaded. Try again.')) . '">' . h(lang(array('string' => 'The latest {var:1} of {var:2} movements are shown; the older ones are in the balance carried forward.', 'vars' => array(pg_format_number((int) $shown, 0), $written)))) . '</span>
                    ' . (($older < (int) $count) ? $link((string) $older, lang('Show older')) : '') . '
                    ' . $link('all', lang(array('string' => 'Show all ({var:1})', 'vars' => $written))) . '
                </div>
                <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/erp_till_book.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/erp_till_book.js') . '" defer></script>';
}
