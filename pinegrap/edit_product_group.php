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
require_once(dirname(__FILE__) . '/seo.php');
require_once(dirname(__FILE__) . '/seo_structure.php');

// only ever appended to further below, so it has to start out empty
$output_rows = '';
$user = validate_user();
validate_ecommerce_access($user);

// Stop early when the screen is opened without an existing record (stale
// link, hand-typed URL, row deleted meanwhile): a "not found" screen instead
// of a half-empty form and PHP notices from the unchecked row below.
// The id is the one the handlers below act on: POST on a submit, GET on
// the form.
$requested_product_group_id = $_POST ? ($_POST['id'] ?? '') : ($_GET['id'] ?? '');
$id = is_scalar($requested_product_group_id) ? (int) $requested_product_group_id : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM product_groups WHERE id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// A group in the Recycle Bin, deleted itself or with a group above it, is no
// longer on any list, but its address still opens it. It is shown so the
// operator can see what is in the bin, and is not written: saving would switch
// it back on while it is in the bin (the bin keeps it off), and deleting it
// again does nothing. Restoring it in the Catalog Manager is the way back to
// editing it, as for a product (edit_product.php).
$group_binned = pg_catalog_group_binned($id);

include_once('liveform.class.php');

// The image picker on this screen is the one the product screens draw, so the
// markup, the drop area and the upload rules stay in one place — the copy that
// used to live here was a second implementation that quietly fell behind.
include_once('product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_group_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_group_changes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_group_members.php');
$liveform = new liveform('edit_product_group');

