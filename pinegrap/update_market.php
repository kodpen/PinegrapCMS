<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The site's country list (pg_market_country_form()) posts here: the
 * country the visitor is priced by is kept in the session, so the market
 * holding it decides the currency on every later page (init.php). An empty
 * choice is "Other countries": the base currency. Back to the page the list
 * was on.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
pg_post_body_discarded();

validate_token_field();

$country = $_POST['market_country'] ?? null;

// Only a country one of the enabled markets holds is kept as a code; any
// other value is "Other countries". A site without markets keeps nothing.
if (pg_markets_on() && is_scalar($country)) {
    $country = strtoupper(trim((string) $country));
    pg_market_choose($country, pg_market_for_country(pg_market_site_markets(), $country));
}

header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path(($_REQUEST['send_to'] ?? '')));
exit();
