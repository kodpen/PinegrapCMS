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

// this script is used by the catalog menu to send a visitor to a specific product group that was selected in the catalog menu
include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_answer.php');

// The page, the product group and the return address are single values; one
// sent as an array (?product_group_id[]=x) counts as not given: it ended in an
// error page.
pg_request_single_values(array('current_page_id', 'product_group_id', 'previous_url_id'));

// The catalog menu form always sends the page, the product group and the
// return address. The page is a catalog page this visitor may open, or may once
// signed up; anything else is one "not found" screen
// (includes/fn/page_answer.php).
$page = pg_page_for_visitor($_GET['current_page_id'] ?? '', 'catalog', true);

if ($page === null) {
    pg_page_not_found();
}

// The menu offers the product groups that are switched on. Another one, one
// that only pages closed to the visitor list, or none, leaves its part of the
// address empty.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');
$product_group_address_name = (string) db_value("SELECT address_name FROM product_groups WHERE (id = '" . (int) ($_GET['product_group_id'] ?? 0) . "') AND (enabled = '1')");

if (pg_catalog_group_closed((int) ($_GET['product_group_id'] ?? 0))) {
    $product_group_address_name = '';
}

// A menu on a page in another language says so (pg_lang), and the redirect
// gets that language's directory (pg_tr_redirect_hook()).
header('Location: ' . URL_SCHEME . HOSTNAME . PATH . encode_url_path($page['page_name']) . '/' . encode_url_path($product_group_address_name) . '?previous_url_id=' . urlencode($_GET['previous_url_id'] ?? ''));
exit();
?>