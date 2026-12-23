<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Emptying a whole log from its screen (Performance Log, Firewall Log, 404
 * Log): the "Clear Log" row, the toolbar's overflow menu it sits in, and the
 * refusal of a post by a user the row is hidden from. Who may clear is
 * pg_log_clear_allowed() (forms.php); what is emptied stays with the screen.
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
 * The "Clear Log" row of the overflow menu: a form of its own that posts
 * submit_clear with the token. The panel's dialog asks the question first
 * (data-confirm-content); the value "delete" gives its button the look of a
 * delete (pgConfirmButtonDeletes()).
 *
 * @param string $action   the address the form posts to
 * @param string $question what the dialog asks, plain text
 * @return string HTML
 */
function pg_log_clear_item($action, $question)
{
    return '<li><form method="post" action="' . h($action) . '" class="disable_shortcut">' . get_token_field()
        . '<button type="submit" name="submit_clear" value="delete" class="menu-item pg-link-body-emphasis" data-confirm-content="' . h($question) . '"><i class="bi bi-trash me-3" aria-hidden="true"></i>' . h(lang('Clear Log')) . '</button></form></li>';
}

/**
 * The overflow menu of a log screen's toolbar.
 *
 * @param string $items the menu's rows (<li>)
 * @return string HTML; '' without a row, so no button opens an empty menu
 */
function pg_log_clear_menu($items)
{
    if ($items === '') {
        return '';
    }

    return '<div class="pg-menu-wrap">'
        . '<button type="button" class="pg-icon-button" data-bs-toggle="menu" data-bs-placement="bottom-end" aria-expanded="false" title="' . h(lang('More')) . '" aria-label="' . h(lang('More')) . '"><i class="bi bi-three-dots-vertical" aria-hidden="true"></i></button>'
        . '<ul class="menu pg-menu-end">' . $items . '</ul></div>';
}

/**
 * Ends a clear post with "Access denied", and logs it, when the user may not
 * clear the log. Called before anything is emptied.
 *
 * @param bool $allowed pg_log_clear_allowed()'s answer
 * @return void
 */
function pg_log_clear_require($allowed)
{
    if ($allowed) {
        return;
    }

    log_activity(lang('access denied because user attempted to access area for higher role'), $_SESSION['sessionusername']);
    output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}
