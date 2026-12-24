<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

/**
 * Row and bulk actions for the variant set list.
 *
 * One entry point for enable / disable / delete, whether the operator clicked a
 * single row or ticked twenty. A per-row path and a bulk path written
 * separately is how the two end up answering differently for the same
 * user — the order cancellation screen once had exactly that: a row button
 * that silently did nothing while the bulk button worked.
 *
 * Development screen. view_product_groups.php and edit_product_group.php are
 * untouched.
 */

include('init.php');
$user = validate_user();
validate_ecommerce_access($user);

include_once('liveform.class.php');
include_once('product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_list.php');

validate_token_field();

$liveform = new liveform('view_products');

$back = PATH . SOFTWARE_DIRECTORY . '/view_products.php?mode=variant_sets';

$action = isset($_POST['action']) ? $_POST['action'] : '';

// The ids come from the browser, so every one of them is re-checked against
// "is this actually a variant set" before anything is written. Without that,
// a crafted post reaches any product group, including browse categories that
// this screen never lists. A set in the Recycle Bin is left out too, as the
// list leaves it out: from a page opened before it was binned, Enable said it
// was updated though the status helper skips it, and Delete called it the
// root product group.
$group_ids = array();

if (!empty($_POST['group_ids']) && is_array($_POST['group_ids'])) {

    foreach ($_POST['group_ids'] as $group_id) {

        $group_id = (int) $group_id;

        if (!$group_id) {
            continue;
        }

        $is_variant_set = db_value(
            "SELECT COUNT(*)
            FROM product_groups
            WHERE (product_groups.id = '$group_id') AND (product_groups.display_type = 'select')" . pg_catalog_bin_live_sql('product_groups'));

        if ($is_variant_set) {
            $group_ids[] = $group_id;
        }
    }
}

if (!$group_ids) {
    $liveform->mark_error('', lang('Please select at least one item.'));
    go($back);
}

switch ($action) {

    /* ------------------------------------------------- enable / disable */

    case 'status':

        $status = (isset($_POST['status']) && $_POST['status'] === 'enabled') ? 'enabled' : 'disabled';

        require_once(dirname(__FILE__) . '/update_product_group_status.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_off_sale.php');

        // Read for all the sets together: a product two of them list goes
        // off with the second.
        $going_off = ($status === 'disabled') ? pg_product_groups_going_off($group_ids) : array();

        foreach ($group_ids as $group_id) {
            // This helper already walks child groups and the products inside
            // them, which is exactly what a variant set needs: disabling the
            // set has to disable the variants or the catalog keeps selling
            // them.
            update_product_group_status(array('id' => $group_id, 'status' => $status));
        }

        // The verb agrees with the count, so one key per form.
        $updated_text = (count($group_ids) === 1)
            ? lang(array('string' => '{var:1} variant set was updated', 'vars' => array(1)))
            : lang(array('string' => '{var:1} variant sets were updated', 'vars' => array(count($group_ids))));

        log_activity($updated_text, $_SESSION['sessionusername']);

        $liveform->add_notice($updated_text);

        // Their products that go on being sold: one sentence for all the sets.
        $off_sale_warning = pg_product_off_sale_sentence(pg_products_switched_off_facts_named($going_off));

        if ($off_sale_warning !== '') {
            $liveform->add_warning($off_sale_warning);
        }

        break;

    /* -------------------------------------------------------- deleting */

    case 'delete':

        $deleted_sets     = 0;
        $deleted_products = 0;
        $kept_products    = 0;
        $refused          = 0;
        $deleted_ids      = array();

        // To the Recycle Bin when the catalogue has one, set and variants
        // together, so a set deleted by mistake comes back whole from the
        // Catalog Manager. Emptying the bin is what deletes them for good.
        $binning = pg_catalog_bin_ready();

        foreach ($group_ids as $group_id) {

            $result = $binning
                ? pg_pb_bin_variant_set($group_id, $user['id'])
                : pg_pb_delete_variant_set($group_id, TRUE);

            if ($result['group']) {
                $deleted_sets++;
                $deleted_products += $result['products'];
                $kept_products += $result['kept'];
                $deleted_ids = array_merge($deleted_ids, $result['product_ids']);
                log_activity(
                    $binning
                        ? lang(array('string' => 'The product group, {var:1}, was moved to the Recycle Bin.', 'vars' => $result['name']))
                        : lang(array('string' => 'product group ({var:1}) was deleted', 'vars' => array($result['name']))),
                    $_SESSION['sessionusername']);
            } else {
                $refused++;
            }
        }

        // Silence here would read as "it worked": a product left because it
        // is in a bundle and a refused selection are both told.
        $messages = pg_variant_set_delete_messages($binning, $deleted_sets, $deleted_products, $kept_products, $refused);

        if ($messages['notice'] !== '') {
            $liveform->add_notice($messages['notice']);
        }

        foreach ($messages['errors'] as $field => $message) {
            $liveform->mark_error($field, $message);
        }

        // The subscriptions that go on renewing the deleted products.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_off_sale.php');
        $off_sale_warning = pg_product_off_sale_sentence(pg_product_off_sale_facts_named($deleted_ids));

        if ($off_sale_warning !== '') {
            $liveform->add_warning($off_sale_warning);
        }

        break;

    default:
        $liveform->mark_error('', lang('Page not found.'));
}

go($back);
