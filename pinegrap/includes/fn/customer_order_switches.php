<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a customer may do with an order from their account: ask for a return,
 * cancel it. Two switches of Site Settings, E-Commerce, each a config_text row
 * ('1' on, '0' switched off, no row: off, as the shop has never chosen).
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
 * "Customers can ask for a return from their account". The switch alone:
 * whether the site can take a request is pg_returns_customer_enabled().
 *
 * @return bool
 */
function pg_customer_returns_on()
{
    return pg_config_text('customer_returns') === '1';
}

/**
 * "Customers can cancel an order that has not shipped". Staff cancel either
 * way.
 *
 * @return bool
 */
function pg_customer_cancel_on()
{
    return pg_config_text('customer_order_cancel') === '1';
}
