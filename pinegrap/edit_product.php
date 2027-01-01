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

/**
 * Edit one product.
 *
 * The same screen as add_product.php, drawn from stored values instead of
 * blank ones — pg_pb_render_product_screen() is the screen, and this file owns
 * the edit half: load the product, and write it back.
 *
 * One product, never a set. A product can belong to several groups and can be
 * a variant of one while being a plain member of another, so it has to be
 * editable in its own right; and the attribute matrix is deliberately absent,
 * because a screen that edits one variant and can also add variants lets the
 * operator create a variant of a variant. Variant sets are edited on
 * edit_product_group.php; product editing and set editing are deliberately
 * separate screens.
 *
 * Replaces the screen of the same name; every column the old one wrote is
 * written here, which was checked column by column rather than by eye.
 */

include('init.php');
$user = validate_user();
validate_ecommerce_access($user);

include_once('liveform.class.php');
include_once('product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_off_sale.php');

$liveform = new liveform('edit_product');


/* ------------------------------------------------------------------ *
 * Which product
 * ------------------------------------------------------------------ */

// An id sent as a list is no product: (int) read it as product 1.
$product_id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;
$product    = pg_pb_load_product($product_id);

// Where to land after saving or deleting: the screen that opened this one when
// it said so, the product list otherwise. Read before the POST branch so that
// both halves of the file agree, and re-read from the posted value because a
// save is a fresh request with no query string on it.
$send_to = pg_send_to_url(PATH . SOFTWARE_DIRECTORY . '/view_products.php');

// Whether that is the product list. Only then is the save's notice queued for
// it: a notice parked for a screen the save does not land on waits in the
// session and turns up on some later visit, long after the save it was about.
// A site page that opened this editor inline draws no panel notices at all.
$send_to_list = (basename((string) parse_url($send_to, PHP_URL_PATH)) === 'view_products.php');

if (!$product) {
    output_error(
        lang('Page not found.')
        . ' <a href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_products.php">' . lang('All Products') . '</a>',
        404);
}

// A product in the Recycle Bin is no longer on any list, but its address
// still opens it. It is shown so the operator can see what is in the bin, and
// is not written: saving would switch it back on while it is in the bin (the
// bin keeps it off), and deleting it again would only restart its countdown.
// Restoring it in the Catalog Manager is the way back to editing it.
$product_binned = pg_catalog_product_binned($product_id);

// Opening the product reads its bell rows for the person who opened it.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
pg_notification_record_opened('product_id', $product_id, $user);


/* ------------------------------------------------------------------ *
 * Save
 * ------------------------------------------------------------------ */

