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
 * Create a product — v2.
 *
 * One screen for both shapes a product can take. The attribute picker decides
 * which one: pick options that produce more than one combination and the save
 * writes a product group (display_type 'select') plus one product per
 * combination; pick one or none and it writes a single product with no group.
 *
 * The decision itself lives in pg_pb_mode() / pg_pb_save_new_product()
 * (product_builder.php) so this screen and edit_product.php cannot disagree
 * about it.
 *
 * Replaces the screen of the same name. The old one is
 * untouched and remain the reference for correct behaviour.
 */

include('init.php');
$user = validate_user();
validate_ecommerce_access($user);

include_once('liveform.class.php');
include_once('product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');

$liveform = new liveform('add_product');

if ($_POST) {

    validate_token_field();

    // A field posted as a list where the form draws one value (name[]=x)
    // stopped the save in trim() or escape() with an error page. Nothing is
    // created; pg_pb_list_fields() names the fields the form draws as lists.
    $product_lists = pg_request_unexpected_lists($_POST, pg_pb_list_fields());

    if ($product_lists) {
        output_error(
            lang(array('string' => 'Sorry, the value you entered for {var:1} is not valid.', 'vars' => h(implode(', ', $product_lists)))) .
            ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    // Deliberately output_error + "go back" rather than a liveform redirect:
    // this form is long, and a redirect would throw away everything typed. The
    // browser's back button keeps it. Same choice the previous screen made.
    if (trim((string) ($_POST['name'] ?? '')) === '') {
        output_error(
            lang(array('string' => '{var:1} is required', 'vars' => array(lang('Product ID / SKU')))) .
            '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    // Same three checks the previous screen made. The contact group one matters
    // most: the select only offers groups this user can reach, but the posted
    // value is not bound by what the select offered.
    if (!empty($_POST['contact_group_id'])
        && (validate_contact_group_access($user, $_POST['contact_group_id']) == FALSE)) {
        log_activity(
            lang('access denied because user does not have access to contact group that user selected for product'),
            $_SESSION['sessionusername']);
        output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    pg_pb_validate_product_post($user);


    $result = pg_pb_save_new_product();

    // A single product created into a variant set gets the set's form.
    if ($result['mode'] === 'single') {
        pg_variant_set_form_joined_groups($result['product_ids'][0], array());
    }

    foreach ($result['product_ids'] as $audit_product_id) {
        pg_audit_record('create', 'products', (int) $audit_product_id);
    }

    pg_product_announce_created($result['product_ids']);

    // Translate on save: the new products' and set's texts go to the engine.
    if (function_exists('pg_tr_owner_auto_saved')) {
        foreach ($result['product_ids'] as $tr_product_id) {
            pg_tr_owner_auto_saved('product', (int) $tr_product_id, (int) $user['id']);
        }

        if (!empty($result['group_id'])) {
            pg_tr_owner_auto_saved('product_group', (int) $result['group_id'], (int) $user['id']);
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/new_item_lists.php');

    // Said on whichever screen the save lands on, beside its notice: with
    // the pictures, what the shop's lists do with the new product or set.
    $picture_warning = trim(pg_product_no_picture_warning($result['product_ids']) . ' ' . h($result['several_note']));
    $picture_warning = implode('<br>', array_filter(array($picture_warning, h(($result['mode'] === 'group')
        ? pg_new_item_text(0, (int) $result['group_id'])
        : pg_new_item_text((int) $result['product_ids'][0]))), 'strlen'));

    // A product form is drawn on the field editor, which needs the row to exist
    // first. When the operator asked for one, the save lands there instead of on
    // a list screen — same trip the previous screen made, extended to a set.
    //
    // Group mode goes to the set's template: one form, copied to every variant.
    // Single mode goes to the product's own fields, exactly as before.
    //
    // Every notice below is queued for the screen the save lands on; queued for
    // any other it would wait in the session and turn up on some later visit.
    if (!empty($result['form'])) {

        $liveform->remove_form();

        $liveform_target = new liveform('view_fields');

        if ($result['mode'] === 'group') {
            log_activity(
                lang(array(
                    'string' => '{var:1} variant product{suffix:1} were created in group ({var:2})',
                    'vars'   => array(count($result['product_ids']), $result['name']),
                    'suffix' => count($result['product_ids']) == 1 ? '' : 's')),
                $_SESSION['sessionusername']);

            $liveform_target->add_notice(
                lang(array(
                    'string' => '{var:1} variant product{suffix:1} were created.',
                    'vars'   => array(count($result['product_ids'])),
                    'suffix' => count($result['product_ids']) == 1 ? '' : 's')));

            if ($picture_warning !== '') {
                $liveform_target->add_warning($picture_warning);
            }

            go(PATH . SOFTWARE_DIRECTORY . '/view_fields.php?product_group_id=' . (int) $result['group_id']);
        }

        log_activity(
            lang(array('string' => 'product ({var:1}) was created', 'vars' => array($result['name']))),
            $_SESSION['sessionusername']);

        $liveform_target->add_notice(pg_product_saved_notice((int) $result['product_ids'][0]));

        if ($picture_warning !== '') {
            $liveform_target->add_warning($picture_warning);
        }

        go(PATH . SOFTWARE_DIRECTORY . '/view_fields.php?product_id=' . (int) $result['product_ids'][0]);
    }

    if ($result['mode'] === 'group') {
        log_activity(
            lang(array(
                'string' => '{var:1} variant product{suffix:1} were created in group ({var:2})',
                'vars'   => array(count($result['product_ids']), $result['name']),
                'suffix' => count($result['product_ids']) == 1 ? '' : 's')),
            $_SESSION['sessionusername']);
    } else {
        log_activity(
            lang(array('string' => 'product ({var:1}) was created', 'vars' => array($result['name']))),
            $_SESSION['sessionusername']);
    }

    $liveform->remove_form();

    // Group mode lands on the set that was just created, so the operator can
    // check the variants together. Single mode lands on the product list, the
    // same place the previous screen ended.
    if ($result['mode'] === 'group') {
        $liveform_target = new liveform('edit_product_group');
        $liveform_target->add_notice(
            lang(array(
                'string' => '{var:1} variant product{suffix:1} were created.',
                'vars'   => array(count($result['product_ids'])),
                'suffix' => count($result['product_ids']) == 1 ? '' : 's')));

        if ($picture_warning !== '') {
            $liveform_target->add_warning($picture_warning);
        }

        go(PATH . SOFTWARE_DIRECTORY . '/edit_product_group.php?id=' . (int) $result['group_id']);
    }

    $liveform_target = new liveform('view_products');
    $liveform_target->add_notice(pg_product_saved_notice((int) $result['product_ids'][0]));

    if ($picture_warning !== '') {
        $liveform_target->add_warning($picture_warning);
    }

    // The list keeps its Variant Sets view and its filter for the session,
    // which may not list the new product.
    go(PATH . SOFTWARE_DIRECTORY . '/view_products.php?mode=products&filter=all_products');
}


/* ------------------------------------------------------------------ *
 * Form
 * ------------------------------------------------------------------ */

// The screen itself lives in product_builder.php so that the edit screen draws
// the same one. This file owns the create half: what a new product starts as,
// and what happens when the button is pressed.
pg_pb_render_product_screen(array(), array('mode' => 'create'));
