<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a walk-in queue screen says when it cannot read its board: the line
 * the lobby screen and the desk show while the connection is lost, the
 * desk's lines for a press without an answer and for an ended sign-in, and
 * the answer that ends the desk's reading. The rules of the reading are
 * assets/js/queue_reads.js.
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
 * The line about a board that could not be read again, hidden until
 * queue_reads.js shows it, in a status box of its own so that it is read
 * out once and apart from the board. The script writes the time of the
 * board on the screen in place of {time}.
 *
 * @param string $style the line's own style, '' for none
 * @return string HTML
 */
function pg_waiting_stale_line($style = '')
{
    return '<div role="status"><p class="alert theme-warning mb-5" data-pg-queue-stale' . (($style !== '') ? ' style="' . h($style) . '"' : '') . ' hidden>'
        . h(lang('This page could not be refreshed, so what it shows may be out of date. Trying again.'))
        . ' <span data-pg-queue-since="' . h(lang(array('string' => 'Last refreshed {var:1}.', 'vars' => array('{time}')))) . '"></span></p></div>';
}

/**
 * The desk's lines, hidden until queue_reads.js or queue_desk.js shows
 * them. Both links open the desk again: signed out, that address leads to
 * the sign-in page and back.
 *
 * @param string $url the desk's address
 * @return string HTML
 */
function pg_waiting_desk_lines($url)
{
    return pg_waiting_stale_line()
        . '<div role="status"><p class="alert theme-warning mb-5" data-pg-desk-ended hidden>'
        . h(lang('You are signed out or may no longer open this desk, so it is not refreshed any more.'))
        . ' <a href="' . h($url) . '">' . h(lang('Sign in')) . '</a></p></div>'
        . '<p class="alert theme-danger mb-5" tabindex="-1" data-pg-desk-unsent="' . h(lang(array('string' => 'No answer came to "{var:1}", so it may not have been done. Look at the board once it is refreshed before you press again.', 'vars' => array('{button}')))) . '" hidden>'
        . '<span data-pg-desk-unsent-text></span> <a href="' . h($url) . '">' . h(lang('Reload')) . '</a></p>';
}

/**
 * Ends the request of the desk's live part when this person is signed out
 * or may not open the desk: queue_desk.js stops reading on the header. The
 * status alone would not say it, the firewall answers 403 as well. Does
 * nothing for a request of the whole screen.
 *
 * @param array $query $_GET
 * @return void
 */
function pg_waiting_desk_end_reading($query)
{
    if (($query['part'] ?? '') !== 'live') {
        return;
    }

    set_response_code(403);
    header('X-Queue-Desk: ended');
    header('Cache-Control: private, no-store');
    exit();
}
