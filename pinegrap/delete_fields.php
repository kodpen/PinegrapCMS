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
include_once('product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/field_form.php');

$user = validate_user();

validate_token_field();

// Only a page form sets these; a product or variant-set form reads them blank
// in the activity log and the redirect below.
$page_type = '';
$page_name = '';

// if there is a page_id supplied in the query string, this is a page form
if ((isset($_POST['page_id'])) && ($_POST['page_id'] != '')) {
    validate_area_access($user, 'user');
    
    // get page info
    $query =
        "SELECT
            page_type,
            page_folder,
            page_name
        FROM page
        WHERE page_id = ?";
    $result = db_q($query, array((string) ($_POST['page_id'] ?? ''))) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);
    
    $page_type = $row['page_type'];
    $folder_id = $row['page_folder'];
    $page_name = $row['page_name'];
    
    $form_type = '';
    
    // get the form type by looking at the page type
    switch ($page_type) {
        case 'custom form':
            $form_type = 'custom';
            break;

        // Express order can have a shipping and/or billing form, so check query string for the type
        // of form that we are dealing with
        case 'express order':

            if ($_REQUEST['form_type'] == 'shipping') {
                $form_type = 'shipping';
            } else {
                $form_type = 'billing';
            }

            break;

        case 'shipping address and arrival':
            $form_type = 'shipping';
            break;

        case 'billing information':
            $form_type = 'billing';
            break;
    }

    // Fields are not deleted from a designer form (the canvas is its record)
    // or from a page that has no form. This also stops a page id that does
    // not exist.
    if ($form_type === '') {
        pg_form_fields_refuse_page($_POST['page_id']);
    }

    // Get the form type name that we will output to user

    $form_type_name = '';

    switch ($form_type) {
        case 'custom':
            $form_type_name = lang('custom form');
            break;

        case 'shipping':
            $form_type_name =  lang('custom shipping form');
            break;

        case 'billing':
            $form_type_name =  lang('custom billing form');
            break;
    }
    
    $form_type_identifier_id = 'page_id';
    
    // validate user's access
    if (check_edit_access($folder_id) == false) {
        log_activity(lang(array('string'=>'access denied to delete fields from {var:1} because user does not have access to modify folder that {var:1} is in','vars'=>$form_type_name)), $_SESSION['sessionusername']);
        output_error(lang('Access denied.'));
    }

    $form_name = '';

    // If this is a page and form type that supports a form name, then get it
    $form_settings_table = pg_form_settings_table($page_type, $form_type);

    if (($form_settings_table !== '') && ($page_type != 'express order' or $form_type != 'shipping')) {
    
        // get form name for page
        $query = "SELECT form_name FROM " . $form_settings_table . " WHERE page_id = ?";
        $result = db_q($query, array((string) ($_POST['page_id'] ?? ''))) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);

        $form_name = $row['form_name'] ?? '';
    }

    // if form name is blank, use page name for form name
    if (!$form_name) {
        $form_name = $page_name;
    }
}

// If there is a product_group_id, this is a variant set's form template (2026.4).
// Checked first: a template row's product_id is 0, so the product branch below
// would not claim it.
if ((isset($_POST['product_group_id'])) && ($_POST['product_group_id'] != '')) {

    validate_ecommerce_access($user);

    $form_type = 'product_group';
    $form_type_name = 'product form';
    $form_type_identifier_id = 'product_group_id';

    $product_group = db_items(
        "SELECT name, short_description, form_name
        FROM product_groups
        WHERE id = '" . e($_POST['product_group_id'] ?? '') . "'
        LIMIT 1");

    // The variant set was deleted after this screen was opened, or the link is stale.
    if (!$product_group) {
        output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
    }
    $product_group = $product_group[0];

    $product_name      = $product_group['name'];
    $short_description = $product_group['short_description'];
    $form_name         = $product_group['form_name'];

    if (($form_name == '') && ($short_description != '')) {
        $form_name = $short_description;
    } elseif (($form_name == '') && ($product_name != '')) {
        $form_name = $product_name;
    }

// else if there is a product_id supplied in the query string, this is a product form
} elseif ((isset($_POST['product_id'])) && ($_POST['product_id'] != '')) {

    validate_ecommerce_access($user);
    
    $form_type = 'product';
    $form_type_name = 'product form';
    $form_type_identifier_id = 'product_id';
    
    // get product name, short description and form name to determine what we will use for the form name
    $query = "SELECT 
                 name,
                 short_description,
                 form_name
             FROM products
             WHERE id = ?";
    $result = db_q($query, array((string) ($_POST['product_id'] ?? ''))) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);

    // The product was deleted after this screen was opened, or the link is stale.
    if (!$row) {
        output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
    }
    
    $product_name = $row['name'];
    $short_description = $row['short_description'];
    $form_name = $row['form_name'];
    
    // if form name is blank and short description is not, use short description for form name
    if (($form_name == '') && ($short_description != '')) {
        $form_name = $short_description;
        
    // else, if form name is blank and product name is not, use product name for form name
    } else if (($form_name == '') && ($product_name != '')) {
        $form_name = $product_name;
    }
}

