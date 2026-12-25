<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
if ( !isset( $_GET['request'] ) && empty( $_GET['request'] ) && ($_GET['request'] ?? '') != 'action'){
    include('init.php');
    $user = validate_user();
    validate_ecommerce_access($user);

    // Profit and loss takes the cost of goods from the lines sold, so stock
    // taken down here never reaches it.
    $output_cost_hint = '';

    if (defined('ERP_ENABLED') && ERP_ENABLED) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
        $output_cost_hint = '<div class="col-12"><div class="form-text">'
            . lang('Stock taken down here is not a cost in Profit and loss. The cost of a part given free or used in a guarantee repair is counted when an invoice carries it at a price of 0.')
            . (erp_stock_documents_on() ? ' ' . lang('That invoice takes the part off stock, so do not scan it here as well.') : '')
            . '</div></div>';
    }

    echo   
    pg_page_shell(
        array(
            'title'=> lang('Product Inventory Quantity Decrease'),
            'extra classes'=>'products pg-measure-edit',
            'icon'=>'store',
            'heading'=>lang('Product Inventory Quantity Decrease'),
            'heading_description' => lang('You can make product inventory quantity decrease transactions with the barcode of the products from the local business/warehouse. Click an empty spot on this page before scanning; what you type into the boxes is not read as a barcode.'),
            'cancel' => true,
        
            'breadcrumb' => array(array('label' => lang('All Products'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_products.php'), array('label' => lang('Product Inventory Quantity Decrease'))),
        )
    ) . '
        <main class="container-fluid" id="content">
            <div class="row">
                <div class="col-12 lg:col-8 2xl:col-9 order-1">
                    <div class="card mb-7">
                        <h2 class="card-header bg-reset border-0 pg-title-section">
                            ' . lang('Scan') . '
                        </h2>
                        <div class="card-body pt-0">
                            <div class="row">
                                <div class="col-12 md:col-4 my-3">
                                    <label for="scanner_input" class="form-label">' . lang('Last Scan & Manual Read') . '</label>
                                    <label class="form-control form-adorn">
                                        <span class="form-adorn-text" aria-hidden="true">' . lang('Barcode') . ':</span>
                                        <input type="text" value=""  placeholder="' . lang('Barcode') . '" class="form-ghost" id="scanner_input" aria-label="' . h(lang('Barcode')) . '" aria-describedby="scanner_input_hint" ></input>
                                    </label>
                                    <div class="form-text" id="scanner_input_hint">' . lang('Last Scan shows the last barcode the scanner read; nothing else needs doing.') . '<br>' . lang('Manual Read: if the scanner reads a barcode wrong or not at all, type it and press Read.') . '</div>
                                </div>
                                <div class="col-12 md:col-6 my-3">
                                    <label for="scanner_quantity_input" class="form-label">' . lang('Quantity') . '</label>
                                    <input type="number" min="1" value="1" class="form-control" id="scanner_quantity_input">
                                    ' . pg_stock_scan_location_field(true) . '
                                </div>
                                ' . $output_cost_hint . '
                            </div>
                            <div id="barcode_status" class="visually-hidden" role="status" aria-live="polite"></div>
                            <div id="barcode_untracked" class="alert theme-warning d-none mb-0" role="alert"></div>
                        </div>
                    </div>
                    <div class="card mb-7">
                        <h2 class="card-header bg-reset border-0 pg-title-section">
                            ' . lang('Last Scans') . '
                        </h2>
                        <div id="action_logs" class="card-body pt-0 overflow-auto" style="max-height:500px;">
                            <table class="table-hover table mb-0">
                                <thead>
                                    <tr>
                                        <th class="align-middle">' . lang('Product Code') . '</th>
                                        <th class="align-middle">' . lang('Product Name') . '</th>
                                        <th class="align-middle text-center d-none md:d-table-cell">' . lang('Inventory Quantity') . '</th>
                                        <th class="align-middle text-center">' . lang('Deducted Quantity') . '</th>
                                        <th class="align-middle text-center">' . lang('New Inventory Quantity') . '</th>
                                        <th class="align-middle text-center d-none md:d-table-cell">' . lang('Transaction Time') . '</th>
                                    </tr>
                                </thead>
                                <tbody><tr class="remove_this_first_scan"><td colspan="6" class="text-center">' . lang('No action yet') . '</td></tr></tbody>
                            </table>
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
                                <dl class="mb-0">
                                    <div class="d-flex justify-content-between gap-3 py-2 border-bottom">
                                        <dt class="fw-normal">' . lang('Transaction') . '</dt>
                                        <dd class="mb-0 text-end"><span class="badge theme-warning">' . lang('Decrease') . '</span></dd>
                                    </div>
                                    <div class="d-flex justify-content-between gap-3 py-2 border-bottom">
                                        <dt class="fw-normal">' . lang('Scans') . '</dt>
                                        <dd class="mb-0 fw-bold text-end" id="barcode_scan_count">0</dd>
                                    </div>
                                    <div class="d-flex justify-content-between gap-3 py-2 border-bottom">
                                        <dt class="fw-normal">' . lang('Deducted Quantity') . '</dt>
                                        <dd class="mb-0 fw-bold text-end" id="barcode_scan_units">0</dd>
                                    </div>
                                    <div class="d-flex justify-content-between gap-3 py-2">
                                        <dt class="fw-normal">' . lang('Last Product') . '</dt>
                                        <dd class="mb-0 fw-bold text-end text-break" id="barcode_last_product">&mdash;</dd>
                                    </div>
                                </dl>
                                <p class="pg-text-2 mt-3 mb-0">' . lang('Scans made on this screen since it was opened.') . '</p>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                    <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                        <div class="container">
                            <div class="btn-group flex-wrap justify-content-center">
                                <button type="button" id="barcode_read_button" class="btn my-1 btn-solid theme-primary"><span class="material-icons me-3" aria-hidden="true">qr_code_scanner</span><span class="pg-btn-label">' . lang('Read') . '</span></button>
                            </div>
                        </div>
                    </nav>
                </div>
            </div>
            <script>
                $(window).focus(function(){
                    $("body").focus();
                });
                /*
                 * jQuery Scanner Detection
                 *
                 * Copyright (c) 2013 Julien Maurel
                 *
                 * Licensed under the MIT license:
                 * http://www.opensource.org/licenses/mit-license.php
                 *
                 * Project home:
                 * https://github.com/julien-maurel/jQuery-Scanner-Detection
                 *
                 * Version: 1.2.1
                 *
                 */
                !function(e){e.fn.scannerDetection=function(n){if("string"==typeof n)return this.each(function(){this.scannerDetectionTest(n)}),this;if(!1===n)return this.each(function(){this.scannerDetectionOff()}),this;var t={onComplete:!1,onError:!1,onReceive:!1,onKeyDetect:!1,timeBeforeScanTest:200,avgTimeByChar:30,minLength:2,endChar:[9,13],startChar:[],ignoreIfFocusOn:!1,scanButtonKeyCode:!0,scanButtonLongPressThreshold:3,onScanButtonLongPressed:!1,stopPropagation:!1,preventDefault:!1};return"function"==typeof n&&(n={onComplete:n}),n="object"!=typeof n?e.extend({},t):e.extend({},t,n),this.each(function(){var t=this,o=e(t),r=0,i=0,c="",s=!1,a=!1,f=0,u=function(){r=0,c="",f=0};t.scannerDetectionOff=function(){o.unbind("keydown.scannerDetection"),o.unbind("keypress.scannerDetection")},t.isFocusOnIgnoredElement=function(){if(!n.ignoreIfFocusOn)return!1;if("string"==typeof n.ignoreIfFocusOn)return e(":focus").is(n.ignoreIfFocusOn);if("object"==typeof n.ignoreIfFocusOn&&n.ignoreIfFocusOn.length)for(var t=e(":focus"),o=0;o<n.ignoreIfFocusOn.length;o++)if(t.is(n.ignoreIfFocusOn[o]))return!0;return!1},t.scannerDetectionTest=function(e){return e&&(r=i=0,c=e),f||(f=1),c.length>=n.minLength&&i-r<c.length*n.avgTimeByChar?(n.onScanButtonLongPressed&&f>n.scanButtonLongPressThreshold?n.onScanButtonLongPressed.call(t,c,f):n.onComplete&&n.onComplete.call(t,c,f),o.trigger("scannerDetectionComplete",{string:c}),u(),!0):(n.onError&&n.onError.call(t,c),o.trigger("scannerDetectionError",{string:c}),u(),!1)},o.data("scannerDetection",{options:n}).unbind(".scannerDetection").bind("keydown.scannerDetection",function(e){if(!1!==n.scanButtonKeyCode&&e.which==n.scanButtonKeyCode)f++,e.preventDefault(),e.stopImmediatePropagation();else if(r&&-1!==n.endChar.indexOf(e.which)||!r&&-1!==n.startChar.indexOf(e.which)){var i=jQuery.Event("keypress",e);i.type="keypress.scannerDetection",o.triggerHandler(i),e.preventDefault(),e.stopImmediatePropagation()}n.onKeyDetect&&n.onKeyDetect.call(t,e),o.trigger("scannerDetectionKeyDetect",{evt:e})}).bind("keypress.scannerDetection",function(e){this.isFocusOnIgnoredElement()||(n.stopPropagation&&e.stopImmediatePropagation(),n.preventDefault&&e.preventDefault(),r&&-1!==n.endChar.indexOf(e.which)?(e.preventDefault(),e.stopImmediatePropagation(),s=!0):r||-1===n.startChar.indexOf(e.which)?(void 0!==e.which&&(c+=String.fromCharCode(e.which)),s=!1):(e.preventDefault(),e.stopImmediatePropagation(),s=!1),r||(r=Date.now()),i=Date.now(),a&&clearTimeout(a),s?(t.scannerDetectionTest(),a=!1):a=setTimeout(t.scannerDetectionTest,n.timeBeforeScanTest),n.onReceive&&n.onReceive.call(t,e),o.trigger("scannerDetectionReceive",{evt:e}))})}),this}}(jQuery);
                $(document).scannerDetection({
                	timeBeforeScanTest: 200, // wait for the next character for upto 200ms
                	avgTimeByChar: 100, // its not a barcode if a character takes longer than 100ms
                	// Keys typed into a field (the header search, the quick note,
                	// a settings dialog) are not collected as a scan.
                	ignoreIfFocusOn: \'input, textarea, select, [contenteditable="true"], [contenteditable=""]\',
                	onComplete: function(barcode, qty){

                        // A scan while a dialog is open, or one made only of
                        // blanks (Space or Enter pressed twice on a button), is dropped.
                        if ((window.pgUI && pgUI.anyOpen(\'dialog\')) || String(barcode).trim() === \'\') {
                            return;
                        }

                        if ($("input#scanner_input,input#scanner_quantity_input").is( ":focus" )) {
                            
                        }else{
                            
                            barcode = barcode.replace(/\*/g, "-");   
                            $("input#scanner_input").val(barcode);
                            var quantity = $("input#scanner_quantity_input").val();
                            request_barcode(barcode,quantity);
                          
                        }
                    } // main callback function	
                });
                
                // The Read button is disabled while its own request runs, so a
                // double click does not move the stock twice; a scan is never
                // held back, as a repeated scan is a real second unit.
                var read_button = document.getElementById("barcode_read_button");
                read_button.addEventListener("click", function(){
                    var barcode = $("input#scanner_input").val();
                    var quantity = $("input#scanner_quantity_input").val();
                    request_barcode(barcode,quantity,read_button);
                });

                // Enter in the Manual Read or Quantity box (the Go key of a phone
                // keyboard) reads the code as the Read button does, busy state included.
                $("input#scanner_input, input#scanner_quantity_input").on("keydown", function(event){
                    if (event.key === "Enter" && !event.isComposing) {
                        event.preventDefault();
                        read_button.click();
                    }
                });

                // A refused scan moved nothing: its quantity comes back for the
                // retry, unless another was typed meanwhile.
                function restore_quantity(quantity){
                    var field = $("input#scanner_quantity_input");
                    if (String(field.val()) === "1") {
                        field.val(quantity);
                    }
                }

                function request_barcode(barcode,quantity,button){
                    // Nothing is sent without a code or with a quantity the server
                    // refuses, and the operator is told why instead of nothing happening.
                    barcode = String(barcode).trim();
                    if (barcode === "") {
                        alert("' . escape_javascript(lang('Scan or type a barcode.')) . '");
                        return;
                    }
                    if (!/^\\d+$/.test(String(quantity).trim()) || parseInt(quantity, 10) < 1 || parseInt(quantity, 10) > 1000000) {
                        alert("' . escape_javascript(lang('The quantity must be a whole number from 1 to 1,000,000.')) . '");
                        return;
                    }

                    // The quantity is for this scan only: the next one counts 1
                    // unless another is typed.
                    $("input#scanner_quantity_input").val(1);

                    if(button){
                        read_button.disabled = true;
                    }
                    pg_token_ajax({
                        action: "update_inventory_quantity",
                        barcode: barcode,
                        quantity: quantity,
                        location_id: $("#scanner_location_input").length ? $("#scanner_location_input").val() : 0
                    }, "barcode_decrease_inventory.php?request=action")
                        .done(function(response) {
                            if(response.status == "success"){
                                if( $(".remove_this_first_scan").length > 0){
                                    $(".remove_this_first_scan").remove();
                                }
                                // Name and description are stored text: written with .text() so markup in
                                // them shows as typed. scanned_at is a server-built <time> element.
                                var row = $("<tr>");
                                $("<td class=\'align-middle\'>").text(response.data.name).appendTo(row);
                                $("<td class=\'align-middle\'>").text(response.data.short_description).appendTo(row);
                                $("<td class=\'align-middle text-center d-none md:d-table-cell\'>").text(response.data.inventory_quantity).appendTo(row);
                                $("<td class=\'align-middle text-center fg-danger fw-bolder\'>").text(response.data.quantity).appendTo(row);
                                $("<td class=\'align-middle text-center h5 fw-bolder\'>").text(response.data.new_inventory_quantity).appendTo(row);
                                $("<td class=\'align-middle d-none md:d-table-cell\'>").html(response.data.scanned_at).appendTo(row);
                                // With stock locations the columns stay the total of the product;
                                // the row names the location it counted at and what is left there.
                                if (response.data.location) {
                                    var at_location = "' . escape_javascript(lang('{var:1}: {var:2} here.')) . '".replace("{var:1}", function(){ return String(response.data.location); }).replace("{var:2}", function(){ return String(response.data.location_quantity); });
                                    $("<div class=\'small pg-text-2\'>").text(at_location).appendTo(row.children().eq(1));
                                }
                                $("#action_logs tbody").prepend(row);
                                // The Summary counts the scans and units of this visit.
                                var scan_count = document.getElementById("barcode_scan_count");
                                var scan_units = document.getElementById("barcode_scan_units");
                                scan_count.textContent = String((parseInt(scan_count.textContent, 10) || 0) + 1);
                                scan_units.textContent = String((parseInt(scan_units.textContent, 10) || 0) + Math.abs(parseInt(response.data.quantity, 10) || 0));
                                document.getElementById("barcode_last_product").textContent = String(response.data.name) + " \u2192 " + String(response.data.new_inventory_quantity);
                                // Said to screen readers too: the table row is not announced.
                                document.getElementById("barcode_status").textContent = "' . escape_javascript(lang('{var:1}: the inventory quantity is now {var:2}.')) . '".replace("{var:1}", function(){ return String(response.data.name); }).replace("{var:2}", function(){ return String(response.data.new_inventory_quantity); });
                                // Fewer units taken than scanned (the stock stopped at 0):
                                // the row and the status line say how many.
                                if (response.data.short) {
                                    $("<div class=\'small fw-normal fg-warning\'>").text(response.data.short).appendTo(row.children().eq(3));
                                    document.getElementById("barcode_status").textContent += " " + response.data.short;
                                }
                                // A product with stock tracking off keeps the count for when
                                // tracking is turned on; the row and the status line say so.
                                if (String(response.data.inventory) !== "1") {
                                    var untracked = "' . escape_javascript(lang('Stock tracking is off for this product; the count is used when tracking is turned on.')) . '";
                                    $("<div class=\'small fg-warning\'>").text(untracked).appendTo(row.children().first());
                                    document.getElementById("barcode_status").textContent += " " + untracked;
                                    $("#barcode_untracked").text(untracked).removeClass("d-none");
                                } else {
                                    $("#barcode_untracked").addClass("d-none").text("");
                                }
                            }
                            if(response.status == "error"){
                                restore_quantity(quantity);
                                alert(response.message);
                            }
                        })
                        .fail(function() {
                            // A dropped connection or a failed page can come after the
                            // stock was written, so scanning again blindly may count twice.
                            alert("' . escape_javascript(lang('No answer came, so the inventory quantity may or may not have changed. Check the inventory of the product before scanning again.')) . '");
                        })
                        .always(function() {
                            if(button){
                                read_button.disabled = false;
                            }
                        });
                }
            </script>
        </main>
    ' . output_footer();
}else{
// else this is a ajax request
    $request = json_decode(@file_get_contents('php://input'), true);
    if (!is_array($request)) {
        $request = array();
    }
    include('init.php');

    // Both helpers are declared inside this branch, so they have to come
    // before the first call: PHP only defines a conditional function when
    // execution reaches its declaration.
    function respond($response) {
        echo encode_json($response);
        exit;
    }
    // A token is required to be passed in the request for session login requests
    // that update an item.
    function validate_token() {

        global $token;

        // If the user passed a username and password in this request
        // and did not login via a session, then token validation is not
        // necessary, so return true.
        //
        // API_AUTHENTICATED, not API_USERNAME: see the same check in api.php.
        // Sending a user name is not proof of anything; a verified password is.
        if (defined('API_AUTHENTICATED')) {
            return true;
        }

        // If the token does not exist in the session,
        // or the passed token does not match the token from the session,
        // then this might be a CSRF attack so respond with an error.
        $session_token = (string) ($_SESSION['software']['token'] ?? '');
        if (
            ($session_token === '')
            || (!is_string($token))
            || (!hash_equals($session_token, $token))
        ) {
            // code 'token': the page renews its token and sends the scan once
            // more (assets/js/pg_token_retry.js); no stock was moved yet.
            respond(array(
                'status' => 'error',
                'code' => 'token',
                'message' => lang('Your session expired. Reload the page and try again.')));
        }
    }

    // Add header in order to start response.
    header('Content-Type: application/json');
    // If a user was not found then respond with an error.
    if (!USER_LOGGED_IN) {
        respond(array(
            'status' => 'error',
            'code' => 'session',
            'message' => lang('Your session has expired. Reload the page and sign in again.')));
    }
    // User Must be logged in.
    $user = validate_user();
    validate_ecommerce_access($user);

    switch ($user['role']){
        case '0':
            $role = lang('administrator');
        break;
        case '1':
            $role = lang('designer');
        break;
        case '2':
            $role = lang('manager');
        break;
        case '3':
            $role = lang('user');
        break;
    }
    $action = $request['action'] ?? '';
    $token = $request['token'] ?? '';

    // The scanner page sends software_token in the JSON body; a request that
    // does not carry the session token must not touch the stock.
    validate_token();

    switch ($action) {
        case 'update_inventory_quantity':
            $barcode = trim((string) ($request['barcode'] ?? ''));

            // A blank code is no scan: looked up, it matched a product whose
            // product code is empty.
            if ($barcode === '') {
                echo encode_json(array(
                    'status' => 'error',
                    'message' => lang('Scan or type a barcode.')));
                exit();
            }

            // A whole count of 1 or more: the stock column is an integer, so
            // 1.5 would be stored as 2 while the screen says 1.5.
            $quantity = pg_barcode_scan_quantity($request['quantity'] ?? null);

            if ($quantity === null) {
                echo encode_json(array(
                    'status' => 'error',
                    'message' => lang('The quantity must be a whole number from 1 to 1,000,000.')));
                exit();
            }

            // The stock location the scan counts at (the default when none is
            // sent); a site without locations sends none.
            $location_id = pg_stock_requested_location($request['location_id'] ?? 0);

            if ($location_id === null) {
                echo encode_json(array(
                    'status' => 'error',
                    'message' => lang('Choose a stock location.')));
                exit();
            }

            // Generated barcodes live in product_barcodes; a scan is resolved there
            // first and falls back to the product name, which older labels carry.
            // A code that is a barcode of one product and the name of another is
            // refused instead of moving either.
            $scanned = pg_barcode_scan_product($barcode);

            if ($scanned['refusal'] !== '') {
                echo encode_json(array(
                    'status' => 'error',
                    'message' => $scanned['refusal']));
                exit();
            }

            $sql_where = "id = ?";
            $where_values = array((string) $scanned['id']);

            $query = "SELECT 
            
                id,
                name,
                short_description,
                inventory,
                inventory_quantity
                FROM products
                WHERE " . $sql_where;
            $result = db_q($query, $where_values) or output_error('Query failed');
            $row = mysqli_fetch_assoc($result);
            if (mysqli_num_rows($result) == 0){
                $response = array(
                    'status' => 'error',
                    'message' => lang('No product found with this barcode or product code.') );
                echo encode_json($response);
                exit();
                break;
            }
            $id = $row['id'];

            // A product in the Recycle Bin is not written, as Edit Product and
            // Modify Selected leave it alone.
            if (pg_catalog_product_binned($id)) {
                echo encode_json(array(
                    'status' => 'error',
                    'message' => lang('The product is in the Recycle Bin. Restore it in the Catalog Manager or choose another product.')));
                exit();
            }

            // A bundle's stock follows its components (includes/fn/bundles.php).
            if (pg_bundle_ids_among(array($id))) {
                echo encode_json(array(
                    'status' => 'error',
                    'message' => lang('This product is a bundle: its stock follows the products in it. Change their stock instead.')));
                exit();
            }

            $name = $row['name'];
            $short_description = $row['short_description'];
            $inventory = $row['inventory'];
            $inventory_quantity = $row['inventory_quantity'];
            
            if($inventory_quantity <= $quantity ){
                $new_inventory_quantity = 0;
            }else{
                $new_inventory_quantity = $inventory_quantity - $quantity;
            }


            // With stock per location a tracked product's units change at
            // the chosen location only; the total follows from its rows.
            $scan = ((int) $inventory === 1) ? pg_stock_scan((int) $id, $location_id, -$quantity) : null;

            if ($scan !== null) {
                if (!$scan['ok']) {
                    echo encode_json(array(
                        'status' => 'error',
                        'message' => ($scan['error'] === 'too_many')
                            ? lang(array('string' => '{var:1} is too large.', 'vars' => array(lang('New Inventory Quantity'))))
                            : (($scan['error'] === 'closed') ? pg_stock_closed_take_text($scan['location']['name']) : lang('The stock could not be changed. Try again.'))));
                    exit();
                }

                $inventory_quantity = $scan['total_before'];
                $new_inventory_quantity = $scan['total'];
            }

            // update the product
            $audit_before = pg_audit_fetch('products', (int) $id);

            if ($scan === null) {
                // The units are taken in the statement and stop at 0 there,
                // not written back as the figure read above: a sale or another
                // scan between that read and this write would otherwise be
                // overwritten (the units it took back on the shelf).
                db_q(
                    "UPDATE products
                    SET
                        inventory_quantity = GREATEST(0, CAST(inventory_quantity AS SIGNED) - ?),
                        user = ?,
                        timestamp = UNIX_TIMESTAMP()
                    WHERE id = ?",
                    array((string) $quantity, (string) $user['id'], (string) (int) $id)) or output_error('Query failed');

                $new_inventory_quantity = (int) db_value("SELECT inventory_quantity FROM products WHERE id = '" . (int) $id . "'");

                // What the stock was right before the statement: the stock
                // left plus the units taken, or, when it stopped at 0, no
                // more than the units scanned.
                $inventory_quantity = ($new_inventory_quantity > 0)
                    ? $new_inventory_quantity + $quantity
                    : min((int) $inventory_quantity, $quantity);

                // The flag from the stock left after the statement, once.
                db_q(
                    "UPDATE products SET out_of_stock = '1', out_of_stock_timestamp = UNIX_TIMESTAMP()
                    WHERE (id = ?) AND (inventory = '1') AND (inventory_quantity <= 0) AND (out_of_stock != '1')",
                    array((string) (int) $id)) or output_error('Query failed');
            } else {
                $sql_out_of_stock = '';
                $sql_out_of_stock_timestamp = '';
                if($new_inventory_quantity == 0 && $inventory == 1){
                    $sql_out_of_stock = "out_of_stock = '1',";
                    $sql_out_of_stock_timestamp = "out_of_stock_timestamp = UNIX_TIMESTAMP(),";
                }

                db_q(
                    "UPDATE products
                    SET
                        $sql_out_of_stock
                        $sql_out_of_stock_timestamp
                        user = ?,
                        timestamp = UNIX_TIMESTAMP()
                    WHERE id = ?",
                    array((string) $user['id'], (string) (int) $id)) or output_error('Query failed');
            }

            pg_audit_record('update', 'products', (int) $id, $audit_before);

            // A scan is a stock write like any other: inventory.changed (and
            // stock.low on the crossing) is announced and the marketplace
            // queued; a product that does not track stock announces nothing.
            // A scan that left the stock where it was (a decrease at 0)
            // announces nothing either, but still queues the marketplace so
            // a listing that drifted from the stock is pushed again.
            if ((int) $inventory_quantity !== (int) $new_inventory_quantity) {
                pg_product_stock_changed((int) $id, (int) $inventory_quantity, (int) $new_inventory_quantity, 'barcode',
                    ($scan === null) ? null : $scan['location']);
            } else {
                pg_marketplace_product_changed((int) $id);
            }

            // A decrease stops at 0, so it can take fewer units than were
            // scanned: the row and the Summary count what was taken.
            $taken = pg_barcode_scan_taken($inventory_quantity, $new_inventory_quantity);

            // we get data to use
            $data = array(
                'id' => $id,
                'name' => $name,
                'short_description' => $short_description,
                'inventory' => $inventory,
                'inventory_quantity' => $inventory_quantity,
                'new_inventory_quantity'=> $new_inventory_quantity,
                'location' => ($scan === null) ? '' : $scan['location']['name'],
                'location_quantity' => ($scan === null) ? '' : $scan['location']['quantity'],
                'quantity'=> ($taken > 0) ? '-' . $taken : '0',
                'short' => pg_barcode_scan_short_text($quantity, $taken, ($scan === null) ? '' : $scan['location']['name']),
                // The scan time in the site's date order and clock.
                'scanned_at' => get_absolute_time(array('timestamp' => time())),
            );
            //return success json output
            $response = array(
                'status' => 'success',
                'message' => lang('Transaction successfull'),
                'data' => $data
                );
            echo encode_json($response);  
            exit();
            break;
        
        default:
            $response = array(
                'status' => 'error',
                'message' => lang('Invalid action.'));
            echo encode_json($response);
            exit();
            break;

    }
}
?>