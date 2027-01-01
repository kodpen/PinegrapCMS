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

// Include-only: opened by its address, nothing has defined the constant.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_link_gone.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_choices_classic.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_links.php');

function get_catalog_detail($properties) {
    // Nothing of the shop is drawn while it is switched off.
    if (pg_shop_off()) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_forms.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_catalog.php');

    $page_id = $properties['page_id'];
    $editable = $properties['editable'];
    $device_type = $properties['device_type'];

    $properties = get_page_type_properties($page_id, 'catalog detail');

    $allow_customer_to_add_product_to_order = $properties['allow_customer_to_add_product_to_order'];
    $add_button_label = $properties['add_button_label'];
    $back_button_label = $properties['back_button_label'];

    $layout_type = get_layout_type($page_id);

    if ((isset($_GET['from'])) && (($_GET['from'] ?? '') == 'control_panel')) {
        return
            '<div class="software_catalog_detail">
                <p class="software_notice">' . lang('Product details will be displayed here when this page is linked to from a Catalog Page Type.') . '</p>
            </div>';
    }
    
    $form = new liveform('catalog_detail');
    
    $item = array();
    $products = array();
    
    // if a page name has been passed in the query string and if it contains a forward slash, then get the item information
    if (mb_strpos($_GET['page'], '/') !== FALSE) {
        $item = get_catalog_item_from_url();
    }

    // If an item was not found, then output error. Without an address name in the
    // page name (the catalog detail page opened on its own) no lookup was made.
    $refusal = pg_catalog_item_refusal($item);

    if ($refusal === 'missing') {
        return pg_catalog_gone_answer_html($form, error(lang('This product is no longer in our shop, or its address is not complete.'), 404)) . pg_catalog_item_gone_link_html(pg_wishlist_widget_shop_url(0));
    }

    // If the item is disabled, or is a variant set with every variant disabled, then output error.
    if ($refusal !== '') {
        return pg_catalog_gone_answer_html($form, error(lang('This product is not on sale at the moment.'), 410)) . pg_catalog_item_gone_link_html(pg_wishlist_widget_shop_url(0));
    }

    if ($item['type'] == 'product group') {
        // get product group information
        $query =
            "SELECT
                parent_id,
                name,
                image_name,
                short_description,
                full_description,
                keywords,
                details,
                code,
                address_name,
                attributes
            FROM product_groups
            WHERE id = ?";
        $result = db_q($query, array((string) $item['id'])) or output_error('Query failed.');
        
    } else {
        // get product information
        $query =
            "SELECT
                id,
                name,
                image_name,
                short_description,
                full_description,
                keywords,
                details,
                code,
                address_name,
                price,
                selection_type,
                default_quantity,
                shippable,
                inventory,
                " . pg_stock_web_sql('products') . " AS inventory_quantity,
                backorder,
                out_of_stock_message
            FROM products
            WHERE id = ?";
        $result = db_q($query, array((string) $item['id'])) or output_error('Query failed.');
    }
    
    $row = mysqli_fetch_assoc($result);

    // Not every catalog item query selects these columns.
    $item['parent_id'] = isset($row['parent_id']) ? $row['parent_id'] : '';
    // The name shown: an item saved without a Product Name has only its own name.
    $item['short_description'] = pg_product_store_name($row['short_description'], $row['name']);
    $item['full_description'] = $row['full_description'];
    $item['keywords'] = $row['keywords'];
    $item['details'] = $row['details'];

    // The pictures the page draws: none whose file was deleted. The first of
    // the gallery that is there stands in for a product's main one.
    $item_is_product = ($item['type'] != 'product group');
    $item_pictures = pg_shop_item_pictures($row['image_name'], pg_shop_gallery($item['id'], $item_is_product), $item_is_product);
    $item['image_name'] = $row['image_name'] = $item_pictures['image_name'];

    if ($item_is_product) {
        pg_shop_pictures_note(array($item['id']), $row);
    }

    $item_picture_texts = $item_is_product ? pg_shop_picture_texts(array($item['id'])) : array();

    // The code with its picture loop (^^image_loop_start^^ ... ^^image_url^^
    // ... ^^image_loop_end^^), once for each picture, or as it is without one.
    $item_picture_addresses = array();

    foreach (array_merge(array($item_pictures['image_name']), $item_pictures['gallery']) as $item_picture) {
        $item_picture_addresses[] = pg_product_picture_url($item_picture, PATH);
    }

    $item['code'] = pg_shop_code_with_pictures($row['code'], $item_picture_addresses, $item['short_description'], $item_picture_texts[(int) $item['id']] ?? array());



    
    $item['address_name'] = $row['address_name'];
    $item['attributes'] = isset($row['attributes']) ? $row['attributes'] : '';
    
    // if item is a product, then set product properties
    if ($item['type'] == 'product') {
        // A ticket of an event has no add button but the link to its dates.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_only.php');
        $row = pg_event_ticket_only_rows(array(array('id' => $item['id']) + $row))[0];
        $item['price'] = $row['price'];
        $item['selection_type'] = $row['selection_type'];
        $item['inventory'] = $row['inventory'];
        $item['inventory_quantity'] = $row['inventory_quantity'];
        $item['backorder'] = $row['backorder'];
        $item['out_of_stock_message'] = $row['out_of_stock_message'];
        
        $products[] = $row;
        
        // if the inventory is enabled for the product,
        // and the product is out of stock,
        // then append its out of stock message to the full description,
        // or, without a message, say so when the product cannot be bought
        if (
            ($item['inventory'] == 1)
            && ($item['inventory_quantity'] == 0)
        ) {
            if (($item['out_of_stock_message'] != '') && ($item['out_of_stock_message'] != '<p></p>')) {
                $item['full_description'] .= ' ' . $item['out_of_stock_message'];
            } elseif ($item['backorder'] != 1) {
                $item['full_description'] .= ' <p>' . h(lang('Out of stock')) . '</p>';
            }
        }
    }

    // If there is a full description or if attributes are enabled,
    // and edit mode is enabled, then add edit button for images.
    if (
        (($item['full_description'] != '') or $item['attributes'])
        and $editable
    ) {
        $item['full_description'] = add_edit_button_for_images(str_replace(' ' , '_', $item['type']), $item['id'], $item['full_description'], 'full_description');
    }

    // A detail page that no catalog page names has none: every key is empty.
    $catalog_page = pg_catalog_detail_shop_page(db_item(
        "SELECT
            page.page_id AS id,
            page.page_name AS name,
            catalog_pages.product_group_id
        FROM catalog_pages
        LEFT JOIN page ON catalog_pages.page_id = page.page_id
        WHERE catalog_pages.catalog_detail_page_id = '" . e($page_id) . "'
        LIMIT 1"));

    // If there is no product group selected for the catalog page,
    // then get top-level product group.
    if (!$catalog_page['product_group_id']) {
        $catalog_page['product_group_id'] = db_value("SELECT id FROM product_groups WHERE parent_id = '0'");
    }

    $keywords = array();

    // If there are keywords, then prepare them.
    if ($item['keywords'] != '') {
        // Split keywords by comma.
        $keywords = explode(',', $item['keywords']);

        // Remove white-space around all keywords.
        $keywords = array_map('trim', $keywords);

        // Remove blank keywords.
        $keywords = array_filter($keywords);

        // If there is at least one keyword, then prepare them.
        if ($keywords) {
            if ($catalog_page['id']) {
                $url_start = PATH . encode_url_path($catalog_page['name']) . '?' . $catalog_page['id'] . '_query=';
                $url_end = '&previous_url_id=' . urlencode(pg_catalog_back_id());
            }

            foreach ($keywords as $key => $value) {
                $keyword = array();
                $keyword['keyword'] = $value;

                if ($catalog_page['id']) {
                    $keyword['url'] = $url_start . urlencode($keyword['keyword']). $url_end;
                } else {
                    $keyword['url'] = '';
                }

                $keywords[$key] = $keyword;
            }
        }
    }

    // Get prices for products that have been discounted by offers,
    // so we can show the discounted price.
    $discounted_product_prices = get_discounted_product_prices();

    if ($item['type'] == 'product group') {
        $item['price_range'] = get_price_range($item['id'], $discounted_product_prices);

        // This product group is on a catalog detail screen,
        // so we know it has a select display type.
        $item['display_type'] = 'select';

        // Get all products that are in product group.
        $products = db_items(
            "SELECT
                products.id,
                products.name,
                products.short_description,
                products.image_name,
                products.price,
                products.selection_type,
                products.default_quantity,
                products.shippable,
                products.inventory,
                " . pg_stock_web_sql('products') . " AS inventory_quantity,
                products.backorder,
                products.out_of_stock_message,
                products.timestamp AS last_modified_timestamp
            FROM products_groups_xref
            LEFT JOIN products ON products.id = products_groups_xref.product
            WHERE
                (products_groups_xref.product_group = '" . escape($item['id']) . "')
                AND (products.enabled = '1')
            ORDER BY products_groups_xref.sort_order, products.name");

        // The variants' pictures, asked once for all of them.
        $products = pg_shop_rows_pictures($products);
    }

    $non_donation_products_exist = false;
    $shippable_products = false;

    // A market's fixed prices for all of them, in one query.
    pg_market_prices_read($products);

    // Loop through the products to prepare info.
    foreach ($products as $key => $product) {

        if (isset($discounted_product_prices[$product['id']])) {
            $product['discounted'] = true;
            $product['discounted_price'] = $discounted_product_prices[$product['id']];
        } else {
            $product['discounted'] = false;

            // Read for every product when its price is written out; null keeps the
            // dollar conversion below treating it as "no discounted price".
            $product['discounted_price'] = null;
        }

        // if this product is available then continue to take note of what type of product it is
        if (
            ($product['inventory'] == 0)
            || ($product['inventory_quantity'] > 0)
            || ($product['backorder'] == 1)
        ) {
            // if product does not have a donation selection type, then remember that
            if ($product['selection_type'] != 'donation') {
                $non_donation_products_exist = true;
            }
            
            // if product is shippable remember that
            if ($product['shippable'] == 1) {
                $shippable_products = true;
            }

        // Otherwise it cannot be bought: without a message of its own, its line
        // in the list of products says that it is out of stock.
        } elseif (($product['out_of_stock_message'] == '') || ($product['out_of_stock_message'] == '<p></p>')) {
            $product['out_of_stock_message'] = h(lang('Out of stock'));
        }

        $products[$key] = $product;

    }

    // The number the quantity box starts with, in both layouts: the product's
    // Default Quantity. What the visitor typed before an error stays.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php');

    if ($non_donation_products_exist && !$form->field_in_session('quantity')) {
        $form->assign_field_value('quantity', pg_catalog_quantity_start($products));
    }

    // preorder_label of each product: "Pre-order, ships from <date>", or ''.
    // The page itself has the note of the one product it shows; a group's
    // note is its products': the attribute script writes the chosen one's.
    $products = pg_preorder_label_rows($products);
    $preorder_label = ($item['type'] == 'product') ? $products[0]['preorder_label'] : '';

    // customer_quantity_label: the most one customer can buy over all of
    // their orders, or ''. A group's is its products', as above.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_screens.php');
    $products = pg_customer_quantity_label_rows($products, pg_customer_quantity_labels(array_column($products, 'id')));
    $customer_quantity_label = ($item['type'] == 'product') ? $products[0]['customer_quantity_label'] : '';

    // Get the price or price range for output.
    $price_info = get_price_info(array(
        'item' => $item,
        'discounted_product_prices' => $discounted_product_prices));

    // "No right of withdrawal", of a group while it holds for every product.
    $price_info .= pg_withdrawal_exempt_note_html(array_column($products, 'id'));

    // The price before the discount of the product shown, as the Catalog page
    // prints it beside an offer's price ('' when there is none). A product
    // group shows a range and gets none, as on the Catalog page.
    $reference_label = '';
    $reference_price = '';
    $reference_price_info = '';

    if ($item['type'] == 'product') {
        $references = pg_price_reference_catalog_items(array($item), $discounted_product_prices);
        $item_reference = isset($references[(int) $item['id']]) ? $references[(int) $item['id']] : null;
        $reference_label = pg_price_reference_label($item_reference);
        $reference_price = pg_price_reference_amount($item_reference);
        $reference_price_info = pg_price_reference_html($item_reference);
    }

    // Determine if there are any available products that can be ordered.

    $available_products_exist = false;

    // If there are products to be displayed, and this page allows products to be ordered,
    // then determine if any are available to be ordered.
    if ($products and $allow_customer_to_add_product_to_order) {
        // if this item is a product group, then loop through through products in order to determine if there are available products
        if ($item['type'] == 'product group') {
            foreach ($products as $product) {
                // if inventory is disabled for the product,
                // or the inventory quantity is greater than 0,
                // or the product is allowed to be backordered,
                // then the product is available so remember that
                if (
                    ($product['inventory'] == 0)
                    || ($product['inventory_quantity'] > 0)
                    || ($product['backorder'] == 1)
                ) {
                    $available_products_exist = true;
                    break;
                }
            }
            
        // else this item is a product, so determine if it is available
        } else {
            // if inventory is disabled for the product,
            // or the inventory quantity is greater than 0,
            // or the product is allowed to be backordered,
            // then the product is available so remember that
            if (
                ($item['inventory'] == 0)
                || ($item['inventory_quantity'] > 0)
                || ($item['backorder'] == 1)
            ) {
                $available_products_exist = true;
            }
        }
    }

    // The amount box of the donations whose amount the visitor types, above
    // the button that adds to the cart; read before the page's messages are
    // drawn.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_donation_box.php');
    $amount_box = '';
    $amount_asked = false;
    $amount_products = array();

    foreach ($products as $key => $product) {
        $asked = pg_product_donation_asked($product);
        $products[$key]['amount_asked'] = $asked;
        $amount_products[$product['id']] = array('name' => pg_product_store_name($product['short_description'], $product['name']), 'asked' => $asked);
        $amount_asked = $amount_asked || ($asked && (($product['inventory'] == 0) || ($product['inventory_quantity'] > 0) || ($product['backorder'] == 1)));
    }

    $amount_for = pg_product_donation_box_for($amount_products);

    if ($amount_asked && $available_products_exist) {
        $amount_box = pg_product_donation_box_html(array(
            'id' => 'donation_amount_' . $page_id,
            'for' => $amount_for,
            'symbol' => VISITOR_CURRENCY_SYMBOL,
            'code' => VISITOR_CURRENCY_CODE_FOR_OUTPUT,
        ) + pg_product_donation_typed($_SESSION['software']['liveforms']['catalog_detail'][0] ?? null, array_column($products, 'id')));
    }

    // If there are details or if attributes are enabled,
    // and edit mode is enabled, then add edit button for images.
    if (
        (($item['details'] != '') or $item['attributes'])
        and $editable
    ) {
        $item['details'] = add_edit_button_for_images(str_replace(' ' , '_', $item['type']), $item['id'], $item['details'], 'details');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_fit.php');
    $item['full_description'] = pg_rich_text_fit($item['full_description']);
    $item['details'] = pg_rich_text_fit($item['details']);

    if ($layout_type == 'system') {
    
        $output_full_description = '';
        
        // If there is a full description or if attributes are enabled, then output full description.
        if (($item['full_description'] != '') || ($item['attributes'])) {
            $output_full_description = '<div class="full_description">' . $item['full_description'] . '</div>';
        }
        
        $output_keywords = '';

        if ($keywords) {
            $output_keywords .= '<div class="keywords">Keywords: ';
            
            // loop through keyword parts, in order to prepare output for keyword links
            foreach ($keywords as $key => $keyword) {
                // if a link has already been added, then add a comma and a space
                if ($key) {
                    $output_keywords .= ', ';
                }

                if ($keyword['url']) {
                    $output_keywords .= '<a href="' . h($keyword['url']) . '">';
                }
                
                $output_keywords .= h($keyword['keyword']);

                if ($keyword['url']) {
                    $output_keywords .= '</a>';
                }
            }

            $output_keywords .= '</div>';
        }

        $output_price = '';

        if ($price_info != '') {
            $output_price = '<div class="price">' . $price_info . '</div>';
            $output_price .= $reference_price_info;
        }

        $output_price .= pg_preorder_note_html($preorder_label, !empty($item['attributes']));
        $output_price .= pg_customer_quantity_note_html($customer_quantity_label, !empty($item['attributes']));
        
        $output_form = '';
        $output_init_product_attributes = '';
        
        // if this item is a product group and there is at least one product in this product group,
        // or if this item is a product,
        // then prepare to output form so the customer can add a product to the order
        if ((($item['type'] == 'product group') && (count($products) > 0)) || ($item['type'] == 'product')) {
            $output_form_start = '';
            $output_form_end = '';
            $output_hidden_page_id_field = '';
            $output_hidden_current_url_field = '';
            $output_hidden_product_id_field = '';
            $output_hidden_require_cookies_field = '';
            
            // if there are available products, then prepare various data
            if ($available_products_exist == TRUE) {
                $output_form_start =
                    '<form action="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/catalog_detail.php" method="post" style="margin: 0em"' . pg_form_values_mark('cart') . '>
                        ' . get_token_field();
                $output_form_end = '</form>';
                $output_hidden_page_id_field = $form->output_field(array('type'=>'hidden', 'name'=>'page_id', 'value'=>$page_id));
                $output_hidden_current_url_field = $form->output_field(array('type'=>'hidden', 'name'=>'current_url', 'value' => REQUEST_URL));
                
                // if item type is product or there is only one product, then prepare hidden product id field
                if (($item['type'] == 'product') || (count($products) == 1)) {
                    $product = $products[0];
                    
                    $output_hidden_product_id_field = $form->output_field(array('type'=>'hidden', 'name'=>'product_id', 'value'=>$product['id']));
                }
                
                $output_hidden_require_cookies_field = $form->output_field(array('type'=>'hidden', 'name'=>'require_cookies', 'value'=>'true'));
            }
            
            $output_product_attribute_table = '';
            $output_product_row = '';
            
            // if this item is a product group then output product row
            if ($item['type'] == 'product group') {
                if ($item['attributes']) {
                    $sql_products = "";

                    foreach ($products as $product) {
                        if ($sql_products != '') {
                            $sql_products .= " OR ";
                        }

                        $sql_products .= "(product_id = '" . $product['id'] . "')";
                    }

                    // Get the attributes the products in this product group are
                    // chosen by; one a product can have several of is no choice.
                    $product_attributes = db_items(
                        "SELECT
                            product_id,
                            attribute_id AS id,
                            option_id,
                            product_attributes.name,
                            product_attributes.label
                        FROM products_attributes_xref
                        LEFT JOIN product_attributes ON products_attributes_xref.attribute_id = product_attributes.id
                        WHERE ($sql_products)" . pg_product_attribute_several_sql('products_attributes_xref.attribute_id'));

                    // If at least one attribute was found, then continue to prepare
                    // attributes and order them.
                    if ($product_attributes) {
                        $output_hidden_product_id_field = $form->output_field(array(
                            'type' => 'hidden',
                            'name' => 'product_id',
                            'value' => '',
                            'class' => 'product_id'));

                        $products_for_js = array();

                        // Prepare new products array that we will pass to js function.
                        foreach ($products as $product) {
                            $product_for_js = array();

                            // If the user is in edit mode, then store timestamp in the array,
                            // so we can sort by the timestamp later, and also store date & time
                            // in a value, so we don't have to do that in the JS.
                            // The timestamp has to be stored as the first item in the array,
                            // so that the sorting later will work.  This info is used by the attribute helper.
                            if ($editable == true) {
                                $product_for_js['last_modified_timestamp'] = $product['last_modified_timestamp'];
                                $product_for_js['relative_time'] = get_relative_time(array('timestamp' => $product['last_modified_timestamp']));
                            }

                            $product_for_js['id'] = $product['id'];
                            $product_for_js['name'] = $product['name'];
                            $product_for_js['short_description'] = $product['short_description'];
                            $product_for_js['preorder_label'] = $product['preorder_label'];
                            $product_for_js['customer_quantity_label'] = $product['customer_quantity_label'];
                            $product_for_js['image_name'] = pg_file_script_name($product['image_name']);
                            $product_for_js += pg_shop_picture_text_field($product['id'], $product['image_name']);
                            $product_for_js['price'] = $product['price'];
                            $product_for_js['selection_type'] = $product['selection_type'];
                            $product_for_js['attributes'] = array();

                            $products_for_js[$product['id']] = $product_for_js;
                        }

                        // Loop through the product attributes, in order to add attributes
                        // to array that we will pass to js.
                        foreach ($product_attributes as $attribute) {
                            $attribute_for_js = array();
                            $attribute_for_js['id'] = $attribute['id'];
                            $attribute_for_js['option_id'] = $attribute['option_id'];

                            $products_for_js[$attribute['product_id']]['attributes'][] = $attribute_for_js;
                        }

                        // If the user is in edit mode then the attribute helper will be shown,
                        // so sort the products so that the most recently modified will be shown at the top.
                        if ($editable == true) {
                            rsort($products_for_js);
                        }

                        // Get sort orders for attributes for this product group.
                        $product_group_attributes = db_items(
                            "SELECT
                                attribute_id AS id,
                                default_option_id,
                                sort_order
                            FROM product_groups_attributes_xref
                            WHERE product_group_id = '" . e($item['id']) . "'", 'id');

                        // Get all options for products in this product group,
                        // so that we know whether we should include an option
                        // for an attribute or not.
                        $product_options = db_values(
                            "SELECT DISTINCT(option_id)
                            FROM products_attributes_xref
                            WHERE $sql_products");

                        $attributes = array();

                        // Create array that we will use to determine if we have already
                        // dealt with a certain attribute.
                        $added_attributes = array();

                        // Loop through the raw product attributes array in order to prepare
                        // new attributes array that we can use to sort the attributes.
                        foreach ($product_attributes as $attribute) {
                            // If this attribute has already been dealt with,
                            // then continue to next attribute.
                            if (in_array($attribute['id'], $added_attributes)) {
                                continue;
                            }

                            // Its place and default option in the group's list. One the
                            // group does not list comes last, with nothing picked.
                            $group_attribute = pg_catalog_group_attribute($product_group_attributes, $attribute['id']);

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
                                                    (products_groups_xref.product_group = '" . e($item['id']) . "')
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

                            $unselected = false;

                            // If there is a field in the session for this attribute,
                            // and the value is blank, then remember that this attribute has been
                            // specifically unselected, so that we don't select an option by default,
                            // if there is just one option.
                            if (
                                ($form->field_in_session('attribute_' . $attribute['id']) == true)
                                && ($form->get_field_value('attribute_' . $attribute['id']) == '')
                            ) {
                                $unselected = true;
                            }

                            // Create a new clean attribute array for this attribute
                            // that we can add to the attributes array.
                            // We use array_values() below so that options is treated
                            // as an array instead of an object in js.
                            $attribute = array(
                                'sort_order' => $group_attribute['sort_order'],
                                'id' => $attribute['id'],
                                'label' => pg_product_attribute_title($attribute['label'], $attribute['name']),
                                'enabled' => true,
                                'default_option_id' => $group_attribute['default_option_id'],
                                'unselected' => $unselected,
                                'options' => array_values($options));

                            $attributes[] = $attribute;

                            $added_attributes[] = $attribute['id'];
                        }

                        sort($attributes);
                        $attributes = pg_product_choices_drawn($attributes);

                        $output_attribute_rows = '';

                        foreach ($attributes as $attribute) {
                            $pick_list_options = array();

                            $pick_list_options[''] = '';

                            foreach ($attribute['options'] as $option) {
                                $pick_list_options[h($option['label'])] = $option['id'];
                            }

                            // If there is no field in the session for this attribute,
                            // then check if we should select an option by default.
                            if ($form->field_in_session('attribute_' . $attribute['id']) == false) {
                                // If there is only one option, then select it by default.
                                if (count($attribute['options']) == 1) {
                                    $form->assign_field_value('attribute_' . $attribute['id'], $attribute['options'][0]['id']);

                                // Otherwise if there is a default option for this attribute,
                                // then select it by default.
                                } else if ($attribute['default_option_id']) {
                                    $form->assign_field_value('attribute_' . $attribute['id'], $attribute['default_option_id']);
                                }
                            }

                            $output_attribute_rows .=
                                '<tr class="attribute_' . $attribute['id'] . ' attribute_row">
                                    <td><strong>' . h($attribute['label']) . '</strong></td>
                                    <td>
                                        ' . $form->output_field(array(
                                            'type' => 'select',
                                            'name' => 'attribute_' . $attribute['id'],
                                            'options' => $pick_list_options,
                                            'class' => 'software_select')) . '
                                        <span class="clear"> <a href="javascript:void(0)" class="software_button_small_secondary remove_button">X</a></span>
                                    </td>
                                </tr>';
                        }

                        // The spacer row is added so that the columns in the attribute table
                        // will align with the product selection table below it, assuming all attribute
                        // labels are shorter than "or add name:".
                        $output_product_attribute_table =
                            '<table class="product_attributes">
                                <tr class="attribute_spacer" style="visibility: collapse"><td>' . lang('or add name') . ':</td><td></td></tr>
                                ' . $output_attribute_rows . '
                            </table>';

                        // We use array_values() below so that the associative products
                        // is converted into an array in JSON instead of an object,
                        // because it is easier to deal with as an array in js.
                        $js_products = pg_market_js_products($products_for_js, (array) $discounted_product_prices);
                        $output_init_product_attributes =
                            pg_product_choices_script($attributes) . '<script>
                                software.init_product_attributes(' . pg_product_choices_call($attributes, '{
                                    attributes: ' . encode_json($attributes) . ',
                                    products: ' . encode_json(array_values($js_products['products'])) . ',
                                    default_image_name: \'' . escape_javascript(pg_file_script_name($item['image_name'])) . '\',
                                    default_short_description: ' . encode_json((string) $item['short_description']) . ',
                                    default_full_description: ' . encode_json((string) pg_version_html_answer($item['full_description'])) . ',
                                    default_details: ' . encode_json((string) pg_version_html_answer($item['details'])) . ',
                                    default_code: ' . encode_json((string) pg_version_html_answer($item['code'])) . ',
                                    discounted_product_prices: ' . encode_json($js_products['discounted']) . ',
                                    visitor_currency_symbol: \'' . escape_javascript(VISITOR_CURRENCY_SYMBOL) . '\',
                                    visitor_currency_exchange_rate: \'' . escape_javascript(pg_market_js_rate()) . '\',
                                    visitor_currency_code_for_output: \'' . escape_javascript(VISITOR_CURRENCY_CODE_FOR_OUTPUT) . '\'
                                }') . ');
                            </script>';
                    }
                }

                // If attributes are not being outputted, then output product row.
                if ($output_product_attribute_table == '') {
                    // if there are available products or there is only one product, then prepare singular label
                    if (($available_products_exist == TRUE) || (count($products) == 1)) {
                        $output_item_label = lang('Item');
                        
                    // else prepare plural label
                    } else {
                        $output_item_label = lang('Items');
                    }
                    
                    $output_products = '';
                    
                    // If there are no available products or there is only one product, then the products
                    // are output in a list, otherwise in a pick list, which cannot hold markup.
                    $output_product_list = (($available_products_exist == FALSE) || (count($products) == 1));
                    $product_labels = array();
                    $product_skus = array();

                    foreach ($products as $product) {
                        $product_label = h(pg_tr_data_text(pg_product_store_name($product['short_description'], $product['name']))) . ($product['amount_asked'] ? '' : ' (' . pg_product_price_output($product['id'], $product['price'], $product['discounted'], $product['discounted_price'], $output_product_list ? 'html' : 'plain_text') . ')');

                        // if inventory is enabled for the product,
                        // and the product is out of stock,
                        // and it cannot be backordered,
                        // and there is an out of stock message,
                        // then append out of stock message to label
                        if (
                            ($product['inventory'] == 1)
                            && ($product['inventory_quantity'] == 0)
                            && ($product['backorder'] != 1)
                            && ($product['out_of_stock_message'] != '')
                            && ($product['out_of_stock_message'] != '<p></p>')
                        ) {
                            $out_of_stock_message = (string) pg_tr_data_text(trim(convert_html_to_text($product['out_of_stock_message'])));

                            // if the message is longer than 50 characters, then truncate it
                            if (mb_strlen($out_of_stock_message) > 50) {
                                $out_of_stock_message = mb_substr($out_of_stock_message, 0, 50) . '...';
                            }

                            $product_label .= ' - ' . h($out_of_stock_message);
                        }

                        $product_label .= h(pg_preorder_list_text($product['preorder_label']));

                        $product_labels[$product['id']] = $product_label;
                        $product_skus[$product['id']] = h($product['name']);
                    }

                    // loop through products in order to prepare to output products in list or pick list
                    foreach (pg_catalog_distinct_labels($product_labels, $product_skus) as $product_id => $output_product_description) {
                        if ($output_product_list) {
                            // if a product has already been added, then add a line break
                            if ($output_products != '') {
                                $output_products .= '<br />' . "\n";
                            }

                            $output_products .= $output_product_description;

                        // else the customer is allowed to add a product to the order and there is more than one product, so prepare to output product in pick list
                        } else {
                            // If the device type is mobile then prepare radio button for product,
                            // because we will output a set of radio buttons for mobile instead of a pick list.
                            if ($device_type == 'mobile') {
                                $checked = '';

                                // If this is the first product that will be listed, then select radio button by default.
                                if ($output_products_for_mobile == '') {
                                    $checked = 'checked';
                                }

                                $output_products_for_mobile .= $form->output_field(array('type'=>'radio', 'name'=>'product_id', 'id'=>'product_id_' . $product_id, 'value'=>$product_id, 'checked'=>$checked, 'class'=>'software_input_radio')) . '<label for="product_id_' . $product_id . '"> ' . $output_product_description . '</label><br />';

                            // Otherwise the device type is desktop so prepare option for pick list.
                            } else {
                                $product_options[$output_product_description] = $product_id;
                            }
                        }
                    }
                    
                    // if output products is empty, then we need to output pick list (or radio buttons if mobile)
                    if ($output_products == '') {
                        if ($device_type == 'mobile') {
                            $output_products = $output_products_for_mobile;
                        } else {
                            $output_products = $form->output_field(array('type'=>'select', 'name'=>'product_id', 'options'=>$product_options, 'class'=>'software_select'));
                        }
                    }
                    
                    $output_product_row =
                        '<tr id="product_row">
                            <td><strong>' . $output_item_label . ':</strong></td>
                            <td>' . $output_products . '</td>
                        </tr>';
                }
            }
                
            $output_recipient_rows = '';
            $output_quantity_row = '';
            $output_amount_row = '';
            $output_add_button = '';
            
            // if there are available products, then prepare recipient rows, quantity row, and add button
            if ($available_products_exist == TRUE) {
                
                $output_recipient_rows = '';
                
                // if shipping is on and recipient mode is multi-recipient and there are shippable products on this catalog detail screen, then allow customer to select a recipient
                if ((ECOMMERCE_SHIPPING == true) && (ECOMMERCE_RECIPIENT_MODE == 'multi-recipient') && ($shippable_products == true)) {
                    $output_recipient_rows =
                        '<tr id="ship_to_row">
                            <td><strong>' . lang('Ship to') . ':</strong></td>
                            <td>' . $form->output_field(array('type'=>'select', 'name'=>'ship_to', 'options'=>get_recipient_options(), 'class'=>'software_select')) . '</td>
                        </tr>
                        <tr id="add_name_row">
                            <td>' . lang('or add name') . ':</td>
                            <td>' . $form->output_field(array('type'=>'text', 'name'=>'add_name', 'maxlength'=>'50', 'size'=>'12', 'class'=>'software_input_text  mobile_text_width')) . ' &nbsp;(' . lang('e.g. "Tom"') . ')</td>
                        </tr>';
                }

                $output_quantity_row = '';

                if ($amount_box !== '') {
                    $output_amount_row =
                        '<tr id="amount_row">
                            <td><strong><label for="donation_amount_' . $page_id . '">' . h(pg_sw_amount_label($amount_for)) . ':</label></strong></td>
                            <td class="mobile_left">' . VISITOR_CURRENCY_SYMBOL . ' ' . $form->output_field(array('type'=>'text', 'inputmode'=>'decimal', 'autocomplete'=>'off', 'name'=>'donation_amount', 'id'=>'donation_amount_' . $page_id, 'size'=>'8', 'class'=>'software_input_text', 'style'=>'display: inline-block; width: auto; text-align: right')) . ' ' . h(VISITOR_CURRENCY_CODE_FOR_OUTPUT) . '</td>
                        </tr>';
                }
                
                // if non donation products exist, then output quantity row
                if ($non_donation_products_exist == true) {
                    $output_quantity_row =
                        '<tr id="quantity_row">
                            <td><strong><label for="quantity_' . $page_id . '">' . lang('Qty') . ':</label></strong></td>
                            <td class="mobile_left">' . $form->output_field(array('type'=>'text', 'inputmode'=>'numeric', 'autocomplete'=>'off', 'name'=>'quantity', 'id'=>'quantity_' . $page_id, 'size'=>'3', 'maxlength'=>'9', 'value'=>'1', 'class'=>'software_input_text')) . '</td>
                        </tr>';
                }
                
                $output_add_button_label = '';
                
                // if an add button label was entered for the page, then use that
                if ($add_button_label) {
                    $output_add_button_label = h($add_button_label);
                
                // else an add button label could not be found, so use a default label
                } else {
                    $output_add_button_label = h(lang('Continue'));
                }
                
                $output_add_button = '<input type="submit" name="submit" value="' . $output_add_button_label . '" class="software_input_submit_primary add_button" />';
            }
            
            $output_back_button = '';
            
            // if there is a previous url set, then add back button.
            if (pg_catalog_back_url() !== '') {
                $output_spacing = '';
                
                // if there is an add button, then output spacing
                if ($output_add_button != '') {
                    $output_spacing = '&nbsp;&nbsp;&nbsp;';
                }
                
                // if back button label is blank, then set to "Back"
                if ($back_button_label == '') {
                    $back_button_label = lang('Back');
                }
                
                $output_back_button = $output_spacing . '<a href="' . h(pg_catalog_back_url()) . '" class="software_button_secondary back_button">' . h($back_button_label) . '</a>';
            }
            
            $output_button_container_start = '';
            $output_button_container_end = '';
            
            // if there is an add button or back button, then prepare to output button container start and end tags
            if (($output_add_button != '') || ($output_back_button != '')) {
                $output_button_container_start = '<div>';
                $output_button_container_end = '</div>';
            }
            
            $output_form =
                $output_form_start . '
                    ' . $output_hidden_page_id_field . '
                    ' . $output_hidden_current_url_field . '
                    ' . $output_hidden_product_id_field . '
                    ' . $output_hidden_require_cookies_field . '
                    ' . $output_product_attribute_table . '
                    ' . pg_product_several_page_html($products, $output_product_attribute_table != '') . '
                    <table class="product_selection" style="margin-bottom: 1em">
                        ' . $output_product_row . '
                        ' . $output_recipient_rows . '
                        ' . $output_quantity_row . '
                        ' . $output_amount_row . '
                    </table>
                    ' . $output_button_container_start . $output_add_button . $output_back_button . $output_button_container_end . '
                ' . $output_form_end;
        }

        $output_details = '';
        
        // If there are details or if attributes are enabled, then output full description.
        if (($item['details'] != '') || ($item['attributes'])) {
            $output_details = '<div style="clear: both; padding-top: 1em" class="details">' . $item['details'] . '</div>';
        }
        
        $output_code = '';
        
        // if there is code, then output code
        if (($item['code'] != '') or $item['attributes']) {
            $output_code = '<div class="code">' . $item['code'] . '</div>';
        }
        
        $output_back_button = '';
        
        // if there is no form and there is a previous url set, then the back button will not be outputted in the form, so prepare to output back button.
        if (($output_form == '') && pg_catalog_back_url() !== '') {
            // if back button label is blank, then set to "Back"
            if ($back_button_label == '') {
                $back_button_label = lang('Back');
            }
            
            $output_back_button = '<div style="margin-top: 1em"><a href="' . h(pg_catalog_back_url()) . '" class="software_button_secondary back_button">' . h($back_button_label) . '</a></div>';
        }

        // It is important that init product attributes be outputted after the details below
        // because the init code updates the details content, and we don't wait for the 
        // whole page to be ready in the code, for speed reasons.
        
        $output =
            $form->output_errors() . '
            ' . $form->output_notices() . '
            <div>
                ' . $output_full_description . '
                ' . $output_keywords . '
                ' . $output_price . '
                <div class="form" style="float: left">
                    ' . $output_form . '
                </div>
                <div style="clear: both"></div>
                ' . $output_details . '
                ' . $output_init_product_attributes . '
                ' . $output_code . '
                ' . $output_back_button . '
            </div>
            ' . get_update_currency_form();
        
        $form->remove();

        $output = pg_shop_html_with_texts($output, $item_is_product ? array($item['id']) : null);
        
        if (pg_product_attribute_role_ids(PG_ATTRIBUTE_ROLE_VIEW)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_view_shop.php');
            $output = pg_product_view_page($output, array_column($products, 'id'), $item_is_product ? $item['id'] : 0, PATH, PG_PRODUCT_VIEW_CLASSIC);
        }

        return
            '<div class="software_catalog_detail">
                ' . $output . '
            </div>';

    // Otherwise the layout is custom.
    } else {

        $image_url = '';

        if ($item['image_name'] != '') {
            $image_url = pg_product_picture_url($item['image_name'], PATH);
        }

        $form_attributes = '';
        $attributes = array();
        $footer_system = '';
        $product_row = false;
        $product_pick_list = false;
        $system = '';
        $product_id_field = false;
        $recipient = false;
        $quantity = false;

        // If there is at least one product to display, then prepare info.
        if ($products) {

            if ($available_products_exist) {
                $form_attributes =
                    'action="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/catalog_detail.php" ' .
                    'method="post"' . pg_form_values_mark('cart');

                $system =
                    get_token_field() . '
                    <input type="hidden" name="page_id" value="' . h($page_id) . '">
                    <input type="hidden" name="current_url" value="' . h(REQUEST_URL) . '">
                    <input type="hidden" name="require_cookies" value="true">';

                // If there is only one product then output hidden field for the product id.
                if (count($products) == 1) {
                    $system .= '<input type="hidden" name="product_id" value="' . h($products[0]['id']) . '" class="product_id">';

                    // Remember that we have already added the product id field,
                    // so that we don't add it further below in the attribute logic.
                    $product_id_field = true;
                }
            }

            // If this item is a product group then prepare descriptions for products
            // for the product row or pick list.
            if ($item['type'] == 'product group') {

                if ($item['attributes']) {
                    $sql_products = "";

                    foreach ($products as $product) {
                        if ($sql_products != '') {
                            $sql_products .= " OR ";
                        }

                        $sql_products .= "(product_id = '" . $product['id'] . "')";
                    }

                    // Get the attributes the products in this product group are
                    // chosen by; one a product can have several of is no choice.
                    $product_attributes = db_items(
                        "SELECT
                            product_id,
                            attribute_id AS id,
                            option_id,
                            product_attributes.name,
                            product_attributes.label
                        FROM products_attributes_xref
                        LEFT JOIN product_attributes ON products_attributes_xref.attribute_id = product_attributes.id
                        WHERE ($sql_products)" . pg_product_attribute_several_sql('products_attributes_xref.attribute_id'));

                    // If at least one attribute was found, then continue to prepare
                    // attributes and order them.
                    if ($product_attributes) {
                        // If the product id field has not already been added, then add it.
                        if (!$product_id_field) {
                            $system .= '<input type="hidden" name="product_id" class="product_id">';
                        }

                        $products_for_js = array();

                        // Prepare new products array that we will pass to js function.
                        foreach ($products as $product) {
                            $product_for_js = array();

                            // If the user is in edit mode, then store timestamp in the array,
                            // so we can sort by the timestamp later, and also store date & time
                            // in a value, so we don't have to do that in the JS.
                            // The timestamp has to be stored as the first item in the array,
                            // so that the sorting later will work.  This info is used by the attribute helper.
                            if ($editable == true) {
                                $product_for_js['last_modified_timestamp'] = $product['last_modified_timestamp'];
                                $product_for_js['relative_time'] = get_relative_time(array('timestamp' => $product['last_modified_timestamp']));
                            }

                            $product_for_js['id'] = $product['id'];
                            $product_for_js['name'] = $product['name'];
                            $product_for_js['short_description'] = $product['short_description'];
                            $product_for_js['preorder_label'] = $product['preorder_label'];
                            $product_for_js['customer_quantity_label'] = $product['customer_quantity_label'];
                            $product_for_js['image_name'] = pg_file_script_name($product['image_name']);
                            $product_for_js += pg_shop_picture_text_field($product['id'], $product['image_name']);
                            $product_for_js['price'] = $product['price'];
                            $product_for_js['selection_type'] = $product['selection_type'];
                            $product_for_js['attributes'] = array();

                            $products_for_js[$product['id']] = $product_for_js;
                        }

                        // Loop through the product attributes, in order to add attributes
                        // to array that we will pass to js.
                        foreach ($product_attributes as $attribute) {
                            $attribute_for_js = array();
                            $attribute_for_js['id'] = $attribute['id'];
                            $attribute_for_js['option_id'] = $attribute['option_id'];

                            $products_for_js[$attribute['product_id']]['attributes'][] = $attribute_for_js;
                        }

                        // If the user is in edit mode then the attribute helper will be shown,
                        // so sort the products so that the most recently modified will be shown at the top.
                        if ($editable == true) {
                            rsort($products_for_js);
                        }

                        // Get sort orders for attributes for this product group.
                        $product_group_attributes = db_items(
                            "SELECT
                                attribute_id AS id,
                                default_option_id,
                                sort_order
                            FROM product_groups_attributes_xref
                            WHERE product_group_id = '" . e($item['id']) . "'", 'id');

                        // Get all options for products in this product group,
                        // so that we know whether we should include an option
                        // for an attribute or not.
                        $product_options = db_values(
                            "SELECT DISTINCT(option_id)
                            FROM products_attributes_xref
                            WHERE $sql_products");

                        $attributes = array();

                        // Create array that we will use to determine if we have already
                        // dealt with a certain attribute.
                        $added_attributes = array();

                        // Loop through the raw product attributes array in order to prepare
                        // new attributes array that we can use to sort the attributes.
                        foreach ($product_attributes as $attribute) {
                            // If this attribute has already been dealt with,
                            // then continue to next attribute.
                            if (in_array($attribute['id'], $added_attributes)) {
                                continue;
                            }

                            // Its place and default option in the group's list. One the
                            // group does not list comes last, with nothing picked.
                            $group_attribute = pg_catalog_group_attribute($product_group_attributes, $attribute['id']);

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
                                                    (products_groups_xref.product_group = '" . e($item['id']) . "')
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

                            $unselected = false;

                            // If there is a field in the session for this attribute,
                            // and the value is blank, then remember that this attribute has been
                            // specifically unselected, so that we don't select an option by default,
                            // if there is just one option.
                            if (
                                ($form->field_in_session('attribute_' . $attribute['id']) == true)
                                && ($form->get_field_value('attribute_' . $attribute['id']) == '')
                            ) {
                                $unselected = true;
                            }

                            // Create a new clean attribute array for this attribute
                            // that we can add to the attributes array.
                            // We use array_values() below so that options is treated
                            // as an array instead of an object in js.
                            $attribute = array(
                                'sort_order' => $group_attribute['sort_order'],
                                'id' => $attribute['id'],
                                'label' => pg_product_attribute_title($attribute['label'], $attribute['name']),
                                'enabled' => true,
                                'default_option_id' => $group_attribute['default_option_id'],
                                'unselected' => $unselected,
                                'options' => array_values($options));

                            $attributes[] = $attribute;

                            $added_attributes[] = $attribute['id'];
                        }

                        sort($attributes);
                        $attributes = pg_product_choices_drawn($attributes);

                        $output_attribute_rows = '';

                        foreach ($attributes as $attribute) {
                            $pick_list_options = array();

                            $pick_list_options[''] = '';

                            foreach ($attribute['options'] as $option) {
                                $pick_list_options[h($option['label'])] = $option['id'];
                            }

                            // If there is no field in the session for this attribute,
                            // then check if we should select an option by default.
                            if ($form->field_in_session('attribute_' . $attribute['id']) == false) {
                                // If there is only one option, then select it by default.
                                if (count($attribute['options']) == 1) {
                                    $form->assign_field_value('attribute_' . $attribute['id'], $attribute['options'][0]['id']);

                                // Otherwise if there is a default option for this attribute,
                                // then select it by default.
                                } else if ($attribute['default_option_id']) {
                                    $form->assign_field_value('attribute_' . $attribute['id'], $attribute['default_option_id']);
                                }
                            }

                            $form->set('attribute_' . $attribute['id'], 'options', $pick_list_options);
                        }

                        // We use array_values() below so that the associative products
                        // is converted into an array in JSON instead of an object,
                        // because it is easier to deal with as an array in js.
                        $js_products = pg_market_js_products($products_for_js, (array) $discounted_product_prices);
                        $footer_system .=
                            pg_product_choices_script($attributes) . '<script>
                                software.init_product_attributes(' . pg_product_choices_call($attributes, '{
                                    attributes: ' . encode_json($attributes) . ',
                                    products: ' . encode_json(array_values($js_products['products'])) . ',
                                    default_image_name: \'' . escape_javascript(pg_file_script_name($item['image_name'])) . '\',
                                    default_short_description: ' . encode_json((string) $item['short_description']) . ',
                                    default_full_description: ' . encode_json((string) pg_version_html_answer($item['full_description'])) . ',
                                    default_details: ' . encode_json((string) pg_version_html_answer($item['details'])) . ',
                                    default_code: ' . encode_json((string) pg_version_html_answer($item['code'])) . ',
                                    discounted_product_prices: ' . encode_json($js_products['discounted']) . ',
                                    visitor_currency_symbol: \'' . escape_javascript(VISITOR_CURRENCY_SYMBOL) . '\',
                                    visitor_currency_exchange_rate: \'' . escape_javascript(pg_market_js_rate()) . '\',
                                    visitor_currency_code_for_output: \'' . escape_javascript(VISITOR_CURRENCY_CODE_FOR_OUTPUT) . '\'
                                }') . ');
                            </script>';
                    }
                }

                // If attributes are not being outputted, then prepare product row.
                if (!$attributes) {

                    $product_row = true;

                    if ($available_products_exist and (count($products) > 1)) {
                        $product_pick_list = true;
                        $format = 'plain_text';
                    } else {
                        $product_pick_list = false;
                        $format = 'html';
                    }

                    $product_labels = array();
                    $product_skus = array();

                    foreach ($products as $product) {

                        $product['description'] = h(pg_tr_data_text(pg_product_store_name($product['short_description'], $product['name']))) . ($product['amount_asked'] ? '' : ' (' . pg_product_price_output($product['id'], $product['price'], $product['discounted'], $product['discounted_price'], $format) . ')');

                        // if inventory is enabled for the product,
                        // and the product is out of stock,
                        // and there is an out of stock message
                        // then append out of stock message to label
                        if (
                            ($product['inventory'] == 1)
                            && ($product['inventory_quantity'] == 0)
                            && ($product['backorder'] != 1)
                            && ($product['out_of_stock_message'] != '')
                            && ($product['out_of_stock_message'] != '<p></p>')
                        ) {
                            $out_of_stock_message = (string) pg_tr_data_text(trim(convert_html_to_text($product['out_of_stock_message'])));
                            
                            // if the message is longer than 50 characters, then truncate it
                            if (mb_strlen($out_of_stock_message) > 50) {
                                $out_of_stock_message = mb_substr($out_of_stock_message, 0, 50) . '...';
                            }
                            
                            $product['description'] .= ' - ' . h($out_of_stock_message);
                        }

                        $product['description'] .= h(pg_preorder_list_text($product['preorder_label']));

                        $product_labels[$product['id']] = $product['description'];
                        $product_skus[$product['id']] = h($product['name']);
                    }

                    $product_labels = pg_catalog_distinct_labels($product_labels, $product_skus);

                    foreach ($products as $key => $product) {
                        $products[$key]['description'] = $product_labels[$product['id']];
                    }

                    if ($product_pick_list) {
                        $form->set('product_id', 'options', array_flip($product_labels));
                        $form->set('product_id', 'required', true);
                    }

                }

            }

            if ($available_products_exist) {

                // If multi-recipient shipping is enabled and there are shippable products
                // that are available, then allow customer to select a recipient.
                if (
                    ECOMMERCE_SHIPPING
                    and (ECOMMERCE_RECIPIENT_MODE == 'multi-recipient')
                    and $shippable_products
                ) {
                    $recipient = true;

                    $form->set('ship_to', 'options', get_recipient_options());
                    $form->set('add_name', 'maxlength', 50);
                }

                if ($non_donation_products_exist) {
                    $quantity = true;

                    $form->set('quantity', 'maxlength', 9);
                    $form->set('quantity', 'required', true);
                }

                // If an add button label was not entered for the page, then set default label.
                if ($add_button_label == '') {
                    $add_button_label = lang('Continue');
                }

            }
        }

        $back_button_url = '';

        // if there is a previous url set, then add back button.
        if (pg_catalog_back_url() !== '') {
            $back_button_url = pg_catalog_back_url();

            // If a back button label was not entered for the page, then set default label.
            if ($back_button_label == '') {
                $back_button_label = lang('Back');
            }
        }

        $product_groups = array();

        if ($catalog_page['id']) {

            $parent_product_groups = array();

            // If the item is a product, then get all product groups that include
            // this product, so we can determine the current product group later.
            if ($item['type'] == 'product') {
                $parent_product_groups = db_values(
                    "SELECT product_group
                    FROM products_groups_xref
                    WHERE product = '" . e($item['id']). "'");
            }

            $product_groups = get_product_groups(array(
                'id' => $catalog_page['product_group_id'],
                'display_type' => 'browse',
                'status' => 'enabled',
                'address' => true));

            $catalog_url = PATH . encode_url_path($catalog_page['name']) . '/';
            $query_string = '?previous_url_id=' . urlencode(pg_catalog_back_id());

            $current_found = false;

            // Loop through the product groups in order to prepare additional info.
            foreach ($product_groups as $key => $product_group) {

                // The layout templates always read this key, so it has to exist on every group.
                $product_group['current'] = false;

                $product_group['url'] = $catalog_url . encode_url_path($product_group['address_name'] ?? '') . $query_string;
                unset($product_group['address_name']);

                // If the product group that should be marked as current
                // has not been found yet, then check if this product group is current.
                if (!$current_found) {
                    if ($item['type'] == 'product group') {
                        if ($product_group['id'] == $item['parent_id']) {
                            $product_group['current'] = true;
                            $current_found = true;
                        }

                    // Otherwise the item is a product, so check array of parent product
                    // groups to determine if this product group is a parent of the product.
                    // A product could be in multiple product groups, but we only mark
                    // the first product group in the list as the current one.
                    } else {
                        if (in_array($product_group['id'], $parent_product_groups)) {
                            $product_group['current'] = true;
                            $current_found = true;
                        }
                    }
                }
                
                $product_groups[$key] = $product_group;
            }

        }

        $search_attributes = '';

        if ($catalog_page['id']) {
            $search_attributes =
                'action="' . OUTPUT_PATH . h(encode_url_path($catalog_page['name'])) . '"
                method="get"';
        }

        $currency = false;
        $currency_attributes = '';
        $currencies = array();
        $currency_system = '';

        if (pg_currency_choice_shown()) {
            // Get all currencies where the exchange rate is not 0, with base currency first.
            $currencies = db_items(
                "SELECT
                    id,
                    name,
                    base,
                    code,
                    symbol,
                    exchange_rate
                FROM currencies
                WHERE exchange_rate != '0'
                ORDER BY
                    base DESC,
                    name ASC");

            // If there is at least one extra currency, in addition to the base currency,
            // then continue to prepare currency info.
            if (count($currencies) > 1) {

                $currency = true;

                $currency_attributes =
                    'action="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/update_currency.php" ' .
                    'method="post"' . pg_form_values_mark('cart');

                $currency_options = array();

                foreach ($currencies as $currency) {
                    $label = h(pg_currency_label($currency['name']) . ' (' . $currency['code'] . ')');

                    $currency_options[$label] = $currency['id'];
                }

                $form->set('currency_id', 'options', $currency_options);
                $form->set('currency_id', VISITOR_CURRENCY_ID);
                $form->set('send_to', REQUEST_URL);

                $currency_system =
                    get_token_field() . '
                    <input type="hidden" name="send_to">
                    <script>software.init_currency()</script>';

            } else {
                $currencies = array();
            }
        }

        $price = 0;
        $price_range = array();

        // Prepare product group price range or product price in dollars in order
        // to pass data to template.

        if ($item['type'] == 'product group') {
            $price_range['smallest_price'] = $item['price_range']['smallest_price'] / 100;
            $price_range['largest_price'] = $item['price_range']['largest_price'] / 100;
            $price_range['original_price'] = $item['price_range']['original_price'] / 100;
        } else {
            $price = $item['price'] / 100;
        }

        // Loop through the products in order to prepare price in dollars.
        foreach ($products as $key => $product) {
            $product['price'] = $product['price'] / 100;

            // Not every query above selects a discounted price.
            $product['discounted_price'] = isset($product['discounted_price']) ? ($product['discounted_price'] / 100) : '';

            $products[$key] = $product;
        }
        

       


        $content = render_layout(array(
            'page_id' => $page_id,
            'messages' => $form->get_messages(),
            'form' => $form,
            'item' => $item,
            'type' => $item['type'],
            'image_name' => $item['image_name'],
            'image_url' => $image_url,
            'code' => $item['code'],
            'short_description' => $item['short_description'],
            'full_description' => $item['full_description'],
            'keywords' => $keywords,
            'keywords_list' => $item['keywords'],
            'price_info' => $price_info,
            'reference_label' => $reference_label,
            'reference_price' => $reference_price,
            'reference_price_info' => $reference_price_info,
            'preorder_label' => $preorder_label,
            'customer_quantity_label' => $customer_quantity_label,
            'price' => $price,
            'price_range' => $price_range,
            'products' => $products,
            'available_products' => $available_products_exist,
            'form_attributes' => $form_attributes,
            'attributes' => $attributes,
            'qualities' => pg_product_several_page_html($products, (bool) $attributes),
            'product_row' => $product_row,
            'product_pick_list' => $product_pick_list,
            'recipient' => $recipient,
            'quantity' => $quantity,
            'add_button_label' => $add_button_label,
            'back_button_url' => $back_button_url,
            'back_button_label' => $back_button_label,
            'system' => $system,
            'details' => $item['details'],
            'footer_system' => $footer_system,
            'catalog_page' => $catalog_page,
            'product_groups' => $product_groups,
            'search_attributes' => $search_attributes,
            'currency' => $currency,
            'currency_attributes' => $currency_attributes,
            'currencies' => $currencies,
            'currency_system' => $currency_system,
            'address_name' => $item['address_name']));

        $content = $form->prepare($content);

        // The amount box, whatever the site's own layout file is.
        if (($amount_box !== '') && preg_match('~<form\b[^>]*/catalog_detail\.php"~', $content, $found, PREG_OFFSET_CAPTURE)) {
            $content = pg_product_donation_place($content, $amount_box, '/<(?:button|input)\b[^>]*\stype=["\']?submit\b/i', $found[0][1]);
        }

        $form->remove();

        if ($item_picture_texts) {
            $content = pg_shop_html_with_texts($content, array($item['id']));
        }

        if (pg_product_attribute_role_ids(PG_ATTRIBUTE_ROLE_VIEW)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_view_shop.php');
            $content = pg_product_view_page($content, array_column($products, 'id'), $item_is_product ? $item['id'] : 0, PATH, PG_PRODUCT_VIEW_CLASSIC);
        }

        // Without a catalog page the layout's search box has nothing to search.
        if (!$catalog_page['id']) {
            $content = pg_catalog_detail_without_search($content);
        }

        return
            '<div class="software_catalog_detail">
                ' . $content . '
            </div>';

    }

}