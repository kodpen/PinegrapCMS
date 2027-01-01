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
$user = validate_user();
validate_ecommerce_access($user);

// Stop early when the screen is opened without an existing record (stale
// link, hand-typed URL, row deleted meanwhile): a "not found" screen instead
// of a half-empty form and PHP notices from the unchecked row below. The
// gate reads the id the handlers act on ($_POST on a submit, $_GET on the
// form), never $_REQUEST, which a cookie of the same name can feed.
$requested_product_attribute_id = $_POST ? ($_POST['id'] ?? '') : ($_GET['id'] ?? '');
$id = is_scalar($requested_product_attribute_id) ? (int) $requested_product_attribute_id : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM product_attributes WHERE id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_attribute_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_kinds_write.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');
$liveform = new liveform('edit_product_attribute');

$product_attribute = db_item(
    "SELECT
        name,
        label
    FROM product_attributes
    WHERE id = '" . $id . "'");

$stored_options = db_items(
    "SELECT
        id,
        label,
        no_value" . (pg_product_attribute_kinds_ready() ? ", color, color2, image_name" : "") . (pg_product_attribute_meaning_value_ready() ? ", meaning_value" : "") . "
    FROM product_attribute_options
    WHERE product_attribute_id = '" . $id . "'
    ORDER BY sort_order");

$now = array('name' => (string) $product_attribute['name'], 'label' => (string) $product_attribute['label']);

// If the form has not just been submitted, then output form.
if (!$_POST) {
    // If the form has not been submitted yet, then pre-populate fields with data.
    if ($liveform->field_in_session('id') == false) {
        $liveform->assign_field_value('name', $product_attribute['name']);
        $liveform->assign_field_value('label', $product_attribute['label']);
        $liveform->assign_field_value('options', encode_json($stored_options));
    }

    // Products and product groups using the attribute: the Summary and the
    // Delete confirmation read the same counts.
    $usage = pg_product_attribute_form_delete_counts($id);

    // The mark as stored and, while it is off, the variant sets that would
    // lose the attribute's selector with it.
    $several_on = in_array($id, pg_product_attribute_marked_ids(), true);
    $several_losing = (pg_product_attribute_several_ready() && (pg_product_attribute_setting($id)['role'] === PG_ATTRIBUTE_ROLE_CHOICE)) ? pg_product_attribute_several_sets($id, 'db_items', false) : array();

    echo
    pg_page_shell([
        'title'=> lang('Edit Product Attribute'),
        'extra classes'=>'products pg-measure-edit',
        'icon'=>'store',
        'heading'=>lang('Edit Product Attribute'),
        'heading_description' => lang('Update the name, label, and options for this product attribute.'),
        'cancel'=>array('enable'=>'true','url'=>'view_product_attributes.php')
    ,
            'breadcrumb' => array(array('label' => lang('All Product Attributes'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_product_attributes.php'), array('label' => lang('Edit Product Attribute'))),
        ]) . '
<main id="content" class="container-fluid">
            <div class="row">
            <div class="col-12">
                ' . $liveform->output_errors() . '
                ' . $liveform->get_warnings() . '
                ' . $liveform->output_notices() . '
                
                <form  method="post" class="product_attribute_form"' . pg_record_form_attributes('product_attribute', $id, (bool) $liveform->check_form_errors()) . '>
                    ' . get_token_field() . pg_form_opened_fields($now, array(), $liveform->get_field_value('opened_values')) . '
                    <input type="hidden" name="options_was" value="' . h(($liveform->get_field_value('options_was') != '') ? $liveform->get_field_value('options_was') : encode_json($stored_options)) . '" autocomplete="off">
                    ' . $liveform->output_field(array('type' => 'hidden', 'name' => 'id', 'value' => $id)) . '
                    ' . pg_product_attribute_form_layout(
                        pg_product_attribute_form_cards($liveform, $usage, pg_product_attribute_form_option_products($id), $several_on, $several_losing, $id),
                        '
                                        ' . pg_save_bar_return_button() . '
                                        <button type="submit" name="submit_delete" value="Delete" formnovalidate class="btn my-1  btn-solid theme-danger " data-confirm-content="' . h(implode(' ', array_map('lang', pg_product_attribute_form_delete_confirm(...$usage)))) . '"><span class="material-icons me-3">delete</span><span class="pg-btn-label" >' . lang(array('string'=>'Delete') ) . '</span></button>
                                        <button type="submit" id="submit_save" name="submit_save" value="Create" class="btn my-1  btn-solid theme-success "><span class="material-icons me-3">save</span><span class="pg-btn-label">' . lang(array('string'=>'Save') ) . '</span></button>') . '
                </form>
            </div>
        </div>
    
</main>' . (pg_product_attribute_kinds_ready() ? pg_picker_script() : '') .
        output_footer();
    
    $liveform->remove_form();

// Otherwise the form has been submitted, so process it.
} else {
    validate_token_field();

    // The form draws no list: a field posted as one is refused before it
    // reaches the session.
    pg_request_refuse_lists($liveform, 'edit_product_attribute.php?id=' . $id);
    
    // Name, label and options as they are stored now where nobody changed
    // them here: an option added meanwhile is not taken off its products.
    $_REQUEST = pg_form_opened_post($_POST, $now) + array_diff_key($_REQUEST, $_POST);
    $_REQUEST['options'] = pg_product_attribute_form_options_kept($_POST['options'] ?? '', $_POST['options_was'] ?? null, $stored_options);
    $_REQUEST['options_was'] = encode_json($stored_options);
    $liveform->add_fields_to_session();
    
    // If the user selected to delete this product attribute, then delete it.
    if ($liveform->get_field_value('submit_delete') == 'Delete') {
        $audit_before = pg_audit_attribute($id);
        db("DELETE FROM product_attributes WHERE id = '" . $id . "'");
        db("DELETE FROM product_attribute_options WHERE product_attribute_id = '" . $id . "'");
        db("DELETE FROM products_attributes_xref WHERE attribute_id = '" . $id . "'");
        db("DELETE FROM product_groups_attributes_xref WHERE attribute_id = '" . $id . "'");
        
        pg_audit_attribute_record('delete', (int) $id, $audit_before);
        log_activity(lang(array('string' => '{var:1} ({var:2}) was deleted', 'vars' => array(lang('product attribute'), $product_attribute['name']))), $_SESSION['sessionusername']);
        
        $liveform_view_product_attributes = new liveform('view_product_attributes');
        $liveform_view_product_attributes->add_notice(lang('The product attribute has been deleted.'));

        $liveform->remove_form();

        go(PATH . SOFTWARE_DIRECTORY . '/view_product_attributes.php');
        
    // The button beside the refusal of leaving "A way to look at the
    // product": the products lose their pictures by the attribute, and the
    // form comes back as it was filled in.
    } elseif ((string) $liveform->get_field_value('submit_take_pictures') === '1') {
        $pictured = pg_product_attribute_kinds_ready() ? pg_product_attribute_pictured_products($id) : 0;
        $problem = ($pictured > 0) ? pg_product_attribute_pictures_take_off($id) : null;

        if ($problem !== null) {
            $liveform->mark_error('role', h($problem['text']));
        } elseif ($pictured > 0) {
            log_activity(lang(array('string' => 'the pictures of the {var:1} ({var:2}) were taken off {var:3} product(s)', 'vars' => array(lang('product attribute'), $product_attribute['name'], $pictured))), $_SESSION['sessionusername']);
            $liveform->add_notice(h(lang(array('string' => 'The pictures were taken off {var:1} product(s). Save the attribute to change what it is for.', 'vars' => array($pictured)))));
        }

        go($_SERVER['PHP_SELF'] . '?id=' . $id);

    // Otherwise the user selected to save the product attribute, so save it.
    } else {
        $liveform->validate_required_field('name', lang('Name is required.'));

        $options = pg_product_attribute_form_check($liveform, (string) $id);
        
        // If there is an error, forward user back to previous screen.
        if ($liveform->check_form_errors() == true) {
            go($_SERVER['PHP_SELF'] . '?id=' . $id);
        }

        $audit_before = pg_audit_attribute($id);

        // The settings first: refused here (another person saved meanwhile),
        // nothing else is written. The lock is held until the options are.
        $settings = pg_product_attribute_form_settings_posted($liveform);
        $options = pg_product_attribute_form_final_options($options, $stored_options);
        $attribute_locked = pg_product_attribute_several_ready() && pg_product_attribute_several_lock();

        // The settings and the options are kept whole or not at all: a
        // refused option must not cost the products the one it replaces.
        $refused_before = pg_db_refused();
        db_q("START TRANSACTION");
        $attribute_problem = (!$attribute_locked && pg_product_attribute_several_ready())
            ? array('field' => '', 'text' => lang('Another change to the attributes of the shop is being saved. Please try again in a moment.'))
            : pg_product_attribute_settings_write($id, $settings, $options);

        if ($attribute_problem !== null) {
            db_q("ROLLBACK");

            if ($attribute_locked) {
                pg_product_attribute_several_unlock();
            }

            $liveform->mark_error(pg_product_attribute_form_problem_field($attribute_problem, $settings, pg_product_attribute_setting($id)), h($attribute_problem['text']));
            go($_SERVER['PHP_SELF'] . '?id=' . $id);
        }

        $attribute_kind = pg_product_attribute_setting($id)['kind'];
        
        db(
            "UPDATE product_attributes
            SET
                name = '" . escape($liveform->get_field_value('name')) . "',
                label = '" . escape($liveform->get_field_value('label')) . "',
                last_modified_user_id = '" . USER_ID . "',
                last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE id = '" . $id . "'");

        // Update the options of this attribute and add the new ones. An id
        // that is not one of this attribute's options is added as a new
        // option, so a posted id never reaches another attribute's option.
        $attribute_id = $id;
        $existing_ids = array();

        foreach ($stored_options as $stored_option) {
            $existing_ids[(int) $stored_option['id']] = true;
        }

        $sort_order = 0;
        $kept_ids = array();

        foreach ($options as $option) {
            $sort_order++;

            if ($option['id'] && isset($existing_ids[$option['id']])) {
                db_q(
                    "UPDATE product_attribute_options
                    SET
                        label = ?,
                        no_value = ?,
                        sort_order = ?
                    WHERE (id = ?) AND (product_attribute_id = ?)",
                    array($option['label'], $option['no_value'], $sort_order, $option['id'], $attribute_id));

                $kept_ids[] = (int) $option['id'];

            } else {
                db_q(
                    "INSERT INTO product_attribute_options (
                        product_attribute_id,
                        label,
                        no_value,
                        sort_order)
                    VALUES (?, ?, ?, ?)",
                    array($attribute_id, $option['label'], $option['no_value'], $sort_order));

                $kept_ids[] = (int) mysqli_insert_id(db::$con);
            }

            pg_product_attribute_option_fields_write(end($kept_ids), $option, $attribute_kind);
        }

        // Remove the options that were taken off: their product links go, and
        // a product group that preselected one preselects none instead of an
        // option that is gone (as the external API does).
        $removed_ids = array();

        foreach (array_keys($existing_ids) as $existing_id) {
            if (!in_array($existing_id, $kept_ids, true)) {
                $removed_ids[] = (int) $existing_id;
            }
        }

        if ($removed_ids) {
            $in = implode(',', $removed_ids);

            db_q("DELETE FROM product_attribute_options WHERE (id IN (" . $in . ")) AND (product_attribute_id = ?)", array($attribute_id));
            db("DELETE FROM products_attributes_xref WHERE option_id IN (" . $in . ")");
            db_q("UPDATE product_groups_attributes_xref SET default_option_id = 0 WHERE (attribute_id = ?) AND (default_option_id IN (" . $in . "))", array($attribute_id));
        }

        $attribute_saved = (pg_db_refused() === $refused_before) && db_q("COMMIT");

        if (!$attribute_saved) {
            db_q("ROLLBACK");
        }

        if ($attribute_locked) {
            pg_product_attribute_several_unlock();
        }

        if (!$attribute_saved) {
            $liveform->mark_error('_error', h(lang('The product attribute could not be saved; nothing was changed. Please try again.')));
            go($_SERVER['PHP_SELF'] . '?id=' . $id);
        }

        // The log names the attribute by its new name, with the old one when
        // the name changed, so a search for either finds the change.
        $old_name = (string) $product_attribute['name'];
        $new_name = (string) $liveform->get_field_value('name');
        $log_name = ($old_name === $new_name) ? $new_name : $old_name . ' → ' . $new_name;

        pg_audit_attribute_record('update', (int) $id, $audit_before);
        log_activity(lang(array('string' => '{var:1} ({var:2}) was modified', 'vars' => array(lang('product attribute'), $log_name))), $_SESSION['sessionusername']);
        
        $liveform_view_product_attributes = new liveform('view_product_attributes');
        $liveform_view_product_attributes->add_notice(lang('The product attribute has been saved.'));

        $liveform->remove_form();

        go(PATH . SOFTWARE_DIRECTORY . '/view_product_attributes.php');
    }
}
?>