// if the form has not been submitted
if (!$_POST) {
    // get product group information from database
    $query = 
        "SELECT 
            name,
            enabled,
            parent_id,
            short_description,
            full_description,
            details,
            code,
            keywords,
            image_name,
            display_type,
            address_name,
            title,
            meta_description,
            meta_keywords,
            seo_score,
            " . (pg_seo_schema_ready() ? "seo_flags, seo_checked_at," : "'0' AS seo_flags, '0' AS seo_checked_at,") . "
            seo_analysis,
            seo_analysis_current,
            attributes
        FROM product_groups
        WHERE id = ?";
    $result = db_q($query, array((string) $id)) or output_error('Query failed');
    $row = mysqli_fetch_assoc($result);
    
    $parent_id = $row['parent_id'];

    // A refused save comes back with what was typed: the fields, the
    // products ticked and the places they were moved to.
    $posted = pg_product_group_form_posted($liveform, $id);
    $group_values = pg_product_group_form_redraw_values($row, $posted);
    $redraw_members = pg_product_group_form_redraw_members($posted);

    // What the fields open with, for the save to tell what was changed here
    // from what was changed elsewhere meanwhile.
    $stored_values = pg_product_group_form_stored($id);

    // The picker takes raw names and escapes them itself, cover first.
    $group_values['images'] = $posted
        ? pg_pb_selected_images($posted['selected_images'] ?? array())
        : $stored_values['selected_images'];

    // seo_checked_at as well: pg_seo_row_scored() asks it first, and without
    // it the panel reads "not calculated yet" after every save.
    $seo_row = array(
        'seo_score' => $row['seo_score'],
        'seo_flags' => $row['seo_flags'],
        'seo_checked_at' => $row['seo_checked_at'],
        'seo_analysis' => $row['seo_analysis'],
        'seo_analysis_current' => $row['seo_analysis_current'],
    );
    $enable_attributes = ($posted && isset($posted['enable_attributes_exists']))
        ? (int) !empty($posted['enable_attributes'])
        : $row['attributes'];
    $attributes = array();
    
    $items = array();
    $selected_products = array();

    // Determine whether to show product images based on config setting (default: show).
    $show_image = (bool) ECOMMERCE_SHOW_PRODUCT_IMAGES;
    $output_image_header = $show_image ? '<th data-pg-sort="none">' . lang('Image') . '</th>' : '';

    // get all product groups currently in this product group
    //
    // Groups and products in the Recycle Bin are not listed or counted here, as
    // the Catalog Manager leaves them out: a sub-group in the bin is not one
    // that has to be deleted before this group can be, and a binned product
    // keeps its place in this group (the save below leaves its row alone) so
    // that restoring it puts it back where it was.
    $query = 
        "SELECT
            id,
            name,
            enabled,
            short_description,
            image_name,
            sort_order
        FROM product_groups
        WHERE
            parent_id = ?" . pg_catalog_bin_live_sql('product_groups');
    
    $result = db_q($query, array((string) $id)) or output_error('Query failed');
    while ($row = mysqli_fetch_assoc($result)) {
        $row['type'] = 'product_group';
        $items[] = $row;
    }
    
    // if there are product groups inside of this product group
    if (count($items) > 0) {
        $child_product_group_exists = true;
    } else {
        $child_product_group_exists = false;
    }
    
    // A group with more members than get a row: the script gets a short list
    // of them all, and the rows below are the first ones by place.
    $stored_members = pg_product_group_members_stored($id);
    $member_entries = null;
    $drawn_ids = array();
    $sql_drawn = '';

    if (count($stored_members) > pg_product_group_members_limit()) {
        $added_ids = ($redraw_members !== null) ? array_diff($redraw_members['ticked'], array_column($stored_members, 'id')) : array();
        $member_entries = pg_product_group_members_entries(
            $stored_members,
            $added_ids ? db_items("SELECT id, name FROM products WHERE id IN (" . implode(',', $added_ids) . ")" . pg_catalog_bin_live_sql('products')) : array(),
            $redraw_members);
        $drawn_ids = pg_product_group_members_drawn($member_entries, ($posted['member_changes'] ?? '') === '');
        $sql_drawn = " AND product IN (" . implode(',', $drawn_ids) . ")";
    }

    // get all products currently in this product group
    $query = 
        "SELECT
            product as id,
            sort_order,
            products.name,
            products.enabled,
            products.short_description,
            products.image_name as image_name,
            products.price
        FROM products_groups_xref
        LEFT JOIN products on products.id = product
        WHERE
            product_group = ?" . pg_catalog_bin_live_sql('products') . $sql_drawn;

    $result = db_q($query, array((string) $id)) or output_error('Query failed');
    while ($row = mysqli_fetch_assoc($result)) {
        $row['price'] = $row['price'] / 100;
        $row['type'] = 'product';
        
        $selected_products[] = $row['id'];
        $items[] = $row;
    }

    // The members with a row, the ones a save without the script writes.
    $listed_product_ids = array_map('intval', $selected_products);

    if ($member_entries !== null) {
        $selected_products = array_column($stored_members, 'id');
    }

    // After a refused save: each row at its posted place, and the products
    // ticked then that were not in the group drawn ticked as well.
    $in_group = array();
    $redraw_extra_ids = array();

    if ($redraw_members !== null) {
        foreach ($items as $index => $item) {
            $items[$index] = pg_product_group_form_redraw_item($item, $redraw_members);
            if ($item['type'] === 'product') {
                $in_group[(int) $item['id']] = in_array((int) $item['id'], $redraw_members['ticked'], true);
            }
        }

        $redraw_extra_ids = array_values(array_diff($redraw_members['ticked'], array_map('intval', $selected_products)));

        $drawn_extra_ids = ($member_entries !== null) ? array_intersect($redraw_extra_ids, $drawn_ids) : $redraw_extra_ids;

        if ($drawn_extra_ids) {
            foreach (db_items("SELECT id, name, enabled, short_description, image_name, price FROM products WHERE id IN (" . implode(',', $drawn_extra_ids) . ")" . pg_catalog_bin_live_sql('products')) as $extra) {
                $extra['price'] = $extra['price'] / 100;
                $extra['type'] = 'product';
                $extra['sort_order'] = '';
                $items[] = pg_product_group_form_redraw_item($extra, $redraw_members);
                $in_group[(int) $extra['id']] = true;
            }
        }
    }

    // sort the items by sort order and then by name
    $items = pg_list_sort_by_order_and_name($items);

    // The pictures behind each product's cover, for the image viewer.
    $more_images = $show_image ? pg_product_more_images($listed_product_ids) : array();

    if ($show_image) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');
        $items = pg_product_rows_pictures_shown($items, 'image_name', $more_images);
    }

    foreach ($items as $item) {
        $output_image_column = '';
        if ($show_image) {
            $output_image_column = ($item['type'] == 'product')
                ? pg_product_image_cell('product-' . (int) $item['id'], $item['image_name'], $item['name'], $item['short_description'],
                    isset($more_images[(int) $item['id']]) ? $more_images[(int) $item['id']] : array())
                : pg_product_image_cell('product-group-' . (int) $item['id'], $item['image_name'], $item['name'], $item['short_description']);
        }

        $output_rows .= pg_product_group_form_row($item, ($item['type'] === 'product') && isset($in_group[(int) $item['id']]) ? $in_group[(int) $item['id']] : true, $output_image_column);
    }
    
    // Build the exclusion clause once (reused for count and initial batch).
    $listed_ids = array_merge(array_map('intval', $selected_products), $redraw_extra_ids);
    $unselected_exclude_sql = " WHERE 1 = 1"
        . ($listed_ids ? " AND id NOT IN (" . implode(',', $listed_ids) . ")" : "")
        . pg_catalog_bin_live_sql('products');

    $total_unselected = (int) db_value("SELECT COUNT(*) FROM products" . $unselected_exclude_sql);

    // Preload first 20 unselected products so the table isn't sparse on load.
    $initial_unselected = db_items(
        "SELECT id, name, enabled, short_description, image_name, price
         FROM products $unselected_exclude_sql
         " . pg_product_group_form_unselected_order_sql() . "
         LIMIT 20"
    );

    $output_rows .= pg_product_group_form_unselected_rows($initial_unselected, $show_image);

    $initial_unselected_count = count($initial_unselected);

    $output_attributes = '';
    $output_enable_attributes_checked = '';

    // If there is at least one attribute in the system, then output area for them.
    if (db_value("SELECT COUNT(*) FROM product_attributes")) {
       
        if ($enable_attributes == 1) {
            $output_enable_attributes_checked = ' checked="checked"';
        }

        // If this product group contains at least one product, then continue
        // to get attributes for those products.
        if ($selected_products) {
            $sql_products = "product_id IN (" . implode(',', array_map('intval', $selected_products)) . ")";

            // Get the attributes the products in this product group are
            // chosen by; one a product can have several of is no choice.
            $attributes_without_sort_order = db_items(
                "SELECT
                    DISTINCT(attribute_id) AS id,
                    product_attributes.name
                FROM products_attributes_xref
                LEFT JOIN product_attributes ON products_attributes_xref.attribute_id = product_attributes.id
                WHERE ($sql_products)" . pg_product_attribute_several_sql('products_attributes_xref.attribute_id'));

            // If at least one attribute was found, then continue to prepare
            // attributes and order them.
            if ($attributes_without_sort_order) {
                // Get sort orders for attributes for this product group.
                $sort_orders = db_items(
                    "SELECT
                        attribute_id AS id,
                        default_option_id,
                        sort_order
                    FROM product_groups_attributes_xref
                    WHERE product_group_id = '" . $id . "'", 'id');

                // Get all options for products in this product group,
                // so that we know whether we should include an option
                // for an attribute or not.
                $product_options = db_values(
                    "SELECT DISTINCT(option_id)
                    FROM products_attributes_xref
                    WHERE $sql_products");

                // Loop through the raw attributes array in order to prepare
                // new attributes array that we can use to sort the attributes.
                foreach ($attributes_without_sort_order as $attribute) {
                    // If there is a sort order for this attribute, then set it.
                    if (isset($sort_orders[$attribute['id']])) {
                        $sort_order = $sort_orders[$attribute['id']]['sort_order'];

                    } else {
                        $sort_order = 9999999;
                    }

                    // Get all the options for this attribute, so we can include them in array.
                    $options = db_items(
                        "SELECT
                            id,
                            label,
                            no_value
                        FROM product_attribute_options
                        WHERE product_attribute_id = '" . $attribute['id'] . "'
                        ORDER BY sort_order");

                    // Loop through the options in order to remove ones that are
                    // not in use by a product in this product group.
                    foreach ($options as $key => $option) {
                        // Assume that the option is not valid, until we find out otherwise.
                        // An option is valid if it matches at least one product.
                        $option_valid = false;

                        // If there is product that has this option,
                        // or if this is a "no thanks" option,
                        // and there is at least one product that would match
                        // this "no thanks" option, then the option is valid.
                        if (
                            (in_array($option['id'], $product_options) == true)
                            ||
                            (
                                ($option['no_value'] == 1)
                                &&
                                (
                                    db_value(
                                        "SELECT products.id
                                        FROM products_groups_xref
                                        LEFT JOIN products ON products_groups_xref.product = products.id
                                        LEFT JOIN products_attributes_xref
                                            ON
                                                (products_groups_xref.product = products_attributes_xref.product_id)
                                                AND (products_attributes_xref.attribute_id = '" . e($attribute['id']) . "')
                                        WHERE
                                            (products_groups_xref.product_group = '" . $id . "')
                                            AND (products.enabled = '1')
                                            AND (products_attributes_xref.product_id IS NULL)
                                        LIMIT 1")
                                )
                            )
                        ) {
                            $option_valid = true;
                        }

                        // If the option is not valid, then remove it.
                        if ($option_valid == false) {
                            unset($options[$key]);
                        }
                    }

                    $attribute = array('sort_order' => $sort_order) + $attribute;

                    $attribute['options'] = array_values($options);
                    $attribute['default_option_id'] = isset($sort_orders[$attribute['id']]) ? $sort_orders[$attribute['id']]['default_option_id'] : 0;

                    $attributes[] = $attribute;
                }

                sort($attributes);
                $attributes = pg_product_group_form_redraw_attributes($attributes, $posted);
            }
        }

        // If there was at least one attribute found for a product,
        // then init js to allow attributes to be ordered.
        if ($attributes) {
            $output_attribute_management =
                '<label class="w-100 text-end">' . lang('Sorting') . '</label>
                <div class="attributes"></div>

                <script>
                    init_product_group_attributes({
                        attributes: ' . encode_json($attributes) . ',
                        labels:{
                            "Default Option":"' . lang('Default Option') . '",
                            "None":"' . lang('None') . '",
                            "Move Up":"' . lang('Move Up') . '",
                            "Move Down":"' . lang('Move Down') . '"
                        }
                    });
                </script>';

        // Otherwise no attributes were found for products in this product group,
        // so output message to user that explains that.
        } else {
            $output_attribute_management =
                '<div class="attributes alert theme-warning">
                    ' . lang('No Attributes were found for Products in this Product Group.  Once you assign Attributes to Products and include those Products in this Product Group, then you may manage those Attributes here.') . '
                </div>';
        }

        $output_attributes =
            '<div class="col-12 mt-5 mb-3">
                <h6 class="pg-group-label">' . lang('Attributes') . '</h6>
                <input type="hidden" name="enable_attributes_exists" value="true">
                <div class="form-field">
                    <div class="switch"><input value="1" ' . $output_enable_attributes_checked . ' id="enable_attributes" name="enable_attributes" class="collapse-switcher" type="checkbox" role="switch" data-bs-target="#enable_attributes_row" /></div>
                    <label class="" for="enable_attributes">' . lang('Enable Attributes') . '</label>
                </div>
                <div class="collapse mt-3" id="enable_attributes_row">
                    ' . $output_attribute_management . '
                </div>
            </div>';
    }
    
    // Show parent selector only when there are selectable groups (excluding self and descendants).
    //
    // Groups in the Recycle Bin are no place to move a group to. The one
    // exception is a parent that is itself in the bin (a sub-group restored on
    // its own): it stays on the list, marked, because left off it the select
    // would fall to its first option and the next save would move this group
    // there.
    $_parent_options_html = get_product_group_options(($posted && ($group_values['parent_id'] !== '')) ? $group_values['parent_id'] : $parent_id, 0, $id, 0, array(), FALSE, 'text', false, true, false);
    if ($_parent_options_html !== '') {
        $output_parent_product_group_row =
            '<div class="col-12 my-3">
                <label for="parent_id" class="form-label">' . lang('Parent Product Group') . '</label>
                <select style="width:100%" class="form-control" data-pg-combobox id="parent_id" name="parent_id" data-placeholder="' . lang('Select Parent Group') . '" data-allow-clear="true"><option value=""></option>' . $_parent_options_html . '</select>
            </div>';
    } else {
        $output_parent_product_group_row = '';
    }

    // Delete button: only allowed for non-root product groups, and not for a
    // group in the Recycle Bin.
    if ($group_binned) {
        $output_delete_button = '';
    } elseif ($parent_id != 0) {
        // With the Recycle Bin the group goes there with every group under
        // it, the way a folder does, so its sub-groups do not stop the
        // delete. Without the bin the permanent delete would leave them
        // without a parent, so the button is disabled and says why.
        if (($child_product_group_exists == true) && !pg_catalog_bin_ready()) {
            $output_delete_button = '
            <span class="d-inline-flex flex-column">
                <button type="button" class="btn my-1 btn-solid theme-danger" disabled aria-describedby="delete_product_group_hint"><span class="material-icons me-3">delete</span><span class="pg-btn-label">' . h(lang('Delete')) . '</span></button>
                <span class="form-text" id="delete_product_group_hint">' . h(lang('Please delete all product groups in this product group before deleting this product group.')) . '</span>
            </span>';
        } else {
            if (pg_catalog_bin_ready()) {
                $delete_confirm = ($child_product_group_exists == true)
                    ? lang('This product group and the product groups in it will be moved to the Recycle Bin. They can be restored from the Recycle Bin in the Catalog Manager.')
                    : lang(array('string' => 'This {var:1} will be moved to the Recycle Bin. It can be restored from the Recycle Bin in the Catalog Manager.', 'vars' => array(lang('product group'))));
            } else {
                $delete_confirm = lang(array('string'=>'WARNING: This {var:1} will be permanently deleted.','vars'=>array(lang('product group'))));
            }

            $output_delete_button = '
            <button type="submit" name="submit_button" value="Delete" class="btn my-1  btn-solid theme-danger " formnovalidate data-confirm-content="' . h($delete_confirm) . '"><span class="material-icons me-3">delete</span><span class="pg-btn-label" >' . lang(array('string'=>'Delete') ) . '</span></button>';
        }
    } else {
        $output_delete_button = '';
    }
    
    // Where it was talked about in the workspace, and the tasks about it.
    $output_workspace_button = '';

    if (defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
        $output_workspace_button = ws_record_button($user, 'product_group', $id, (string) db_value("SELECT name FROM product_groups WHERE id = '" . $id . "'"), 'btn btn-sm btn-text theme-secondary');
    }

    // A form drawn again after a refused save keeps the opened values the
    // save gave it.
    $opened_values = is_string($posted['opened_values'] ?? null)
        ? $posted['opened_values']
        : pg_product_group_form_opened_values($stored_values, pg_product_group_form_drawn_attributes($attributes));

    $members_card = array();

    if ($member_entries !== null) {
        $opened_values = pg_product_group_members_opened_values($opened_values, $drawn_ids);
        $members_card = array(
            'members' => pg_product_group_members_script_list($member_entries),
            'members_text' => lang(array('string' => '{var:1} of the {var:2} products of this group are listed.', 'vars' => array(count($listed_product_ids), count($stored_members)))));
    }

    // The record this screen shows, named to the top bar's "Ask the assistant".
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
    pg_assistant_panel_subject('product_group', $id);

    // Closed to a visitor who is not signed in: which page keeps it closed.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');
    $reach_notice = $group_binned ? '' : pg_catalog_reach_notice('product group', $id, $user);

    if ($reach_notice !== '') {
        $liveform->add_warning($reach_notice);
    }

    echo
    pg_page_shell([
        'title'=> lang('Edit Product Group'),
        'extra classes'=>'products pg-measure-edit',
        'icon'=>'store',
        'heading'=>lang('Edit Product Group'),
        'heading_description' => lang('Edit a product group and assign products to them.'),
        'cancel'=>array('enable'=>'true','url'=>pg_send_to_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_product_groups.php'))
    ,
            'breadcrumb' => array(array('label' => lang('Product Groups'), 'url' => pg_send_to_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_product_groups.php')), array('label' => lang('Edit Product Group'))),
        ]) . '
<main id="content" class="container-fluid">
    ' . pg_screen_toolbar(array(
        // A group in the Recycle Bin is not copied (duplicate_product_group.php
        // refuses it too).
        'secondary' => array(
            $group_binned ? '' : '<a class="btn btn-sm btn-text theme-secondary" href="duplicate_product_group.php?id=' . h($id) . '"><i class="bi bi-copy me-1" aria-hidden="true"></i>' . lang('Duplicate') . '</a>',
            $output_workspace_button,
        ),
    )) . '
            ' . get_wysiwyg_editor_code(array('full_description', 'details')) . '
        <div class="row">
            <div class="col-12">
                ' . $liveform->output_errors() . '
                ' . $liveform->get_warnings() . '
                ' . $liveform->output_notices() . '
                ' . ($group_binned
                    ? '<div class="alert theme-warning d-flex flex-wrap align-items-center gap-3" role="alert"><span class="bi bi-trash3"></span><span class="me-auto">' . lang('This product group is in the Recycle Bin. Restore it from the Recycle Bin in the Catalog Manager before changing it.') . '</span><a class="btn btn-sm btn-outline theme-secondary" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_product_groups.php?view=bin">' . lang('Open the Recycle Bin') . '</a></div>'
                    : '') . '
                <form name="form" action="edit_product_group.php" method="post" class="product_group_form"' . pg_record_form_attributes('product_group', $id, (bool) $posted) . '>
                    ' . get_token_field() . '
                    <input type="hidden" name="id" value="' . h($id) . '">
                    <input type="hidden" name="listed_product_ids" value="' . h(implode(',', $listed_product_ids)) . '" />' . (($member_entries !== null) ? '
                    <input type="hidden" name="member_changes" value="" />' : '') . '
                    <input type="hidden" name="opened_values" value="' . h($opened_values) . '" />
                    <input type="hidden" name="send_to" value="' . h(($_GET['send_to'] ?? '')) . '" />

                    <input type="hidden" id="submitted_button_field" name="submitted_button_field" value="submit" />
                    ' . pg_product_group_form_layout(array(
                        'row_class' => 'edit_product_group_container',
                        'form' => pg_product_group_form_cards($liveform, $group_values, array(
                            'attributes' => $output_attributes,
                            'is_root' => ($parent_id == 0),
                            'seo_badge' => '<span class="float-end" data-pg-seo-badge="product_group:' . $id . '">' . pg_seo_render_badge($seo_row) . '</span>',
                            'seo_checklist' => '<div class="col-12">
                                            ' . pg_seo_render_checklist($seo_row, 'product_group', $id) . '
                                            ' . pg_seo_render_run_script() . '
                                        </div>')),
                        'status' => pg_product_group_form_status_card($group_values, $output_parent_product_group_row),
                        'wide' => pg_product_group_form_products_card(array(
                            'table_id' => 'product_group_products_table',
                            'title' => lang('Products and Child Product Groups to Include'),
                            'card_class' => ' edit_products',
                            'image_header' => $output_image_header,
                            'rows' => $output_rows,
                            'total_unselected' => $total_unselected,
                            'loaded' => $initial_unselected_count,
                            'product_group_id' => $id) + $members_card),
                        'buttons' => '
                                        ' . ($group_binned
                                            ? '<a class="btn my-1 btn-solid theme-secondary" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_product_groups.php?view=bin"><span class="bi bi-trash3 me-3"></span><span class="pg-btn-label">' . lang('Open the Recycle Bin') . '</span></a>'
                                            : '<button type="submit" id="submit_button" name="submit_button" value="Save" data-pg-save-shortcut class="btn my-1  btn-solid theme-success "><span class="material-icons me-3">save</span><span class="pg-btn-label" >' . lang(array('string'=>'Save') ) . '</span></button>') . '
                                        ' . $output_delete_button,
                        'bar_extra' => $group_binned ? '' : '
                                    <span class="enable-on-selected">
                                        <button type="button" value="Modify Selected" title="' . lang('Modify Selected Products') . '" aria-label="' . h(lang('Modify Selected Products')) . '" data-bs-content="' . lang('All selected products will be modified. However, the changes you made on this page will be removed. If you have made any changes, save first.') . '" class="btn btn-sm my-1 btn-solid theme-primary p-3 disabled no-submit" id="product_group_modify_open" data-pg-modify-open><span class="material-icons" aria-hidden="true">living</span></button>
                                    </span>')) . '
                    <input type="hidden" name="max_input_vars_test" value="true">
                    
                    <input type="hidden" name="action" value="edit">
                </form>
                <form id="product_group_modify_form" action="edit_products.php" method="post" class="disable_shortcut">
                    ' . get_token_field() . '
                    <input type="hidden" name="action">
                    <input type="hidden" name="selection">
                    <input type="hidden" name="list_params" value="' . h(encode_json(array('filter' => 'all_products'))) . '">
                </form>
                ' . pg_product_modify_dialog('product_group_modify_form', lang('Warning! If you have made changes in this product group, these changes will disappear and you will be directed to the All Products page when you edit the products. Are you sure about this action?')
                    . (($member_entries !== null) ? ' ' . lang('Only the ticked products that are listed on this screen are changed.') : '')) . '
                <script>
                    // Modify Selected changes the products ticked in the group\'s
                    // list through the products list\'s dialog; the post goes to
                    // edit_products.php, which returns to the products list, so
                    // the dialog warns that unsaved changes of the group are lost.
                    (function () {
                        var button = document.getElementById("product_group_modify_open");
                        var form = document.getElementById("product_group_modify_form");

                        if (!button || !form) {
                            return;
                        }

                        // The products ticked when the dialog opens are the ones changed.
                        button.addEventListener("click", function () {
                            var ids = Array.prototype.map.call(
                                document.querySelectorAll(\'form.product_group_form input[name="products[]"]:checked\'),
                                function (box) { return parseInt(box.value, 10); }
                            );
                            form.elements.selection.value = JSON.stringify({ ids: ids });
                        });
                    }());
                </script>
            </div>
        </div>
    ' .
        pg_pb_render_image_picker_assets() .
        ($show_image ? _pg_lightbox_assets_once() : '') .
        '</main>' . output_footer();
        
        $liveform->remove_form();

} else {
    validate_token_field();

    // Only these lists are drawn: any other field posted as a list is refused.
    pg_request_refuse_lists($liveform, 'edit_product_group.php?id=' . $id . '&send_to=' . urlencode((string) ($_POST['send_to'] ?? '')), array('products' => 1, 'selected_images' => 1));

    // Where a refused save opens the form again, with the address it goes
    // back to.
    $form_url = PATH . SOFTWARE_DIRECTORY . '/edit_product_group.php?id=' . $id
        . ((is_scalar($_POST['send_to'] ?? null) && ((string) $_POST['send_to'] !== '')) ? '&send_to=' . urlencode((string) $_POST['send_to']) : '');

    // Neither saved nor deleted while in the bin (see $group_binned above); a
    // form opened before the group went there lands back on the screen that
    // says so.
    if ($group_binned) {
        go($form_url);
    }
    

    // If the max_input_vars_test hidden field is not in the post data then that means the post data was truncated,
    // so output error. This can happen because of max_input_vars (i.e. php.ini
    // setting added in PHP v5.3.9 and often backported to earlier versions).
    // This can happen when there is a large number of products (e.g. 1,000+).
    // The default value for max_input_vars is 1,000.
    if (isset($_POST['max_input_vars_test']) == FALSE) {
        output_error(lang('Sorry, the server did not accept the form that you submitted. We recommend that you ask the server administrator to check the max_input_vars PHP setting in the php.ini file.  We recommend that it be set to a number that is at least double the number of Products that the site will contain.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }
    
    // get parent_id for product group
    $query = 
        "SELECT 
            parent_id
        FROM product_groups
        WHERE id = ?";
    $result = db_q($query, array((string) $id)) or output_error('Query failed');
    $row = mysqli_fetch_assoc($result);
    $parent_id = $row['parent_id'];

    // Whether this Delete sends the group to the Recycle Bin, as the Catalog
    // Manager deletes: decided before the image links below are cleared,
    // because a binned group keeps them so that restoring it brings its
    // pictures back. Emptying the bin is what runs the permanent delete.
    $binning_group = ((($_POST['submit_button'] ?? '') == 'Delete') && ($parent_id != '0') && pg_catalog_bin_ready());

    // What the screen the save returns to says.
    $product_group_notice = '';


    // The group and every group under it go to the bin together, the way a
    // folder does; the products in it stay where else they are listed.
    if ($binning_group) {

        $audit_before = pg_audit_fetch('product_groups', $id);
        $binned_name = pg_catalog_bin_group($id, $user['id']);

        if ($binned_name !== false) {
            pg_audit_record('recycle', 'product_groups', $id, $audit_before);
            log_activity(lang(array('string' => 'The product group, {var:1}, was moved to the Recycle Bin.', 'vars' => $binned_name)), $_SESSION['sessionusername']);
            $product_group_notice = lang(array('string' => 'The product group, {var:1}, was moved to the Recycle Bin.', 'vars' => $binned_name));
        }

    // if product group was selected for delete
    } elseif (($_POST['submit_button'] ?? '') == 'Delete') {
        // if the parent_id is not set to 0, allow user to delete the product group because it is not the root product group
        if ($parent_id != '0') {
            db("DELETE FROM product_groups_images_xref WHERE product_group = '" . $id . "'");

            $search_results_pages_using_current_product_group = pg_product_group_form_search_results_pages($id)['current'];

            // loop through the search result pages for this product group and delete it's tag cloud
            foreach ($search_results_pages_using_current_product_group as $search_results_page) {
                delete_tag_cloud_keywords_for_search_results_page($search_results_page['page_id']);
            }
            
            // delete product group
            $audit_before = pg_audit_fetch('product_groups', $id);
            $query = "DELETE FROM product_groups ".
                     "WHERE id = ?";
            $result = db_q($query, array((string) $id)) or output_error('Query failed');
            pg_audit_record('delete', 'product_groups', $id, $audit_before);
            
            // delete all entries in products_groups_xref table
            $query = "DELETE FROM products_groups_xref ".
                     "WHERE product_group = ?";
            $result = db_q($query, array((string) $id)) or output_error('Query failed');
            
            // loop through the search result pages for this product group and re-build it's tag cloud
            foreach ($search_results_pages_using_current_product_group as $search_results_page) {
                update_tag_cloud_keywords_for_search_results_page_product_group($search_results_page['page_id'], $search_results_page['product_group_id']);
            }

            // Check if this product group has short links, in order to determine if we need to delete them and update rewrite file.
            $query =
                "SELECT COUNT(*)
                FROM short_links
                WHERE
                    (destination_type = 'product_group')
                    AND (product_group_id = ?)";
            $result = db_q($query, array((string) $id)) or output_error('Query failed.');
            $row = mysqli_fetch_row($result);

            // If a short link exists, then delete them and update short links in rewrite file.
            if ($row[0] != 0) {
                $query =
                    "DELETE FROM short_links
                    WHERE
                        (destination_type = 'product_group')
                        AND (product_group_id = ?)";
                $result = db_q($query, array((string) $id)) or output_error('Query failed.');
            }

            db("DELETE FROM product_groups_attributes_xref WHERE product_group_id = '" . $id . "'");
            
            log_activity(lang(array('string' => '{var:1} ({var:2}) was deleted', 'vars' => array(lang('product group'), $_POST['name'] ?? ''))), $_SESSION['sessionusername']);
            $product_group_notice = lang('The product group has been deleted.');

        // else, output an error stating that the product group cannot be deleted because it is the root product group
        } else {
            $liveform->mark_error('', lang('This product group could not be deleted because it is the root product group.'));
            
            // forward user to view product groups page
            header('Location: ' . URL_SCHEME . HOSTNAME . $form_url);
            exit();
        }
    // else product group was not selected for delete
    } else {
        // What nobody changed on this screen is saved as it is stored now, not
        // as it was when the screen opened. A refused save draws the form from
        // $_REQUEST (add_fields_to_session()), so it gets the same values.
        // The members come first: what the script sent in one field is read as
        // the rows it names, against the members stored now.
        $stored_values = pg_product_group_form_stored($id);
        $members_posted = pg_product_group_members_apply($_POST, $stored_values['members']);
        $kept = pg_product_group_form_keep_unmoved($members_posted['post'], $stored_values);
        $_POST = $kept['post'];
        $_REQUEST = array_merge($_REQUEST, $_POST);

        // Moved here and, to another place, elsewhere: the save stops once and
        // says where the group is now. The next save moves it.
        if ($kept['parent_moved']) {
            $parent_now = (string) db_value("SELECT name FROM product_groups WHERE id = '" . (int) $parent_id . "'");
            $liveform->mark_error('parent_id', lang(array(
                'string' => 'This product group was moved under {var:1} while the screen was open. Nothing was saved: save again to move it under the parent selected here, or select {var:1} to leave it there.',
                'vars' => array(h(($parent_now !== '') ? $parent_now : lang('Top Level'))))));
        }

        // Nothing is saved when the member changes cannot be read: a save of
        // the rest would say saved while a product ticked here is missing.
        if ($members_posted['broken']) {
            $liveform->mark_error('member_changes', lang('The changes of the products could not be read, so nothing was saved. Make them again and save.'));
        }

        // A blank name, an over-long name or short description or a sort order
        // that is no whole number sends the user back to the form.
        if (pg_product_group_form_mark_problems($liveform, pg_product_group_form_post_problems($_POST), lang(array('string'=>'{var:1} is required','vars'=>array(lang('Product Group Name')))) . '.') || $kept['parent_moved'] || $members_posted['broken']) {
            
            $liveform->add_fields_to_session();
            header('Location: ' . URL_SCHEME . HOSTNAME . $form_url);
            exit();
        }
        
        $_POST['name'] = trim((string) ($_POST['name'] ?? ''));

        // If parent_id is blank, require it when selectable groups exist
        if (empty($_POST['parent_id'])) {
            $available_parent_options = get_product_group_options(0, 0, $id, 0, array(), FALSE, 'text', false, true, false);
            if ($available_parent_options !== '') {
                $liveform->mark_error('parent_id', lang(array('string' => '{var:1} is required', 'vars' => array(lang('Parent Product Group')))) . '.');
                $liveform->add_fields_to_session();
                header('Location: ' . URL_SCHEME . HOSTNAME . $form_url);
                exit();
            }
            $_POST['parent_id'] = 0;
        }

        // The parent list was drawn when the screen opened; a group moved
        // under this one since then would close the tree into a ring, so the
        // posted parent is checked against the tree as it is now.
        if (!function_exists('pg_catalog_group_map')) {
            require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
        }

        if (!pg_product_group_form_parent_ok(pg_catalog_group_map(), $id, $_POST['parent_id'], (int) $parent_id)) {
            $liveform->mark_error('parent_id', lang('A product group cannot be moved into itself.'));
            $liveform->add_fields_to_session();
            header('Location: ' . URL_SCHEME . HOSTNAME . $form_url);
            exit();
        }
        
        // An attribute marked since the screen was opened is no choice of a
        // group any more; drawn again, the form no longer lists it.
        $several_refusal = pg_product_attribute_several_axis_refusal(pg_product_group_form_posted_attribute_ids($_POST['attributes'] ?? ''));

        if ($several_refusal !== '') {
            $liveform->mark_error('attributes', h($several_refusal));
            $liveform->add_fields_to_session();
            header('Location: ' . URL_SCHEME . HOSTNAME . $form_url);
            exit();
        }

        // A group made a variant set, or a set whose members or attributes
        // change, is held against its members' options before anything is
        // written: two members of one combination or a member short of an
        // attribute could not be bought from the storefront picker.
        $stored_member_ids = array_map('intval', (array) db_values("SELECT product FROM products_groups_xref WHERE product_group = '" . $id . "'"));
        $recycled_member_ids = ($stored_member_ids && pg_catalog_bin_ready())
            ? (array) db_values("SELECT id FROM products WHERE recycled = '1' AND id IN (" . implode(',', $stored_member_ids) . ")")
            : array();
        $stored_display_type = (string) db_value("SELECT display_type FROM product_groups WHERE id = '" . $id . "'");
        $variant_set_refusal = pg_product_group_form_variant_set_refusal(
            $stored_display_type,
            ($_POST['parent_id'] != 0) ? (string) ($_POST['display_type'] ?? '') : $stored_display_type,
            $stored_member_ids,
            pg_product_group_form_members_after($stored_member_ids, isset($_POST['listed_product_ids']) ? $_POST['listed_product_ids'] : null, $_POST['products'] ?? null, $recycled_member_ids),
            pg_product_group_form_posted_attribute_ids($_POST['attributes'] ?? ''),
            array_map('intval', (array) db_values("SELECT attribute_id FROM product_groups_attributes_xref WHERE product_group_id = '" . $id . "'")));

        if ($variant_set_refusal !== '') {
            $liveform->mark_error('display_type', h($variant_set_refusal));
            $liveform->add_fields_to_session();
            header('Location: ' . URL_SCHEME . HOSTNAME . $form_url);
            exit();
        }

        // assume that we will not update the display type until we find out otherwise
        $sql_display_type = "";
        
        // Update display type if the group is not (or will not be) root-level
        if ($_POST['parent_id'] != 0) {
            $sql_display_type = "display_type = '" . escape($_POST['display_type'] ?? '') . "',";
        }
        
        // The address is made from the address name, the short description or the name.
        $address_name = pg_product_group_form_address_source($_POST);
        
        // prepare the address name for the database
        $address_name = prepare_catalog_item_address_name($address_name, $id, 'product_group');
        
        // get current product group information
        $query =
            "SELECT
                title,
                meta_description,
                full_description,
                details,
                seo_analysis_current,
                address_name,
                keywords,
                short_description
            FROM product_groups
            WHERE id = ?";
        $result = db_q($query, array((string) $id)) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);

        $title = $row['title'];
        $meta_description = $row['meta_description'];
        $full_description = $row['full_description'];
        $details = $row['details'];
        $seo_analysis_current = $row['seo_analysis_current'];
        $current_address_name = $row['address_name'];
        $current_keywords = $row['keywords'];
        $current_short_description = $row['short_description'];
        
        // The search results pages whose tree holds this group or its parent.
        $search_results_pages_around = pg_product_group_form_search_results_pages($id, $_POST['parent_id']);
        $search_results_pages_using_current_product_group = $search_results_pages_around['current'];
        $search_results_pages_using_parent_product_group = $search_results_pages_around['parent'];
        
        // loop through the search result pages for this product group and delete it's tag cloud
        foreach ($search_results_pages_using_current_product_group as $search_results_page) {
            delete_tag_cloud_keywords_for_search_results_page($search_results_page['page_id']);
        }
        
        // loop through the search result pages for the parent product group and delete it's tag cloud
        foreach ($search_results_pages_using_parent_product_group as $search_results_page) {
            delete_tag_cloud_keywords_for_search_results_page($search_results_page['page_id']);
        }
        
        $sql_seo_analysis_current = "";
        
        // If the seo analysis is current and any field the SEO score reads
        // has changed, then prepare to clear the current status. The promoted
        // keywords feed the site search check and the short description has
        // its own check.
        if (
            ($seo_analysis_current == 1)
            &&
            (
                (trim($title) != trim($_POST['title'] ?? ''))
                || (trim($meta_description) != trim($_POST['meta_description'] ?? ''))
                || (trim($full_description) != trim(prepare_rich_text_editor_content_for_input($_POST['full_description'] ?? '')))
                || (trim($details) != trim(prepare_rich_text_editor_content_for_input($_POST['details'] ?? '')))
                || (trim($current_keywords) != trim($_POST['keywords'] ?? ''))
                || (trim($current_short_description) != trim($_POST['short_description'] ?? ''))
            )
        ) {
            $sql_seo_analysis_current = "seo_analysis_current = '0',";
        }

        $sql_enable_attributes = "";

        // If the enable attributes check box appeared on the form, then update value.
        if (($_POST['enable_attributes_exists'] ?? '') == 'true') {
            $sql_enable_attributes = "attributes = '" . escape($_POST['enable_attributes'] ?? '') . "',";
        }

        // Before we update the product group, get the old status, so later
        // we know if the status changed and need to update status for children.
        $old_enabled = db_value(
            "SELECT enabled
            FROM product_groups
            WHERE id = '" . $id . "'");

        // 'enabled', 'disabled' or '' when the switch is as stored. The switch
        // posts nothing when off, and '' against the stored '0' compared as
        // a change, so every save of a disabled group ran the disable
        // cascade over its sub-groups and products again.
        $status_change = pg_product_group_form_status_change($_POST['enabled'] ?? null, $old_enabled);

        // The SEO analysis reads enabled as "searchable". This UPDATE writes
        // the group's enabled before update_product_group_status() runs, so
        // the cascade finds the group already switched and does not mark it.
        if ($status_change !== '') {
            $sql_seo_analysis_current = "seo_analysis_current = '0',";
        }

        // The first picked image is the cover; the rest are stored apart.
        list($cover_image, $more_group_images) = pg_product_group_form_images(pg_pb_selected_images());
        $sql_imagename = "image_name = '" . escape($cover_image) . "',";

        // update product group
        $audit_before = pg_audit_fetch('product_groups', $id);
        db(
            "UPDATE product_groups SET
                name = '" . e($_POST['name'] ?? '') . "',
                enabled = '" . (($status_change !== '') ? (int) ($status_change === 'enabled') : (int) $old_enabled) . "',
                parent_id = '" . e($_POST['parent_id'] ?? '') . "',
                short_description = '" . e($_POST['short_description'] ?? '') . "',
                full_description = '" . e(prepare_rich_text_editor_content_for_input($_POST['full_description'] ?? '')) . "',
                details = '" . e(prepare_rich_text_editor_content_for_input($_POST['details'] ?? '')) . "',
                code = '" . e($_POST['code'] ?? '') . "',
                keywords = '" . e($_POST['keywords'] ?? '') . "',
                $sql_imagename
                $sql_display_type
                address_name = '" . e($address_name) . "',
                title = '" . e($_POST['title'] ?? '') . "',
                meta_description = '" . e($_POST['meta_description'] ?? '') . "',
                meta_keywords = '" . e($_POST['meta_keywords'] ?? '') . "',
                $sql_seo_analysis_current
                $sql_enable_attributes
                user = '" . $user['id'] . "',
                timestamp = UNIX_TIMESTAMP()
            WHERE id = '" . $id . "'");
        
        // Rewrite only the member rows the form listed when it was opened.
        //
        // A product linked to the group since then (Create or Edit Product,
        // Catalog Manager, API) is not on the form, so its row stays. So do
        // the rows of products in the Recycle Bin: the screen does not list
        // them, and dropping their rows here would take the product out of
        // this group for good while it waits in the bin. What is left after
        // this is exactly the rows the save does not write.
        $members_before = array_map('intval', (array) db_values("SELECT product FROM products_groups_xref WHERE product_group = '" . $id . "'"));
        $member_rows = pg_product_group_form_member_rows(isset($_POST['listed_product_ids']) ? $_POST['listed_product_ids'] : null, (array) db_values("SELECT product FROM products_groups_xref WHERE product_group = '" . $id . "'"));
        $member_changes = pg_product_group_form_member_changes($member_rows['delete'], $_POST['products'] ?? null);

        if ($member_changes['remove']) {
            $query = "DELETE FROM products_groups_xref WHERE product_group = ? AND product IN (" . implode(',', $member_changes['remove']) . ")"
                . (pg_catalog_bin_ready() ? " AND product NOT IN (SELECT id FROM products WHERE recycled = '1')" : "");
            $result = db_q($query, array((string) $id)) or output_error('Query failed');
        }

        // A product that stays keeps its row, which also holds its featured
        // mark, featured order and New on Date in this group.
        foreach ($member_changes['stay'] as $product_id) {
            db_q("UPDATE products_groups_xref SET sort_order = ? WHERE product_group = ? AND product = ?", array((string) (int) pg_product_group_form_sort_order($_POST['sort_order_product_' . $product_id] ?? ''), (string) $id, (string) $product_id)) or output_error('Query failed');
        }

        $kept_product_ids = array_map('intval', (array) db_values("SELECT product FROM products_groups_xref WHERE product_group = '" . $id . "'"));

        db("DELETE FROM product_groups_images_xref WHERE product_group = '" . $id . "'");

        foreach ($more_group_images as $value) {
            db_q("INSERT INTO product_groups_images_xref (product_group, file_name) VALUES (?, ?)", array((string) $id, (string) $value)) or output_error('Query failed');
        }

        pg_product_group_form_link_products($id, $_POST, $kept_product_ids);

        // A variant added to a set gets the set's form.
        $members_after = array_map('intval', (array) db_values("SELECT product FROM products_groups_xref WHERE product_group = '" . $id . "'"));
        pg_variant_set_form_joined($id, array_diff($members_after, $members_before));

        // A category's price rule follows a product's groups and a group's
        // parents: what changed place is sent to the marketplaces again.
        if ((int) $_POST['parent_id'] !== (int) $parent_id) {
            pg_product_groups_moved_prices(array($id));
        }

        pg_product_groups_changed(array($id), $user['id']);
        pg_marketplace_products_changed(array_merge(array_diff($members_after, $members_before), array_diff($members_before, $members_after)));
        
        // get all product groups currently in this product group
        $query = 
            "SELECT
                id
            FROM product_groups
            WHERE
                parent_id = ?";
        $result = db_q($query, array((string) $id)) or output_error('Query failed');
        while ($row = mysqli_fetch_assoc($result)) {
            if (isset($_POST['sort_order_product_group_' . $row['id']])) {
                $query = 
                    "UPDATE product_groups SET 
                        sort_order = ? 
                    WHERE id = ?";
                $result2 = db_q($query, array((string) (int) pg_product_group_form_sort_order($_POST['sort_order_product_group_' . $row['id']]), (string) $row['id'])) or output_error('Query failed');
            }
        }
        
        // loop through the search result pages for this product group and re-build it's tag cloud
        foreach ($search_results_pages_using_current_product_group as $search_results_page) {
            update_tag_cloud_keywords_for_search_results_page_product_group($search_results_page['page_id'], $search_results_page['product_group_id']);
        }
        
        // loop through the search result pages for the parent product group and re-build it's tag cloud
        foreach ($search_results_pages_using_parent_product_group as $search_results_page) {
            update_tag_cloud_keywords_for_search_results_page_product_group($search_results_page['page_id'], $search_results_page['product_group_id']);
        }

        // No attribute is marked while the list is written, and one marked
        // since the check above is left out of it.
        $several_locked = pg_product_attribute_several_ready() && pg_product_attribute_several_lock();
        $several_ids = pg_product_attribute_several_ids(true);

        db("DELETE FROM product_groups_attributes_xref WHERE product_group_id = '" . $id . "'");

        // If there are attributes to save, then save them.
        if ($_POST['attributes'] ?? '') {
            $attributes = decode_json($_POST['attributes'] ?? '');

            $sort_order = 0;

            foreach ($attributes as $attribute) {
                if (in_array((int) $attribute['id'], $several_ids, true)) {
                    continue;
                }

                $sort_order++;
                
                db(
                    "INSERT INTO product_groups_attributes_xref (
                        product_group_id,
                        attribute_id,
                        default_option_id,
                        sort_order)
                    VALUES (
                        '" . $id . "',
                        '" . e($attribute['id']) . "',
                        '" . e($attribute['default_option_id']) . "',
                        '$sort_order')");
            }
        }

        if ($several_locked) {
            pg_product_attribute_several_unlock();
        }

        // If the status of the product group has changed, then update status
        // for child items.
        if ($status_change !== '') {

            require_once(dirname(__FILE__) . '/update_product_group_status.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_off_sale.php');

            $going_off = ($status_change === 'disabled') ? pg_product_groups_going_off(array($id)) : array();

            update_product_group_status(array(
                'id' => $id,
                'status' => $status_change));

            // Its products that go on being sold: one sentence for the group.
            $off_sale_warning = pg_product_off_sale_sentence(pg_products_switched_off_facts_named($going_off));

        }
        
        pg_audit_record('update', 'product_groups', $id, $audit_before);
        log_activity(lang(array('string' => '{var:1} ({var:2}) was modified', 'vars' => array(lang('product group'), $_POST['name']))), $_SESSION['sessionusername']);
        $product_group_notice = lang('The product group has been saved.');

        // Translate on save: the group's new texts go to the engine.
        if (function_exists('pg_tr_owner_auto_saved')) {
            pg_tr_owner_auto_saved('product_group', $id, (int) $user['id']);
        }
    }

    // Back to send_to when one is given, else to the Catalog Manager.
    $location = ((is_scalar($_POST['send_to'] ?? null) && ((string) $_POST['send_to'] !== ''))
        ? pg_safe_redirect_path((string) $_POST['send_to'])
        : PATH . SOFTWARE_DIRECTORY . '/view_product_groups.php');

    // The notice goes to the screen the redirect opens.
    $notice_form = pg_redirect_notice_form($location);

    // What goes on being sold has to be seen: a save that would land where no
    // warning is drawn stays on this screen.
    if ((($off_sale_warning ?? '') !== '') && !in_array($notice_form, array('view_product_groups', 'view_products', 'edit_product_group'), true)) {
        $location = $form_url;
        $notice_form = 'edit_product_group';
    }

    if (($notice_form !== '') && ($product_group_notice !== '')) {
        $notice_liveform = new liveform($notice_form);
        $notice_liveform->add_notice($product_group_notice);

        if (($off_sale_warning ?? '') !== '') {
            $notice_liveform->add_warning($off_sale_warning);
        }
    }

    header('Location: ' . URL_SCHEME . HOSTNAME . $location);
}
?>