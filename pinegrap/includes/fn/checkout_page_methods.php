<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which payment methods the order preview and express order pages can offer
 * an order: whether the page's layout draws Pay with iyzico, and what
 * follows when no method is left. Loaded by its callers.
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
 * The code of the page's own layout file, the one render_layout() is about
 * to include.
 *
 * @param int $page_id
 * @return string|null null when the generated layout draws the page
 */
function pg_checkout_own_layout_code($page_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');

    $modified = (int) db_value("SELECT layout_modified FROM page WHERE page_id = '" . e($page_id) . "'");
    $file = pg_layout_own_file(LAYOUT_DIRECTORY_PATH, $page_id, $modified, pg_hosted());

    return ($file === '') ? null : (string) file_get_contents($file);
}

/**
 * Whether the layout that draws a page has a place for Pay with iyzico. The
 * generated layout has. A page's own layout file is not changed by an
 * update, so a method it does not draw is neither offered nor counted there:
 * counting it would turn the one method such a file draws into a choice
 * between two.
 *
 * @param string|null $own_code pg_checkout_own_layout_code()
 * @return bool
 */
function pg_checkout_layout_draws_iyzico($own_code)
{
    if ($own_code === null) {
        return true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/payment_method_pages.php');

    return pg_layout_draws_payment_method($own_code, 'Pay With Iyzico');
}

/**
 * pg_checkout_layout_draws_iyzico() for a page; the file is read only while
 * the shop offers the method.
 *
 * @param int $page_id
 * @return bool
 */
function pg_checkout_page_draws_iyzico($page_id)
{
    return pg_payment_builtin_offered('Pay With Iyzico')
        && pg_checkout_layout_draws_iyzico(pg_checkout_own_layout_code($page_id));
}

/**
 * Whether PayPal Express Checkout or Pay with iyzico opens the payment part
 * of an order preview page. A layout file that does not draw Pay with iyzico
 * is given it only as it always was: beside a PayPal that is switched on.
 *
 * @param bool       $recurring the order has a recurring line
 * @param bool       $drawn     the page's layout draws Pay with iyzico
 * @param array|null $config    constant => value; null reads the constants
 * @return bool
 */
function pg_checkout_preview_redirect_open($recurring, $drawn, $config = null)
{
    if ($recurring) {
        return false;
    }

    return pg_payment_builtin_offered('PayPal Express Checkout', $config)
        || (pg_payment_builtin_offered('Pay With Iyzico', $config)
            && ($drawn || pg_payment_builtin_offered('PayPal Express Checkout', $config, false)));
}

/**
 * Whether an order that asks for a payment method is offered none: the page
 * then says so and shows no purchase button, which could only answer that a
 * method is required. A gift card is no method: once it covers the total,
 * the order asks for none.
 *
 * @param bool  $asked   submit_order() asks for a method: there is something
 *                       to pay today, or a line paid again later
 * @param array $methods what the page offers, each empty when it is not offered
 * @return bool
 */
function pg_checkout_no_method_left($asked, array $methods)
{
    return $asked && !array_filter($methods);
}
