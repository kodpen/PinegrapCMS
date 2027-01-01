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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');
$user = validate_user();
validate_ecommerce_access($user);

validate_token_field();

include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_bulk.php');

// if at least one order was selected
if (!empty($_POST['orders'])) {

    // Counted by each action below.
    $number_of_orders = 0;

    switch ($_POST['action'] ?? '') {

        case 'export_orders_for_parasut':
            //This feature is used for invoicing orders via the parasut.com application with the help of a draft excel file.

            // The product VAT rate goes into every line: checked before any file is built.
            $product_tax_rate = pg_order_parasut_tax_rate($_POST['tax_rate_for_parasut'] ?? '');
            if ($product_tax_rate === null) {
                $liveform_view_orders = new liveform('view_orders');
                $liveform_view_orders->add_error(lang('The product tax rate must be a number from 0 to 100.'));
                break;
            }
            $product_tax_rate_included = $_POST['tax_rate_included_for_parasut'] ?? '';

            // Both sheets are filled cell by cell, row number => column => value,
            // and written by pg_xlsx_write_layout() under Paraşüt's own heads
            // (includes/fn/parasut_sheet.php). Typed text is always a text cell,
            // never a formula: a checkout name starting with '=' stays as typed.
            $invoice_cells = array();
            $contact_cells = array();

            $organization_name = '';
            // if ORGANIZATION_NAME defined and ORGANIZATION_NAME is not empty, use it as $organization_name 
            if(defined('ORGANIZATION_NAME') && ORGANIZATION_NAME != ''){
                $organization_name = ORGANIZATION_NAME;
            }else{
                //else ORGANIZATION_NAME  empty or not defined.
                // use HOSTNAME_SETTING as $organization_name
                if(defined('HOSTNAME_SETTING')){
                    $organization_name = HOSTNAME_SETTING;
                }else{
                    //else HOSTNAME_SETTING empty or not defined.
                    // use this.
                    $organization_name = 'Pinegrap CMS';
                }
            }

            // Both sheets' data starts on row 4. The invoice sheet takes a row per
            // line of an order, the contacts sheet one per order.
            $i_obj_1 = PG_PARASUT_SHEET_FIRST_ROW;
            $i_obj_2 = PG_PARASUT_SHEET_FIRST_ROW;

            //count orders.
            $number_of_orders = 0;
            // Cancelled orders and open carts are not sales: left out, counted.
            $parasut_skipped = 0;
            // Invoiced together with other orders in the ERP: not sent by themselves.
            $parasut_on_shared = array();
            // Marked as exported once their file is written.
            $parasut_order_ids = array();
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/parasut.php');
            foreach ($_POST['orders'] as $order_id) {
                //$invoice_cells is the invoice sheet, $contact_cells the customers sheet.
                //we generate 2 file to merge, parasut wants first customer information before complete E-Invoice.
            
                //get order information
                $query = "SELECT
                    orders.id,
                    orders.billing_first_name,
                    orders.billing_last_name,
                    orders.status,
                    orders.order_number,
                    user.user_username as username,
                    orders.total,
                    orders.order_date,
                    orders.billing_email_address,
                    orders.billing_company,
                    orders.billing_phone_number,
                    orders.billing_fax_number,
                    orders.billing_address_1,
                    orders.billing_address_2,
                    orders.billing_zip_code,
                    orders.billing_city,
                    orders.billing_state,
                    orders.custom_field_1,
                    orders.custom_field_2,
                    orders.surcharge,
                    orders.shipping,
                    orders.discount,
                    orders.payment_installment,
                    orders.installment_charges,
                    " . pg_order_tax_columns_sql() . (pg_order_charged_ready() ? ",
                    orders.charged_currency, orders.charged_rate" : "") . (pg_schema_has('orders', 'prices_include_tax') ? ",
                    orders.prices_include_tax" : "") . "
                FROM orders
                LEFT JOIN user ON orders.user_id = user.user_id
                LEFT JOIN contacts ON orders.contact_id = contacts.id" . pg_contact_since_sql('orders', null) . "
                WHERE ((orders.status = 'complete') OR (orders.status = 'exported'))
                AND orders.id = ?";
                $result=db_q($query, array((string) $order_id)) or output_error('Query failed.');
                $row = mysqli_fetch_array($result);
                // The query reads only completed and exported orders.
                if (!pg_order_parasut_exportable($row['status'] ?? null)) {
                    $parasut_skipped++;
                    continue;
                }

                $parasut_erp_invoice = parasut_order_erp_invoice((int) $row['id']);

                if (!empty($parasut_erp_invoice['shared'])) {
                    $parasut_on_shared[] = '#' . $row['order_number'] . ' (' . $parasut_erp_invoice['number'] . ')';
                    continue;
                }

                $billing_first_name = $row['billing_first_name'];
                $billing_last_name = $row['billing_last_name'];
                $order_date = $row['order_date'];
                $order_number = $row['order_number'];
                $username = $row['username'];
                $total = $row['total'];
                $billing_email_address = $row['billing_email_address'];
                $billing_company = $row['billing_company'];
                $billing_phone_number = $row['billing_phone_number'];
                $billing_fax_number = $row['billing_fax_number'];
                $billing_address_1 = $row['billing_address_1'];
                $billing_address_2 = $row['billing_address_2'];
                $billing_zip_code = $row['billing_zip_code'];
                $billing_city = $row['billing_city'];
                $billing_state = $row['billing_state'];
                $custom_field_1 = $row['custom_field_1'];
                $custom_field_2 = $row['custom_field_2'];
                $payment_installment = $row['payment_installment'];
                $installment_charges = $row['installment_charges'];
                $surcharge = $row['surcharge'];
                $shipping = $row['shipping'];
                 

                $customer_billing_name = pg_turkish_title_case($billing_first_name . ' ' . $billing_last_name);
                $billing_combined_address = pg_order_parasut_address($billing_address_1, $billing_address_2, $billing_zip_code);
                //PARASUT_TC_IN_FIELD republic of turkey identification number
                //this is show us where we get republic of turkey identification number (its not required but easy with it.)
                $identification_number = '';
                if( defined('PARASUT_TC_IN_FIELD')  && PARASUT_TC_IN_FIELD != 'do not use'){
                    if(PARASUT_TC_IN_FIELD == 'custom_field_1'){
                        $identification_number = $custom_field_1;
                    }elseif(PARASUT_TC_IN_FIELD == 'custom_field_2'){
                        $identification_number = $custom_field_2;
                    }elseif(PARASUT_TC_IN_FIELD == 'tax_number'){
                        $identification_number = pg_order_tax_joined($row)['tax_number'];
                    }
                }
                // The contacts sheet's columns B, K, L and N-Q stay empty.
                $contact_cells[$i_obj_2] = array(
                    'A' => (string) $customer_billing_name,     // FİRMA ADI MÜŞTERİ ÜNVANI*
                    'C' => 'M',                                 // MÜŞTERİ/TEDARİKÇİ*
                    'D' => pg_privacy_shown_address($billing_email_address), // E-POSTA
                    'E' => 'Pinegrap CMS',                      // KATEGORİ
                    'F' => (string) $billing_combined_address,  // ADRES
                    'G' => (string) $billing_city,              // İLÇE
                    'H' => (string) $billing_state,             // İL
                    'I' => (string) $billing_phone_number,      // TELEFON
                    'J' => (string) $billing_fax_number,        // FAKS
                    'M' => (string) $identification_number,     // TC KİMLİK NO
                );
                $i_obj_2++;

                // The invoice's own columns go on its first row; its first product
                // line shares that row.
                $invoice_cells[$i_obj_1] = array(
                    'A' => (string) $customer_billing_name,                 // MÜŞTERİ ÜNVANI*
                    'B' => $organization_name . ' - ' . $order_number,      // FATURA AÇIKLAMASI
                    'C' => array('date' => date('Y-m-d H:i', time())),      // FATURA TARİHİ*
                    'F' => array('date' => date('Y-m-d H:i', $order_date)), // VADE TARİHİ (order date)
                    'H' => 'Fatura',                                        // FATURA TÜRÜ
                    'K' => 'Pinegrap CMS',                                  // KATEGORİ
                );

                // A market's order is kept in the currency it was charged in.
                $parasut_currency = pg_order_parasut_currency($row, BASE_CURRENCY_CODE);
                if ($parasut_currency['currency'] !== '') {
                    $invoice_cells[$i_obj_1]['D'] = $parasut_currency['currency'];  // DÖVİZ CİNSİ
                    if ($parasut_currency['rate'] > 0) {
                        $invoice_cells[$i_obj_1]['E'] = $parasut_currency['rate'];  // DÖVİZ KURU
                    }
                }

                $query = "SELECT
                    order_items.id as order_item_id,
                    order_items.product_id as product_id,
                    order_items.price as price,
                    order_items.product_name as product_name,
                    " . pg_order_line_name_sql() . " AS line_name,
                    order_items.quantity as quantity,
                    products.selection_type as selection_type
                FROM order_items
                LEFT JOIN products ON products.id = order_items.product_id
                WHERE order_items.order_id = ?";

                $result = db_q($query, array((string) $order_id)) or output_error('Query failed.');
                if($result){
                    $order_items = array();
                    $lines = array();
                    while($order_item = mysqli_fetch_assoc($result)) {
                        $order_items[] = $order_item;
                        $lines[] = array(
                            'amount' => (int) $order_item['price'] * (int) $order_item['quantity'],
                            'donation' => ($order_item['selection_type'] === 'donation'),
                            'order_item_id' => (int) $order_item['order_item_id'],
                        );
                    }

                    // The order discount (an order offer or code) sits only on the
                    // order: each line carries its share in İNDİRİM TUTARI, so the
                    // invoice Paraşüt builds comes to what the customer paid. A
                    // donation takes none, a marketplace's line its own.
                    $line_totals = pg_order_discount_weights(pg_order_discount_order_lines($lines, $order_id));
                    $line_discounts = pg_order_parasut_line_discounts((int) $row['discount'], $line_totals);

                    foreach ($order_items as $line_key => $order_item) {
                        $price = (int) $order_item['price'];
                        $product_name = $order_item['line_name'];
                        $quantity = (int) $order_item['quantity'];

                        $product_discount = $line_discounts[$line_key] ?? 0;

                        //if tax_rate_included_for_parasut checked
                        if(($product_tax_rate_included == 1) || !empty($row['prices_include_tax'])){
                            // An order whose own prices hold their tax is read so with the box off too.
                            //deduct tax rate from product price, because parasut require tax, calculates and adds to the price.
                            //Pinegrap calculates tax by customer tax zone and add it to order and order can contain taxed product or untaxed.
                            if($product_tax_rate > 0){
                                $price = $price / (1+$product_tax_rate/100); //tax deducted product price  = price / (1+tax rate /100)
                                // The discount came off the same VAT-inclusive prices.
                                $product_discount = $product_discount / (1+$product_tax_rate/100);
                            }
                        }

                        // M (description) and N (warehouse) stay empty.
                        $invoice_cells[$i_obj_1] = (isset($invoice_cells[$i_obj_1]) ? $invoice_cells[$i_obj_1] : array()) + array(
                            'L' => (string) $product_name,      // HİZMET/ÜRÜN*
                            'O' => $quantity,                   // MİKTAR*
                            'P' => ($price * $parasut_currency['factor'] / 100),              // BİRİM FİYATI*
                            'Q' => ($product_discount * $parasut_currency['factor'] / 100),   // İNDİRİM TUTARI
                            'R' => $product_tax_rate,           // KDV ORANI*
                            'S' => 0,                           // ÖİV ORANI
                        );
                        $i_obj_1++;
                    }

                }else{
                    $i_obj_1++;
                }

                // Installment, shipping and surcharge each follow as a line of
                // their own, net of the dialog's VAT rate.
                $fee_lines = array();
                if($installment_charges){
                    $fee_lines[] = array(lang('Order installment fee') . ' (' . $payment_installment . 'x)', (int) $installment_charges);
                }
                if($shipping){
                    $fee_lines[] = array(lang('Order shipping fee'), (int) $shipping);
                }
                if($surcharge){
                    $fee_lines[] = array(lang('Order Surcharge fee'), (int) $surcharge);
                }
                foreach ($fee_lines as $fee_line) {
                    $fee = $fee_line[1];
                    if($product_tax_rate > 0){
                        $fee = $fee / (1+$product_tax_rate/100); //tax deducted product price  = price / (1+tax rate /100)
                    }
                    $invoice_cells[$i_obj_1] = (isset($invoice_cells[$i_obj_1]) ? $invoice_cells[$i_obj_1] : array()) + array(
                        'L' => $fee_line[0],    // HİZMET/ÜRÜN*
                        'O' => 1,               // MİKTAR*
                        'P' => ($fee * $parasut_currency['factor'] / 100),    // BİRİM FİYATI*
                        'Q' => 0,               // İNDİRİM TUTARI
                        'R' => $product_tax_rate, // KDV ORANI*
                        'S' => 0,               // ÖİV ORANI
                    );
                    $i_obj_1++;
                }

                $parasut_order_ids[] = (int) $order_id;
                $number_of_orders++;
            }

            // Nothing to send: no empty workbooks.
            if ($number_of_orders === 0) {
                $liveform_view_orders = new liveform('view_orders');
                if (($parasut_skipped > 0) || empty($parasut_on_shared)) {
                    $liveform_view_orders->add_warning(lang(array('string'=>'{var:1} order(s) were not completed or were cancelled and skipped','vars'=>array(pg_format_number($parasut_skipped, 0)) )) );
                }
                if (!empty($parasut_on_shared)) {
                    $liveform_view_orders->add_warning(h(parasut_export_shared_text($parasut_on_shared)));
                }
                break;
            }

            //Generate a date for zip and file names.
            $output_date = date('Y_m_d_H_i_s',time());
            // The files wait in data/temp (no web access) until the zip is sent.
            $temps_location = PG_FUNCTIONS_DIR . '/data/temp/';
            //generate parasut temp folder name.
            $temp_folder_name = 'parasut_' . $output_date;
            //check if temp folder is exist else generate one for save excel files inside.
            if (!file_exists($temps_location . $temp_folder_name)) {
                mkdir($temps_location . $temp_folder_name, 0777, true);
            }

            // Dates as d.mm.yyyy, amounts with two decimals, the exchange rate with four, the VAT rate whole.
            $invoice_layout = pg_parasut_sheet_layout('invoices');
            $invoice_layout['formats'] = array(2 => 'd.mm.yyyy', 4 => '#,##0.0000', 5 => 'd.mm.yyyy', 15 => '#,##0.00', 16 => '#,##0.00', 17 => '#,##', 18 => '#,##0.00');
            $parasut_written = pg_xlsx_write_layout($invoice_layout, pg_parasut_sheet_rows($invoice_cells, PG_PARASUT_SHEET_FIRST_ROW), $temps_location . $temp_folder_name . '/parasut_satis_faturalari_' . $output_date . '.xlsx');
            $parasut_written = $parasut_written && pg_xlsx_write_layout(pg_parasut_sheet_layout('contacts'), pg_parasut_sheet_rows($contact_cells, PG_PARASUT_SHEET_FIRST_ROW), $temps_location . $temp_folder_name . '/parasut_musteri_ve_tedarikciler_' . $output_date . '.xlsx');

			$dir = $temps_location.$temp_folder_name;
			$zip_file = $temps_location.$temp_folder_name.'/'.$temp_folder_name.'.zip';			
			// Get real path for our folder
			$rootPath = realpath($dir);
			
			// Initialize archive object
			$zip = new ZipArchive();
			$parasut_written = $parasut_written && ($zip->open($zip_file, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
			
			// Create recursive directory iterator
			/** @var SplFileInfo[] $files */
			$files = $parasut_written ? new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($rootPath),
				RecursiveIteratorIterator::LEAVES_ONLY
			) : array();
			
			foreach ($files as $name => $file)
			{
				// Skip directories (they would be added automatically)
				if (!$file->isDir())
				{
					// Get real and relative path for current file
					$filePath = $file->getRealPath();
					$relativePath = substr($filePath, strlen($rootPath) + 1);
			
					// Add current file to archive
					$zip->addFile($filePath, $relativePath);
				}
			}
			// The archive is written when it is closed: a full disk says so here.
			$parasut_written = $parasut_written && @$zip->close() && is_file($zip_file);

            // Without a whole file no order counts as exported, and what was
            // written does not stay on the disk.
            if (!$parasut_written) {
                pg_backup_delete_tree($temps_location . $temp_folder_name);
                $liveform_view_orders = new liveform('view_orders');
                $liveform_view_orders->add_error(lang('The export file could not be written. No order was marked as exported. Free some disk space and try again.'));
                break;
            }

            db("UPDATE orders SET parasut_exported = 1 WHERE id IN (" . implode(',', $parasut_order_ids) . ")");

            // if at least one order was exported, then log activity
            if ($number_of_orders > 0) {
                log_activity(lang(array('string'=>'{var:1} order(s) were exported for parasut.com','vars'=>array(pg_format_number($number_of_orders, 0)) )) , $_SESSION['sessionusername']);
            }
            // The notice is stored before the zip is sent: nothing may follow the zip's bytes.
            $liveform_view_orders = new liveform('view_orders');
            $liveform_view_orders->add_notice(lang(array('string'=>'{var:1} order(s) and the information of the contact(s) they are connected to have been exported with {var:2}.zip file.','vars'=>array(pg_format_number($number_of_orders, 0),$temp_folder_name) )) );
            if ($parasut_skipped > 0) {
                $liveform_view_orders->add_warning(lang(array('string'=>'{var:1} order(s) were not completed or were cancelled and skipped','vars'=>array(pg_format_number($parasut_skipped, 0)) )) );
            }
            if (!empty($parasut_on_shared)) {
                $liveform_view_orders->add_warning(h(parasut_export_shared_text($parasut_on_shared)));
            }

			header('Content-Description: File Transfer');
			header("Content-type: application/zip"); 
			header("Content-Disposition: attachment; filename=$temp_folder_name.zip");
			header("Content-length: " . filesize($zip_file));
			header("Pragma: no-cache"); 
			header("Expires: 0"); 
			$handle = fopen($zip_file, "rb");
			while (!feof($handle)){
				echo fread($handle, 8192);
			}
			fclose($handle);

            // Remove this export's folder only: another export may be writing its own.
			$it = new RecursiveDirectoryIterator($temps_location . $temp_folder_name, RecursiveDirectoryIterator::SKIP_DOTS);
			$files = new RecursiveIteratorIterator($it,
			         RecursiveIteratorIterator::CHILD_FIRST);
			foreach($files as $file) {
			    if ($file->isDir()){
			        rmdir($file->getRealPath());
			    } else {
			        unlink($file->getRealPath());
			    }
			}
			rmdir($temps_location . $temp_folder_name);

            exit;

            break;
        // if the user selected to remove card data for orders, then do that
        case 'remove_card_data':
            // The number is masked to its last four digits and the security
            // code emptied (pg_order_card_data_clear()), by somebody who may
            // view card data.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_card_data.php');
            $card_data_split = pg_order_card_data_split($_POST['orders'], $user);

            if ($card_data_split['refused']) {
                $liveform_view_orders = new liveform('view_orders');
                $liveform_view_orders->add_warning(h(pg_order_card_data_refused_text($card_data_split['left'])));
                break;
            }

            foreach ($card_data_split['ids'] as $order_id) {
                if (pg_order_card_data_clear($order_id)) {
                    $number_of_orders++;
                }
            }
            
            // if credit card data was removed from more than 0 orders, then log activity
            if ($number_of_orders > 0) {
                log_activity(lang(array('string'=>'Card data was removed from {var:1} order(s).','vars'=>array(pg_format_number($number_of_orders, 0)))), $_SESSION['sessionusername']);
            }
            
            $liveform_view_orders = new liveform('view_orders');
            $liveform_view_orders->add_notice( lang(array('string'=>'Card data was removed from {var:1} order(s).','vars'=>array(pg_format_number($number_of_orders, 0)))) );

            pg_order_card_data_recount();
            
            break;
            
        // if orders are being deleted
        case 'delete':

            require_once(dirname(__FILE__) . '/delete_order.php');

            // An order somebody else deleted meanwhile does not keep the
            // others from being deleted; the list says how many there were.
            // The question's switch: off puts nothing back, on or not asked
            // takes each order's default.
            $bulk_put_stock_back = (pg_order_cancel_stock_asked($_POST['put_stock_back_shown'] ?? '', $_POST['put_stock_back'] ?? '') === false) ? false : null;
            $bulk_deleted = pg_order_bulk_delete($_POST['orders'], 'delete_order', $bulk_put_stock_back);
            $number_of_orders = $bulk_deleted['deleted'];

            // if at least one order was deleted, then log activity
            if ($number_of_orders > 0) {
                log_activity(lang(array('string'=>'{var:1} order(s) were deleted','vars'=>array(pg_format_number($number_of_orders, 0)) )) , $_SESSION['sessionusername']);
            }
            
            $liveform_view_orders = new liveform('view_orders');
            if ($number_of_orders > 0) {
                $liveform_view_orders->add_notice(lang(array('string'=>'{var:1} order(s) were deleted','vars'=>array(pg_format_number($number_of_orders, 0)) )) );
            }

            if ($bulk_deleted['gone'] > 0) {
                $liveform_view_orders->add_warning(pg_order_bulk_gone_text($bulk_deleted['gone']));
            }

            if ($bulk_deleted['busy'] > 0) {
                $liveform_view_orders->add_warning(h(lang(array('string' => '{var:1} order(s) were not deleted: they are being cancelled, restored or paid at this moment.', 'vars' => array(pg_format_number($bulk_deleted['busy'], 0))))));
            }

            foreach ($bulk_deleted['payments'] as $bulk_payment) {
                $liveform_view_orders->add_warning(h($bulk_payment));
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_delete_stock.php');
            $bulk_stock = pg_order_delete_stock_texts($bulk_deleted['units'], $bulk_deleted['notes']);
            if ($bulk_stock['notice'] !== '') {
                $liveform_view_orders->add_notice(h($bulk_stock['notice']));
            }
            foreach ($bulk_stock['warnings'] as $bulk_stock_warning) {
                $liveform_view_orders->add_warning($bulk_stock_warning);
            }

            break;

        // ── Bulk cancel selected orders ────────────────────────────────
        // Admin-only path (this script already gated by validate_user +
        // validate_ecommerce_access on entry). We loop sequentially so
        // each call's Iyzipay refund attempt + email send is atomic and
        // we can surface a per-outcome counter to the operator. Errors
        // do NOT halt the loop — they accumulate in counters so a single
        // bad row (already shipped, already cancelled, etc.) doesn't
        // strand the remaining selections.
        case 'cancel':

            // validate_user() returns the PK under "id" — NOT "user_id" (that
            // is the raw column name, used by the api.php auth path).
            // Reading the wrong key silently recorded cancelled_by = 0, which
            // reports interpret as "customer self-service".
            $cancel_admin_user_id = (int) (isset($user['id']) ? $user['id'] : 0);
            $bulk_cancelled = 0;
            // What became of the subscriptions the cancelled orders started.
            $bulk_subscription_notices = array();
            // The orders left as they are, by reason, each by its number.
            $bulk_left = array('already' => array(), 'incomplete' => array(), 'shipped' => array(), 'busy' => array(), 'money_elsewhere' => array(), 'gone' => array(), 'failed' => array());
            // The cancelled orders with their refund outcome, for the money
            // notices below (pg_order_bulk_cancel_refunds()).
            $bulk_cancelled_refunds = array();
            // What is left of each payment a part of which went back before.
            $bulk_left_texts = array();
            // The cancelled orders whose stock went back.
            $bulk_put_back = array();
            $bulk_cancelled_ids = array();
            // The one switch for the bookings the orders are the deposits of,
            // null when the question drew none; what became of each.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_paid_back.php');
            $bulk_cancel_booking = pg_order_cancel_stock_asked($_POST['cancel_booking_shown'] ?? '', $_POST['cancel_booking'] ?? '');
            $bulk_bookings = array();

            foreach ($_POST['orders'] as $order_id) {
                $bulk_order = db_item("SELECT id, order_number, status FROM orders WHERE id = '" . (int) $order_id . "'");
                // An incomplete order is a customer's open cart, not an order:
                // the row's Cancel button is not shown for it either.
                if ($bulk_order && ((string) $bulk_order['status'] === 'incomplete')) {
                    $bulk_left['incomplete'][] = pg_order_log_number($bulk_order);
                    continue;
                }
                $audit_before = pg_audit_fetch('orders', $order_id);
                $res = process_order_cancellation(
                    (int) $order_id,
                    '',                       // operator-typed reason not collected for bulk
                    true,                     // is_admin
                    $cancel_admin_user_id,
                    null,
                    null,
                    null,
                    false,                    // money that pays another invoice is confirmed on the order's screen
                    $bulk_cancel_booking
                );
                if ($res['status'] === 'success') {
                    pg_audit_record('cancel', 'orders', $order_id, $audit_before);
                    $bulk_cancelled_ids[] = (int) $order_id;
                    if ((int) ($res['stock_put_back'] ?? 0) > 0) {
                        $bulk_put_back[] = (int) $order_id;
                    }
                    $bulk_cancelled_refunds[] = array(
                        'order'         => ((array) db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'")) + array('id' => (int) $order_id),
                        'refund_status' => (string) ($res['refund_status'] ?? ''),
                        'payment_by_hand' => !empty($res['payment_by_hand']),
                    );
                    $bulk_order_now = end($bulk_cancelled_refunds)['order'];
                    $bulk_left_texts[pg_order_log_number($bulk_order_now)] = pg_order_cancel_left_text($bulk_order_now, $res);
                    if (is_array($res['booking'] ?? null)) {
                        $bulk_bookings[] = $res['booking'];
                    }
                    $bulk_subscription_notices = array_merge($bulk_subscription_notices, pg_order_subscriptions_cancel_notices($res['subscriptions'] ?? array()));
                }
                switch ($res['status']) {
                    case 'success':   $bulk_cancelled++; break;
                    case 'already':
                    case 'money_elsewhere':
                    case 'shipped':
                    case 'busy':      $bulk_left[$res['status']][] = pg_order_log_number((array) $bulk_order); break;
                    case 'not_found': $bulk_left['gone'][] = (string) (int) $order_id; break;
                    default:          $bulk_left['failed'][] = pg_order_log_number((array) $bulk_order); break;
                }
            }

            if ($bulk_cancelled > 0) {
                log_activity(
                    lang(array(
                        'string' => '{var:1} order(s) were cancelled',
                        'vars'   => array(pg_format_number($bulk_cancelled, 0)),
                    )),
                    $_SESSION['sessionusername']
                );
            }

            $liveform_view_orders = new liveform('view_orders');
            if ($bulk_cancelled > 0) {
                $liveform_view_orders->add_notice(
                    lang(array(
                        'string' => '{var:1} order(s) were cancelled',
                        'vars'   => array(pg_format_number($bulk_cancelled, 0)),
                    ))
                );
            }

            // What the cancellations owe the customers, as the per-row Cancel
            // button tells it (cancel_order.php): a paid order cancelled here
            // may need its money returned by hand.
            $bulk_refunds = pg_order_bulk_cancel_refunds($bulk_cancelled_refunds);
            $bulk_numbers = function (array $numbers) {
                return '#' . implode(', #', $numbers);
            };
            foreach ($bulk_subscription_notices as $subscription_notice) {
                $liveform_view_orders->{$subscription_notice['warning'] ? 'add_warning' : 'add_notice'}($subscription_notice['html']);
            }
            foreach (pg_booking_deposit_bulk_notices($bulk_bookings, $user) as $booking_notice) {
                $liveform_view_orders->{$booking_notice['warning'] ? 'add_warning' : 'add_notice'}($booking_notice['html']);
            }
            if ($bulk_refunds['refunded']) {
                $liveform_view_orders->add_notice(lang(array(
                    'string' => 'The payment has been refunded for order(s) {var:1}.',
                    'vars'   => array($bulk_numbers($bulk_refunds['refunded'])))));
            }
            if ($bulk_refunds['transfer']) {
                $liveform_view_orders->add_warning(lang(array(
                    'string' => 'Order(s) {var:1}: {var:2}',
                    'vars'   => array($bulk_numbers($bulk_refunds['transfer']), pg_order_refund_instruction('Offline Payment')))));
            }
            if ($bulk_refunds['provider']) {
                $liveform_view_orders->add_warning(lang(array(
                    'string' => 'Order(s) {var:1}: {var:2}',
                    'vars'   => array($bulk_numbers($bulk_refunds['provider']), pg_order_refund_instruction('Credit/Debit Card')))));
            }
            if ($bulk_refunds['counter']) {
                $liveform_view_orders->add_warning(lang(array(
                    'string' => 'Order(s) {var:1}: {var:2}',
                    'vars'   => array($bulk_numbers($bulk_refunds['counter']), pg_order_refund_instruction('')))));
            }
            foreach (array_filter($bulk_left_texts, 'strlen') as $bulk_number => $bulk_left_text) {
                $liveform_view_orders->add_warning(h('#' . $bulk_number . ': ' . $bulk_left_text));
            }
            if ($bulk_refunds['gift_card']) {
                $liveform_view_orders->add_warning(lang(array(
                    'string' => 'Gift cards paid {var:1} of order(s) {var:2}. Return the amounts to the cards; the site log names them.',
                    'vars'   => array(pg_format_money($bulk_refunds['gift_card_amount'] / 100, BASE_CURRENCY_SYMBOL), $bulk_numbers($bulk_refunds['gift_card'])))));
            }
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_rights.php');
            $bulk_cards_spent = pg_order_cancelled_cards_spent($bulk_cancelled_ids);
            if ($bulk_cards_spent !== '') {
                $liveform_view_orders->add_warning(h($bulk_cards_spent));
            }
            // Units back at a location that is turned off: one sentence for
            // all the orders.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_put_back_note.php');
            foreach (pg_stock_put_back_notices($bulk_put_back) as $bulk_put_back_notice) {
                $liveform_view_orders->add_warning($bulk_put_back_notice);
            }
            // The contact groups the buyers are still in.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_group_left.php');
            pg_order_group_left_tell($liveform_view_orders, $bulk_cancelled_ids);
            foreach (pg_order_bulk_left_texts('cancel', $bulk_left) as $bulk_text) {
                $liveform_view_orders->{$bulk_text['error'] ? 'add_error' : 'add_warning'}(h($bulk_text['text']));
            }

            break;

        // Mark the selected orders shipped without a tracking number: every
        // address gets today's ship date and its lines are shipped in full,
        // less what a pack closed short left out and what is not in the shop
        // yet (pg_shipping_mark_items()),
        // and the customer gets the shipping e-mail, through update_order(),
        // the order screen's own save. No parcel is
        // recorded, so a marked order still counts as unshipped for the
        // customer's cancel gate. Orders that cannot or need not be marked are
        // skipped and counted (pg_shipping_bulk_mark_skip()).
        case 'mark_shipped':

            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_units.php');
            require_once(PG_FUNCTIONS_DIR . '/update_order.php');

            $bulk_marked = 0;
            $bulk_waiting = 0;
            // The orders left as they are, by reason, each by its number.
            $bulk_left = array('cancelled' => array(), 'incomplete' => array(), 'no_address' => array(), 'shipped' => array(), 'shipped_in_full' => array(), 'proof' => array(), 'busy' => array(), 'gone' => array(), 'failed' => array());
            $today = date('Y-m-d');
            // When the list this was pressed on was read; 0 when it does not say.
            $list_read_at = (int) ($_POST['list_read_at'] ?? 0);

            foreach ($_POST['orders'] as $order_id) {

                $order_id = (int) $order_id;

                // Read, written and mailed as one step: the order may be being
                // marked by somebody else at this moment.
                $locked = pg_order_ship_mark_lock($order_id);
                $bulk_order = db_item("SELECT id, order_number, status, last_modified_timestamp FROM orders WHERE id = '" . $order_id . "'");

                if (!$locked || !$bulk_order) {
                    if ($locked) {
                        pg_order_ship_mark_unlock($order_id);
                    }

                    $bulk_left[$bulk_order ? 'busy' : 'gone'][] = $bulk_order ? pg_order_log_number($bulk_order) : (string) $order_id;
                    continue;
                }

                $status = $bulk_order['status'];

                $recipients = db_items(
                    "SELECT id, ship_date, delivery_date FROM ship_tos
                    WHERE order_id = '" . $order_id . "' ORDER BY id");

                $items = array();
                $boxes = array();
                $left = false;
                $rest = false;

                foreach ($recipients as $index => $recipient) {
                    $pack = pg_shipping_sent_pack($recipient['id']);
                    $recipients[$index]['pack'] = $pack;
                    $items[$recipient['id']] = pg_shipping_mark_lines((array) db_items(
                        "SELECT id, quantity, shipped_quantity, show_shipped_quantity FROM order_items
                        WHERE ship_to_id = '" . (int) $recipient['id'] . "' AND order_id = '" . $order_id . "' ORDER BY id"), $recipient['id'], $pack);
                    $boxes[$recipient['id']] = pg_pack_box_refunded($recipient['id'])['units'];

                    $left = $left || pg_shipping_bulk_mark_left($items[$recipient['id']]);
                    $rest = $rest || pg_shipping_mark_rest($items[$recipient['id']], $pack);
                }

                // A parcel only a carrier label put there told nobody, so it
                // does not keep the order from being marked.
                $skip = pg_shipping_bulk_mark_skip((string) $status, count($recipients), pg_order_ship_mark_has_told($order_id), $left);
                $skip = pg_order_bulk_ship_refunded($skip, $items, $boxes);

                // The rest of a pack closed short is marked only from a list
                // read after its box was: a list opened before would mail the
                // customer about the same box again.
                if (($skip === '') && $rest && ((int) $bulk_order['last_modified_timestamp'] > $list_read_at)) {
                    $skip = 'changed';
                }

                if ($skip !== '') {
                    pg_order_ship_mark_unlock($order_id);
                    $bulk_left[$skip][] = pg_order_log_number($bulk_order);
                    continue;
                }

                // Only the addresses with a line left: one shipped in full
                // before keeps its ship date and is not mailed about again.
                $request = pg_shipping_bulk_mark_request($recipients, $items, $today);

                $outcome = update_order(array('order' => array('id' => $order_id, 'recipients' => $request)));
                pg_order_ship_mark_unlock($order_id);

                if (is_array($outcome) && (($outcome['status'] ?? '') === 'success')) {
                    $bulk_marked++;

                    // Those of an address that was passed over too.
                    foreach ($recipients as $recipient) {
                        $bulk_waiting += pg_units_waiting(pg_shipping_mark_items($items[$recipient['id']], $recipient['pack']));
                    }
                } else {
                    $bulk_left[(($outcome['code'] ?? '') === 'proof_waits') ? 'proof' : 'failed'][] = pg_order_log_number($bulk_order);
                }
            }

            if ($bulk_marked > 0) {
                log_activity(
                    lang(array(
                        'string' => '{var:1} order(s) were marked shipped',
                        'vars'   => array(pg_format_number($bulk_marked, 0)),
                    )),
                    $_SESSION['sessionusername']
                );
            }

            $liveform_view_orders = new liveform('view_orders');
            if ($bulk_marked > 0) {
                $liveform_view_orders->add_notice(
                    lang(array(
                        'string' => '{var:1} order(s) were marked shipped',
                        'vars'   => array(pg_format_number($bulk_marked, 0)),
                    )) . (($bulk_waiting > 0) ? '. ' . h(pg_units_waiting_text($bulk_waiting)) : '')
                );
            }

            foreach (pg_order_bulk_left_texts('mark_shipped', $bulk_left) as $bulk_text) {
                $liveform_view_orders->{$bulk_text['error'] ? 'add_error' : 'add_warning'}(h($bulk_text['text']));
            }

            break;

        // What Payment Received would record of the selected orders, as the
        // body of its dialog. Nothing is written.
        case 'payment_received_review':

            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_payments_bulk.php');

            if (count($_POST['orders']) > pg_order_payments_max()) {
                echo '<div data-payments="0"><p>' . h(lang(array('string' => 'At most {var:1} orders are recorded at a time. Select fewer orders and try again.', 'vars' => array(pg_format_number(pg_order_payments_max(), 0))))) . '</p></div>';
                exit;
            }

            $payments_receipts = pg_order_payments_receipts_on();
            echo pg_order_payments_dialog_body(pg_order_payments_review($_POST['orders'], $payments_receipts), $payments_receipts);
            exit;

        // Payment Received on the orders the dialog showed, each with the
        // amount that was shown: an order paid or changed since is left alone.
        case 'payment_received':

            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_payments_bulk.php');

            $liveform_view_orders = new liveform('view_orders');
            $payments = pg_order_payments_posted($_POST['payments'] ?? null, pg_order_payments_max());

            if ($payments === null) {
                $liveform_view_orders->add_error(lang('The list of payments could not be read. Nothing was recorded.'));
                break;
            }

            $payments_options = array('user_id' => (int) ($user['id'] ?? 0), 'till' => null);

            // A shop with no till yet records the payments without receipts,
            // as Payment Received on the order does.
            if (pg_order_payments_receipts_on() && ((int) db_value("SELECT COUNT(*) FROM erp_cash_accounts WHERE is_active = 1") > 0)) {
                $payments_date = is_string($_POST['payments_date'] ?? null) ? trim($_POST['payments_date']) : '';

                if (!validate_date($payments_date)) {
                    $liveform_view_orders->add_error(lang('Please enter a valid date.') . ' ' . lang('Nothing was recorded.'));
                    break;
                }

                $payments_till = pg_order_payments_till(is_scalar($_POST['payments_till'] ?? null) ? (int) $_POST['payments_till'] : 0, prepare_form_data_for_input($payments_date, 'date'));

                if ($payments_till['error'] !== '') {
                    $liveform_view_orders->add_error(h($payments_till['error']) . ' ' . lang('Nothing was recorded.'));
                    break;
                }

                // Before the first receipt, so a refused fee leaves nothing
                // half done.
                $payments_fee = pg_order_payments_fee($_POST, pg_order_payments_review(array_keys($payments), true)['sums'], $payments_till);

                if ($payments_fee['error'] !== '') {
                    $liveform_view_orders->add_error(h($payments_fee['error']) . ' ' . lang('Nothing was recorded.'));
                    break;
                }

                $payments_options = $payments_till + $payments_options;
            }

            // Each order may issue an invoice: a closed window does not end
            // the run between two orders.
            pg_time_limit(0);
            pg_ignore_user_abort(true);

            $payments_result = pg_order_payments_record($payments, $payments_options);
            $payments_texts = pg_order_payments_result_texts($payments_result);

            if (!empty($payments_fee['expense'])) {
                $payments_texts[] = pg_order_payments_fee_record($payments_fee['expense'], $payments_result, array_keys($payments), $payments_options['user_id']);
            }

            foreach ($payments_texts as $payments_text) {
                $liveform_view_orders->{'add_' . $payments_text['type']}(h($payments_text['text']));
            }

            break;
    }
}

header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_orders.php');