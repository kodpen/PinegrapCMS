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
// link, hand-typed URL, row deleted meanwhile, an id sent as an array): a
// "not found" screen instead of PHP notices from the unchecked row below or
// an error page.
$id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM product_groups WHERE id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

include_once('liveform.class.php');
$liveform = new liveform('duplicate_product_group');

$product_group = db_item(
    "SELECT
        id,
        name
    FROM product_groups
    WHERE id = '" . $id . "'");

// If the product group could not be found, then output error.
if ($product_group['id'] == '') {
    output_error(lang('Sorry, that product group could not be found.'));
}

// The form posts back to its own address, so the posted id must be the
// address's: the hidden field is written from the address, never from a
// form an earlier visit left in the session.
if ($product_group['id'] != ($_GET['id'] ?? '')) {
    output_error(lang('Sorry, something went wrong, try again.'));
}

// A group in the Recycle Bin is not changed, copies included: its
// sub-groups are all in the bin too, so a copy would come out live and
// without them.
if (pg_catalog_group_binned($id)) {
    output_error(lang('This product group is in the Recycle Bin. Restore it from the Recycle Bin in the Catalog Manager before changing it.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

// If the form has not just been submitted, then output form.
if (!$_POST) {
    // What a copy can take along: the sub-groups and products directly
    // inside the group, Recycle Bin items left out as the copy leaves them.
    $sub_group_count = (int) db_value(
        "SELECT COUNT(*)
        FROM product_groups
        WHERE parent_id = '" . $id . "'" . pg_catalog_bin_live_sql('product_groups'));

    $product_count = (int) db_value(
        "SELECT COUNT(*)
        FROM products_groups_xref
        JOIN products ON products_groups_xref.product = products.id
        WHERE products_groups_xref.product_group = '" . $id . "'" . pg_catalog_bin_live_sql('products'));

    $summary_row = function ($label, $value, $last = false) {
        return '
                                            <div class="d-flex justify-content-between gap-3 py-2' . ($last ? '' : ' border-bottom') . '">
                                                <dt class="fw-normal">' . h($label) . '</dt>
                                                <dd class="mb-0 fw-bold text-end text-break">' . $value . '</dd>
                                            </div>';
    };

    echo
    pg_page_shell([
        'title'=> lang('Duplicate Product Group'),
        'extra classes'=>'products pg-measure-edit',
        'icon'=>'store',
        'heading'=>lang('Duplicate Product Group'),
        // The shell escapes the description, so the name goes in as it is.
        'heading_description' => lang(array('string' => 'Duplicate “{var:1}”. Please select any additional items that you want to duplicate.', 'vars' => array((string) $product_group['name']))),
        'cancel' => array('enable' => 'true', 'url' => 'edit_product_group.php?id=' . $id),
        'breadcrumb' => array(
            array('label' => lang('Product Groups'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_product_groups.php'),
            array('label' => lang('Edit Product Group'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_product_group.php?id=' . $id),
            array('label' => lang('Duplicate Product Group')),
        ),
    ]) . '
<main id="content" class="container-fluid">
                ' . $liveform->output_errors() . '
                ' . $liveform->get_warnings() . '
                ' . $liveform->output_notices() . '

                <form method="post">
                    ' . get_token_field() . '
                    <input type="hidden" name="id" value="' . $id . '">
                    <div class="row">
                        <div class="col-12 lg:col-8 2xl:col-9 order-1">
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Duplicate Options') . '
                                </h2>
                                <div class="card-body pt-0">
                                    <div class="form-field my-4">
                                        <div class="switch">' . $liveform->output_field(array('type' => 'checkbox', 'id' => 'duplicate_product_groups', 'name' => 'duplicate_product_groups', 'value' => '1', 'class' => 'no-bs')) . '</div>
                                        <label class="" for="duplicate_product_groups">' . lang('Also duplicate Product Groups inside this Product Group') . '.</label>
                                    </div>
                                    <div class="form-field my-4">
                                        <div class="switch">' . $liveform->output_field(array('type' => 'checkbox', 'id' => 'duplicate_products', 'name' => 'duplicate_products', 'value' => '1', 'class' => 'no-bs')) . '</div>
                                        <label class="" for="duplicate_products">' . lang('Also duplicate Products inside this Product Group') . '.</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-12 lg:col-4 2xl:col-3 order-2">
                            <!-- 3.3rem: the fixed control panel header covers the top of the window. -->
                            <div class="position-sticky" style="top:3.3rem;">
                                <div class="card mb-7">
                                    <h2 class="card-header bg-reset border-0 pg-title-section">
                                        ' . lang('Summary') . '
                                    </h2>
                                    <div class="card-body pt-0">
                                        <dl class="mb-0">'
        . $summary_row(lang('Product Group'), '<a href="edit_product_group.php?id=' . $id . '">' . h((string) $product_group['name']) . '</a>')
        . $summary_row(lang('Product Groups'), (string) $sub_group_count)
        . $summary_row(lang('Products'), (string) $product_count, true) . '
                                        </dl>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                            <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                                <div class="container">
                                    <div class="btn-group flex-wrap justify-content-center">
                                        <button type="submit" id="submit_duplicate" name="submit_duplicate" value="Duplicate" class="btn my-1 btn-solid theme-success"><span class="material-icons me-3">control_point_duplicate</span><span class="pg-btn-label">' . lang(array('string'=>'Duplicate') ) . '</span></button>
                                    </div>
                                </div>
                            </nav>
                        </div>
                    </div>
                </form>
</main>' .
    output_footer();
        
    $liveform->remove_form();

// Otherwise the form has been submitted, so process it.
} else {
    validate_token_field();

    $liveform->add_fields_to_session();

    if ($liveform->get_field_value('duplicate_product_groups') == 1) {
        $duplicate_product_groups = true;
    } else {
        $duplicate_product_groups = false;
    }

    if ($liveform->get_field_value('duplicate_products') == 1) {
        $duplicate_products = true;
    } else {
        $duplicate_products = false;
    }

    // Create an array that will be used as a global variable
    // inside the next function in order to keep track of which products
    // have already been duplicated, so the same product is not duplicated
    // multiple times.  The key/index of the array is the old product id
    // and the value is the new product id.
    $duplicated_products = array();

    // Create a function that can be used to duplicate a product group
    // and, optionally, all product groups and products under that product group.
    // This function uses recursion to go through the tree of product groups.
    function duplicate_product_group($properties)
    {
        global $duplicated_products;

        $product_group_id = $properties['product_group_id'];
        $parent_product_group_id = $properties['parent_product_group_id'] ?? '';
        $duplicate_product_groups = $properties['duplicate_product_groups'];
        $duplicate_products = $properties['duplicate_products'];

        // Get product group info in order to duplicate it.
        $product_group = db_item(
            "SELECT
                id,
                name,
                enabled,
                parent_id,
                sort_order,
                short_description,
                full_description,
                details,
                code,
                keywords,
                image_name,
                display_type,
                featured,
                featured_sort_order,
                new_date,
                address_name,
                title,
                meta_description,
                meta_keywords,
                attributes
            FROM product_groups
            WHERE id = '$product_group_id'");

        // If the user selected to duplicate product groups,
        // then get child product groups in order to duplicate them later.
        // We do this now before we duplicate the main product group,
        // because if the user selected to duplicate the root group,
        // we are going to place the duplicated root in the root,
        // and don't want to consider that as an original child in order
        // to avoid extra duplication.
        if ($duplicate_product_groups == true) {
            $child_product_groups = db_items(
                "SELECT id
                FROM product_groups
                WHERE parent_id = '" . $product_group['id'] . "'" . pg_catalog_bin_live_sql('product_groups') . "
                ORDER BY sort_order ASC");
        }

        // Create array that will be used to store information for new product group
        // that will be created.
        $new_product_group = array();

        // If the parent product group id is blank, then that means this is the first
        // time this function has run, so we are dealing with the top-level product
        // group that the user selected to duplicate, so determine what the parent
        // of the new duplicated product group should be.
        if ($parent_product_group_id == '') {
            // If the user has selected the root product group to be duplicated,
            // then set the parent product group for the new duplicated group
            // to be the root product group, because there should only be one root
            // product group.
            if ($product_group['parent_id'] == 0) {
                $new_product_group['parent_id'] = $product_group['id'];

            // Otherwise the user has not selected the root group,
            // so use the same parent group as the group we are duplicating.
            } else {
                $new_product_group['parent_id'] = $product_group['parent_id'];
            }

            // For the top-level product group that the user selected to duplicate
            // we create a unique name (e.g. [1] on the end), so that the user
            // can easily distinguish the new group from the old one.  We don't change
            // the name for child product groups though.
            $new_product_group['name'] = get_unique_name(array(
                'name' => $product_group['name'],
                'type' => 'product_group'));

        // Otherwise the parent product group is not blank, so use it.
        } else {
            $new_product_group['parent_id'] = $parent_product_group_id;

            $new_product_group['name'] = $product_group['name'];
        }

        // If the address name is NOT blank then use that value for the address name.
        if ($product_group['address_name'] != '') {
            $new_product_group['address_name'] = $product_group['address_name'];
            
        // Otherwise if the short description is NOT blank then use that value.
        } elseif ($product_group['short_description'] != '') {
            $new_product_group['address_name'] = $product_group['short_description'];
            
        // Otherwise use the name as the value.
        } else {
            $new_product_group['address_name'] = $product_group['name'];
        }
        
        // Prepare the address name for the database.
        $new_product_group['address_name'] = prepare_catalog_item_address_name($new_product_group['address_name']);

        // Create new product group.
        db(
            "INSERT INTO product_groups (
                name,
                enabled,
                parent_id,
                sort_order,
                short_description,
                full_description,
                details,
                code,
                keywords,
                image_name,
                display_type,
                featured,
                featured_sort_order,
                new_date,
                address_name,
                title,
                meta_description,
                meta_keywords,
                attributes,
                user,
                timestamp)
            VALUES (
                '" . escape($new_product_group['name']) . "',
                '" . e($product_group['enabled']) . "',
                '" . $new_product_group['parent_id'] . "',
                '" . escape($product_group['sort_order']) . "',
                '" . escape($product_group['short_description']) . "',
                '" . escape($product_group['full_description']) . "',
                '" . escape($product_group['details']) . "',
                '" . escape($product_group['code']) . "',
                '" . escape($product_group['keywords']) . "',
                '" . escape($product_group['image_name']) . "',
                '" . escape($product_group['display_type']) . "',
                '" . escape($product_group['featured']) . "',
                '" . escape($product_group['featured_sort_order']) . "',
                '" . escape($product_group['new_date']) . "',
                '" . escape($new_product_group['address_name']) . "',
                '" . escape($product_group['title']) . "',
                '" . escape($product_group['meta_description']) . "',
                '" . escape($product_group['meta_keywords']) . "',
                '" . escape($product_group['attributes']) . "',
                '" . USER_ID . "',
                UNIX_TIMESTAMP())");
        
        $new_product_group['id'] = mysqli_insert_id(db::$con);
        pg_audit_record('create', 'product_groups', (int) $new_product_group['id']);
        pg_audit_copied('product_groups', (int) $new_product_group['id'], (int) $product_group['id']);

        // If the user selected to duplicate product groups,
        // then loop through the child product groups in order to duplicate them.
        if ($duplicate_product_groups == true) {
            foreach ($child_product_groups as $child_product_group) {
                duplicate_product_group(array(
                    'product_group_id' => $child_product_group['id'],
                    'parent_product_group_id' => $new_product_group['id'],
                    'duplicate_product_groups' => $duplicate_product_groups,
                    'duplicate_products' => $duplicate_products));
            }
        }

        // Get all products that are in this product group,
        // in order to add products to new group. Products in the
        // Recycle Bin are left out, as Edit Product Group leaves them out.
        $product_references = db_items(
            "SELECT
                products_groups_xref.product AS id,
                products_groups_xref.sort_order,
                products_groups_xref.featured,
                products_groups_xref.featured_sort_order,
                products_groups_xref.new_date
            FROM products_groups_xref
            JOIN products ON products.id = products_groups_xref.product
            WHERE products_groups_xref.product_group = '" . $product_group['id'] . "'" . pg_catalog_bin_live_sql('products'));

        // Original product id => its copy, for the variant set part below.
        $product_map = array();

        // Loop through the products in order to add them to new group.
        foreach ($product_references as $product_reference) {
            // If the user selected to duplicate products, then deal with that.
            if ($duplicate_products == true) {
                // If this product has already been duplicated
                // as part of this duplication process,
                // then just use that new product (no need to duplicate again).
                if (isset($duplicated_products[$product_reference['id']]) == true) {
                    $product_id = $duplicated_products[$product_reference['id']];

                // Otherwise this product has not already been duplicated, so duplicate it.
                } else {
                    $product_id = duplicate_product($product_reference['id']);
                    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_copy_parts.php');
                    pg_product_copy_parts($product_reference['id'], $product_id);

                    // duplicate_product() links the copy to every group the
                    // original is in. The copy belongs only to the new groups,
                    // which the insert below links it to.
                    if ((int) $product_id > 0) {
                        db("DELETE FROM products_groups_xref WHERE product = '" . e((int) $product_id) . "'");
                    }

                    $duplicated_products[$product_reference['id']] = $product_id;
                }

                $product_map[(int) $product_reference['id']] = (int) $product_id;

            // Otherwise the user did not select to duplicate products,
            // so just add existing product to new group we created.
            } else {
                $product_id = $product_reference['id'];
            }

            // Add product to new group that we created.
            db(
                "INSERT INTO products_groups_xref (
                    product,
                    product_group,
                    sort_order,
                    featured,
                    featured_sort_order,
                    new_date)
                VALUES (
                    '$product_id',
                    '" . $new_product_group['id'] . "',
                    '" . $product_reference['sort_order'] . "',
                    '" . $product_reference['featured'] . "',
                    '" . $product_reference['featured_sort_order'] . "',
                    '" . $product_reference['new_date'] . "')");
        }

        // Duplicate attribute associations with this product group.
        
        $attributes = db_items(
            "SELECT
                attribute_id,
                sort_order,
                default_option_id
            FROM product_groups_attributes_xref
            WHERE (product_group_id = '" . $product_group['id'] . "')" . pg_product_attribute_several_sql('attribute_id'));

        foreach ($attributes as $attribute) {
            db(
                "INSERT INTO product_groups_attributes_xref (
                    product_group_id,
                    attribute_id,
                    sort_order,
                    default_option_id)
                VALUES (
                    '" . $new_product_group['id'] . "',
                    '" . $attribute['attribute_id'] . "',
                    '" . $attribute['sort_order'] . "',
                    '" . (int) $attribute['default_option_id'] . "')");
        }

        // The form settings, price rules and form template of a variant set,
        // which the column list above does not name.
        pg_variant_set_copy($product_group['id'], $new_product_group['id'], $product_map);

        // Duplicate the extra images associated with this product group.
        $images = db_items(
            "SELECT file_name
            FROM product_groups_images_xref
            WHERE product_group = '" . $product_group['id'] . "'");

        foreach ($images as $image) {
            db(
                "INSERT INTO product_groups_images_xref (
                    product_group,
                    file_name)
                VALUES (
                    '" . $new_product_group['id'] . "',
                    '" . e($image['file_name']) . "')");
        }

        return $new_product_group['id'];
    }

    $new_product_group_id = duplicate_product_group(array(
        'product_group_id' => $product_group['id'],
        'duplicate_product_groups' => $duplicate_product_groups,
        'duplicate_products' => $duplicate_products));

    // Each product copy is a new product to webhooks and flows, as a copy
    // made by Edit Product's Duplicate or Duplicate Products is.
    if ($duplicated_products) {
        pg_product_announce_created(array_values(array_filter(array_map('intval', $duplicated_products))));
    }

    // Update tag clouds.

    $search_results_pages = array();
        
    // get data from all search result pages that have "search products" enabled
    $query = "SELECT page_id, product_group_id FROM search_results_pages WHERE search_catalog_items = '1'";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
    while($row = mysqli_fetch_assoc($result)) {
        $search_results_pages[] = $row;
    }
    
    $search_results_pages_using_parent_product_group = array();
    
    // loop through each search result page to get the search results page ids that uses this product group
    foreach ($search_results_pages as $search_results_page) {
        $search_results_page_product_groups = array();
        
        // get the product groups inside of this product group
        $search_results_page_product_groups = get_product_groups_in_product_group_tree($search_results_page['product_group_id']);
        
        // loop through the product groups to see if any of them match this one, and if there is a match then add it to the array
        foreach ($search_results_page_product_groups as $search_results_page_product_group) {
            if ($search_results_page_product_group['id'] == $new_product_group_id) {
                $search_results_pages_using_parent_product_group[] = $search_results_page;
            }
        }
    }
    
    // loop through the search result pages for the parent product group and delete then re-build it's tag cloud
    foreach($search_results_pages_using_parent_product_group as $search_results_page) {
        delete_tag_cloud_keywords_for_search_results_page($search_results_page['page_id']);
        update_tag_cloud_keywords_for_search_results_page_product_group($search_results_page['page_id'], $search_results_page['product_group_id']);
    }

    log_activity(lang(array('string'=>'product group ({var:1}) was duplicated','vars'=>array($product_group['name']) )), $_SESSION['sessionusername']);

    // Clear what an earlier visit left in the form first, then queue the
    // notice, so Edit Product Group prints it.
    $liveform_edit_product_group = new liveform('edit_product_group');
    $liveform_edit_product_group->remove_form();
    $liveform_edit_product_group->add_notice(lang('The product group has been duplicated, and you are now editing the duplicate.') . ($duplicated_products ? pg_product_copy_barcode_notice(array_keys($duplicated_products)) : ''));

    // The choices of this duplicate are done with; left in the session they
    // would come back ticked on the next group's Duplicate screen.
    $liveform->remove_form();

    go(PATH . SOFTWARE_DIRECTORY . '/edit_product_group.php?id=' . $new_product_group_id);
}
?>