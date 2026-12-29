<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Where a payment service's own page (PayPal, Pay with iyzico) sends the
 * shopper of an application's checkout: the service is asked what became of
 * the payment, and the shopper goes on to the application. The address was
 * signed when the payment was started (includes/fn/storefront_payment.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// No session: the signature is the credential, and whoever is signed in to
// the site in the same browser has no part in the order. $_SESSION stays an
// array, so the shared code that looks into it finds nothing.
define('PG_NO_SESSION', true);

$_SESSION = array();

ob_start();

include('init.php');
pg_guest_page_language();

require_once(PG_FUNCTIONS_DIR . '/includes/fn/storefront_payment.php');

pg_storefront_payment_return_receive();
