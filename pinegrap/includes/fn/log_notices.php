<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a log screen (Performance Log, Firewall Log, 404 Log, Site Log,
 * Sends, Audit trail) shows when it could not be read: the notice of a read
 * the database did not finish, the notice of a table the upgrade has not created yet, and
 * the dash in place of a list. A figure that was not read is a dash too,
 * never a zero, which would read as the period's. Every function here is
 * pure.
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
 * The notice above a log of which a read failed or was cut off (a statement
 * time limit). One notice for all the screen's reads, so it is made after the
 * last of them.
 *
 * @param bool $unread     whether any read of the screen did not finish
 * @param bool $has_period whether the screen has a period to choose
 * @return string '' when everything was read
 */
function pg_log_unread_notice($unread, $has_period = true)
{
    if (!$unread) {
        return '';
    }

    return '<div class="alert theme-warning" role="alert">' . ($has_period
        ? lang('The database did not finish reading these records. Try again, or choose a shorter period.')
        : lang('The database did not finish reading these records. Try again.')) . '</div>';
}

/**
 * The notice of a log whose table does not exist yet; it stands in place of
 * the log.
 *
 * @param string $text the screen's sentence, plain text
 * @return string
 */
function pg_log_missing_table_notice($text)
{
    return '<div class="alert theme-warning my-7"><i class="bi bi-exclamation-triangle me-3" aria-hidden="true"></i>' . h($text) . '</div>';
}

/**
 * The dash in place of a list that was not read: an empty list's sentence
 * would say that there is nothing.
 *
 * @param bool $card whether the list needs a card of its own
 * @return string
 */
function pg_log_unread_list($card = true)
{
    return $card
        ? '<div class="card my-7"><p class="fg-secondary text-center m-7">—</p></div>'
        : '<p class="fg-secondary mb-0">—</p>';
}
