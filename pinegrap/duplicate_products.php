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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/duplicate_product_list.php');

$liveform = new liveform('view_products');
$user = validate_user();
validate_ecommerce_access($user);

//   $liveform->mark_error("error yitle","error descrition");
//   $liveform->add_warning("warning title");
//   $liveform->add_notice("notice title");

if (!$_POST) {
    // If there is a filter then store it in a session
    if ($_GET['filter'] ?? '') {
        $_SESSION['software']['view_products']['filter'] = $_GET['filter'];
    }

    // if filter session is blank then set it to the default all products
    if (($_SESSION['software']['view_products']['filter'] ?? '') == '') {
        $_SESSION['software']['view_products']['filter'] = 'all_products';
    }

    // The product export is the Products screen's (export_products_f.php),
    // so an old link to an export here gets that one.
    if (($_GET['submit_data'] ?? '') == 'Export Products') {
        go(PATH . SOFTWARE_DIRECTORY . '/view_products.php?submit_data=Export+Products');
    } else {
        $filter = pg_duplicate_product_list_filter($_SESSION['software']['view_products']['filter']);
        $views = pg_duplicate_product_list_views();
        $view = $views[$filter] ?? $views['all_products'];
        $heading = $view['heading'];
        $subheading = $view['subheading'];

        // The list table driver prints the first rows; the next ones come
        // from its list_table_rows action (includes/panel/lists.php) as the
        // list scrolls.
        $list_source = pg_duplicate_product_list_source($user, array('filter' => $filter));
        $list_page = ($list_source === null) ? false : pg_list_table_page($list_source, array(), null);

        if ($list_page === false) {
            output_error(lang('Query failed.'));
        }

        // The site's own attribute options, one group per attribute: the
        // chosen option replaces the copied product's option of that
        // attribute. No field at all on a site without attribute options.
        $output_option_field = '';
        $attribute_options = db_items(
            "SELECT
                product_attribute_options.id,
                product_attribute_options.label,
                product_attribute_options.product_attribute_id,
                product_attributes.name AS attribute_name,
                product_attributes.label AS attribute_label
            FROM product_attribute_options
            INNER JOIN product_attributes ON product_attributes.id = product_attribute_options.product_attribute_id
            ORDER BY product_attributes.name, product_attributes.id, product_attribute_options.sort_order, product_attribute_options.id");

        // An option of a way to look at the product stands for one of its
        // pictures, which no other option can take the place of.
        $view_ids = pg_product_attribute_role_ids(PG_ATTRIBUTE_ROLE_VIEW);
        $attribute_options = array_filter((array) $attribute_options, function ($attribute_option) use ($view_ids) {
            return !in_array((int) $attribute_option['product_attribute_id'], $view_ids, true);
        });

        if ($attribute_options) {
            $output_option_groups = '';
            $attribute_id = null;

            foreach ($attribute_options as $attribute_option) {
                if ($attribute_option['product_attribute_id'] !== $attribute_id) {
                    $output_option_groups .= (($attribute_id !== null) ? '</optgroup>' : '')
                        . '<optgroup label="' . h(pg_product_attribute_title($attribute_option['attribute_label'], $attribute_option['attribute_name'])) . '">';
                    $attribute_id = $attribute_option['product_attribute_id'];
                }

                $output_option_groups .= '<option value="' . (int) $attribute_option['id'] . '">' . h(pg_product_attribute_value_text($attribute_option['product_attribute_id'], $attribute_option['label'])) . '</option>';
            }

            $output_option_field = '
                                        <div class="col-12 md:col-6">
                                            <div class="form-field">
                                                <label class="form-label" for="option_id">' . h(lang('Product Attribute')) . '</label>
                                                <select class="form-control" id="option_id" name="option_id">
                                                    <option value="">' . h(lang('Do not change')) . '</option>
                                                    ' . $output_option_groups . '</optgroup>
                                                </select>
                                            </div>
                                        </div>';
        }

        $output = '
                    <div class="row">
                <div class="col-12">
                    ' . $liveform->output_errors() . '
                    ' . $liveform->get_warnings() . '
                    ' . $liveform->output_notices() . '
                    ' . pg_screen_toolbar(array(
                        'search' => array(pg_list_table_search_box('duplicate_products'), pg_list_sort_menu('duplicate_products.php', pg_list_table_sort_columns($list_source['columns']), $list_source['levels'], pg_duplicate_product_list_sort_default($filter))),
                    )) . '
                    <form name="form" action="duplicate_products.php" method="post">
                        ' . get_token_field() . '
                        <input type="hidden" name="action">
                        <input type="hidden" name="selection">
                        <input type="hidden" name="edit_enabled">
                        <input type="hidden" name="edit_allowed_zones">
                        <input type="hidden" name="edit_disallowed_zones">
                        <input type="hidden" name="edit_change_price_method">
                        <input type="hidden" name="edit_price_value">
                        <input type="hidden" name="edit_inventory">
                        <input type="hidden" name="edit_inventory_quantity_process">
                        <input type="hidden" name="edit_tax_rate_method">
                        <input type="hidden" name="edit_tax_rate_value">
                        <input type="hidden" name="edit_inventory_quantity">
                        <div class="card pg-card my-7">
                            <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Duplicate Options')) . '</h2>
                            <div class="card-body">
                                <p class="mb-5">' . h(lang('The new letter replaces the 1 character removed from the ID and Product Name fields.')) . '</p>
                                <div class="row g-5">
                                    <div class="col-12 md:col-3">
                                        <div class="form-field">
                                            <label class="form-label" for="lettertodelete">' . h(lang('Number of Letters to Remove')) . '</label>
                                            <input type="number" class="form-control" id="lettertodelete" name="lettertodelete" value="1" min="1" aria-describedby="lettertodelete_help" />
                                            <div class="form-text" id="lettertodelete_help">' . h(lang('Add +1 for each space as well')) . '</div>
                                        </div>
                                    </div>
                                    <div class="col-12">
                                        <div class="form-field">
                                            <label class="form-label" for="newletter">' . h(lang('Word or Letter to Add')) . '</label>
                                            <input type="text" class="form-control" id="newletter" name="newletter" />
                                        </div>
                                    </div>
                                    ' . $output_option_field . '
                                </div>
                            </div>
                        </div>
                        ' . pg_list_table_html($list_source, $list_page, $heading, '<button type="submit" value="Duplicate Selected" class="btn btn-sm btn-solid theme-secondary"><i class="bi bi-copy me-1" aria-hidden="true"></i>' . h(lang('Duplicate Selected')) . '</button>') . '
                    </form>
                </div>
            </div>
        ';

        print pg_page_shell([
        'title'=> $heading,
        'extra classes'=>'products pg-measure-list',
        'icon'=>'store',
        'heading'=>$heading,
        'heading_description' => ($subheading ?? '')
    ]) . '<main id="content" class="container-fluid">' . $output . _pg_lightbox_assets_once() . '</main>
    <script>
        // The copy takes what the list has selected: the driver keeps it by
        // product, or as the whole list, however many rows are loaded.
        (function () {
            var root = document.querySelector(\'.pg-list-table[data-pg-list-table="duplicate_products"]\');

            if (root) {
                root.addEventListener(\'pg-list-table:selection\', function (event) {
                    document.form.selection.value = JSON.stringify(event.detail.payload);
                });
            }
        }());
    </script>' . pg_js_bundle_tags('assets/js/pg_list_table.min.js') . output_footer();
        $liveform->remove_form('view_products');
    }
}else{

    // The form above carries the token; a POST from anywhere else is refused
    // before a single product is copied.
    validate_token_field();

    // $option is the assortment option row (id, product_attribute_id) checked
    // below before anything is copied, or an empty array for "Do not Change".
    function duplicate_products($id,$lettertodelete,$newletter,$option) {
        // get original product's info
        $result = db_q("SELECT * FROM products WHERE id = ?", array((string) $id)) or output_error(lang('Query failed'));
        $row                   = mysqli_fetch_assoc($result);
        $original_product_name = $row['name'];
        // The original's code with its last letter swapped, made unique as it
        // is: cutting the "[1]" off the original's unique name gave a code a
        // second run, or another original ending the same, already held.
        $product_name          = get_unique_name(array(
            'name' => pg_duplicate_products_base_name($row['name'], $newletter),
            'type' => 'product'
        ));
        // get_unique_name() looks at product codes only; a code that is
        // another product's barcode (a store using the EAN as the SKU) takes
        // the next [n] too, as the product screen refuses that overlap.
        $tries = 0;

        while (pg_product_name_holder($product_name) && ($tries < 100)) {
            $product_name = get_unique_name(array(
                'name' => pg_bracket_suffix_name($product_name, pg_unique_name_limit('product')),
                'type' => 'product'
            ));
            $tries++;
        }
        // An emptied field or a value that is not a count of at least one falls
        // back to the field's default; negating a non-numeric string below
        // would end the request with a TypeError on PHP 8.
        if (!is_numeric($lettertodelete) || ($lettertodelete < 1)) {
            $lettertodelete = 1;
        }

        $lettertodelete = (int) $lettertodelete;

        // Letters, not bytes: a Turkish description keeps whole letters.
        $short_description = pg_duplicate_products_description($row['short_description'], $lettertodelete, $newletter);
        // The copy's address follows the copy's own description (else its
        // code): made from the original's, it read as the original's plus "[1]".
        $address_name = prepare_catalog_item_address_name(pg_duplicate_products_address_source($short_description, $product_name, $id));

        // products.compare_at_price (2026.11.0) is copied where the table has
        // it, which the SELECT * above shows: the copy starts with the
        // original's "was" price as it starts with its price.
        $compare_at_column = array_key_exists('compare_at_price', $row) ? 'compare_at_price,' : '';
        $compare_at_value  = array_key_exists('compare_at_price', $row) ? pg_compare_at_price_sql($row['compare_at_price']) . ',' : '';

        // products.hs_code and origin_country (2026.11.0) the same way.
        $customs = pg_product_customs_copy_sql($row);

        // products.ai_fields, vat_exemption_code and the bundle columns the
        // same way (pg_product_copy_extra_sql(), shared with
        // duplicate_product()): the copy keeps the marks of the texts it
        // writes unchanged; the short description, whose last letters are
        // replaced, keeps its mark only if it is still the same.
        $extra = pg_product_copy_extra_sql($row, pg_ai_fields_copy('product', $row, array(
            'short_description' => $short_description,
            'full_description'  => $row['full_description'],
            'title'             => $row['title'],
            'meta_description'  => $row['meta_description'],
        )));
        // The copy's own day (products.created_timestamp), never the original's.
        $day_added = pg_product_day_added_insert_sql();
        $is_bundle = !empty($row['bundle']);

        // insert row into product table
        $query        = "INSERT INTO products (
    
                name,
    
                enabled,
    
                short_description,
    
                full_description,
    
                details,
    
                code,
    
                keywords,
    
                image_name,
    
                price,
    
                taxable,

                tax_rate,
    
                contact_group_id,
    
                order_receipt_bcc_email_address,
    
                email_page,
    
                email_bcc,
    
                order_receipt_message,
    
                required_product,
    
                selection_type,
    
                default_quantity,
    
                minimum_quantity,
    
                maximum_quantity,
    
                address_name,
    
                title,
    
                meta_description,
    
                meta_keywords,
    
                inventory,
    
                inventory_quantity,
    
                backorder,
    
                out_of_stock_message,
    
                shippable,
    
                weight,
    
                primary_weight_points,
    
                secondary_weight_points,
    
                length,
    
                width,
    
                height,
    
                container_required,
    
                preparation_time,
    
                free_shipping,
    
                extra_shipping_cost,
    
                commissionable,
    
                commission_rate_limit,
    
                recurring,
    
                recurring_schedule_editable_by_customer,
    
                start,
    
                number_of_payments,
    
                payment_period,
    
                recurring_profile_disabled_perform_actions,
    
                recurring_profile_disabled_expire_membership,
    
                recurring_profile_disabled_revoke_private_access,
    
                recurring_profile_disabled_email,
    
                recurring_profile_disabled_email_subject,
    
                recurring_profile_disabled_email_page_id,
    
                sage_group_id,
    
                membership_renewal,
    
                grant_private_access,
    
                private_folder,
    
                private_days,
    
                send_to_page,
    
                reward_points,
    
                gift_card,
    
                gift_card_email_subject,
    
                gift_card_email_format,
    
                gift_card_email_body,
    
                gift_card_email_page_id,
    
                submit_form,
    
                submit_form_custom_form_page_id,
    
                submit_form_create,
    
                submit_form_update,
    
                submit_form_update_where_field,
    
                submit_form_update_where_value,
    
                submit_form_quantity_type,
    
                add_comment,
    
                add_comment_page_id,
    
                add_comment_message,
    
                add_comment_name,
    
                add_comment_only_for_submit_form_update,
    
                form,
    
                form_name,
    
                form_label_column_width,
    
                form_quantity_type,
    
                custom_field_1,
    
                custom_field_2,
    
                custom_field_3,
    
                custom_field_4,
    
                notes,
    
                google_product_category,
    
                gtin,
    
                brand,
    
                mpn,
    
                " . $day_added['columns'] . "
    
                " . $compare_at_column . "
    
                " . $customs['columns'] . "
    
                " . $extra['columns'] . "
    
                user,
    
                timestamp)
    
            VALUES (
    
                '" . escape($product_name) . "',
    
                '" . escape($row['enabled']) . "',
    
                '" . escape($short_description) . "',
    
                '" . escape($row['full_description']) . "',
    
                '" . escape($row['details']) . "',
    
                '" . escape($row['code']) . "',
    
                '" . escape($row['keywords']) . "',
    
                '" . escape($row['image_name']) . "',
    
                '" . escape($row['price']) . "',
    
                '" . escape($row['taxable']) . "',

                " . (($row['tax_rate'] === null) ? 'NULL' : "'" . escape($row['tax_rate']) . "'") . ",
    
                '" . escape($row['contact_group_id']) . "',
    
                '" . escape($row['order_receipt_bcc_email_address']) . "',
    
                '" . escape($row['email_page']) . "',
    
                '" . escape($row['email_bcc']) . "',
    
                '" . escape($row['order_receipt_message']) . "',
    
                '" . escape($row['required_product']) . "',
    
                '" . escape($row['selection_type']) . "',
    
                '" . escape($row['default_quantity']) . "',
    
                '" . escape($row['minimum_quantity']) . "',
    
                '" . escape($row['maximum_quantity']) . "',
    
                '" . escape($address_name) . "',
    
                '" . escape($row['title']) . "',
    
                '" . escape($row['meta_description']) . "',
    
                '" . escape($row['meta_keywords']) . "',
    
                '" . escape($row['inventory']) . "',
    
                '" . escape($row['inventory_quantity']) . "',
    
                '" . escape($row['backorder']) . "',
    
                '" . escape($row['out_of_stock_message']) . "',
    
                '" . escape($row['shippable']) . "',
    
                '" . escape($row['weight']) . "',
    
                '" . escape($row['primary_weight_points']) . "',
    
                '" . escape($row['secondary_weight_points']) . "',
    
                '" . e($row['length']) . "',
    
                '" . e($row['width']) . "',
    
                '" . e($row['height']) . "',
    
                '" . e($row['container_required']) . "',
    
                '" . escape($row['preparation_time']) . "',
    
                '" . escape($row['free_shipping']) . "',
    
                '" . escape($row['extra_shipping_cost']) . "',
    
                '" . escape($row['commissionable']) . "',
    
                '" . escape($row['commission_rate_limit']) . "',
    
                '" . escape($row['recurring']) . "',
    
                '" . escape($row['recurring_schedule_editable_by_customer']) . "',
    
                '" . escape($row['start']) . "',
    
                '" . escape($row['number_of_payments']) . "',
    
                '" . escape($row['payment_period']) . "',
    
                '" . escape($row['recurring_profile_disabled_perform_actions']) . "',
    
                '" . escape($row['recurring_profile_disabled_expire_membership']) . "',
    
                '" . escape($row['recurring_profile_disabled_revoke_private_access']) . "',
    
                '" . escape($row['recurring_profile_disabled_email']) . "',
    
                '" . escape($row['recurring_profile_disabled_email_subject']) . "',
    
                '" . escape($row['recurring_profile_disabled_email_page_id']) . "',
    
                '" . escape($row['sage_group_id']) . "',
    
                '" . escape($row['membership_renewal']) . "',
    
                '" . escape($row['grant_private_access']) . "',
    
                '" . escape($row['private_folder']) . "',
    
                '" . escape($row['private_days']) . "',
    
                '" . escape($row['send_to_page']) . "',
    
                '" . escape($row['reward_points']) . "',
    
                '" . escape($row['gift_card']) . "',
    
                '" . escape($row['gift_card_email_subject']) . "',
    
                '" . escape($row['gift_card_email_format']) . "',
    
                '" . escape($row['gift_card_email_body']) . "',
    
                '" . escape($row['gift_card_email_page_id']) . "',
    
                '" . escape($row['submit_form']) . "',
    
                '" . escape($row['submit_form_custom_form_page_id']) . "',
    
                '" . escape($row['submit_form_create']) . "',
    
                '" . escape($row['submit_form_update']) . "',
    
                '" . e($row['submit_form_update_where_field']) . "',
    
                '" . e($row['submit_form_update_where_value']) . "',
    
                '" . e($row['submit_form_quantity_type']) . "',
    
                '" . escape($row['add_comment']) . "',
    
                '" . escape($row['add_comment_page_id']) . "',
    
                '" . escape($row['add_comment_message']) . "',
    
                '" . escape($row['add_comment_name']) . "',
    
                '" . escape($row['add_comment_only_for_submit_form_update']) . "',
    
                '" . escape($row['form']) . "',
    
                '" . escape($row['form_name']) . "',
    
                '" . escape($row['form_label_column_width']) . "',
    
                '" . escape($row['form_quantity_type']) . "',
    
                '" . escape($row['custom_field_1']) . "',
    
                '" . escape($row['custom_field_2']) . "',
    
                '" . escape($row['custom_field_3']) . "',
    
                '" . escape($row['custom_field_4']) . "',
    
                '" . escape($row['notes']) . "', 
    
                '" . escape($row['google_product_category']) . "',
    
                '" . escape($row['gtin']) . "',
    
                '" . escape($row['brand']) . "', 
    
                '" . escape($row['mpn']) . "',
    
                " . $day_added['values'] . "
    
                " . $compare_at_value . "

                " . $customs['values'] . "
    
                " . $extra['values'] . "
    
                '" . USER_ID . "',
    
                UNIX_TIMESTAMP())";
        $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed'));
        $new_product_id = mysqli_insert_id(db::$con);
        // get allowed zones for product that we are duplicating
        $query          = "SELECT zone_id FROM products_zones_xref WHERE product_id = ?";
        $result = db_q($query, array((string) $id)) or output_error(lang('Query failed.'));
        while ($row = mysqli_fetch_assoc($result)) {
            // insert row for allowed zone for new product
            $query = "INSERT INTO products_zones_xref (product_id, zone_id) VALUES (?, ?)";
            $result_2 = db_q($query, array((int) $new_product_id, (int) $row['zone_id'])) or output_error(lang('Query failed.'));
        }
        // get form fields for this product and duplicate them
        // form_type pinned: template rows (product_id 0 since 2026.4) must not
        // be copied onto a duplicate, and a duplicate is a standalone product
        // rather than a variant generated from somebody's template.
        $query = "SELECT * FROM form_fields WHERE (product_id = ?) AND (form_type = 'product')";
        $result = db_q($query, array((string) $id)) or output_error(lang('Query failed.'));
        $field_map = array();
        while ($row = mysqli_fetch_assoc($result)) {
            // insert row for field for new product
            $query = "INSERT INTO form_fields (
    
                    form_type,
    
                    product_id,
    
                    name,
    
                    label,
    
                    type,
    
                    sort_order,
    
                    required,
    
                    information,
    
                    default_value,
    
                    use_folder_name_for_default_value,
    
                    size,
    
                    maxlength,
    
                    wysiwyg,
    
                    `rows`, # Backticks for reserved word.
    
                    cols,
    
                    multiple,
    
                    spacing_above,
    
                    spacing_below,
    
                    user,
    
                    timestamp)
    
                VALUES (
    
                    ?,
    
                    ?,
    
                    ?,
    
                    ?,
    
                    ?,
    
                    ?,
    
                    ?,
    
                    ?,
    
                    ?,
    
                    ?,
    
                    ?,
    
                    ?,
    
                    ?,
    
                    ?,
    
                    ?,
    
                    ?,
    
                    ?,
    
                    ?,
    
                    ?,
    
                    UNIX_TIMESTAMP())";
            $result_2 = db_q($query, array((string) $row['form_type'], (string) $new_product_id, (string) $row['name'], (string) $row['label'], (string) $row['type'], (string) $row['sort_order'], (string) $row['required'], (string) $row['information'], (string) $row['default_value'], (string) $row['use_folder_name_for_default_value'], (string) $row['size'], (string) $row['maxlength'], (string) $row['wysiwyg'], (string) $row['rows'], (string) $row['cols'], (string) $row['multiple'], (string) $row['spacing_above'], (string) $row['spacing_below'], (string) USER_ID)) or output_error(lang('Query failed.'));
            $field_map[(int) $row['id']] = (int) mysqli_insert_id(db::$con);
        }
        // Choices with their administrator addresses, upload folders and pick
        // list targets, and the triggers that show a field on a choice, moved to
        // the copy's field and option ids.
        pg_cf_copy_field_choices(array_keys($field_map), $field_map, array('product_id' => (int) $new_product_id));
        // Get submit form fields, in order to duplicate them.
        $submit_form_fields = db_items("SELECT
    
                action,
    
                form_field_id,
    
                value
    
            FROM product_submit_form_fields
    
            WHERE product_id = '" . escape($id) . "'");
        foreach ($submit_form_fields as $submit_form_field) {
            db("INSERT INTO product_submit_form_fields (
    
                    product_id,
    
                    action,
    
                    form_field_id,
    
                    value)
    
                VALUES (
    
                    '$new_product_id',
    
                    '" . $submit_form_field['action'] . "',
    
                    '" . $submit_form_field['form_field_id'] . "',
    
                    '" . escape($submit_form_field['value']) . "')");
        }
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_kinds_write.php');
        // Get product attributes in order to duplicate them.
        $attributes = db_items("SELECT
    
                attribute_id,
    
                option_id,
    
                sort_order" . (pg_product_attribute_kinds_ready() ? ", image_name" : "") . "
    
            FROM products_attributes_xref
    
            WHERE product_id = '" . e($id) . "'");

        $option_written = false;

        foreach ($attributes as $attribute) {
            // The chosen assortment replaces the option of the attribute it
            // belongs to, or its options where a product can have several, and
            // is written once; every other attribute keeps the original's.
            $attribute_option_id = $attribute['option_id'];

            if ($option && ($attribute['attribute_id'] == $option['product_attribute_id'])) {
                if ($option_written) {
                    continue;
                }

                $attribute_option_id = $option['id'];
                $option_written = true;
            }

            db("INSERT INTO products_attributes_xref (
    
                    product_id,
    
                    attribute_id,
    
                    option_id,
    
                    sort_order)
    
                VALUES (
    
                    '$new_product_id',
    
                    '" . (int) $attribute['attribute_id'] . "',
    
                    '" . (int) $attribute_option_id . "',
    
                    '" . (int) $attribute['sort_order'] . "')");

            // The picture is of the original's option, not of the chosen one.
            if ((int) $attribute_option_id === (int) $attribute['option_id']) {
                pg_product_option_picture_copy($new_product_id, $attribute);
            }
        }
    
        // Get product groups in order to duplicate them.
        $products_groups = db_items("SELECT product,product_group,sort_order,featured,featured_sort_order,new_date FROM products_groups_xref WHERE product = '" . e($id) . "'");
    
        foreach ($products_groups as $products_group) {
    
            $group_sort_order = '0';
            $group_featured  = '0';
            $group_featured_sort_order  = '0';
            $group_new_date  = '0000-00-00';
            //if there is old sort_order we prepare add to products_groups_xref.
            if($products_group['sort_order']){
                $group_sort_order = $products_group['sort_order'];
            }
            //if there is old featured we prepare add to products_groups_xref.
            if($products_group['featured']){
                $group_featured = $products_group['featured'];
            }
            //if there is old featured_sort_order we prepare add to products_groups_xref.
            if($products_group['featured_sort_order']){
                $group_featured_sort_order = $products_group['featured_sort_order'];
            }
            //if there is old new_date we prepare add to products_groups_xref.
            if($products_group['new_date']){
                $group_new_date = $products_group['new_date'];
            }
            
            db("INSERT INTO products_groups_xref (
                product,
                sort_order,
                featured,
                featured_sort_order,
                new_date,
                product_group)
    
                VALUES (
                    '$new_product_id',
                    '" . $group_sort_order . "',
                    '" . $group_featured . "',
                    '" . $group_featured_sort_order . "',
                    '" . $group_new_date . "',
                    '" . $products_group['product_group'] . "')");
        }
    
        // A copy of a variant set member stays in the set only with a full
        // combination no other member holds (a chosen option can give it
        // one); otherwise it leaves the set, as Edit Product > Duplicate's
        // copy does, and keeps its attribute options and browsable groups.
        $copy_options = array();

        foreach (db_items("SELECT attribute_id, option_id FROM products_attributes_xref WHERE product_id = '" . (int) $new_product_id . "'") as $copy_attribute) {
            $copy_options[(int) $copy_attribute['attribute_id']] = (int) $copy_attribute['option_id'];
        }

        $variant_sets = db_values(
            "SELECT product_groups.id
            FROM products_groups_xref
            INNER JOIN product_groups ON product_groups.id = products_groups_xref.product_group
            WHERE products_groups_xref.product = '" . (int) $new_product_id . "'
                AND product_groups.display_type = 'select'");

        foreach ($variant_sets as $variant_set_id) {
            $variant_set_id = (int) $variant_set_id;
            $set_attributes = db_values("SELECT DISTINCT attribute_id FROM product_groups_attributes_xref WHERE product_group_id = '" . $variant_set_id . "'");
            $members = array();

            $member_rows = db_items(
                "SELECT products_attributes_xref.product_id, products_attributes_xref.attribute_id, products_attributes_xref.option_id
                FROM products_groups_xref
                INNER JOIN products_attributes_xref ON products_attributes_xref.product_id = products_groups_xref.product
                WHERE products_groups_xref.product_group = '" . $variant_set_id . "'
                    AND products_groups_xref.product != '" . (int) $new_product_id . "'");

            foreach ($member_rows as $member_row) {
                $members[(int) $member_row['product_id']][(int) $member_row['attribute_id']] = (int) $member_row['option_id'];
            }

            if (pg_duplicate_products_leaves_set($copy_options, $set_attributes, $members)) {
                db("DELETE FROM products_groups_xref WHERE product = '" . (int) $new_product_id . "' AND product_group = '" . $variant_set_id . "'");
            } else {
                // The copy's form fields stand alone; in the set they are
                // the set's, or its next change would ask everything twice.
                pg_variant_set_form_joined($variant_set_id, array($new_product_id));
            }
        }

        // The gallery pictures beside the cover, in the order they were
        // written: the table has no order column and is read back in that order.
        foreach (pg_product_more_images(array($id)) as $images) {
            foreach ($images as $image) {
                db_q("INSERT INTO products_images_xref (product, file_name) VALUES (?, ?)", array((int) $new_product_id, (string) $image));
            }
        }

        // The copy starts a price history of its own at the original's price.
        pg_price_history_record($new_product_id, 'panel');

        // The fixed prices in other markets go with the copy; without them it
        // sold there at the base price converted.
        if (function_exists('pg_market_prices_save')) {
            pg_market_prices_save($new_product_id, pg_market_prices_for_product($id));
        }

        // A bundle copy takes the same contents, then its stock and price are
        // derived from them like any bundle's instead of kept from the copied row.
        if ($is_bundle && pg_bundles_ready()) {
            pg_bundle_items_save($new_product_id, pg_bundle_items($id), $id);
            pg_bundle_refresh($new_product_id);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_copy_parts.php');
        pg_product_copy_parts($id, $new_product_id);

        pg_audit_record('create', 'products', (int) $new_product_id);

        pg_product_announce_created(array($new_product_id));
    
        return $new_product_id;
    }

    // The selected products; a submit with none selected goes back with an
    // error instead of reporting a copy that was never made.
    $products = pg_duplicate_product_list_selected_ids($user, $_POST['selection'] ?? '');

    if ($products === false) {
        output_error(lang('Query failed.'));
    }

    // Refused, not cut: half a selection would be copied without a word.
    if ($products === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');
        $liveform->mark_error('products', pg_bulk_result_limit_text());
        go(PATH . SOFTWARE_DIRECTORY . '/duplicate_products.php');
    }

    if (!$products) {
        $liveform->mark_error('products', lang('Please select at least one product.'));
        go(PATH . SOFTWARE_DIRECTORY . '/duplicate_products.php');
    }

    // The assortment is looked up once, before a single product is copied, so
    // only the id of an option that exists reaches the attribute INSERT; any
    // other value sends the user back with nothing written.
    $option = array();
    $option_id = $_POST['option_id'] ?? '';

    if ($option_id !== '') {
        if (is_string($option_id) && ctype_digit($option_id)) {
            $option = db_item(
                "SELECT id, product_attribute_id
                FROM product_attribute_options
                WHERE id = '" . e($option_id) . "'");
        }

        if (!$option || in_array((int) $option['product_attribute_id'], pg_product_attribute_role_ids(PG_ATTRIBUTE_ROLE_VIEW), true)) {
            $liveform->mark_error('option_id', lang('The selected assortment option could not be found, so no products were duplicated.'));
            go(PATH . SOFTWARE_DIRECTORY . '/duplicate_products.php');
        }
    }

    $number_of_copies = 0;
    $copied_products = array();
    $number_of_binned_products = 0;

    foreach ($products as $product) {
        // Only an existing product is copied. One in the Recycle Bin is not:
        // the list does not show it, but a selection made before it was
        // binned in another tab still posts it, and its copy would be live.
        if (!is_scalar($product) || ((int) $product <= 0) || !db_value("SELECT id FROM products WHERE id = '" . (int) $product . "'")) {
            continue;
        }

        if (pg_catalog_product_binned((int) $product)) {
            $number_of_binned_products++;
            continue;
        }

        duplicate_products((int) $product, $_POST['lettertodelete'] ?? '', $_POST['newletter'] ?? '', $option);
        $number_of_copies++;
        $copied_products[] = (int) $product;
    }

    if ($number_of_copies > 0) {
        $liveform->add_notice(lang(array('string' => '{var:1} product(s) were duplicated.', 'vars' => array($number_of_copies))) . pg_product_copy_barcode_notice($copied_products));
    }

    if ($number_of_binned_products > 0) {
        $liveform->mark_error('products', lang(array('string' => '{var:1} product(s) were not duplicated because they are in the Recycle Bin.', 'vars' => array($number_of_binned_products))));
    }

    // Nothing copied: back to the selection, where the error shows.
    if ($number_of_copies == 0) {
        if ($number_of_binned_products == 0) {
            $liveform->mark_error('products', lang('Please select at least one product.'));
        }

        go(PATH . SOFTWARE_DIRECTORY . '/duplicate_products.php');
    }

    go(PATH . SOFTWARE_DIRECTORY . '/view_products.php');
}