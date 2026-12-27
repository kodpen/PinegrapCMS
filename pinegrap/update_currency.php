<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

// Sent from a kept page before the form had its token: the page is drawn
// afresh, the list on the currency in force.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_forms.php');
$again = pg_form_values_again('catalog_detail', $_POST['send_to'] ?? '', lang('One more step: choose the currency again.'));

if ($again !== '') {
    header('Location: ' . $again);
    exit();
}

validate_token_field();

// The id is kept in the session and read on every page by init.php, so an
// array here would stop every later page of this visit, not only this request.
// Only a currency the site offers and can price in is kept
// (pg_visitor_currency_choice()): with markets on, multi-currency off or a
// rate of 0, init.php does not use the pick, and its code written on the
// cart's order would name a currency the visitor was never shown.
if (is_scalar($_REQUEST['currency_id'] ?? null) && $_REQUEST['currency_id']) {
    $result = db_q("SELECT id, code, exchange_rate FROM currencies WHERE id = ?", array((int) $_REQUEST['currency_id'])) or output_error('Query failed.');
    $chosen = pg_visitor_currency_choice(mysqli_fetch_assoc($result), pg_currency_choice_shown());

    if ($chosen) {
        $_SESSION['ecommerce']['currency_id'] = $chosen['id'];
        $currency_code = (string) $chosen['code'];

        // if visitor tracking is on, update visitor record with currency code
        // (a bot, or a post without a page view first, has no visitor record)
        if ((VISITOR_TRACKING == true) && !empty($_SESSION['software']['visitor_id'])) {
            $query =
                "UPDATE visitors
                SET
                    currency_code = ?,
                    stop_timestamp = UNIX_TIMESTAMP()
                WHERE id = ?";
            $result = db_q($query, array($currency_code, (string) $_SESSION['software']['visitor_id'])) or output_error('Query failed.');
        }

        // if visitor has an order, update order with currency code
        if (!empty($_SESSION['ecommerce']['order_id'])) {
            $query = "UPDATE orders SET currency_code = ? WHERE id = ? AND status = 'incomplete'";
            $result = db_q($query, array($currency_code, (string) $_SESSION['ecommerce']['order_id'])) or output_error('Query failed.');
        }
    }
}

// Back to the page the form was on, also when no currency came with it (that
// used to leave the visitor on a blank page).
header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path(($_REQUEST['send_to'] ?? '')));
exit();
?>