if ($_POST) {

    validate_token_field();

    // A field posted as a list where the form draws one value (name[]=x)
    // stopped the save in trim() or escape() with an error page. The save is
    // refused before anything is written; pg_pb_list_fields() names the
    // fields the form draws as lists.
    $product_lists = pg_request_unexpected_lists($_POST, pg_pb_list_fields());

    if ($product_lists) {
        $liveform->add_error(lang(array('string' => 'Sorry, the value you entered for {var:1} is not valid.', 'vars' => h(implode(', ', $product_lists)))));
        go(PATH . SOFTWARE_DIRECTORY . '/edit_product.php?id=' . $product_id . '&send_to=' . urlencode($send_to));
    }

    if ($product_binned) {
        go(PATH . SOFTWARE_DIRECTORY . '/edit_product.php?id=' . $product_id . '&send_to=' . urlencode($send_to));
    }

    // "Send to Merchant Center" (includes/fn/merchant_center_push.php): only
    // queued, sent by api_sync_job.php within minutes; nothing else is saved.
    if (!empty($_POST['merchant_push'])) {
        if (pg_merchant_product_push($product_id)) {
            $liveform->add_notice(lang('Queued: the price and stock are sent to Merchant Center within a few minutes.'));
        } else {
            $liveform->add_warning(lang('This product is not sent to Merchant Center.'));
        }

        go(PATH . SOFTWARE_DIRECTORY . '/edit_product.php?id=' . $product_id);
    }

    // Delete first: the rest of this block writes the product, and doing that
    // on the way to deleting it is work nobody sees and one more chance to
    // fail halfway.
    if (isset($_POST['submit_delete']) && (($_POST['submit_delete'] ?? '') === 'Delete')) {

        $deleted_name = $product['name'];

        if (pg_bundle_is_component($product_id)) {
            $liveform->mark_error('', lang('This product is part of a bundle. Take it out of the bundle before deleting it.'));
            go(PATH . SOFTWARE_DIRECTORY . '/edit_product.php?id=' . $product_id);
        }

        $audit_before = pg_audit_fetch('products', $product_id);

        // The subscriptions that go on renewing it without the product on any
        // list; read before the permanent delete too.
        $off_sale_warning = pg_product_off_sale_sentence(pg_product_off_sale_facts(array($product_id)));

        // To the Recycle Bin, as the Catalog Manager deletes: a product deleted
        // by mistake has to be one restore away, not a database backup away.
        // Emptying the bin is what runs the permanent delete below.
        if (pg_catalog_bin_ready()) {

            pg_catalog_bin_product($product_id, $user['id']);

            pg_audit_record('recycle', 'products', $product_id, $audit_before);

            $deleted_message = array('string' => 'The product, {var:1}, was moved to the Recycle Bin.', 'vars' => array($deleted_name));

        } else {

            pg_pb_delete_product($product_id);

            $deleted_message = array('string' => 'product ({var:1}) was deleted', 'vars' => array($deleted_name));
        }

        // The activity log is plain text; only the notice is HTML.
        log_activity(lang($deleted_message), $_SESSION['sessionusername']);

        if ($send_to_list) {
            $liveform_target = new liveform('view_products');
            $liveform_target->add_notice(lang(array('string' => $deleted_message['string'], 'vars' => array(h($deleted_name)))));
        }

        // The product's own screen is gone, so a delete that would land where
        // no warning is drawn lands on the product list. The Catalog Manager
        // draws its own.
        if ($off_sale_warning !== '') {
            $warning_form = pg_redirect_notice_form($send_to);

            if (!in_array($warning_form, array('view_products', 'view_product_groups'), true)) {
                $warning_form = 'view_products';
                $send_to = PATH . SOFTWARE_DIRECTORY . '/view_products.php?mode=products';
            }

            $liveform_warning = new liveform($warning_form);
            $liveform_warning->add_warning($off_sale_warning);

            if (!$send_to_list) {
                $liveform_warning->add_notice(lang(array('string' => $deleted_message['string'], 'vars' => array(h($deleted_name)))));
            }
        }

        go($send_to);
    }

    // Groups and pictures nobody changed on this screen stay as they are
    // stored now, before the checks below read the groups.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures_write.php');
    $_POST = pg_pb_keep_unmoved_links(
        $_POST,
        pg_pb_product_group_ids($product_id),
        pg_pb_selected_images(pg_product_images_stored($product_id)),
        (array) db_values("SELECT zone_id FROM products_zones_xref WHERE product_id = '" . (int) $product_id . "'"));

    // Contact group access for contributors, and the two e-mail addresses.
    // Kept in product_builder.php so the create screen runs the same ones.
    pg_pb_validate_product_post($user, $product_id);

    $name = isset($_POST['name']) ? trim($_POST['name']) : '';

    if ($name === '') {
        $liveform->mark_error('name', lang(array('string' => '{var:1} is required', 'vars' => lang('Product ID / SKU'))));
        go(PATH . SOFTWARE_DIRECTORY . '/edit_product.php?id=' . $product_id . '&send_to=' . urlencode($send_to));
    }

    $audit_before = pg_audit_fetch('products', $product_id);

    $groups_before = pg_pb_product_group_ids($product_id);

    $on_sale_before = pg_products_on_sale_among(array($product_id));
    $gifts_before = pg_product_gifts_of($product_id);

    $result = pg_pb_update_product($product_id);

    // A variant set joined through the group box gives the product its form.
    pg_variant_set_form_joined_groups($product_id, $groups_before);

    pg_audit_record('update', 'products', $product_id, $audit_before);

    // Translate on save: the product's new texts go to the engine.
    if (function_exists('pg_tr_owner_auto_saved')) {
        pg_tr_owner_auto_saved('product', $product_id, (int) $user['id']);
    }

    log_activity(
        lang(array('string' => 'product ({var:1}) was updated', 'vars' => array($result['name']))),
        $_SESSION['sessionusername']);

    $notice = pg_product_saved_notice($product_id);

    // Checkout moved the stock while the screen was open: everything else was
    // saved, the typed count was not (pg_pb_update_product()).
    $stock_warning = ($result['stock_kept'] !== NULL)
        ? lang(array('string' => 'The stock of this product changed while the screen was open: it is now {var:1}; the count you typed was not saved.', 'vars' => array((int) $result['stock_kept'])))
        : '';

    // Tracking switched off: what a location closed to sale held.
    $stock_warning = trim($stock_warning . ' ' . h(pg_stock_closed_forgotten_text()));

    // Ticks an attribute no longer takes.
    $stock_warning = trim($stock_warning . ' ' . h($result['several_note']));

    // Contents of the bundle the database refused.
    $stock_warning = trim($stock_warning . ' ' . (($result['bundle_refused'] === '') ? '' : h(lang($result['bundle_refused']))));

    // Units that went to orders that already waited: the count now shown is
    // lower than the one typed.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');
    $waiting_notice = h(implode(' ', pg_stock_waiting_texts()));

    // Waiting order lines that took the pre-order's new day.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder_day_move.php');
    $waiting_notice = trim($waiting_notice . ' ' . h(pg_preorder_day_written()));

    // Switched off with this save: where the product goes on being sold.
    $off_sale_warning = pg_product_switched_off_sentence($on_sale_before);

    // Gives its buyer something since this save: the bundles that hold it
    // sell on without it.
    $off_sale_warning = trim($off_sale_warning . ' ' . pg_bundle_part_note($product_id, $gifts_before));

    // Back to the list, the same place the create screen ends, unless the
    // operator asked to stay — editing a photo and a price in one sitting is
    // two visits otherwise. The notice goes with the operator either way.
    // A kept stock count, or a product switched off that is still sold
    // elsewhere, stays on the screen too when the save would land where no
    // panel notice is drawn: the operator has to see it.
    if (!empty($_POST['submit_save_and_stay']) || ((($stock_warning !== '') || ($waiting_notice !== '') || ($off_sale_warning !== '')) && !$send_to_list)) {
        $liveform->add_notice($notice);
        if ($waiting_notice !== '') {
            $liveform->add_notice($waiting_notice);
        }
        if ($stock_warning !== '') {
            $liveform->add_warning($stock_warning);
        }
        if ($off_sale_warning !== '') {
            $liveform->add_warning($off_sale_warning);
        }
        go(PATH . SOFTWARE_DIRECTORY . '/edit_product.php?id=' . $product_id . '&send_to=' . urlencode($send_to));
    }

    if ($send_to_list) {
        $liveform_target = new liveform('view_products');
        $liveform_target->add_notice($notice);
        if ($waiting_notice !== '') {
            $liveform_target->add_notice($waiting_notice);
        }
        if ($stock_warning !== '') {
            $liveform_target->add_warning($stock_warning);
        }
        if ($off_sale_warning !== '') {
            $liveform_target->add_warning($off_sale_warning);
        }

        $picture_warning = pg_product_no_picture_warning(array($product_id));

        if ($picture_warning !== '') {
            $liveform_target->add_warning($picture_warning);
        }
    }

    go($send_to);
}


/* ------------------------------------------------------------------ *
 * Form
 * ------------------------------------------------------------------ */

// The record this screen shows, named to the top bar's "Ask the assistant".
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
pg_assistant_panel_subject('product', $product_id);

// On sale without a picture of its own: said above the form each time the
// screen opens, with a way down to the Pictures card. The screen drops its
// messages once it is drawn. A product in the Recycle Bin is not on sale.
$picture_warning = $product_binned ? '' : pg_product_no_picture_warning(array($product_id), true);

if ($picture_warning !== '') {
    $liveform->add_warning($picture_warning);
}

// Closed to a visitor who is not signed in: which page keeps it closed.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');
$reach_notice = $product_binned ? '' : pg_catalog_reach_notice('product', $product_id, $user);

if ($reach_notice !== '') {
    $liveform->add_warning($reach_notice);
}

pg_pb_render_product_screen($product, array(
    'mode'       => 'edit',
    'product_id' => $product_id,
    'recycled'   => $product_binned,
));
