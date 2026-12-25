<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Put it on my account" on the express order and order preview pages while
 * they use a custom layout. A site's own layout file is not changed by an
 * update, so the choice is offered, and counted as a payment method, only
 * when the layout that draws the page prints it. Loaded by its callers.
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
 * Whether a layout's code prints the choice: it uses the $on_account
 * variable the two pages pass. The word in a comment or in text is no use
 * of it.
 *
 * @param string $code
 * @return bool
 */
function pg_layout_prints_on_account($code)
{
    // Most pages end here, without splitting a long file into tokens.
    if (strpos((string) $code, '$on_account') === false) {
        return false;
    }

    foreach (token_get_all((string) $code) as $token) {
        if (is_array($token) && ($token[0] === T_VARIABLE) && ($token[1] === '$on_account')) {
            return true;
        }
    }

    return false;
}

/**
 * The choice a custom layout is given, or null. Never for an order with a
 * recurring line: submit_order.php refuses it there.
 *
 * @param array|null  $option    pg_erp_open_account_option()
 * @param bool        $recurring the order has a recurring line
 * @param string|null $own_code  the page's own layout file; null when the
 *                               generated layout, which prints it, draws the page
 * @return array|null value, label, note
 */
function pg_checkout_on_account_choice($option, $recurring, $own_code)
{
    if (!is_array($option) || $recurring) {
        return null;
    }

    return (($own_code === null) || pg_layout_prints_on_account($own_code)) ? $option : null;
}

/**
 * pg_checkout_on_account_choice() for a page: reads the layout file that
 * render_layout() is about to include.
 *
 * @param int  $page_id
 * @param bool $recurring
 * @return array|null
 */
function pg_checkout_on_account_for_layout($page_id, $recurring)
{
    $option = pg_erp_open_account_option();

    if (($option === null) || $recurring) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');

    $modified = (int) db_value("SELECT layout_modified FROM page WHERE page_id = '" . e($page_id) . "'");
    $file = pg_layout_own_file(LAYOUT_DIRECTORY_PATH, $page_id, $modified, pg_hosted());

    return pg_checkout_on_account_choice($option, $recurring, ($file === '') ? null : (string) file_get_contents($file));
}
