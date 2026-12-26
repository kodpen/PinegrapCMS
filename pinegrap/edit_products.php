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

$liveform = new liveform('view_products');

// Modify Selected asks for its changes in a dialog of the products list
// and of the product group screen (pg_product_modify_dialog()); this file
// only takes the post.
if (!$_POST) {
    go(PATH . SOFTWARE_DIRECTORY . '/view_products.php');

// Otherwise the form has been submitted, so process it.
} else {

    validate_token_field();

    // The products the list's selection stands for, read with the list's own
    // query and the user's rights (pg_product_list_selected_ids()): the rows
    // picked one by one, or the whole view by its condition. A product in the
    // Recycle Bin is on no view, so it is never among them.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');
    $product_ids = pg_product_list_selected_ids($user, $_POST['selection'] ?? '', $_POST['list_params'] ?? '');

    if ($product_ids === false) {
        output_error(lang('Query failed.'));
    }

    if ($product_ids === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');
        output_error(lang('Too many products are selected. Select fewer products and try again.') . ' ' . h(pg_bulk_result_limit_text()) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
    }

    // Rows picked that the list no longer holds are counted aloud.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');
    $bulk_gone_text = pg_bulk_result_gone_text($_POST['selection'] ?? '', $product_ids);

    if ($bulk_gone_text !== '') {
        $liveform->add_warning(h($bulk_gone_text));
    }

    // The shared readers of the price amount and the stock quantity.
    require_once(PG_FUNCTIONS_DIR . '/includes/explorer/handle_products_bulk.php');

	$edit_change_price_method = (string) ($_POST['edit_change_price_method'] ?? '');
	$price_value = 0;
	$price_value_refused = false;
	if(in_array($edit_change_price_method, array('1', '2', '3', '4'), true)){
		// The amount is read the panel's way (1.250 on a Turkish panel is
		// twelve hundred and fifty), as the Catalog Manager's bulk price change
		// reads it; it is a number above zero, the method says which way it goes.
		$price_value = pg_products_mass_price_value($edit_change_price_method, $_POST['edit_price_value'] ?? '');
		// A fraction the currency cannot keep is refused like no figure.
		$price_refusal = pg_products_mass_price_refusal($edit_change_price_method, $price_value, $_POST['edit_price_value'] ?? '');
		if($price_refusal !== ''){
			$price_value = 0;
			$price_value_refused = true;
			$edit_change_price_method = '';
			// Numbered, so a tax rate error in the same submit does not replace it.
			$liveform->add_error(h($price_refusal));
		}
	}

    // Before the upgrade adds products.hs_code and origin_country the dialog
    // has no customs fields; a posted choice is not carried into the UPDATE.
    if (!pg_product_customs_ready()) {
        unset($_POST['edit_hs_code_method'], $_POST['edit_origin_country_method']);
    }

    $customs_values = pg_products_mass_customs_values($_POST);

    // A stock process with no figure, a tax rate to set with none or one
    // outside 0..100, an HS code or a country of origin to set that is empty
    // or not valid, or a zone both allowed and disallowed stops the whole
    // change before any product is touched, with its own message.
    if (($_POST['action'] ?? '') === 'edit') {
        $mass_edit_problem = pg_products_mass_edit_problem($_POST);
        $mass_edit_messages = array(
            'quantity_missing' => lang('Enter an inventory quantity.'),
            'tax_rate_missing' => lang('Enter a tax rate, or choose to follow the tax zone.'),
            'tax_rate_range' => lang('Enter a tax rate between 0 and 100.'),
            'zones_overlap' => lang('A shipping zone cannot be both allowed and disallowed.'),
            'hs_code_missing' => lang('Enter an HS code, or choose to clear it.'),
            'hs_code_invalid' => lang('The HS code may hold only digits and dots, up to 16 characters.'),
            'origin_country_missing' => lang('Choose a country of origin, or choose to clear it.'),
            'origin_country_invalid' => lang('The country of origin is not a known country.'),
            'shelf_missing' => lang('Enter a shelf address, or choose to clear it.'),
            'shelf_too_long' => lang(array('string' => '{var:1} is longer than the {var:2} characters accepted.', 'vars' => array(lang('Shelf'), PG_BIN_MAX))),
        );

        if ($mass_edit_problem !== '') {
            $liveform->add_error($mass_edit_messages[$mass_edit_problem]);
            go(PATH . SOFTWARE_DIRECTORY . '/view_products.php');
        }
    }

    // The stock quantity is read once, the panel's way (1.200 on a Turkish
    // panel is twelve hundred), with the Catalog Manager's reader. A figure
    // that is not a whole count of zero or more stops the whole change
    // before any product is touched: MySQL would keep 1 of 1.200.

    $quantity_process = (string) ($_POST['edit_inventory_quantity_process'] ?? '');
    $quantity_value = null;

    if (!in_array($quantity_process, array('value', 'increase', 'decrease'), true)) {
        $quantity_process = '';
    }

    if (($quantity_process !== '') && (trim((string) ($_POST['edit_inventory_quantity'] ?? '')) !== '')) {
        $quantity_value = pg_products_mass_quantity_value($_POST['edit_inventory_quantity']);

        if ($quantity_value === null) {
            $liveform->add_error(lang('Enter an inventory quantity.'));
            go(PATH . SOFTWARE_DIRECTORY . '/view_products.php');
        }

        // Past what products.inventory_quantity holds: MySQL would store the
        // column's top without a word.
        if (pg_inventory_quantity_too_large($quantity_value)) {
            $liveform->add_error(lang(array('string' => '{var:1} is too large.', 'vars' => array(lang('Inventory Quantity')))));
            go(PATH . SOFTWARE_DIRECTORY . '/view_products.php');
        }
    }

    // With stock locations the quantity goes to one location (0 = the
    // default) through the writer, which keeps the total the sum.
    $quantity_by_location = ($quantity_value !== null) && (bool) pg_stock_screen_locations();
    $quantity_location = (int) ($_POST['edit_inventory_location'] ?? 0);

    // The shelf address to set or clear (null: left as it is), at the chosen
    // location: one of the locations the dialog lists, else the default; 0
    // without locations.
    $shelf_value = pg_bins_ready() ? pg_products_mass_shelf_value($_POST) : null;
    $shelf_location_posted = (int) ($_POST['edit_shelf_location'] ?? 0);
    $shelf_location = pg_bin_location_key(
        in_array($shelf_location_posted, array_map('intval', array_column(pg_stock_screen_locations(), 'id')), true) ? $shelf_location_posted : 0);

    // If at least one product was selected then continue.
    if ($product_ids) {
        $number_of_products = 0;
        
        switch ($_POST['action']) {
            // If products are being edited, proceed.
            case 'edit':
                // If at least one action was selected, then continue.
                if (
                    ($_POST['edit_enabled'] != '')
                    || ($_POST['edit_allowed_zones'])
                    || ($_POST['edit_disallowed_zones'])
                    || ($_POST['edit_inventory'] != '')
                    || ($quantity_value !== null)
					|| (($_POST['edit_change_price_method'] != '') && !$price_value_refused)
                    || (($_POST['edit_tax_rate_method'] ?? '') != '')
                    || ($customs_values['hs_code'] !== null)
                    || ($customs_values['origin_country'] !== null)
                    || is_string($shelf_value)
                ) {
                    if ($_POST['edit_allowed_zones']) {
                        $allowed_zones = explode(',', $_POST['edit_allowed_zones']);
                    } else {
                        $allowed_zones = array();
                    }
                    
                    if ($_POST['edit_disallowed_zones']) {
                        $disallowed_zones = explode(',', $_POST['edit_disallowed_zones']);
                    } else {
                        $disallowed_zones = array();
                    }

                    $number_of_unchanged_price_products = 0;
                    $number_of_too_large_price_products = 0;
                    $number_of_too_large_quantity_products = 0;
                    $number_of_price_changed_products = 0;
                    $price_changed_ids = array();
                    $number_of_quantity_changed_products = 0;
                    $number_of_binned_products = 0;
                    $change_besides_price = pg_products_mass_change_besides_price($_POST, $quantity_value);

                    // The customs columns, the same for every product; the
                    // values are parsed, so they hold digits, dots or two
                    // capital letters only, and are escaped all the same.
                    $sql_customs = '';
                    foreach ($customs_values as $customs_column => $customs_value) {
                        if (is_string($customs_value)) {
                            $sql_customs .= $customs_column . " = '" . e($customs_value) . "',";
                        }
                    }

                    // The products this edit switches off are told about once it
                    // is done: where they go on being sold.
                    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_off_sale.php');
                    $on_sale_before = ($_POST['edit_enabled'] == '0') ? pg_products_on_sale_among($product_ids) : array();

                    // And those whose price it changes: how many
                    // subscriptions follow the new one.
                    $price_renewed = array();

                    if ($edit_change_price_method !== '') {
                        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_price_subscriptions.php');
                        $price_renewed = pg_product_price_renewed($product_ids);
                    }

                    // Loop through selected products in order to edit them.
                    foreach ($product_ids as $product_id) {
                        // A product in the Recycle Bin is not changed, as on
                        // Edit Product and in the Catalog Manager: the list
                        // does not show one, but a selection made before it
                        // was binned in another tab still posts it.
                        if (pg_catalog_product_binned($product_id)) {
                            $number_of_binned_products++;
                            continue;
                        }

                        $sql_enabled = '';

                        // A bundle's stock follows its contents and a summed
                        // price is theirs: the refresh below would put either
                        // back, so neither is written, counted or reported.
                        $bundle_skips = pg_products_mass_bundle_skips(
                            pg_bundles_ready() ? db_item("SELECT bundle, bundle_pricing FROM products WHERE id = '" . e($product_id) . "'") : null,
                            $edit_change_price_method !== '',
                            $quantity_value !== null);
                        $location_refused_only = false;

                        $audit_before = pg_audit_fetch('products', $product_id);
					
						if($edit_change_price_method != ''){
							$query = "SELECT 
                            products.id as id, 
                            products.price as price,
                            products.name as name,
                            price,
                            products.short_description as short_description 
                            FROM products  WHERE id = ?";
							$result = db_q($query, array((string) $product_id)) or output_error('Query failed.');
							$row = mysqli_fetch_assoc($result);
							$price = $row['price'];
						}	
						
                        // If the status pick list was selected, then update status for product.
                        if ($_POST['edit_enabled'] != '') {
                            // Delete any existing tag cloud data for this product.
                            db("DELETE FROM tag_cloud_keywords WHERE (item_id = '" . escape($product_id) . "') AND (item_type = 'product')");

                            // If products are being enabled, and there are xref records for this product,
                            // then deal with adding keywords for tag clouds.
                            if (
                                ($_POST['edit_enabled'] == '1')
                                && (db_value("SELECT COUNT(*) FROM tag_cloud_keywords_xref WHERE (item_id = '" . escape($product_id) . "') AND (item_type = 'product')") > 0)
                            ) {
                                // Create an array of keywords.
                                $keywords = explode(',', db_value("SELECT keywords FROM products WHERE id = '" . escape($product_id) . "'"));

                                // Remove spaces from the beginning and end of all keywords.
                                $keywords = array_map('trim', $keywords);

                                // Remove blank keywords.
                                $keywords = array_filter($keywords, 'strlen');

                                // Remove duplicate keywords.
                                $keywords = array_unique($keywords);

                                // Loop through the keywords in order to add them to database.
                                foreach ($keywords as $keyword) {
                                    db(
                                        "INSERT INTO tag_cloud_keywords 
                                        (
                                            keyword, 
                                            item_id, 
                                            item_type
                                        ) VALUES (
                                            '" . escape($keyword) . "',
                                            '" . escape($product_id) . "',
                                            'product')");
                                }
                            }

                            // The SEO keyword check applies only to an enabled product
                            // and only stale rows are recalculated, as the product
                            // screen save and the list's quick edit do.
                            $sql_enabled = "enabled = '" . e($_POST['edit_enabled'] ?? '') . "', seo_analysis_current = '0',";
                        }

						// Price Update
						$sql_new_prices ='';
						// A change that would lower a price to zero or below keeps
						// the old price, whichever method (pg_bulk_price_change()).
						if(in_array((string) $edit_change_price_method, array('1', '2', '3', '4'), true) && $bundle_skips['price']){
							$liveform->mark_error('bundle_price', lang('A bundle priced as the sum of its products takes no price of its own.'));

							if (!$change_besides_price) {
								continue;
							}
						} elseif(in_array((string) $edit_change_price_method, array('1', '2', '3', '4'), true)){
							$change = pg_bulk_price_change($row['price'], $edit_change_price_method, $price_value, pg_shop_money_step());
							$price = $change['price'];
							if($change['refused']){
								// A result past what products.price holds is
								// refused with its own count, not cut to the top.
								if ($change['too_large']) {
									$number_of_too_large_price_products++;
									$liveform->mark_error('Price Too Large', lang(array( 'string'=>'{var:1} product(s) were not changed because their new price would be too large.','vars'=>array($number_of_too_large_price_products) )) );
								} else {
									$number_of_unchanged_price_products++;
									$liveform->mark_error('Update Error', lang(array( 'string'=>'{var:1} product(s) were not changed because their price would fall to zero or below.','vars'=>array($number_of_unchanged_price_products) )) );
								}

								// Nothing else was asked for this product: it
								// is neither written nor counted as updated.
								if (!$change_besides_price) {
									continue;
								}
							} else {
								$sql_new_prices = "price = '" . e($price) . "',";
								$number_of_price_changed_products++;
								$price_changed_ids[] = (int) $product_id;
							}
						}
                    
                        $sql_inventory_quantity = '';
                        $new_inventory_quantity = null;
                        // The stock as stored, read once when this edit may
                        // move the count or the tracking.
                        $stock_stored = null;
                        if (($quantity_value !== null) || (($_POST['edit_inventory'] ?? '') !== '')) {
                            $result = db_q("SELECT inventory, inventory_quantity, out_of_stock FROM products WHERE id = ?", array((string) $product_id)) or output_error('Query failed.');
                            $stock_stored = mysqli_fetch_assoc($result);
                        }
                        // The new count, worked out from the stored one by the
                        // Catalog Manager's rule: never below zero.
                        if (($quantity_value !== null) && $bundle_skips['quantity']) {
                            $liveform->mark_error('bundle_stock', lang('This product is a bundle: its stock follows the products in it. Change their stock instead.'));

                            // Nothing else was asked for this product: it
                            // is neither written nor counted as updated.
                            if (($sql_new_prices === '') && !pg_products_mass_change_besides_price($_POST, null)) {
                                continue;
                            }
                        } elseif (($quantity_value !== null) && !$quantity_by_location) {
                            $inventory_quantity = (int) ($stock_stored['inventory_quantity'] ?? 0);
                            $new_inventory_quantity = pg_explorer_bulk_product_new_quantity($inventory_quantity, $quantity_process, $quantity_value);

                            // An increase past what the column holds keeps the
                            // stock as it is and is counted, not cut to the top.
                            if (pg_inventory_quantity_too_large($new_inventory_quantity)) {
                                $number_of_too_large_quantity_products++;
                                $new_inventory_quantity = null;

                                // Nothing else was asked for this product: it
                                // is neither written nor counted as updated.
                                if (($sql_new_prices === '') && !pg_products_mass_change_besides_price($_POST, null)) {
                                    continue;
                                }
                            } else {
                                $new_inventory_quantity = (int) $new_inventory_quantity;
                                $sql_inventory_quantity = pg_explorer_bulk_quantity_sql($quantity_process, $quantity_value) . ',';
                                $number_of_quantity_changed_products++;
                            }
                        }

                        // An increase or a decrease ends where the UPDATE
                        // finds the count, not where this read put it: its
                        // out-of-stock mark is set from the stored row after
                        // the write.
                        $relative_quantity_write = ($new_inventory_quantity !== null) && ($quantity_process !== 'value');

                        // Stock tracking on or off, when it was chosen.
                        $sql_inventory = '';
                        if($_POST['edit_inventory'] != ''){
                            $sql_inventory = "inventory = '" . (((string) $_POST['edit_inventory'] === '1') ? '1' : '0') . "',";
                        }                        
                        // The tax rate is set or cleared, never nudged: a rate is
                        // a statement about what the article is, not a quantity to
                        // step up and down. Clearing writes NULL rather than zero,
                        // because the two mean different things - follow the zone,
                        // versus zero-rated.
                        $sql_tax_rate = '';
                        $tax_rate_method = $_POST['edit_tax_rate_method'] ?? '';

                        if ($tax_rate_method === 'zone') {
                            $sql_tax_rate = "tax_rate = NULL,";
                        } elseif ($tax_rate_method === 'set') {
                            $new_tax_rate = parse_tax_rate($_POST['edit_tax_rate_value'] ?? '');

                            // A missing or out-of-range rate was refused above
                            // (pg_products_mass_edit_problem()).
                            if ($new_tax_rate !== NULL) {
                                $sql_tax_rate = "tax_rate = '" . e($new_tax_rate) . "',";
                            }
                        }

                        // The out-of-stock mark by the shared rule: a tracked
                        // product left with nothing is marked (stamped the day
                        // it ran out), tracking off or stock above zero clears
                        // it. An untouched tracking choice stays '' (strict
                        // test: on PHP 7 '' == 0 read as "tracking off").
                        $sql_out_of_stock = '';
                        if ($stock_stored && !$relative_quantity_write) {
                            $tracking_choice = (string) ($_POST['edit_inventory'] ?? '');
                            if ($tracking_choice !== '') {
                                $tracking_choice = ($tracking_choice === '1') ? '1' : '0';
                            }
                            $sql_out_of_stock = pg_products_bulk_out_of_stock_sql($stock_stored, $tracking_choice, $new_inventory_quantity);
                            if ($sql_out_of_stock !== '') {
                                $sql_out_of_stock .= ',';
                            }
                        }

                        // Loop through all checked allowed zones, in order to allow product for them.
                        foreach ($allowed_zones as $zone_id) {
                            // If this product is not already allowed for this zone, then allow it.
                            if (
                                !db_value(
                                    "SELECT product_id
                                    FROM products_zones_xref
                                    WHERE
                                        (product_id = '" . e($product_id) . "')
                                        AND (zone_id = '" . e($zone_id) . "')")
                            ) {
                                db(
                                    "INSERT INTO products_zones_xref (
                                        product_id,
                                        zone_id)
                                    VALUES (
                                        '" . e($product_id) . "',
                                        '" . e($zone_id) . "')");
                            }
                        }
                        
                        // Loop through all checked disallowed zones
                        // so we can disallow this product for each one.
                        foreach ($disallowed_zones as $zone_id) {
                            db(
                                "DELETE FROM products_zones_xref
                                WHERE
                                    (product_id = '" . e($product_id) . "')
                                    AND (zone_id = '" . e($zone_id) . "')");
                        }

                        // The stock as stored, when this edit may move it: compared
                        // with the row after the write to announce the products whose
                        // stock really moved. A selection on the list is a few rows
                        // an operator changed on purpose, not a product import, so
                        // each one is announced the way a single save is.
                        $stock_was = (($sql_inventory_quantity !== '') || ($sql_inventory !== '') || $quantity_by_location)
                            ? db_item("SELECT inventory, inventory_quantity FROM products WHERE id = '" . escape($product_id) . "'")
                            : null;

                        // Update product enabled property, if necessary, and timestamp.
                        db(
                            "UPDATE products
                            SET
                                $sql_enabled
								$sql_new_prices
                                $sql_inventory_quantity
                                $sql_inventory
                                $sql_out_of_stock
                                $sql_tax_rate
                                $sql_customs
                                timestamp = UNIX_TIMESTAMP(),
                                user = '" . USER_ID . "'
                            WHERE id = '" . escape($product_id) . "'");

                        if ($sql_tax_rate !== '') {
                            require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_on_behalf.php');
                            pg_products_on_behalf_untax(array($product_id));
                        }

                        pg_audit_record('update', 'products', $product_id, $audit_before);

                        // Stock locations: rows follow the tracking chosen.
                        if ($sql_inventory !== '') {
                            pg_stock_tracking_sync(array((int) $product_id));
                        }

                        if ($relative_quantity_write) {
                            pg_stock_refresh_out_of_stock($product_id);
                        }

                        // The quantity at the chosen location, once tracking
                        // is written. A product that does not track stock has
                        // no rows and is left alone, a bundle follows its
                        // components; one the change would take past the top
                        // is counted.
                        if ($quantity_by_location && !$bundle_skips['quantity']) {
                            $location_result = pg_stock_bulk_write($product_id, $quantity_location, $quantity_process, $quantity_value, 'bulk_edit');

                            // Counted as kept; when the count was all that was
                            // asked, the product is not counted as updated.
                            if ($location_result['error'] === 'too_many') {
                                $number_of_too_large_quantity_products++;
                                $location_refused_only = ($sql_new_prices === '') && !pg_products_mass_change_besides_price($_POST, null);
                            } elseif (!empty($location_result['ok'])) {
                                $number_of_quantity_changed_products++;
                            }

                            pg_stock_refresh_out_of_stock($product_id);
                        }

                        // The shelf address; a bundle keeps none, as it has
                        // no stock of its own to pick.
                        if (is_string($shelf_value) && !pg_bundle_ids_among(array((int) $product_id))) {
                            pg_bins_write($product_id, array($shelf_location => $shelf_value));
                        }

                        // A bundle's stock (and a summed price) is worked
                        // out from its components: whatever this edit wrote
                        // there is put back (includes/fn/bundles.php).
                        pg_bundle_refresh((int) $product_id);

                        if ($sql_new_prices !== '') {
                            pg_price_history_queue($product_id, 'panel');
                        }

                        // Price or stock may have moved on this row. Queued per
                        // product rather than once for the selection, because
                        // the queue is keyed on the product and folds repeats.
                        if (function_exists('pg_marketplace_product_changed')) {
                            pg_marketplace_product_changed((int)$product_id);
                        }

                        if ($stock_was) {
                            $stock_now = db_item("SELECT inventory, inventory_quantity FROM products WHERE id = '" . escape($product_id) . "'");
                            $stock_delta = $stock_now ? pg_product_stock_delta(
                                ((string) $stock_was['inventory'] === '1'),
                                $stock_was['inventory_quantity'],
                                ((string) $stock_now['inventory'] === '1'),
                                $stock_now['inventory_quantity']) : null;

                            if ($stock_delta) {
                                pg_product_stock_changed((int) $product_id, $stock_delta[0], $stock_delta[1], 'bulk_edit');
                            }
                        }

                        if (!$location_refused_only) {
                            $number_of_products++;
                        }
                    }
                    
                    // A history row for each product whose price moved, none
                    // for one left as it was (a decrease that would have gone
                    // to zero or below keeps its price).
                    pg_price_history_flush();

                    if ($number_of_binned_products > 0) {
                        $liveform->add_error(lang(array('string' => '{var:1} product(s) were not changed because they are in the Recycle Bin.', 'vars' => array($number_of_binned_products))));
                    }

                    if ($number_of_too_large_quantity_products > 0) {
                        $liveform->add_error(lang(array('string' => '{var:1} product(s) kept their stock quantity because the new quantity would be too large.', 'vars' => array($number_of_too_large_quantity_products))));
                    }

                    // If at least one product was modified, then log activity.
                    if ($number_of_products > 0) {
                        // Each change is a verb-free phrase; the count and
                        // the verb live in one notice key, so the sentence
                        // can be translated as a whole.
                        $changes = array();

                        if ($_POST['edit_enabled'] != '') {
                            $changes[] = ($_POST['edit_enabled'] == '1') ? lang('enabled') : lang('disabled');
                        }

                        if ($_POST['edit_inventory'] != '') {
                            $changes[] = ($_POST['edit_inventory'] == '1') ? lang('stock tracking on') : lang('stock tracking off');
                        }

                        // Only when a count was written: a bundle's, or one
                        // past the top, is kept and has its own error.
                        if ($number_of_quantity_changed_products > 0) {
                            $changes[] = lang('stock quantity changed');
                        }

                        if (
                            ($_POST['edit_allowed_zones'])
                            || ($_POST['edit_disallowed_zones'])
                        ) {
                            $changes[] = lang('shipping zones changed');
                        }

                        // Only when a price really moved: a refused cut
                        // keeps the old price and has its own error.
                        if ($number_of_price_changed_products > 0) {
                            $changes[] = pg_products_mass_price_note($edit_change_price_method, $price_value);
                        }

                        if ($sql_tax_rate != '') {
                            $changes[] = ($tax_rate_method === 'zone') ? lang('tax rate cleared') : lang('tax rate changed');
                        }

                        if ($customs_values['hs_code'] !== null) {
                            $changes[] = ($customs_values['hs_code'] === '') ? lang('HS code cleared') : lang('HS code changed');
                        }

                        if ($customs_values['origin_country'] !== null) {
                            $changes[] = ($customs_values['origin_country'] === '') ? lang('country of origin cleared') : lang('country of origin changed');
                        }

                        if (is_string($shelf_value)) {
                            $changes[] = ($shelf_value === '') ? lang('shelf address cleared') : lang('shelf address changed');
                        }

                        if ($changes) {
                            if ($number_of_products == 1) {
                                $message = lang(array('string' => '{var:1} product was updated ({var:2}).', 'vars' => array($number_of_products, implode(', ', $changes))));
                            } else {
                                $message = lang(array('string' => '{var:1} products were updated ({var:2}).', 'vars' => array($number_of_products, implode(', ', $changes))));
                            }

                            log_activity($message, $_SESSION['sessionusername']);
                            $liveform->add_notice(h($message));

                            // A fixed market price is not moved by the change.
                            $market_price_text = pg_products_mass_market_price_text(pg_market_prices_count_products($price_changed_ids));

                            if ($market_price_text !== '') {
                                $liveform->add_warning(h($market_price_text));
                            }
                        }

                        // Put on sale: how many of them have no picture of
                        // their own, in one line.
                        if ($_POST['edit_enabled'] == '1') {
                            require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');
                            $picture_warning = pg_product_no_picture_warning($product_ids);

                            if ($picture_warning !== '') {
                                $liveform->add_warning($picture_warning);
                            }
                        }

                        $off_sale_warning = pg_product_switched_off_sentence($on_sale_before);

                        if ($off_sale_warning !== '') {
                            $liveform->add_warning($off_sale_warning);
                        }

                        $price_told = $price_renewed ? pg_product_price_told($price_renewed, $user)['html'] : '';

                        if ($price_told !== '') {
                            $liveform->add_warning($price_told);
                        }

                        $stock_forgotten = pg_stock_closed_forgotten_text();

                        if ($stock_forgotten !== '') {
                            $liveform->add_warning(h($stock_forgotten));
                        }
                    }
                } elseif (!$price_value_refused) {
                    // Nothing was chosen: the list comes back with a word
                    // rather than silently, as if something had changed.
                    $liveform->add_error(lang('Select a field to change.'));
                }
                
                break;

            // Assign a new barcode to each selected product.
            case 'assign_barcodes':
                if (defined('BARCODE_ENABLED') && BARCODE_ENABLED && $product_ids) {
                    $bc_type  = BARCODE_DEFAULT_TYPE;
                    $assigned = 0;
                    $now      = date('Y-m-d H:i:s');

                    foreach ($product_ids as $pid) {
                        $pid = (int)$pid;
                        if (!$pid) continue;

                        // Skip products that already have at least one barcode.
                        if (db_value("SELECT COUNT(*) FROM product_barcodes WHERE product_id = '" . e($pid) . "'")) continue;

                        $attempts = 0; $barcode = ''; $exists = 1;
                        do {
                            if ($bc_type === 'EAN13') {
                                $d = ''; for ($i = 0; $i < 12; $i++) $d .= rand(0, 9);
                                $s = 0; for ($i = 0; $i < 12; $i++) $s += ($i % 2 === 0 ? 1 : 3) * (int)$d[$i];
                                $barcode = $d . ((10 - ($s % 10)) % 10);
                            } elseif ($bc_type === 'UPC') {
                                $d = ''; for ($i = 0; $i < 11; $i++) $d .= rand(0, 9);
                                $s = 0; for ($i = 0; $i < 11; $i++) $s += ($i % 2 === 0 ? 3 : 1) * (int)$d[$i];
                                $barcode = $d . ((10 - ($s % 10)) % 10);
                            } else {
                                $barcode = str_pad($pid, 5, '0', STR_PAD_LEFT) . str_pad(rand(0, 9999999), 7, '0', STR_PAD_LEFT);
                            }
                            // Taken when another barcode or another product's
                            // code is the same: a scan would reach either.
                            $exists = db_value("SELECT COUNT(*) FROM product_barcodes WHERE barcode = '" . e($barcode) . "'")
                                || pg_product_name_holder($barcode, $pid, false);
                            $attempts++;
                        } while ($exists && $attempts < 30);

                        if ($exists) continue; // skip if no unique barcode found

                        db("INSERT INTO product_barcodes (product_id, barcode, barcode_type, created_at, updated_at)
                            VALUES ('" . e($pid) . "', '" . e($barcode) . "', '" . e($bc_type) . "', '" . e($now) . "', '" . e($now) . "')");
                        $assigned++;
                    }

                    if ($assigned > 0) {
                        log_activity(lang(array('string' => '{var:1} barcode(s) assigned.', 'vars' => array($assigned))), $_SESSION['sessionusername']);
                        $liveform->add_notice(lang(array('string' => '{var:1} barcode(s) assigned.', 'vars' => array($assigned))));
                    } elseif ($product_ids) {
                        // Each product already had one (it keeps it): the
                        // list does not come back without a word.
                        $liveform->add_error(lang('No barcode was assigned: a product that already has a barcode keeps it.'));
                    }
                }
                break;

            // If products are being deleted, then delete them.
            case 'delete':
                $number_of_products = 0;
                $number_of_components = 0;
                $deleted_ids = array();

                // To the Recycle Bin when the catalogue has one, the way the
                // Catalog Manager deletes: a product deleted by mistake from
                // this list comes back with its images, groups, prices and
                // links from the Catalog Manager's Recycle Bin. Emptying the
                // bin runs the permanent delete. Before the upgrade that adds
                // the bin, the permanent delete is all there is.
                $binning = pg_catalog_bin_ready();

                if ($binning == false) {
                    include_once('product_builder.php');
                }

                foreach ($product_ids as $product_id) {
                    // Cast once, up front: the value comes straight out of $_POST.
                    $product_id = (int) $product_id;

                    if ($product_id <= 0) {
                        continue;
                    }

                    // A bundle component stays: both paths below refuse it, and
                    // it is counted apart so the screen says why it is still listed.
                    if (pg_bundle_is_component($product_id)) {
                        $number_of_components++;
                        continue;
                    }

                    $audit_before = pg_audit_fetch('products', $product_id);

                    if ($binning) {

                        // False for a product that is gone or already in the
                        // bin; neither is counted as deleted here.
                        if (pg_catalog_bin_product($product_id, $user['id']) === false) {
                            continue;
                        }

                        pg_audit_record('recycle', 'products', $product_id, $audit_before);

                    } else {

                        // The product screen's own delete: the row and its
                        // images, group and zone links, attributes, barcodes,
                        // form fields, keywords, short links, offer rules and
                        // stored SEO findings, and the product.deleted event.
                        if (!pg_pb_delete_product($product_id)) {
                            continue;
                        }
                    }

                    $number_of_products++;
                    $deleted_ids[] = $product_id;
                }
                
                // If at least one product was deleted, then log this information and output a notice.
                if (($number_of_products > 0) && $binning) {

                    log_activity(lang(array('string' => '{var:1} product(s) were moved to the Recycle Bin.', 'vars' => array($number_of_products))), $_SESSION['sessionusername']);
                    $liveform->add_notice(lang(array('string' => '{var:1} product(s) were moved to the Recycle Bin.', 'vars' => array($number_of_products))));

                } elseif ($number_of_products > 0) {
                    if ($number_of_products == 1) {
                        $message = lang(array('string' => '{var:1} product was deleted.', 'vars' => array($number_of_products)));
                    } else {
                        $message = lang(array('string' => '{var:1} products were deleted.', 'vars' => array($number_of_products)));
                    }

                    log_activity($message, $_SESSION['sessionusername']);
                    $liveform->add_notice(h($message));
                }

                $refusal = pg_bundle_bulk_delete_refusal($number_of_components);

                if ($refusal !== '') {
                    $liveform->mark_error('bundle_component', h($refusal));
                }

                // The subscriptions that go on renewing the deleted products.
                $off_sale_warning = pg_product_off_sale_sentence(pg_product_off_sale_facts_named($deleted_ids));

                if ($off_sale_warning !== '') {
                    $liveform->add_warning($off_sale_warning);
                }
                
                break;
        }
    }

    go(PATH . SOFTWARE_DIRECTORY . '/view_products.php');
}