// A request that names no page, product or variant set has no form whose
// fields could be deleted.
if (!isset($form_type_identifier_id)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// The fields of the form named, as View Fields lists them: a field id posted
// by hand that belongs to another page, product or form is not deleted here.
$form_field_filter = pg_field_form_filter($form_type_identifier_id, $_POST[$form_type_identifier_id], $page_type, $form_type);

$liveform = new liveform('view_fields');

// Delete with no box ticked posts no list at all.
$selected_fields = (isset($_POST['fields']) && is_array($_POST['fields'])) ? $_POST['fields'] : array();

// if at least one field was selected
if ($selected_fields) {
    $number_of_fields = 0;

    $access_error_exists = false;
    $designer_field_exists = false;
    $not_on_form_exists = false;

    // loop through all fields that were selected for deletion
    foreach ($selected_fields as $field_id) {
        // get page_id, product_id and page_folder for this field, in order to validate access
        $query = "SELECT 
                     form_fields.page_id,
                     form_fields.product_id,
                     " . (pg_pb_form_template_ready() ? 'form_fields.product_group_id' : '0 AS product_group_id') . ",
                     page.page_folder
                 FROM form_fields
                 LEFT JOIN page ON form_fields.page_id = page.page_id
                 WHERE
                     (form_fields.id = ?)
                     AND (" . $form_field_filter . ")";
        $result = db_q($query, array((string) $field_id)) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);

        if (!$row) {
            $not_on_form_exists = true;
            continue;
        }

        $page_id = $row['page_id'];
        $product_id = $row['product_id'];
        $field_product_group_id = isset($row['product_group_id']) ? (int) $row['product_group_id'] : 0;
        $folder_id = $row['page_folder'];
        
        // A field of a designer form is not deleted here, whatever page the
        // request names: the canvas is its record.
        if (($page_id != '0') && pg_page_has_designer_form($page_id)) {
            $access_granted = false;
            $designer_field_exists = true;
        // if there is a page id, folder id and the user has access to the folder, allow the user access to delete field
        } else if (
            ($page_id != '0')
            && ($folder_id != '')
            && (check_edit_access($folder_id) == true)
        ) {
            $access_granted = true;
        // else, if there is a product id and the user has eCommerce access, allow the user access to delete the field
        } else if (($product_id != '0') && (validate_ecommerce_access($user))) {
            $access_granted = true;
        // Else, if this is a variant set's form template (2026.4). Its page_id
        // and product_id are both 0, so without this branch the two checks
        // above both fail and the delete is silently refused.
        } else if (($field_product_group_id != 0) && (validate_ecommerce_access($user))) {
            $access_granted = true;
        } else {
            $access_granted = false;
            $access_error_exists = true;
        }
        
        // If the user has access to the field, the delete field.
        if ($access_granted == true) {

            // delete field
            $query = "DELETE FROM form_fields WHERE id = ?";
            $result = db_q($query, array((string) $field_id)) or output_error('Query failed.');
            
            // delete form field options for field
            $query = "DELETE FROM form_field_options WHERE form_field_id = ?";
            $result = db_q($query, array((string) $field_id)) or output_error('Query failed.');

            // Delete target options for this field.
            db("DELETE FROM target_options WHERE trigger_form_field_id = '" . escape($field_id) . "'");

            db("DELETE FROM product_submit_form_fields WHERE form_field_id = '" . escape($field_id) . "'");

            // If this is a custom form, then delete submitted form data for this,
            // field also, because for custom forms, we don't have a way to show
            // submitted form data without the custom form field.
            if ($form_type == 'custom') {

                // Get uploaded files for this field, in order to delete them.
                $files = db_items(
                    "SELECT
                        files.id,
                        files.name
                    FROM form_data
                    LEFT JOIN files ON form_data.file_id = files.id
                    WHERE
                        (form_data.form_field_id = '" . e($field_id) . "')
                        AND (form_data.file_id != 0)
                        AND (files.id IS NOT NULL)");

                // Loop through files in order to delete record in DB and on file system.
                foreach ($files as $file) {
                    db("DELETE FROM files WHERE id = '" . $file['id'] . "'");
                    @unlink(FILE_DIRECTORY_PATH . '/' . $file['name']);
                    log_activity(lang(array('string'=>'file ({var:1}) from a submitted form was deleted because a custom form field was deleted','vars'=>$file['name'])) );
                }
                
                // Delete all submitted form data for this field.
                db("DELETE FROM form_data WHERE form_field_id = '" . e($field_id) . "'");

            }
            
            $number_of_fields++;

        }
    }
    
    // if this is a product form then update last modified info for product and log activity
    if ($form_type == 'product') {
        // if more than 0 fields were deleted, then log activity
        if ($number_of_fields > 0) {
            // update last modified for product
            $query = "UPDATE products
                     SET
                        user = ?,
                        timestamp = UNIX_TIMESTAMP()
                     WHERE id = ?";
            $result = db_q($query, array((string) $user['id'], (string) ($_POST['product_id'] ?? ''))) or output_error('Query failed.');
            
            log_activity(lang(array('string'=>'{var:1} field(s) were deleted from {var:2} ({var:3})','vars'=>array($number_of_fields,$form_type_name,$form_name) )), $_SESSION['sessionusername'] );

            $liveform->add_notice( lang(array('string'=>'{var:1} field(s) have been deleted.','vars'=>$number_of_fields)) );

        }
        
    // else, this is a form for a page, so update last modified info for page and log activity
    } else {
        // if more than 0 fields were deleted, then log activity
        if ($number_of_fields > 0) {
            // update last modified for page
            $query = "UPDATE page
                     SET
                        page_timestamp = UNIX_TIMESTAMP(),
                        page_user = ?
                     WHERE page_id = ?";
            $result = db_q($query, array((string) $user['id'], (string) ($_POST['page_id'] ?? ''))) or output_error('Query failed.');

            // If this page type supports a custom layout, then check if this page
            // has a modified custom layout in order to determine if we should show a warning.
            if (check_if_page_type_supports_layout($page_type)) {
                $page = db_item(
                    "SELECT
                        layout_type,
                        layout_modified
                    FROM page
                    WHERE page_id = '" . e($_POST['page_id'] ?? '') . "'");

                if (($page['layout_type'] == 'custom') && $page['layout_modified']) {
                    $liveform->add_warning(lang('You might need to edit the custom layout now, because you have made changes to fields on the custom form.'));
                }
            }
                        
            log_activity(lang(array('string'=>'{var:1} field(s) were deleted from page ({var:2}), form ({var:3})','vars'=>array($number_of_fields,$page_name,$form_name) )), $_SESSION['sessionusername'] );

            $liveform->add_notice( lang(array('string'=>'{var:1} field(s) have been deleted.','vars'=>$number_of_fields)) );
        }
        
    }
    
    if ($access_error_exists == true) {
        $liveform->mark_error('access_error', lang('At least one field could not be deleted, because you do not have access to the field(s).'));
    }

    if ($not_on_form_exists == true) {
        $liveform->mark_error('not_on_form_error', lang('At least one field could not be deleted, because it is not a field of this form.'));
    }

    if ($designer_field_exists == true) {
        $liveform->mark_error('designer_field', lang('At least one field could not be deleted, because its form is edited in the Page Design Studio.'));
    }
    
// else no fields were selected
} else {
    $liveform->mark_error('no_fields_selected_error', lang('No fields were deleted because none were selected.'));
}

$url_form_type = '';

// If this is an express order page, then determine if we should forward to shipping
// or billing form.
if ($page_type == 'express order') {

    $url_form_type = '&form_type=';

    if ($form_type == 'shipping') {
        $url_form_type .= 'shipping';
    } else {
        $url_form_type .= 'billing';
    }
}


// The template is written to every product in the set on every change, rather
// than behind an "apply" button. A template drawn but never applied leaves a
// set whose products have no form, and nothing on screen says so.
if (isset($form_type) && ($form_type == 'product_group')) {
    pg_pb_apply_form_template((int) $_POST['product_group_id']);
}
// forward user to view fields screen
header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_fields.php?' . $form_type_identifier_id . '=' . $_POST[$form_type_identifier_id] . $url_form_type . '&send_to=' . urlencode($_POST['send_to']));