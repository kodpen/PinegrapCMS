<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Where a bank sends back the shopper of an order an application places over
 * the storefront API:
 *
 *   GET payment_return.php?to=<signed>&payment_intent=<id>
 *
 * The signed part names the order and the application's own page. The payment
 * service is asked how the payment went, the order is completed, and the
 * shopper goes on while its host is on the application's list; without a page to
 * go to they see the order's number here
 * (includes/fn/api_order_payment.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// No session: the signature is the credential, and whoever is signed in to
// this browser must not decide whose order is completed. $_SESSION stays an
// array so the shared code that looks into it finds nothing rather than
// warning.
define('PG_NO_SESSION', true);

$_SESSION = array();

// Opens the API's list of return addresses.
define('PG_API_PANEL', true);

include('init.php');
pg_guest_page_language();
require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_order_payment.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/return_hosts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_lookup.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_page.php');

header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$says = pg_api_payment_return_read($_GET['to'] ?? '', pg_encryption_key_own());

if ($says !== null) {
    pg_api_payment_return($says, $_GET);

    $address = pg_api_payment_return_address($says);

    if ($address !== '') {
        header('Location: ' . $address, true, 303);
        exit();
    }
} else {
    http_response_code(404);
}

header('Content-Type: text/html; charset=utf-8');

echo pg_api_payment_return_page(
    ($says !== null) ? (db_item("SELECT status, order_number FROM orders WHERE id = '" . $says['order'] . "'") ?: null) : null,
    pg_shipment_lookup_home(defined('TITLE') ? TITLE : '', HOSTNAME_SETTING, PATH, defined('LANGUAGE_PATH') ? LANGUAGE_PATH : ''));
