<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The button of "It is in no product group" (includes/fn/product_shown_in.php):
 * files the product in the shop's top group and opens its screen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
validate_ecommerce_access($user);

validate_token_field();

require_once(PG_FUNCTIONS_DIR . '/includes/explorer/catalog_pages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_group_changes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_shown_in.php');

$id = is_scalar($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;
$result = pg_product_add_to_top_group($id, (int) $user['id']);

if ($result['status'] === 'missing') {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

include_once('liveform.class.php');
$liveform = new liveform('edit_product');

if ($result['status'] === 'added') {
    $name = (string) db_value("SELECT name FROM products WHERE id = '" . $id . "'");

    log_activity(
        lang(array('string' => 'product ({var:1}) was added to product group ({var:2})', 'vars' => array($name, $result['group']['name']))),
        $_SESSION['sessionusername']);

    $liveform->add_notice(lang(array('string' => 'The product was added to "{var:1}".', 'vars' => array(h($result['group']['name'])))));
} elseif ($result['status'] === 'in_group') {
    $liveform->add_notice(lang('This product is already in a product group.'));
}

go(PATH . SOFTWARE_DIRECTORY . '/edit_product.php?id=' . $id);
