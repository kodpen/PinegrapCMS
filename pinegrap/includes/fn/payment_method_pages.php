<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whether the site's checkout pages draw a payment method that is switched
 * on. The generated and system layouts and the designer's widgets draw every
 * method; a page's own layout file is not changed by an update and draws only
 * the methods its code asks for. Loaded by its callers.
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
 * The variable the checkout pages hand a method to their layout in: PayPal
 * Express Checkout, Pay with iyzico and the gift card box have their own, the
 * payment drivers share a list.
 *
 * @param string $method a checkout method, or 'Givex'
 * @return string with its dollar sign
 */
function pg_payment_method_layout_variable($method)
{
    $own = array('PayPal Express Checkout' => '$paypal_express_checkout', 'Pay With Iyzico' => '$pay_with_iyzico', 'Givex' => '$gift_card_code');

    return $own[(string) $method] ?? '$payment_driver_methods';
}

/**
 * Whether a layout's code draws a method: it uses the method's variable, or
 * prints the method's radio by its value. The name in a comment draws
 * nothing. Pure.
 *
 * @param string $code
 * @param string $method
 * @return bool
 */
function pg_layout_draws_payment_method($code, $method)
{
    $variable = pg_payment_method_layout_variable($method);

    foreach (token_get_all((string) $code) as $token) {
        if (!is_array($token)) {
            continue;
        }

        if (($token[0] === T_VARIABLE) && ($token[1] === $variable)) {
            return true;
        }

        if (in_array($token[0], array(T_INLINE_HTML, T_CONSTANT_ENCAPSED_STRING), true)
            && preg_match('/value=\\\\?["\']' . preg_quote((string) $method, '/') . '\\\\?["\']/', $token[1])) {
            return true;
        }
    }

    return false;
}

/**
 * The site's checkout pages that take a payment, by whether they draw a
 * method. A page in Drafts or in the Recycle Bin is none.
 *
 * @param string $method
 * @return array drawn, left_out: page names
 */
function pg_payment_method_pages($method)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_next_page.php');

    $names = array();

    foreach (array('express_order', 'order_preview') as $type_value) {
        $rows = (array) db_items(
            "SELECT page.page_id, page.page_name
             FROM " . $type_value . "_pages AS settings
             INNER JOIN page ON page.page_id = settings.page_id
             WHERE page.page_name <> ''
             ORDER BY page.page_name");

        foreach ($rows as $row) {
            $now = pg_checkout_page_now($type_value, (int) $row['page_id']);

            if ($now !== null) {
                // The page's own widget draws every method beside the layout.
                $names[(int) $row['page_id']] = array((string) $row['page_name'], $now['widget'] !== null);
            }
        }
    }

    $drawn = pg_layout_drawn_pages(array_keys($names));
    $pages = array('drawn' => array(), 'left_out' => array());

    foreach ($names as $page_id => $page) {
        $draws = $page[1] || (($drawn[$page_id]['drawn'] ?? '') !== 'file')
            || pg_layout_draws_payment_method((string) file_get_contents(LAYOUT_DIRECTORY_PATH . '/' . pg_layout_file_name($page_id)), $method);
        $pages[$draws ? 'drawn' : 'left_out'][] = $page[0];
    }

    return $pages;
}

/**
 * What a service's page of Connections says of a payment method at checkout.
 * Pure but for lang().
 *
 * @param bool   $active    switched on on the Payment Methods card
 * @param bool   $connected the keys it needs are stored
 * @param array  $pages     pg_payment_method_pages()
 * @param string $method
 * @return string
 */
function pg_payment_method_use_line($active, $connected, $pages, $method)
{
    if (!$active) {
        return lang('It is switched off on the card, so it is not offered at checkout.');
    }

    if (!$connected) {
        return lang('It is switched on, but its keys are not complete, so nobody can pay with it at checkout.');
    }

    if (!$pages['left_out']) {
        return $pages['drawn']
            ? lang('It is offered at checkout.')
            : lang('It is switched on, but the site has no checkout page that offers it.');
    }

    $vars = array(implode(', ', $pages['left_out']), pg_payment_method_layout_variable($method));

    return $pages['drawn']
        ? lang(array('string' => 'It is offered at checkout, but not on these pages, whose own layout does not draw it: {var:1}. Draw {var:2} in their layout under Edit Layout, or press Regenerate layout there, which drops the page\'s own changes.', 'vars' => $vars))
        : lang(array('string' => 'It is switched on, but buyers do not see it: the own layout of the checkout pages does not draw it ({var:1}). Draw {var:2} in their layout under Edit Layout, or press Regenerate layout there, which drops the page\'s own changes.', 'vars' => $vars));
}
