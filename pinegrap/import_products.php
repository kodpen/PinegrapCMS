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

// A few thousand products is a few tens of thousands of queries, which is a
// long way past the budget PHP gives an ordinary page. This screen had no
// budget of its own at all -- the only bulk operation in the software without
// one -- so an import large enough to matter was stopped by the clock rather
// than by anything wrong with it, halfway through, with no record of where.
// The same numbers import_zip.php has asked for since it was written.
pg_ini_set('max_execution_time', '9999');
pg_ini_set('memory_limit', '512M');

// Once the first product is written the run has to reach the last one. A
// browser that gives up, or an operator who closes the tab because nothing
// seems to be happening, would otherwise leave the catalog half imported --
// and there is no way to tell from the outside which half.
pg_ignore_user_abort(true);

// A file over post_max_size empties the whole request; say so instead of
// drawing the form again as if nothing had been sent.
pg_upload_refuse_discarded_body();
include_once('liveform.class.php');
$liveform = new liveform('import_products');
$liveform_view_products = new liveform('view_products');

// Validate that the user has access to the eCommerce area
$user = validate_user();
validate_ecommerce_access($user);

// An import that was cut off goes on (includes/fn/list_import_run.php).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run_screen.php');

// If the form has not been submitted, output import products screen.
if (!$_POST) {
    require_once(dirname(__FILE__) . '/import_products_f.php');

    // One Summary row of the status column: a label (plain text), its value
    // (HTML) and, unless it is the last row, the line under it.
    $status_row = function ($label, $value, $last) {
        return '
                                        <div class="d-flex justify-content-between gap-3 py-2' . ($last ? '' : ' border-bottom') . '">
                                            <dt class="fw-normal">' . h($label) . '</dt>
                                            <dd class="mb-0 fw-bold text-end text-break">' . $value . '</dd>
                                        </div>';
    };

    print
    pg_page_shell([
        'title'=> lang('Import Products'),
        'extra classes'=>'products pg-measure-edit',
        'icon'=>'store',
        'heading'=>lang('Import Products'),
        'heading_description' => lang('Import new or existing products.'),
        'cancel'=>array('enable'=>'true','url'=>'view_products.php'),
        'breadcrumb' => array(array('label' => lang('All Products'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_products.php'), array('label' => lang('Import Products'))),
        ]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . pg_list_run_notes('products', $user) . '
            <form name="form" action="import_products.php" method="post" class="product_form" enctype="multipart/form-data">
                ' . get_token_field() . '
                <!-- Edit screen layout of product_builder.php: the form column, the sticky status column (Summary), the sticky save bar. -->
                <div class="row">
                    <div class="col-12 lg:col-8 2xl:col-9 order-1">
                        <div class="card mb-7">
                            <h2 class="card-header bg-reset border-0 pg-title-section">
                                ' . lang('Import CSV or Excel') . '
                            </h2>
                            <div class="card-body pt-0">
                                <div class="my-3">
                                    <label for="file" class="form-label">' . lang('Select the file to upload') . '</label>
                                    ' . $liveform->output_field(array('type'=>'file', 'id'=>'file', 'name'=>'file', 'class'=>'form-control', 'accept'=>'.csv,text/csv,' . PG_SHEET_IMPORT_ACCEPT, 'required'=>'required')) . '
                                    <div class="form-text">' . lang('A .csv, .xlsx, .ods or .xls file. The first row holds the column names.') . '</div>
                                    ' . pg_upload_limit_hint() . '
                                    <div id="import_units" role="status"></div>
                                </div>
                                ' . pg_csv_set_field($liveform->get_field_value('encoding'), true) . '
                                <div class="my-3">
                                    <div class="form-field">
                                        <div class="switch">' . $liveform->output_field(array('type'=>'checkbox', 'name'=>'update_existing_products', 'id'=>'update_existing_products', 'value'=>'1', 'class'=>'no-bs')) . '</div>
                                        <label for="update_existing_products">' . lang('Update Existing Products') . '</label>
                                    </div>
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
        . $status_row(lang('Products'), h(number_format((int) db_value("SELECT COUNT(*) FROM products"))), false)
        . $status_row(lang('Product Groups'), h(number_format((int) db_value("SELECT COUNT(*) FROM product_groups"))), false)
        . $status_row(lang('Update Existing Products'), '<span id="product_import_summary_update" data-yes="' . h(lang('Yes')) . '">' . h(lang('No')) . '</span>', false)
        . $status_row(lang('File'), '<span id="product_import_summary_file">' . h(lang('None')) . '</span>', true) . '
                                    </dl>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                        <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                            <div class="container">
                                <div class="btn-group flex-wrap justify-content-center">
                                    <button type="submit" id="submit_import_products" name="submit_import_products" value="Import Products" class="btn my-1 btn-solid theme-success" onclick="if(document.getElementById(\'update_existing_products\').checked == true){event.preventDefault(); if(!this.form.reportValidity()){return false;} var b=this; pgConfirm({title:' . h(json_encode(lang('Warning'))) . ', message:' . h(json_encode(lang('If an existing product has the same name as a product in the import file, then the existing product data will be replaced.'))) . ', confirmText:' . h(json_encode(lang('Import Products'))) . ', cancelText:' . h(json_encode(lang('Cancel'))) . ', variant:\'warning\'}).then(function(ok){if(ok){b.disabled=true;b.form.appendChild(Object.assign(document.createElement(\'input\'),{type:\'hidden\',name:\'submit_import_products\',value:\'Import Products\'}));b.form.submit();}}); return false;}"><span class="material-icons me-3" aria-hidden="true">file_upload</span><span class="pg-btn-label">' . lang('Import Products') . '</span></button>
                                </div>
                            </div>
                        </nav>
                    </div>
                </div>
            </form>
            <script>
                // The Summary follows the chosen file and the update switch,
                // which the browser may also restore on a back navigation.
                (function () {
                    var box = document.getElementById("file");
                    var file = document.getElementById("product_import_summary_file");
                    var update = document.getElementById("update_existing_products");
                    var mode = document.getElementById("product_import_summary_update");
                    var none = file.textContent;
                    var no = mode.textContent;
                    function refresh() {
                        file.textContent = (box.files && box.files.length) ? box.files[0].name : none;
                        mode.textContent = update.checked ? mode.getAttribute("data-yes") : no;
                    }
                    box.addEventListener("change", refresh);
                    update.addEventListener("change", refresh);
                    window.addEventListener("pageshow", refresh);
                    refresh();
                })();
            </script>
            ' . pg_products_import_units_script('import_products.php') . '
        </div>
    </div>
</main>' .
    output_footer();

    $liveform->remove_form('import_products');

// Else, the form has been submitted, so process submitted data.
} else {
    // The form asks for the units of the chosen file before the import, in
    // JSON (pg_products_import_units_script()).
    if (isset($_POST['read_units'])) {
        require_once(dirname(__FILE__) . '/import_products_f.php');
        pg_products_import_units_answer('convert_column_name');
    }

    validate_token_field();

    // A refused file brings the form back with its choices.
    $liveform->add_fields_to_session();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_import_run.php');
    require_once(dirname(__FILE__) . '/import_products_f.php');

    // Price cells are read by pg_products_import_price_cents()
    // (includes/fn/ecommerce.php), which hands a typed figure to the product
    // screen's rule (pg_pb_price_figure(), the figure behind
    // pg_pb_price_to_cents()), so a figure means the same in a file as in the
    // box. That rule is in product_builder.php, which functions.php does not
    // load.
    require_once(dirname(__FILE__) . '/product_builder.php');

    // The stock quantity cell is read as the product list's Modify Selected
    // reads its box (pg_products_mass_quantity_value()): 1.200 on a Turkish
    // panel is twelve hundred. The non-strict session would store 1.
    require_once(PG_FUNCTIONS_DIR . '/includes/explorer/handle_products_bulk.php');

    $stock_locations = (function_exists('pg_stock_has_locations') && pg_stock_has_locations()) ? pg_stock_locations() : array();
    $market_price_markets = pg_market_prices_ready() ? pg_market_list() : array();

    // An import that was cut off is continued, begun again or given up; else
    // a file was sent.
    $run = pg_list_run_answer('products', $user);

    if (!$run) {
        // An answer to the sheet question puts the kept workbook back in the
        // field, so the checks below see it as on the first post.
        $import_sheet = pg_sheet_import_workbook_answer('file', $sheet_refusal);

        if ($sheet_refusal !== '') {
            $liveform->mark_error('file', h($sheet_refusal));

            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/import_products.php');
            exit();
        }

        // No file chosen, or a request that carries no file field at all.
        if (empty($_FILES['file']['name'])) {
            $liveform->mark_error('file', lang('Please select a file.'));
        
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/import_products.php');
            exit();
        }

        $upload_limits = pg_upload_limits();
        $upload_refusal = pg_upload_file_refusal($_FILES['file'], $upload_limits['file_max']);

        if ($upload_refusal !== '') {
            $liveform->mark_error('file', h($upload_refusal));

            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/import_products.php');
            exit();
        }

        // A workbook with more than one sheet asks which one to import.
        $sheet_refusal = pg_sheet_import_workbook_ask('file', lang('Import Products'));

        if ($sheet_refusal !== '') {
            $liveform->mark_error('file', h($sheet_refusal));

            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/import_products.php');
            exit();
        }

        // A spreadsheet is turned into the CSV this importer already reads, and
        // everything below carries on unaware. See import_products_f.php for why
        // it is done at the door rather than inside the loop.
        $import_path = $_FILES['file']['tmp_name'];
        $import_temp_path = '';

        if (pg_products_import_is_spreadsheet($_FILES['file']['name'])) {

            $import_error = '';
            $import_temp_path = pg_products_import_to_csv($import_path, $_FILES['file']['name'], $import_error, $import_sheet);

            if ($import_temp_path == '') {
                $liveform->mark_error('file', $import_error);

                header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/import_products.php');
                exit();
            }

            $import_path = $import_temp_path;

            // The question about a file whose import was cut off ends the
            // request before the rows are kept.
            register_shutdown_function(function () use ($import_temp_path) {
                if (is_file($import_temp_path)) {
                    unlink($import_temp_path);
                }
            });
        }

        // get file handle for uploaded CSV file
        // The rows of a spreadsheet were written as UTF-8 above: no pick is theirs.
        $handle = pg_csv_open($import_path, $open_error, ($import_temp_path != '') ? '' : pg_csv_set_posted(), $csv_read);

        if (!$handle) {
            $liveform->mark_error('file', h(pg_csv_open_message($open_error, $csv_read, pg_products_import_excel_advice())));

            if ($import_temp_path != '') { unlink($import_temp_path); }

            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/import_products.php');
            exit();
        }

        // An uploaded .csv file is read with the separator of its header line
        // (Excel in Turkish writes ';'); a converted spreadsheet is written with
        // commas.
        $separator = ($import_temp_path != '') ? ',' : pg_csv_read_separator($handle);
        // get column names from first row of CSV file
        $columns = pg_products_import_read_row($handle, $separator);
    
        // if file is empty
        if (!$columns) {
            $liveform->mark_error('file', lang('The file was empty.'));
            fclose($handle);

            if ($import_temp_path != '') { unlink($import_temp_path); }
        
            // Redirect user back to the import_products page
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/import_products.php');
            exit();
        }

        // The headings by position: a submit form column (e.g. sfc_example) is
        // kept for later and holds its place, so every other column is read from
        // its own cell (pg_products_import_headings()).
        $headings_read = pg_products_import_headings($columns, 'convert_column_name');
        $submit_form_fields = $headings_read['submit_form_fields'];
        $column_names = $headings_read['column_names'];
        // Headings the import does not know, named in the result.
        $unknown_headings = $headings_read['unknown_headings'];

        // The unit of each weight and size column, as its heading names it. A
        // unit the import does not know, or two columns of one measure, refuses
        // the file before a row is written: a figure in the wrong unit is stored
        // without a trace.
        $measures = pg_products_import_measures($columns, $column_names, pg_products_import_custom_labels());
        $column_names = $measures['column_names'];
        $measure_units = $measures['units'];

        if ($measures['problem'] !== '') {
            $liveform->mark_error('file', h($measures['problem']));
            fclose($handle);

            if ($import_temp_path != '') { unlink($import_temp_path); }

            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/import_products.php');
            exit();
        }

        // The stock:<location name> columns, by position, on a site that keeps
        // stock per location. A stock heading that names no location stays in
        // the unknown list; one that does is read below, never as a products
        // column. With locations the old inventory_quantity column fills the
        // default location, and only when the file has no stock column.
        $stock_import = pg_stock_import_columns($columns, $stock_locations);
        $stock_positions = $stock_import['positions'];
        $unknown_headings = array_values(array_filter($unknown_headings, function ($heading) use ($stock_import) {
            return !pg_stock_is_column_heading($heading) || in_array(trim((string) $heading), $stock_import['unknown'], true);
        }));

        // The price:<market name> columns, by position, once the upgrade has
        // added market_prices: a product's fixed price in that market. A price
        // heading that names no market stays in the unknown list.
        $market_price_import = pg_market_price_import_columns($columns, $market_price_markets);
        $market_price_positions = $market_price_import['positions'];
        $unknown_headings = array_values(array_filter($unknown_headings, function ($heading) use ($market_price_import) {
            return !pg_market_price_is_column_heading($heading) || in_array(trim((string) $heading), $market_price_import['unknown'], true);
        }));

        // The shelf columns, by position, once the upgrade has added
        // product_bins: "shelf" (the default location's address with locations)
        // and shelf:<location name>. A shelf heading that names no location
        // stays in the unknown list; before the upgrade every one does.
        $bin_import = pg_bins_ready()
            ? pg_bin_import_columns($columns, $stock_locations, $stock_locations ? pg_stock_default_location() : 0)
            : array('positions' => array(), 'unknown' => array());
        $bin_positions = $bin_import['positions'];
        $unknown_headings = array_values(array_filter($unknown_headings, function ($heading) use ($bin_import) {
            return !pg_bins_ready() || !pg_bin_is_column_heading($heading) || in_array(trim((string) $heading), $bin_import['unknown'], true);
        }));

        // Every row is matched to a product by its name, so a file without a name
        // column imports nothing; say so instead of skipping every row.
        // One heading with separators in it is a whole row in one cell.
        if (!in_array('name', $column_names, true)) {
            $liveform->mark_error('file', ((trim(implode('', array_slice($columns, 1))) === '') && preg_match('/[,;\t]/', (string) $columns[0]))
                ? h(pg_csv_open_message('rows', array('line' => 1), pg_products_import_excel_advice()))
                : lang('The file has no name column. Add a column with the heading name for the product ID (SKU).'));
            fclose($handle);

            if ($import_temp_path != '') { unlink($import_temp_path); }

            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/import_products.php');
            exit();
        }

        // The rest of a description where a product's name should be: the rows
        // are not the products they say.
        $broken_row = pg_products_import_broken_row($handle, $separator, $column_names);

        if ($broken_row > 0) {
            $liveform->mark_error('file', h(lang(array('string' => 'Row {var:1} of the file is not a product but the rest of a description: the spreadsheet that saved the file broke a text of more than one line into rows of its own. Nothing was imported.', 'vars' => array($broken_row))) . ' ' . pg_products_import_excel_advice()));
            fclose($handle);

            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/import_products.php');
            exit();
        }

        // The money columns, by position, for what follows on them.
        $money_positions = array_flip(array_intersect($column_names, array('price', 'extra_shipping_cost', 'compare_at_price')));

        // What the headings were read as is kept with the rows: a location, a
        // market or a custom field may have another name when the import goes on.
        $layout = array(
            'column_names' => array_filter($column_names),
            'measure_units' => $measure_units,
            'submit_form_fields' => $submit_form_fields,
            'unknown_headings' => $unknown_headings,
            'stock_positions' => $stock_positions,
            'market_price_positions' => $market_price_positions,
            'bin_positions' => $bin_positions,
            // A workbook stores its numbers; only a CSV file holds them as its
            // country writes them.
            'prices_with_comma' => ($import_temp_path == '') && pg_products_import_file_comma($handle, $separator, $money_positions),
        );

        // With a price column, the products that subscriptions renew, at the
        // price they had before the file.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_price_subscriptions.php');
        $price_renewed = isset($money_positions['price']) ? pg_product_price_renewed(null) : array();
        $rows = pg_product_run_rows($handle, $separator);
        $keys = array_values(array_unique(array_merge(array_keys($layout['column_names']), array_column($submit_form_fields, 'column'),
            array_keys($stock_positions), array_keys($market_price_positions), array_keys($bin_positions))));
        $run = pg_list_run_file('products', $user, array('name' => $_FILES['file']['name'], 'tmp_name' => $import_path), $columns, '\\', lang('Import Products'), $csv_read, array(
            'run' => bin2hex(random_bytes(8)),
            'layout' => $layout,
            'price_renewed' => $price_renewed,
            'numbers' => pg_number_separators(),
            'money' => pg_product_run_money($market_price_positions, $market_price_markets),
        ), array('rows' => $rows, 'keys' => $keys));
    } elseif (($run['answer'] === 'go') && ($run['refusal'] === '')) {
        $run['refusal'] = pg_product_run_money_refusal($run['head']['money'], pg_product_run_money($run['head']['layout']['market_price_positions'], $market_price_markets));
    }

    if ($run['refusal'] !== '') {
        $liveform->mark_error('file', h($run['refusal']));

        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/import_products.php');
        exit();
    }

    if ($run['answer'] === 'drop') {
        $liveform->remove_form();
        pg_list_run_go('products', lang('The import was given up. The rows that were done stay.'));
    }

    $run_refusal = pg_list_run_begin($run, $rows ?? null, $keys ?? array(), array('problems' => array()));

    if ($run_refusal !== '') {
        $liveform->mark_error('file', h($run_refusal));

        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/import_products.php');
        exit();
    }

    $columns = $run['head']['columns'];
    $layout = pg_product_run_columns($run['head']['layout'], $columns, array_column($stock_locations, 'id'), array_keys($market_price_markets));
    $column_names = $layout['column_names'];
    $measure_units = $layout['measure_units'];
    $submit_form_fields = $layout['submit_form_fields'];
    $unknown_headings = $layout['unknown_headings'];
    $stock_positions = $layout['stock_positions'];
    $market_price_positions = $layout['market_price_positions'];
    $bin_positions = $layout['bin_positions'];
    $prices_with_comma = $layout['prices_with_comma'];

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/new_product_defaults.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_on_behalf.php');
    $products_taxed_by_default = 0;
    $products_given_zones = 0;
    $new_zone_ids = pg_pb_new_product_zone_ids();

    // Assume that columns do not exist until we find out otherwise.
    $address_name_column_exists = false;
    $enabled_column_exists = false;

    // foreach column field name
    foreach ($column_names as $key => $value) {
        // if the column is invalid, remove from column list
        if ($value === FALSE) {
            unset($column_names[$key]);
            
        // Else, create an index key variable to hold the column_name position.
        } else {
            ${$value . '_key'} = $key;

            if ($value == 'address_name') {
                $address_name_column_exists = TRUE;
            } else if ($value == 'enabled') {
                $enabled_column_exists = true;
            }
        }
    }
    
    // Predefine variables
    // Units at locations closed to sale that are no longer kept, as name and
    // units (pg_stock_closed_forgotten()).
    $units_left_closed = array();
    $product_imported_count = 0;
    $product_updated_count = 0;
    $product_unchanged_count = 0;

    $update_existing_products = isset($_POST['update_existing_products']) ? $_POST['update_existing_products'] : '';

    // The money columns, by position. A row whose cell in one of them is not
    // an amount is left out whole and named in the result, rather than
    // stored with a figure nobody wrote or stopping the file halfway. No
    // variable here may end in _key: the loop above keeps each column's
    // position in ${column}_key, and $price_key is the price column's.
    $money_positions = array();

    foreach (array('price', 'extra_shipping_cost', 'compare_at_price') as $money_column) {
        $money_position = array_search($money_column, $column_names, true);

        if ($money_position !== false) {
            $money_positions[$money_column] = $money_position;
        }
    }

    // The customs columns, by position, read with the product screen's rules
    // (pg_product_customs_import_row()); a row whose cell cannot be stored is
    // left out whole and named in the result, like a row of a money cell
    // that is not an amount.
    $customs_positions = array();

    foreach (array('hs_code', 'origin_country') as $customs_column) {
        $customs_position = array_search($customs_column, $column_names, true);

        if ($customs_position !== false) {
            $customs_positions[$customs_column] = $customs_position;
        }
    }

    // The columns a spreadsheet may have shortened as numbers, by position:
    // an updated product keeps its stored value then
    // (pg_products_import_damaged_numbers()).
    $number_positions = array_flip(array_intersect($column_names, array('gtin', 'mpn', 'code', 'custom_field_1', 'custom_field_2', 'custom_field_3', 'custom_field_4')));

    // The weight, dimension and commission limit columns, by position: a
    // row whose cell in one of them is not a number is left out whole and
    // named in the result, like a row of a money cell that is not an amount.
    $decimal_positions = array();

    foreach (array('weight', 'length', 'width', 'height', 'commission_rate_limit') as $decimal_column) {
        $decimal_position = array_search($decimal_column, $column_names, true);

        if ($decimal_position !== false) {
            $decimal_positions[$decimal_column] = $decimal_position;
        }
    }

    // The day counts of a membership renewal and a private access, by
    // position: a row whose cell in one of them is not a whole number is left
    // out whole and named in the result (pg_pb_import_row_days()).
    $days_positions = array();

    foreach (array('membership_renewal', 'private_days') as $days_column) {
        $days_position = array_search($days_column, $column_names, true);

        if ($days_position !== false) {
            $days_positions[$days_column] = $days_position;
        }
    }

    // The products on file by GTIN, before the import adds any: a new row with
    // the GTIN of one is often that product under a code the shop changed. The
    // ones added before an import was cut off are not among them.
    $gtin_holders = isset($number_positions['gtin'])
        ? pg_products_import_gtin_holders(db_items("SELECT name, gtin FROM products WHERE gtin != '' AND id <= '" . (int) $run['head']['marks']['products'] . "'" . pg_catalog_bin_live_sql('products') . " ORDER BY id"))
        : array();

    // The picture column, by position, and what its cells are read against
    // (pg_products_import_picture_cell()).
    $picture_position = array_search('image_name', $column_names, true);
    $picture_base = URL_SCHEME . HOSTNAME_SETTING . PATH;
    $picture_exists = function ($file_name) {
        return (bool) db_value("SELECT id FROM files WHERE name = '" . e($file_name) . "' LIMIT 1");
    };

    // Addresses on another site are fetched into Files once the rows are
    // written (includes/fn/product_picture_fetch.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_picture_fetch.php');
    $picture_fetch = ($picture_position !== false) && pg_product_picture_fetch_ready();
    $picture_fetch_products = array();

    // The yes/no columns, by position: a row whose cell in one of them is
    // neither is left out whole and named in the result.
    $flag_positions = array_flip(array_intersect($column_names, pg_products_import_flag_columns()));

    // Why a product has no right of withdrawal: a row whose cell is no reason
    // there is is left out whole and named in the result.
    $withdrawal_position = array_search('withdrawal_exempt', $column_names, true);

    $inventory_quantity_position = array_search('inventory_quantity', $column_names, true);

    // The name and short description columns, by position: a row whose cell
    // is longer than its varchar(100) column is left out whole and named in
    // the result. Cut to 100 it was stored under a name the file does not
    // hold, so the next import of the same file added the product again.
    $text_positions = array();

    foreach (array('name', 'short_description') as $text_column) {
        $text_position = array_search($text_column, $column_names, true);

        if ($text_position !== false) {
            $text_positions[$text_column] = $text_position;
        }
    }

    // A tax rate cell that is no number or lies outside 0..100 leaves the
    // row out: parse_tax_rate() would store 100 for 150 and follow the zone
    // for a word, neither of which the file says.
    $tax_rate_position = array_search('tax_rate', $column_names, true);

    // A user of the User role files a product only under a contact group
    // they can reach, as on Edit Product; a row naming another one is left
    // out and named in the result.
    $contact_group_position = array_search('contact_group_id', $column_names, true);
    $contact_group_may = function ($group_id) use ($user) {
        return (bool) validate_contact_group_access($user, $group_id);
    };
    $rows_contact_group_denied = array();

    // A file with a tracking or a stock column sets the out-of-stock mark of
    // each product it writes, as the product screens do.
    $stock_columns_in_file = in_array('inventory', $column_names, true) || ($inventory_quantity_position !== false) || $stock_positions;

    // A file with a price, tax, stock or enabled column queues every product
    // it updates for the marketplaces, at the end of the import.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketplace_pricing_settings.php');
    $marketplace_columns_in_file = pg_products_import_marketplace_columns($column_names) || mp_pricing_tax_columns($column_names) || $stock_positions;
    $marketplace_product_ids = array();
    // The products of the file that were on sale before it, for what those
    // it takes off sale go on being sold in.
    $on_sale_before = array();

    // Rows whose price a spreadsheet took for a date, and new rows whose
    // product ID it changed, each as its line and the reason.
    $rows_price_dates = array();
    $rows_name_damaged = array();
    $rows_not_amounts = array();
    $rows_price_too_large = array();
    $rows_not_numbers = array();
    $rows_decimal_too_large = array();
    $rows_quantity_not_whole = array();
    $rows_days_not_whole = array();
    $rows_not_customs = array();
    // Rows whose HS code is not whole (a spreadsheet may have dropped a
    // zero), and rows whose stored HS code was kept because the cell was the
    // same code rewritten as a number.
    $rows_hs_code_short = array();
    $rows_hs_code_kept = array();
    // Cells left out because they were the stored GTIN, MPN or code without
    // its first zeros or shortened, each as its row and heading.
    $rows_numbers_kept = array();
    $rows_numbers_emptied = array();
    $rows_shelf_too_long = array();
    $rows_quantity_too_large = array();
    $rows_text_too_long = array();
    $rows_tax_rate_not_valid = array();
    $rows_not_yes_no = array();
    $rows_not_withdrawal = array();
    // Rows whose picture cell is an address on another site, or names no file.
    $rows_picture_address = array();
    $rows_picture_missing = array();
    // New rows whose code is another product's barcode, never imported, and new
    // products that carry the GTIN of a product already on file.
    $rows_code_is_barcode = array();
    $rows_gtin_on_file = array();
    // The line each product was first written or left alone by, by product id
    // (two spellings the column takes for one code are one product), and the
    // later rows of a product already written.
    $product_rows = array();
    $rows_repeated = array();
    $rows_no_name = array();
    // Rows of products in the Recycle Bin, never written: Edit Product,
    // Modify Selected and the Catalog Manager leave a binned product alone
    // too. Before the bin's upgrade step there is no recycled column.
    $rows_binned = array();
    $bin_ready = pg_catalog_bin_ready();
    // Rows of products already on file, left as they are because Update
    // Existing Products is off.
    $rows_left_alone = array();
    // Cells the products workbook cut to fit Excel (PG_PRODUCTS_FILE_CUT_MARK),
    // each as its row and heading, for the products written.
    $rows_cut = array();
    // The rows whose amounts were rounded, as the currency has no decimals.
    $rows_rounded = array();
    // Rows left out for a third decimal,
    // each with the sentences of its cells, as HTML.
    $rows_fractions = array();
    // The positions a cut cell is looked for in: every products column but
    // the name, which finds the product, and the submit form columns.
    $cut_check_positions = array_values(array_diff(array_keys($column_names), array($name_key)));

    foreach ($submit_form_fields as $field) {
        $cut_check_positions[] = $field['column'];
    }

    // What the result is made of, kept with each row for an import that goes
    // on: every $rows_ list above, the products and the counts.
    $run_kept = array();

    foreach (array_merge(preg_grep('/^rows_/', array_keys(get_defined_vars())), array(
        'product_rows', 'marketplace_product_ids', 'on_sale_before', 'picture_fetch_products', 'units_left_closed',
        'product_imported_count', 'product_updated_count', 'product_unchanged_count', 'products_taxed_by_default', 'products_given_zones')) as $run_name) {
        $run_kept[$run_name] = &${$run_name};
    }

    pg_product_run_begin($run, $run_kept);

    // loops through all rows of data in CSV file
    while ($entry = pg_product_run_next($run, $run_kept)) {
        $row_number = $entry['line'];
        $row = $entry['cells'];
        $row = pg_products_import_unguard_row($row);
        $row = pg_products_import_blank_cells($row);
        $row[$name_key] = pg_products_import_row_name($row, $name_key);

        // If product name is not blank, do something with the rows data.
        if ($row[$name_key] !== '') {
            // The row's amounts in minor units. A compare-at price that
            // starts with a minus sign stays out, which leaves the stored one
            // as it is (see below).
            $row_read = pg_products_import_row_prices($row, $money_positions, $prices_with_comma);
            $row_prices = $row_read['prices'];

            // The row is named by its number among the rows read (the header
            // is 1; a spreadsheet's empty rows are not written to the CSV, so
            // they are not counted) and by its name, which finds it in any
            // file. The message is HTML, so the name is escaped. Each list
            // below names its own reason, so the operator knows what to fix.
            $row_label = $row_number . ' (' . htmlspecialchars((string) $row[$name_key], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ')';

            if (pg_products_import_row_text_too_long($row, $text_positions)) {
                $rows_text_too_long[] = $row_label;
                continue;
            }

            if (($tax_rate_position !== false) && (pg_tax_rate_problem(pg_products_import_row_value($row, $tax_rate_position)) !== '')) {
                $rows_tax_rate_not_valid[] = $row_label;
                continue;
            }

            // A price that became a date (Ara.50 was 12.50) is not guessed back.
            if (pg_products_import_price_is_date($row, array_merge(array_values($money_positions), array_keys($market_price_positions)))) {
                $rows_price_dates[] = $row_label;
                continue;
            }

            // Every such cell of the row at once, its market prices too.
            $row_fractions = array_merge($row_read['fractions'] ?? array(),
                pg_market_price_import_refusals($row, $market_price_positions, $market_price_markets, $prices_with_comma));

            if ($row_fractions && (!$row_read['refused'] || !empty($row_read['fractions']))) {
                $rows_fractions[] = $row_label . ' – ' . h(implode(' ', $row_fractions));
                continue;
            }

            if ($row_read['refused']) {
                if ($row_read['too_large']) {
                    $rows_price_too_large[] = $row_label;
                } else {
                    $rows_not_amounts[] = $row_label;
                }

                continue;
            }

            // The stock quantity as a whole count of zero or more, or null
            // for an empty cell, which leaves the column as it is.
            $row_quantity = null;
            $quantity_cell = ($inventory_quantity_position !== false) ? trim(pg_products_import_row_value($row, $inventory_quantity_position)) : '';

            if ($quantity_cell !== '') {
                $row_quantity = pg_products_mass_quantity_value($quantity_cell);
            }

            $decimals_problem = pg_products_import_row_decimals_problem($row, $decimal_positions, $measure_units);

            if ($decimals_problem === 'too_large') {
                $rows_decimal_too_large[] = $row_label;
                continue;
            }

            if ($decimals_problem === 'not_number') {
                $rows_not_numbers[] = $row_label;
                continue;
            }

            $row_days = pg_pb_import_row_days($row, $days_positions, pg_pb_thousands_separator());

            if ($row_days['refused']) {
                $rows_days_not_whole[] = $row_label;
                continue;
            }

            // A stock cell with a fraction or a minus sign ("1,5", "-3") is a
            // number, just not a count; anything else is not a number.
            if (($quantity_cell !== '') && ($row_quantity === null)) {
                if (pg_products_import_quantity_refusal($quantity_cell) === 'not_whole') {
                    $rows_quantity_not_whole[] = $row_label;
                } else {
                    $rows_not_numbers[] = $row_label;
                }

                continue;
            }

            // A count past what products.inventory_quantity holds leaves the
            // row out: MySQL would store the column's top without a word.
            if (($row_quantity !== null) && pg_inventory_quantity_too_large($row_quantity)) {
                $rows_quantity_too_large[] = $row_label;
                continue;
            }

            // The stock columns by location, read like the quantity above:
            // an empty cell leaves its location as it is.
            $row_stock = array();
            $row_stock_refusal = '';

            foreach ($stock_positions as $stock_position => $stock_location_id) {
                $stock_cell = trim(pg_products_import_row_value($row, $stock_position));
                $row_stock[$stock_location_id] = null;

                if ($stock_cell === '') {
                    continue;
                }

                $row_stock[$stock_location_id] = pg_products_mass_quantity_value($stock_cell);

                if ($row_stock[$stock_location_id] === null) {
                    $row_stock_refusal = (pg_products_import_quantity_refusal($stock_cell) === 'not_whole') ? 'not_whole' : 'not_number';
                    break;
                }

                if (pg_inventory_quantity_too_large($row_stock[$stock_location_id])) {
                    $row_stock_refusal = 'too_large';
                    break;
                }
            }

            if ($row_stock_refusal === 'not_whole') {
                $rows_quantity_not_whole[] = $row_label;
                continue;
            } elseif ($row_stock_refusal === 'not_number') {
                $rows_not_numbers[] = $row_label;
                continue;
            } elseif ($row_stock_refusal === 'too_large') {
                $rows_quantity_too_large[] = $row_label;
                continue;
            }

            // The fixed prices by market: an empty cell leaves the market's
            // price as it is, 0 takes it off, a cell that is not an amount
            // leaves the row out.
            $row_market_prices = pg_market_price_import_row($row, $market_price_positions, $market_price_markets, $prices_with_comma);

            if ($row_market_prices === false) {
                $rows_not_amounts[] = $row_label;
                continue;
            }

            $row_market_read = pg_market_prices_whole($row_market_prices, $market_price_markets);
            $row_market_prices = $row_market_read['prices'];

            $customs_row = pg_product_customs_import_row($row, $customs_positions);

            if ($customs_row === false) {
                $rows_not_customs[] = $row_label;
                continue;
            }

            $row = $customs_row;

            $row_flags = pg_products_import_flag_row($row, $flag_positions);

            if ($row_flags === false) {
                $rows_not_yes_no[] = $row_label;
                continue;
            }

            $row = $row_flags;

            $row_withdrawal = pg_products_import_withdrawal_row($row, $withdrawal_position);

            if ($row_withdrawal === false) {
                $rows_not_withdrawal[] = $row_label;
                continue;
            }

            $row = $row_withdrawal;

            // The shelf addresses: an empty cell clears one, a cell longer
            // than the column holds leaves the row out.
            $row_bins = pg_bin_import_row($row, $bin_positions);

            if ($row_bins === false) {
                $rows_shelf_too_long[] = $row_label;
                continue;
            }

            // A cell the workbook cut is never written: emptied here, it
            // leaves that field of the product as stored, and empty on a new
            // product. The result names the product and the column.
            $row_cut_positions = pg_products_import_cut_positions($row, $cut_check_positions);
            $row_cut_labels = array();

            foreach ($row_cut_positions as $cut_position) {
                $row[$cut_position] = '';
                $row_cut_labels[] = $row_label . ': ' . h(trim((string) $columns[$cut_position]));
            }

            // get product information if it exists
            $query =
                "SELECT
                    id,
                    title,
                    meta_description,
                    full_description,
                    details,
                    seo_analysis_current,
                    contact_group_id,
                    image_name,
                    enabled,
                    address_name" . ($bin_ready ? ', recycled' : '') . (isset($customs_positions['hs_code']) ? ', hs_code' : '') . ($number_positions ? ', ' . implode(', ', array_keys($number_positions)) : '') . "
                FROM products
                WHERE name = ?";
            $result = db_q($query, array((string) $row[$name_key])) or output_error('Query failed.');
            if (mysqli_num_rows($result) > 0) {
                $row_2 = mysqli_fetch_assoc($result);
                $product_id = $row_2['id'];
                $title = $row_2['title'];
                $meta_description = $row_2['meta_description'];
                $full_description = $row_2['full_description'];
                $details = $row_2['details'];
                $seo_analysis_current = $row_2['seo_analysis_current'];
                $address_name = $row_2['address_name'];

                // A code a binned product still holds cannot be given to a
                // new one either, so the row is left out whatever Update
                // Existing Products says.
                if ($bin_ready && ((int) $row_2['recycled'] === 1)) {
                    $rows_binned[] = $row_label;
                    continue;
                }

                $new_address_name = '';
                
                // If update_existing_products checkbox was checked.
                //
                // Read once, above the loop: an unticked checkbox posts no
                // field at all, and asking for the missing key here wrote a
                // warning to the error log for every product in the file.
                if ($update_existing_products == '1') {
                    if (pg_products_import_contact_group_refused($user['role'], pg_products_import_row_value($row, $contact_group_position), $row_2['contact_group_id'], $contact_group_may)) {
                        $rows_contact_group_denied[] = $row_label;
                        continue;
                    }

                    // A product a bundle holds is not switched to what a
                    // bundle cannot sell; the bundles' parts are read once.
                    $bundle_part_ids = $bundle_part_ids ?? pg_bundle_part_ids();
                    $bundle_part_refusal = isset($bundle_part_ids[(int) $product_id]) ? pg_bundle_part_refusal($product_id, pg_bundle_part_row_switches($row, $column_names)) : '';

                    if ($bundle_part_refusal !== '') {
                        $rows_left_alone[] = array($row_number, $row[$name_key] . ': ' . $bundle_part_refusal);
                        continue;
                    }

                    // The HS code cell against the stored code: one a
                    // spreadsheet rewrote as a number leaves the stored code
                    // (an empty cell is never written), one that is not whole
                    // leaves the row out (pg_product_hs_code_import_cell()).
                    if (isset($customs_positions['hs_code'], $row[$customs_positions['hs_code']])) {
                        $hs_cell = pg_product_hs_code_import_cell($row[$customs_positions['hs_code']], (string) $row_2['hs_code']);

                        if (is_array($hs_cell) && ($hs_cell['state'] === 'short')) {
                            $rows_hs_code_short[] = $row_label;
                            continue;
                        }

                        if (is_array($hs_cell) && ($hs_cell['state'] === 'kept')) {
                            $row[$customs_positions['hs_code']] = '';
                            $rows_hs_code_kept[] = $row_label;
                        }
                    }

                    // A GTIN, MPN or code a spreadsheet shortened leaves the
                    // stored one (an empty cell is never written).
                    foreach (pg_products_import_damaged_numbers($row, $number_positions, $row_2) as $number_column) {
                        $row[$number_positions[$number_column]] = '';
                        $rows_numbers_kept[] = $row_label . ': ' . h(trim((string) $columns[$number_positions[$number_column]]));
                    }

                    // Any other shortened number is not written either: the
                    // product keeps the number it has, or stays without one.
                    foreach (pg_products_import_shortened_numbers($row, $number_positions, $row_2) as $number_column) {
                        $number_position = $number_positions[$number_column];

                        if (trim((string) $row_2[$number_column]) !== '') {
                            $rows_numbers_kept[] = $row_label . ': ' . h(trim((string) $columns[$number_position]));
                        } else {
                            $rows_numbers_emptied[] = array($row_number, pg_sheet_shortened_number_problem(trim((string) $columns[$number_position]), $row[$number_position]));
                        }

                        $row[$number_position] = '';
                    }

                    // A picture the site cannot show leaves the one it can.
                    if ($picture_position !== false) {
                        $row_picture = pg_products_import_picture_row($row[$picture_position], $row_2['image_name'], $picture_base, $picture_exists, $picture_fetch, 'pg_product_pictures_fetched');
                        $row[$picture_position] = $row_picture['cell'];

                        if ($row_picture['problem'] === 'address') {
                            $rows_picture_address[] = $row_label;
                        } elseif ($row_picture['problem'] === 'missing') {
                            $rows_picture_missing[] = $row_label;
                        }
                    }

                    // From here to pg_product_run_commit() the row is written
                    // whole or not at all.
                    pg_product_run_write($run, $product_id);

                    $enabled = '';

                    // if the seo analysis is current, then initialize variables for storing new values for seo fields, so we can determine if we need to clear the seo current status
                    if ($seo_analysis_current == 1) {
                        $new_title = '';
                        $new_meta_description = '';
                        $new_full_description = '';
                        $new_details = '';
                    }
                    
                    $update_values = '';
                    
                    // Build update values to use in the query string
                    foreach ($column_names as $column_name) {
                        $column_value = $row[${$column_name . '_key'}];
                        if ($column_value != '') {
                            // The word for "it has the right" is stored as the empty reason.
                            if (($column_name == 'withdrawal_exempt') && ($column_value === 'none')) {
                                $column_value = '';
                            }

                            // Price and extra shipping cost in minor units, read above
                            // (a cell of spaces alone is none).
                            if (($column_name == 'price') || ($column_name == 'extra_shipping_cost')) {
                                if (!isset($row_prices[$column_name])) {
                                    continue;
                                }

                                $column_value = $row_prices[$column_name];
                            }

                            // The days of a membership renewal or a private access,
                            // as read above (a cell of spaces alone is none).
                            if (isset($days_positions[$column_name])) {
                                if (!isset($row_days['days'][$column_name])) {
                                    continue;
                                }

                                $column_value = (string) $row_days['days'][$column_name];
                            }

                            // The stock quantity as read above.
                            if ($column_name == 'inventory_quantity') {
                                // Written by location after the row.
                                if (($row_quantity === null) || $stock_locations) {
                                    continue;
                                }

                                $column_value = (string) $row_quantity;
                            }

                            // The "was" price: 0 takes it off, as an empty cell
                            // leaves it as it is (the rule of every column here). A
                            // figure starting with '-' is not in $row_prices and
                            // leaves the stored one alone. A figure that is not an
                            // amount, or is above the column's top, refused the
                            // whole row above.
                            if ($column_name == 'compare_at_price') {
                                $compare_at = isset($row_prices['compare_at_price']) ? pg_compare_at_price_value($row_prices['compare_at_price']) : false;

                                if ($compare_at === false) {
                                    continue;
                                }

                                $column_value = $compare_at;
                            }

                            // if this column is address_name, then prepare address name
                            if ($column_name == 'address_name') {
                                // The address the same name gave it before
                                // the table knew its letters stays.
                                if (pg_catalog_address_name_kept($address_name, $column_value)) {
                                    $column_value = $address_name;
                                } else {
                                    $column_value = prepare_catalog_item_address_name($column_value, $product_id, 'product');
                                }

                                $new_address_name = $column_value;
                            }

                            // If this column is enabled, then store value for later.
                            if ($column_name == 'enabled') {
                                $enabled = $column_value;
                            }
                            
                            // if this column is keywords, then update the product's keywords in the tag cloud
                            if ($column_name == 'keywords') {
                                // get the tag cloud keywords xref records for this product
                                $query = "SELECT item_id FROM tag_cloud_keywords_xref WHERE item_id = ? AND item_type = 'product'";
                                $result = db_q($query, array((string) $product_id)) or output_error('Query failed.');
                                
                                // if there is an xref record, then update the keywords in the tag cloud
                                if (mysqli_num_rows($result) > 0) {
                                    $new_keywords = array();
                                    
                                    // get the new keywords
                                    $new_keywords = explode(',', $column_value);
                                    
                                    // loop through the keywords to remove any extra spaces before and after the keyword
                                    foreach ($new_keywords as $key => $new_keyword) {
                                        if ($new_keyword != '') {
                                            $new_keywords[$key] = trim($new_keyword);
                                        }
                                    }
                                    
                                    // remove duplicate entries from the array
                                    $new_keywords = array_unique($new_keywords);
                                    
                                    $original_keywords = array();
                                    
                                    // get the original meta keywords for this product
                                    $query = "SELECT keyword FROM tag_cloud_keywords WHERE (item_id = ? AND item_type = 'product')";
                                    $result = db_q($query, array((string) $product_id)) or output_error('Query failed.');
                                    while($row_3 = mysqli_fetch_assoc($result)) {
                                        $original_keywords[] = $row_3['keyword'];
                                    }
                                    
                                    // if there are original keywords, then compare them to the new keywords and remove any keywords that are in both arrays from the new keywords array,
                                    // and remove any original keywords that are not in the new keywords array from the database
                                    if (count($original_keywords) > 0) {
                                        // loop through the old and new keywords arrays to remove any keywords that are in both, and to remove old keywords from the database that are not in the new keywords array
                                        foreach ($original_keywords as $original_keyword) {
                                            $found_keyword = FALSE;
                                            
                                            foreach ($new_keywords as $key => $new_keyword) {
                                                // if the original keyword matches the new keyword, then remove it from the new keywords array and indicate that a keyword was found
                                                if ($original_keyword == $new_keyword) {
                                                    unset($new_keywords[$key]);
                                                    $found_keyword = TRUE;
                                                }
                                            }
                                            
                                            // if a keyword was not found, then remove it from the database
                                            if ($found_keyword == FALSE) {
                                                $query = "DELETE FROM tag_cloud_keywords WHERE ((keyword = ?) AND (item_id = ?) AND (item_type = 'product'))";
                                                $result = db_q($query, array((string) $original_keyword, (string) $product_id)) or output_error('Query failed.');
                                            }
                                        }
                                    }
                                    
                                    // loop through the new keywords and add them to the database
                                    foreach ($new_keywords as $key => $new_keyword) {
                                        // if the new keyword is not blank, then insert the keyword
                                        if ($new_keyword != '') {
                                            $query = 
                                                "INSERT INTO tag_cloud_keywords 
                                                (
                                                    keyword, 
                                                    item_id, 
                                                    item_type
                                                ) VALUES (
                                                    ?,
                                                    ?,
                                                    'product'
                                                )";
                                            $result = db_q($query, array((string) $new_keyword, (string) $product_id)) or output_error('Query failed.');
                                        }
                                    }
                                }
                            }
                            
                            if ($update_values != '') {
                                $update_values .= ', ';
                            }
                            
                            // A tax rate goes through the same reader the screens use:
                            // a Turkish sheet writes 8,25 and MySQL would read that as 8,
                            // and anything that is not a number would land as 0.000, which
                            // means zero-rated rather than "not a rate".
                            if ($column_name == 'tax_rate') {
                                $parsed_tax_rate = parse_tax_rate($column_value);
                                $update_values .= $column_name . " = " . (($parsed_tax_rate === NULL) ? 'NULL' : "'" . escape($parsed_tax_rate) . "'");
                            } elseif ($column_name == 'compare_at_price') {
                                // NULL for none: '' would be stored as 0.
                                $update_values .= "compare_at_price = " . pg_compare_at_price_sql($column_value);
                            } elseif (($decimal_cell = pg_products_import_decimal_cell($column_name, $column_value, $measure_units[$column_name] ?? '')) !== null) {
                                // Weight, dimensions and the commission rate limit
                                // with either separator, as the product screen.
                                $update_values .= $column_name . " = '" . escape($decimal_cell) . "'";
                            } else {
                                $update_values .= $column_name . " = '" . escape($column_value) . "'";
                            }
                            
                            // if the seo analysis is current, then determine if this is a column that we need to set the new value for
                            if ($seo_analysis_current == 1) {
                                switch ($column_name) {
                                    case 'title':
                                        $new_title = $column_value;
                                        break;
                                        
                                    case 'meta_description':
                                        $new_meta_description = $column_value;
                                        break;
                                        
                                    case 'full_description':
                                        $new_full_description = $column_value;
                                        break;
                                    
                                    case 'details':
                                        $new_details = $column_value;
                                        break;
                                }
                            }
                        }
                    }
                    
                    $sql_seo_analysis_current = "";
                    
                    // if the seo analysis is current and the title, meta description, full description, or details has changed, the prepare to clear current status
                    if (
                        ($seo_analysis_current == 1)
                        &&
                        (
                            ((trim($new_title) != '') && (trim($title) != trim($new_title)))
                            || ((trim($new_meta_description) != '') && (trim($meta_description) != trim($new_meta_description)))
                            || ((trim($new_full_description) != '') && (trim($full_description) != trim($new_full_description)))
                            || ((trim($new_details) != '') && (trim($details) != trim($new_details)))
                        )
                    ) {
                        $sql_seo_analysis_current = ", seo_analysis_current = '0'";
                    }
                    
                    $audit_before = pg_audit_fetch('products', $product_id);
                    $side_before = pg_products_import_side_state($product_id);
                    $stock_before = $stock_columns_in_file
                        ? db_item("SELECT inventory, inventory_quantity FROM products WHERE id = '" . (int) $product_id . "'")
                        : null;

                    // Before the row, so the pictures it has are still read
                    // with their own main one.
                    $picture_moved = ($picture_position !== false) && pg_products_import_picture_first($product_id, $row[$picture_position]);

                    // Update row into products table
                    $query = "
                        UPDATE products 
                        SET
                            $update_values
                            $sql_seo_analysis_current
                        WHERE id = '" . (int) $product_id . "'";
                    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

                    // MySQL counts a row here only when a column took another
                    // value than it had.
                    $row_changed = (mysqli_affected_rows(db::$con) > 0);

                    pg_products_on_behalf_untax(array($product_id));

                    if ($picture_moved) {
                        $row_changed = true;
                    }

                    // The address takes the main picture's place once fetched;
                    // a file named instead takes the product off the list.
                    if ($picture_fetch && pg_products_import_picture_after($product_id, $row_picture, $user['id'])) {
                        $picture_fetch_products[] = (int) $product_id;
                    }

                    // The row may have switched tracking: rows follow it.
                    if ($stock_locations) {
                        pg_stock_tracking_sync(array($product_id));

                        foreach (pg_stock_closed_forgotten() as $closed_name => $closed_units) {
                            $units_left_closed[] = array((string) $closed_name, $closed_units);
                        }
                    }

                    if ($stock_locations && ($stock_positions || ($row_quantity !== null))) {
                        pg_stock_import_write($product_id, $row_stock, $row_quantity);
                    }

                    if ($row_bins && !pg_bundle_ids_among(array((int) $product_id))) {
                        pg_bins_write($product_id, $row_bins);
                    }

                    if ($row_market_prices) {
                        pg_market_prices_save($product_id, $row_market_prices);
                    }

                    if ($stock_columns_in_file) {
                        pg_products_import_stock_flag($product_id);
                    }

                    pg_price_history_queue($product_id, 'import');
                    pg_audit_record('update', 'products', $product_id, $audit_before);

                    // Queued even when the row changes nothing: a run that was
                    // stopped half way wrote its products and queued none.
                    if ($marketplace_columns_in_file) {
                        $marketplace_product_ids[] = $product_id;
                    }

                    // If an enabled column exists and the product is disabled, then delete tag cloud keywords.
                    if (
                        ($enabled_column_exists == true)
                        && pg_products_import_disables($enabled)
                    ) {
                        db("DELETE FROM tag_cloud_keywords WHERE (item_id = '" . escape($product_id) . "') AND (item_type = 'product')");
                    }

                    // A product the row put back on sale gets the keywords it has
                    // after the row back in the tag cloud.
                    if (pg_products_import_enables($enabled, $row_2['enabled'])) {
                        pg_pb_sync_tag_cloud_keywords($product_id, db_value("SELECT keywords FROM products WHERE id = '" . (int) $product_id . "'"), true);
                    }

                    pg_products_import_submit_form_write($product_id, $submit_form_fields, $row);

                    // Only a product the row changed is stamped as edited, by
                    // whom and when: the same file every week would otherwise
                    // make the whole catalogue look edited each time.
                    $row_changed = $row_changed || (pg_products_import_side_state($product_id) !== $side_before);

                    if ($row_changed) {
                        db_q("UPDATE products SET user = ?, timestamp = UNIX_TIMESTAMP() WHERE id = ?", array((string) $user['id'], (string) $product_id));
                    }

                    // A code met before in this file wrote over its earlier row
                    // and is one product in the counts.
                    if (isset($product_rows[(int) $product_id])) {
                        $rows_repeated[] = $row_label;
                    } else {
                        $product_rows[(int) $product_id] = $row_number;

                        if ($enabled_column_exists && ((string) $row_2['enabled'] === '1')) {
                            $on_sale_before[] = (int) $product_id;
                        }

                        if ($row_changed) {
                            $product_updated_count ++;
                        } else {
                            $product_unchanged_count ++;
                        }
                    }

                    $rows_cut = array_merge($rows_cut, $row_cut_labels);

                    if ($row_read['rounded'] || $row_market_read['rounded']) {
                        $rows_rounded[] = $row_label;
                    }

                    // A higher count is goods that came in: the orders that
                    // already wait take their units first.
                    pg_product_run_commit($run, $run_kept, $product_id,
                        ($stock_before && ((string) $stock_before['inventory'] === '1')) ? $stock_before['inventory_quantity'] : null, $row_changed);

                // A product an earlier row of this file created is not one the
                // shop had: the row says so.
                } elseif (isset($product_rows[(int) $product_id])) {
                    $rows_left_alone[] = array($row_number, lang(array('string' => 'The product ID "{var:1}" is also in line {var:2}, so this line was not imported.', 'vars' => array((string) $row[$name_key], $product_rows[(int) $product_id]))));

                // Otherwise the product is left as it is; say so, so the row
                // is not taken for imported.
                } else {
                    $rows_left_alone[] = array($row_number, lang(array('string' => 'A product named "{var:1}" already exists and was left as it is, because Update Existing Products is off.', 'vars' => array((string) $row[$name_key]))));
                }

            // Else, the product name was not already in use.
            } else {
                // A code that is another product's barcode is refused as on the
                // product screen: a scan could not tell the two apart.
                $code_holder = pg_product_name_holder($row[$name_key]);

                if ($code_holder) {
                    $rows_code_is_barcode[] = $row_label . ': ' . h($code_holder['name']);
                    continue;
                }

                // A product ID the spreadsheet shortened, or took the first
                // zeros off, is no new product.
                $zero_names = $zero_names ?? array_column(db_items("SELECT name FROM products WHERE name REGEXP '^0[0-9]+$'"), 'name');
                $name_damage = pg_key_code_import_damaged($row[$name_key], $zero_names);

                if ($name_damage !== '') {
                    $rows_name_damaged[] = array($row_number, $name_damage);
                    continue;
                }

                if (pg_products_import_contact_group_refused($user['role'], pg_products_import_row_value($row, $contact_group_position), '', $contact_group_may)) {
                    $rows_contact_group_denied[] = $row_label;
                    continue;
                }

                // A new product's HS code must be whole: a spreadsheet may
                // have dropped a zero (pg_product_hs_code_import_cell()).
                if (isset($customs_positions['hs_code'], $row[$customs_positions['hs_code']])) {
                    $hs_cell = pg_product_hs_code_import_cell($row[$customs_positions['hs_code']], null);

                    if (is_array($hs_cell) && ($hs_cell['state'] === 'short')) {
                        $rows_hs_code_short[] = $row_label;
                        continue;
                    }
                }

                // A new product has no stored number to keep: one the
                // spreadsheet shortened is left empty and named.
                foreach (pg_products_import_shortened_numbers($row, $number_positions) as $number_column) {
                    $number_position = $number_positions[$number_column];
                    $rows_numbers_emptied[] = array($row_number, pg_sheet_shortened_number_problem(trim((string) $columns[$number_position]), $row[$number_position]));
                    $row[$number_position] = '';
                }

                if ($picture_position !== false) {
                    $row_picture = pg_products_import_picture_row($row[$picture_position], '', $picture_base, $picture_exists, $picture_fetch, 'pg_product_pictures_fetched');
                    $row[$picture_position] = $row_picture['cell'];

                    if ($row_picture['problem'] === 'address') {
                        $rows_picture_address[] = $row_label;
                    } elseif ($row_picture['problem'] === 'missing') {
                        $rows_picture_missing[] = $row_label;
                    }
                }

                // Create new product, whole with all that follows from its row
                // or not at all.
                pg_product_run_write($run);
                $insert_columns = '';
                $insert_values = '';
                
                // Loop through each column name to build dynamic data for the query string.
                foreach ($column_names as $column_name) {
                    // if the column name is not address_name, then continue, because we are going to set the address_name later
                    if ($column_name != 'address_name') {
                        $column_value = $row[${$column_name . '_key'}];
                        if ($column_value != '') {
                            // The word for "it has the right" is stored as the empty reason.
                            if (($column_name == 'withdrawal_exempt') && ($column_value === 'none')) {
                                $column_value = '';
                            }

                            // Price and extra shipping cost in minor units, read above
                            // (a cell of spaces alone is none).
                            if (($column_name == 'price') || ($column_name == 'extra_shipping_cost')) {
                                if (!isset($row_prices[$column_name])) {
                                    continue;
                                }

                                $column_value = $row_prices[$column_name];
                            }

                            // The days of a membership renewal or a private access,
                            // as read above (a cell of spaces alone is none).
                            if (isset($days_positions[$column_name])) {
                                if (!isset($row_days['days'][$column_name])) {
                                    continue;
                                }

                                $column_value = (string) $row_days['days'][$column_name];
                            }

                            // The stock quantity as read above.
                            if ($column_name == 'inventory_quantity') {
                                // Written by location after the row.
                                if (($row_quantity === null) || $stock_locations) {
                                    continue;
                                }

                                $column_value = (string) $row_quantity;
                            }

                            // The "was" price, read as on the update above. None (0)
                            // and a figure starting with '-' leave the column out,
                            // which keeps its default: NULL, none. A figure that is
                            // not an amount, or is above the column's top, refused
                            // the whole row above.
                            if ($column_name == 'compare_at_price') {
                                $compare_at = isset($row_prices['compare_at_price']) ? pg_compare_at_price_value($row_prices['compare_at_price']) : false;

                                if (!is_int($compare_at)) {
                                    continue;
                                }

                                $column_value = $compare_at;
                            }

                            if ($insert_columns != '') {
                                $insert_columns .= ', ';
                            }
                                                    
                            if ($insert_values != '') {
                                $insert_values .= ', ';
                            }
                            
                            $insert_columns .= $column_name;

                            if ($column_name == 'tax_rate') {
                                $parsed_tax_rate = parse_tax_rate($column_value);
                                $insert_values .= ($parsed_tax_rate === NULL) ? 'NULL' : "'" . escape($parsed_tax_rate) . "'";
                            } elseif (($decimal_cell = pg_products_import_decimal_cell($column_name, $column_value, $measure_units[$column_name] ?? '')) !== null) {
                                $insert_values .= "'" . escape($decimal_cell) . "'";
                            } else {
                                $insert_values .= "'" . escape($column_value) . "'";
                            }
                        }
                    }
                }

                // What a new product starts with where the file has no column
                // for it; the result says how many are taxed that way.
                $new_columns = pg_new_product_import_columns($row, $column_names);

                foreach ($new_columns as $new_column => $new_value) {
                    $insert_columns .= ', ' . $new_column;
                    $insert_values .= ", '" . escape($new_value) . "'";
                }

                $products_taxed_by_default += (int) ($new_columns['taxable'] ?? 0);

                // If an enabled column was not included, or its cell is empty,
                // then set product to be enabled by default.
                if (($enabled_column_exists == false) || (pg_products_import_row_value($row, $enabled_key) === '')) {
                    if ($insert_columns != '') {
                        $insert_columns .= ', ';
                    }
                                            
                    if ($insert_values != '') {
                        $insert_values .= ', ';
                    }
                    
                    $insert_columns .= 'enabled';
                    $insert_values .= "'1'";
                }

                // The access a new product sells opens when the order is paid,
                // unless the file says otherwise.
                $access_when_paid_position = array_search('access_when_paid', $column_names, true);

                if (pg_schema_has('products', 'access_when_paid')
                    && (($access_when_paid_position === false) || (pg_products_import_row_value($row, $access_when_paid_position) === ''))) {
                    $insert_columns .= ', access_when_paid';
                    $insert_values .= ", '1'";
                }
                
                // The product's address goes into the same statement, so that an
                // import stopped at any point leaves no product without one: its
                // page could not be opened, and importing the file again did not
                // repair it. The address name of the file, else the short
                // description, else the product ID; a column the file does not
                // have reads empty.
                $address_name = pg_products_import_row_value($row, isset($address_name_key) ? $address_name_key : null);

                if ($address_name === '') {
                    $address_name = pg_products_import_row_value($row, isset($short_description_key) ? $short_description_key : null);
                }

                if ($address_name === '') {
                    $address_name = (string) $row[$name_key];
                }

                $insert_columns .= ', address_name';
                $insert_values .= ", '" . escape(prepare_catalog_item_address_name($address_name)) . "'";

                // The new product's own day; the update of a product that is
                // already there leaves it.
                $day_added = pg_product_day_added_insert_sql();

                // Insert row into products table
                $query = "
                    INSERT INTO products (
                        " . $insert_columns . ",
                        " . $day_added['columns'] . "
                        user,
                        timestamp)
                    VALUES (
                        " . $insert_values . ",
                        " . $day_added['values'] . "
                        '" . $user['id'] . "',
                        UNIX_TIMESTAMP())";
                $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
                
                $product_id = mysqli_insert_id(db::$con);

                pg_products_on_behalf_untax(array($product_id));

                // A shippable product in no zone ships nowhere and holds up
                // the cart it is in; the file has no column for zones.
                if ($new_zone_ids && (($new_columns['shippable'] ?? pg_products_import_row_value($row, isset($shippable_key) ? $shippable_key : null)) === '1')) {
                    pg_pb_save_zones($product_id, $new_zone_ids);
                    $products_given_zones ++;
                }

                if ($picture_fetch && pg_products_import_picture_after($product_id, $row_picture, $user['id'])) {
                    $picture_fetch_products[] = (int) $product_id;
                }

                if ($stock_locations && ($stock_positions || ($row_quantity !== null))) {
                    pg_stock_import_write($product_id, $row_stock, $row_quantity);
                }

                if ($row_bins && !pg_bundle_ids_among(array((int) $product_id))) {
                    pg_bins_write($product_id, $row_bins);
                }

                if ($row_market_prices) {
                    pg_market_prices_save($product_id, $row_market_prices);
                }

                if ($stock_columns_in_file) {
                    pg_products_import_stock_flag($product_id);
                }

                pg_price_history_queue($product_id, 'import');
                
                pg_audit_record('create', 'products', $product_id);

                pg_products_import_submit_form_write($product_id, $submit_form_fields, $row);

                // If submit form, and submit form update are enabled for this product,
                // and the where field is set to reference code, and the where value is blank or contains carets
                // then add product form field for the reference code and set that in the product property.
                $submit_form_cell = pg_products_import_row_value($row, isset($submit_form_key) ? $submit_form_key : null);
                $submit_form_update_cell = pg_products_import_row_value($row, isset($submit_form_update_key) ? $submit_form_update_key : null);
                $where_field_cell = pg_products_import_row_value($row, isset($submit_form_update_where_field_key) ? $submit_form_update_where_field_key : null);
                $where_value_cell = pg_products_import_row_value($row, isset($submit_form_update_where_value_key) ? $submit_form_update_where_value_key : null);

                if (
                    $submit_form_cell
                    && $submit_form_update_cell
                    && ($where_field_cell == 'reference_code')
                    &&
                    (
                        ($where_value_cell == '')
                        || (mb_strpos($where_value_cell, '^^') !== false)
                    )
                ) {
                    // Remove carets from where value, in order to get field name.
                    $field_name = str_replace('^^', '', $where_value_cell);

                    if ($field_name == '') {
                        $field_name = 'reference_code';
                    }

                    db(
                        "INSERT INTO form_fields (
                            form_type,
                            product_id,
                            name,
                            label,
                            type,
                            required,
                            user,
                            timestamp)
                        VALUES (
                            'product',
                            '$product_id',
                            '" . e($field_name) . "',
                            'Conversation Number:',
                            'text box',
                            '0',
                            '" . USER_ID . "',
                            UNIX_TIMESTAMP())");

                    $field_id = mysqli_insert_id(db::$con);

                    // Enable product form and set reference code field in product.
                    db(
                        "UPDATE products
                        SET
                            form = '1',
                            submit_form_update_where_value = '^^" . e($field_name) . "^^'
                        WHERE id = '$product_id'");
                }
                
                $gtin_holder = isset($number_positions['gtin'])
                    ? pg_products_import_gtin_holder(pg_products_import_row_value($row, $number_positions['gtin']), $gtin_holders)
                    : '';

                if ($gtin_holder !== '') {
                    $rows_gtin_on_file[] = $row_label . ': ' . h($gtin_holder);
                }

                $product_rows[(int) $product_id] = $row_number;
                $product_imported_count ++;
                $rows_cut = array_merge($rows_cut, $row_cut_labels);

                if ($row_read['rounded'] || $row_market_read['rounded']) {
                    $rows_rounded[] = $row_label;
                }

                pg_product_run_commit($run, $run_kept, $product_id);
            }

        // A row with cells but no product code matches nothing and creates
        // nothing; it is named by its number, as the rows above. Empty rows
        // are not among the rows kept (pg_product_run_rows()).
        } else {
            $rows_no_name[] = $row_number;
        }
    }

    // The import writes stock and prices without the per-product hooks, so
    // every bundle is recomputed from its components once, at the end. A
    // stock or price the file gave a bundle itself is replaced by that too.
    // Then the products the file updated go to the marketplace queue, as from
    // any other stock or price writer; the queue writes one row per product
    // and calls no marketplace here. A new product has no marketplace mapping
    // yet, so only the updated ones are queued.
    pg_product_run_pay($marketplace_product_ids, $run['resumed']);

    // The first portion of the pictures, in the time this request has left;
    // the general job fetches the rest. The products list says how many wait
    // and which failed.
    if ($picture_fetch_products) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/cron.php');
        pg_product_pictures_fetch_run(
            pg_cron_tick_budget(10, (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true)), (int) ini_get('max_execution_time'), microtime(true)),
            $picture_fetch_products);
    }

    // Rows left out because a money cell is not an amount, each as its number
    // among the rows the importer reads (the header is 1; a spreadsheet's
    // empty rows are not counted) and its name, which identifies the row.
    if ($rows_price_dates) {
        $rows_listed = implode(', ', array_slice($rows_price_dates, 0, 50)) . ((count($rows_price_dates) > 50) ? ', ...' : '');
        $liveform_view_products->add_error(lang(array('string' => 'These rows were not imported because the spreadsheet turned a price in them into a date: {var:1}. Write the price again with the decimal mark of your spreadsheet, or export the products as an Excel workbook (.xlsx) and change that file.', 'vars' => array($rows_listed))) . h(pg_products_import_excel_hint()));
    }

    if ($rows_name_damaged) {
        $liveform_view_products->add_error(h(lang('These rows were not imported because the spreadsheet changed their product ID:')) . '<br>' . implode('<br>', array_map('h', pg_csv_problem_list($rows_name_damaged))));
    }

    if ($rows_not_amounts) {
        $rows_listed = implode(', ', array_slice($rows_not_amounts, 0, 50)) . ((count($rows_not_amounts) > 50) ? ', ...' : '');
        $liveform_view_products->add_error(lang(array('string' => 'These rows were not imported because a price, compare-at price or extra shipping cost in them is not an amount: {var:1}.', 'vars' => array($rows_listed))));
    }

    // Rows left out because a money cell is more than the price columns hold,
    // with that top in the base currency.
    if ($rows_price_too_large) {
        $rows_listed = implode(', ', array_slice($rows_price_too_large, 0, 50)) . ((count($rows_price_too_large) > 50) ? ', ...' : '');
        $price_top = h(pg_money_text(PG_PRODUCT_PRICE_MAX / 100, defined('BASE_CURRENCY_SYMBOL') ? BASE_CURRENCY_SYMBOL : ''));
        $liveform_view_products->add_error(lang(array('string' => 'These rows were not imported because a price, compare-at price or extra shipping cost in them is too large (at most {var:1}): {var:2}.', 'vars' => array($price_top, $rows_listed))));
    }

    // Rows left out for a third decimal, a line each with its own sentences.
    if ($rows_fractions) {
        $rows_listed = implode('<br>', array_slice($rows_fractions, 0, 50)) . ((count($rows_fractions) > 50) ? '<br>...' : '');
        $liveform_view_products->add_error(lang('These rows were not imported because an amount in them cannot be kept as it is written:') . '<br>' . $rows_listed);
    }

    // Rows imported with an amount rounded to a whole one.
    if ($rows_rounded) {
        $rows_listed = implode(', ', array_slice($rows_rounded, 0, 50)) . ((count($rows_rounded) > 50) ? ', ...' : '');
        $liveform_view_products->add_notice(lang(array('string' => 'Prices were rounded to whole amounts in {var:1} rows, because their currency has no decimals: {var:2}.', 'vars' => array(pg_format_number(count($rows_rounded), 0), $rows_listed))));
    }

    // Rows left out because a weight, dimension, commission limit or stock
    // quantity cell is not a number.
    if ($rows_not_numbers) {
        $rows_listed = implode(', ', array_slice($rows_not_numbers, 0, 50)) . ((count($rows_not_numbers) > 50) ? ', ...' : '');
        $liveform_view_products->add_error(lang(array('string' => 'These rows were not imported because a weight, length, width, height, commission rate limit or stock quantity in them is not a number: {var:1}.', 'vars' => array($rows_listed))));
    }

    // Rows left out because a weight or a dimension is more than its column
    // holds.
    if ($rows_decimal_too_large) {
        $rows_listed = implode(', ', array_slice($rows_decimal_too_large, 0, 50)) . ((count($rows_decimal_too_large) > 50) ? ', ...' : '');
        $liveform_view_products->add_error(lang(array('string' => 'These rows were not imported because a weight, length, width or height in them is too large: {var:1}.', 'vars' => array($rows_listed))));
    }

    // Rows left out because a membership renewal's or a private access's days
    // are not a whole number.
    if ($rows_days_not_whole) {
        $rows_listed = implode(', ', array_slice($rows_days_not_whole, 0, 50)) . ((count($rows_days_not_whole) > 50) ? ', ...' : '');
        $liveform_view_products->add_error(lang(array('string' => 'These rows were not imported because the days of a membership renewal or a private access in them are not a whole number of zero or more: {var:1}.', 'vars' => array($rows_listed))));
    }

    // Rows left out because their stock quantity has a fraction or a minus
    // sign.
    if ($rows_quantity_not_whole) {
        $rows_listed = implode(', ', array_slice($rows_quantity_not_whole, 0, 50)) . ((count($rows_quantity_not_whole) > 50) ? ', ...' : '');
        $liveform_view_products->add_error(lang(array('string' => 'These rows were not imported because their stock quantity is not a whole number of zero or more: {var:1}.', 'vars' => array($rows_listed))));
    }

    // Rows left out because their stock quantity is more than the column holds.
    if ($rows_quantity_too_large) {
        $rows_listed = implode(', ', array_slice($rows_quantity_too_large, 0, 50)) . ((count($rows_quantity_too_large) > 50) ? ', ...' : '');
        $liveform_view_products->add_error(lang(array('string' => 'These rows were not imported because their stock quantity is too large: {var:1}.', 'vars' => array($rows_listed))));
    }

    // Rows left out because an HS code or a country of origin cannot be stored.
    if ($rows_not_customs) {
        $rows_listed = implode(', ', array_slice($rows_not_customs, 0, 50)) . ((count($rows_not_customs) > 50) ? ', ...' : '');
        $liveform_view_products->add_error(lang(array('string' => 'These rows were not imported because their HS code or country of origin is not valid: {var:1}.', 'vars' => array($rows_listed))));
    }

    // Rows left out because their HS code is not a whole code.
    if ($rows_hs_code_short) {
        $rows_listed = implode(', ', array_slice($rows_hs_code_short, 0, 50)) . ((count($rows_hs_code_short) > 50) ? ', ...' : '');
        $liveform_view_products->add_error(lang(array('string' => 'These rows were not imported because their HS code is not a whole code (at least 6 digits, and 4 digits before the first dot): {var:1}. A spreadsheet may have dropped a zero; format the hs_code column as text or use the .xlsx export.', 'vars' => array($rows_listed))));
    }

    // Rows whose HS code cell was the stored code rewritten as a number.
    if ($rows_hs_code_kept) {
        $rows_listed = implode(', ', array_slice($rows_hs_code_kept, 0, 50)) . ((count($rows_hs_code_kept) > 50) ? ', ...' : '');
        $liveform_view_products->add_notice(lang(array('string' => 'These products kept their stored HS code, because the file had it with a zero dropped, as a spreadsheet writes it: {var:1}.', 'vars' => array($rows_listed))));
    }

    // Numbers kept because the file had them as a spreadsheet shortens them.
    if ($rows_numbers_kept) {
        $rows_listed = implode(', ', array_slice($rows_numbers_kept, 0, 50)) . ((count($rows_numbers_kept) > 50) ? ', ...' : '');
        $liveform_view_products->add_notice(lang(array('string' => 'These products kept their stored number, because the file had it as a spreadsheet changes one, without its first zeros, shortened or as a date: {var:1}.', 'vars' => array($rows_listed))));
    }

    // Shortened numbers that were left empty, as there was none to keep.
    if ($rows_numbers_emptied) {
        $liveform_view_products->add_warning(implode('<br>', array_map('h', pg_csv_problem_list($rows_numbers_emptied))));
    }

    // Rows left out because a shelf address is longer than its column.
    if ($rows_shelf_too_long) {
        $rows_listed = implode(', ', array_slice($rows_shelf_too_long, 0, 50)) . ((count($rows_shelf_too_long) > 50) ? ', ...' : '');
        $liveform_view_products->add_error(lang(array('string' => 'These rows were not imported because their shelf address is longer than 40 characters: {var:1}.', 'vars' => array($rows_listed))));
    }

    // Rows left out because their name or short description is longer than
    // its column.
    if ($rows_text_too_long) {
        $rows_listed = implode(', ', array_slice($rows_text_too_long, 0, 50)) . ((count($rows_text_too_long) > 50) ? ', ...' : '');
        $liveform_view_products->add_error(lang(array('string' => 'These rows were not imported because their name or short description is longer than 100 characters: {var:1}.', 'vars' => array($rows_listed))));
    }

    // Rows left out because their tax rate is no number from 0 to 100.
    if ($rows_tax_rate_not_valid) {
        $rows_listed = implode(', ', array_slice($rows_tax_rate_not_valid, 0, 50)) . ((count($rows_tax_rate_not_valid) > 50) ? ', ...' : '');
        $liveform_view_products->add_error(lang(array('string' => 'These rows were not imported because their tax rate is not a number from 0 to 100: {var:1}.', 'vars' => array($rows_listed))));
    }

    // Rows left out because their product is in the Recycle Bin.
    if ($rows_binned) {
        $rows_listed = implode(', ', array_slice($rows_binned, 0, 50)) . ((count($rows_binned) > 50) ? ', ...' : '');
        $liveform_view_products->add_error(lang(array('string' => 'These rows were not imported because their product is in the Recycle Bin: {var:1}.', 'vars' => array($rows_listed))));
    }

    // Rows left out because their product code is empty.
    if ($rows_no_name) {
        $rows_listed = implode(', ', array_slice($rows_no_name, 0, 50)) . ((count($rows_no_name) > 50) ? ', ...' : '');
        $liveform_view_products->add_error(lang(array('string' => 'These rows were not imported because their name (the product ID / SKU) is empty: {var:1}.', 'vars' => array($rows_listed))));
    }

    // Rows left out because they name a contact group the user cannot reach.
    if ($rows_contact_group_denied) {
        $rows_listed = implode(', ', array_slice($rows_contact_group_denied, 0, 50)) . ((count($rows_contact_group_denied) > 50) ? ', ...' : '');
        $liveform_view_products->add_error(lang(array('string' => 'These rows were not imported because they name a contact group you have no access to: {var:1}.', 'vars' => array($rows_listed))));
    }

    // Rows left out because a yes/no cell is neither.
    if ($rows_not_yes_no) {
        $rows_listed = implode(', ', array_slice($rows_not_yes_no, 0, 50)) . ((count($rows_not_yes_no) > 50) ? ', ...' : '');
        $liveform_view_products->add_error(lang(array('string' => 'These rows were not imported because a cell that takes yes or no (1 or 0) in them is neither: {var:1}.', 'vars' => array($rows_listed))));
    }

    // Rows left out because their reason for no right of withdrawal is none.
    if ($rows_not_withdrawal) {
        $rows_listed = implode(', ', array_slice($rows_not_withdrawal, 0, 50)) . ((count($rows_not_withdrawal) > 50) ? ', ...' : '');
        $liveform_view_products->add_error(lang(array('string' => 'These rows were not imported because their withdrawal_exempt cell is no reason there is: {var:1}. It takes one of {var:2}, or 0 for a product that has the right of withdrawal.', 'vars' => array($rows_listed, implode(', ', array_keys(pg_withdrawal_exempt_reasons()))))));
    }

    // Pictures named by an address on another site, never written.
    if ($rows_picture_address) {
        $rows_listed = implode(', ', array_slice($rows_picture_address, 0, 50)) . ((count($rows_picture_address) > 50) ? ', ...' : '');
        $liveform_view_products->add_warning(lang(array('string' => 'These rows name a picture by an address on another site, which a product cannot show, so the picture was not written: {var:1}. Upload the pictures to Files and write their file names in the image_name column.', 'vars' => array($rows_listed))));
    }

    // Pictures no file of the site has the name of.
    if ($rows_picture_missing) {
        $rows_listed = implode(', ', array_slice($rows_picture_missing, 0, 50)) . ((count($rows_picture_missing) > 50) ? ', ...' : '');
        $liveform_view_products->add_warning(lang(array('string' => 'These rows name a picture that is not in Files: {var:1}. A product that has a picture keeps it; for the others the name was stored, and the picture shows once a file with that name is uploaded.', 'vars' => array($rows_listed))));
    }

    // Rows left out because their code is another product's barcode.
    if ($rows_code_is_barcode) {
        $rows_listed = implode(', ', array_slice($rows_code_is_barcode, 0, 50)) . ((count($rows_code_is_barcode) > 50) ? ', ...' : '');
        $liveform_view_products->add_error(lang(array('string' => 'These rows were not imported because their product ID is the barcode of a product you already have: {var:1}. If you changed the ID of that product, write its new ID in the file.', 'vars' => array($rows_listed))));
    }

    // New products with the GTIN of a product already on file.
    if ($rows_gtin_on_file) {
        $rows_listed = implode(', ', array_slice($rows_gtin_on_file, 0, 50)) . ((count($rows_gtin_on_file) > 50) ? ', ...' : '');
        $liveform_view_products->add_warning(lang(array('string' => 'These new products have the GTIN of a product you already had, which is named after each: {var:1}. If you changed the ID of that product, it now exists twice: delete the new one and write the changed ID in the file.', 'vars' => array($rows_listed))));
    }

    // Rows whose product an earlier row of the file had written.
    if ($rows_repeated) {
        $rows_listed = implode(', ', array_slice($rows_repeated, 0, 50)) . ((count($rows_repeated) > 50) ? ', ...' : '');
        $liveform_view_products->add_warning(lang(array('string' => 'These rows have a product ID that an earlier row of the file has too, and were written over it: {var:1}.', 'vars' => array($rows_listed))));
    }

    // Cells the workbook cut to the 32,767 characters an Excel cell holds,
    // left as stored rather than written short.
    if ($rows_cut) {
        $rows_listed = implode(', ', array_slice($rows_cut, 0, 50)) . ((count($rows_cut) > 50) ? ', ...' : '');
        $liveform_view_products->add_warning(lang(array('string' => 'These cells were cut to the 32,767 characters an Excel cell holds when the workbook was exported, so they were not imported and each product keeps its stored value: {var:1}. Import the CSV export to bring them in whole.', 'vars' => array($rows_listed))));
    }

    if (pg_csv_headings_text($unknown_headings) !== '') {
        $liveform_view_products->add_warning(h(lang(array('string' => 'These columns were not recognised and were left out: {var:1}', 'vars' => array(pg_csv_headings_text($unknown_headings))))));
    }

    foreach ($units_left_closed as $left_closed) {
        pg_stock_closed_forgotten($left_closed[0], $left_closed[1]);
    }

    $stock_forgotten = pg_stock_closed_forgotten_text();

    if ($stock_forgotten !== '') {
        $liveform_view_products->add_warning(h($stock_forgotten));
    }

    // Rows left out because the import was cut off at them twice, or because
    // an erasure of personal data emptied them.
    if ($run['totals']['problems']) {
        $liveform_view_products->add_warning(implode('<br>', array_map('h', pg_csv_problem_list($run['totals']['problems']))));
    }

    if ($rows_left_alone) {
        $liveform_view_products->add_warning(implode('<br>', array_map('h', pg_csv_problem_list($rows_left_alone))));
    }

    if ($product_unchanged_count > 0) {
        $liveform_view_products->add_notice(lang(array('string' => '{var:1} {var:2} already held what the file says and were left as they are.', 'vars' => array($product_unchanged_count, lang('product(s)')))));
    }

    // Products the file took off sale that go on being sold: one sentence for
    // the whole file, the bundles counted and never named.
    if ($on_sale_before) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_off_sale.php');
        $off_sale_facts = pg_product_switched_off_facts($on_sale_before);
        $off_sale_warning = pg_product_off_sale_sentence($off_sale_facts, true, true);

        if ($off_sale_warning !== '') {
            $liveform_view_products->add_warning((($off_sale_facts['products'] === 1)
                ? lang('1 product was taken off sale.')
                : lang(array('string' => '{var:1} products were taken off sale.', 'vars' => $off_sale_facts['products']))) . ' ' . $off_sale_warning);
        }
    }

    // The subscriptions that follow a price the file changed.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_price_subscriptions.php');
    $price_renewed = $run['head']['price_renewed'];
    $price_told = $price_renewed ? pg_product_price_told($price_renewed, $user)['html'] : '';

    if ($price_told !== '') {
        $liveform_view_products->add_warning($price_told);
    }

    foreach (array_filter(array(
        pg_new_product_import_taxed_text($products_taxed_by_default),
        pg_new_product_import_zones_text($products_given_zones))) as $new_products_text) {
        $liveform_view_products->add_notice(h($new_products_text));
    }

    // Display notices to tell the user what has been done. Redirect them to proper page.
    if (($product_imported_count > 0) && ($product_updated_count > 0)) {
        $liveform_view_products->add_notice( lang(array('string'=>'{var:1} {var:3} have been imported, and {var:2} {var:3} have been updated.','vars'=>array( $product_imported_count, $product_updated_count,lang('product(s)')))) );
        log_activity( lang(array('string'=>'{var:1} {var:3} have been imported, and {var:2} {var:3} have been updated.','vars'=>array( $product_imported_count, $product_updated_count,lang('product(s)')))) , $_SESSION['sessionusername']);
    } elseif ($product_imported_count > 0) {
        $liveform_view_products->add_notice( lang(array('string'=>'{var:1} {var:2} have been imported.','vars'=>array($product_imported_count,lang('product(s)')))) );
        log_activity( lang(array('string'=>'{var:1} {var:2} have been imported.','vars'=>array($product_imported_count,lang('product(s)')))) , $_SESSION['sessionusername']);
    } elseif ($product_updated_count > 0) {
        $liveform_view_products->add_notice( lang(array('string'=>'{var:1} {var:2} have been updated.','vars'=>array($product_updated_count,lang('product(s)')))) );
        log_activity( lang(array('string'=>'{var:1} {var:2} have been updated.','vars'=>array($product_updated_count,lang('product(s)')))) , $_SESSION['sessionusername']);
    } else {
        $liveform_view_products->add_notice( lang(array('string'=>'No {var:1} have been imported or updated.','vars'=>array(lang('product')))) );
    }
    
    // The character set the file was read as, and whether the import went on.
    foreach (pg_list_run_result($run, array())['notices'] as $run_notice) {
        $liveform_view_products->add_notice(h($run_notice));
    }

    $liveform->remove_form();
    pg_list_run_finish($run);

    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_products.php');
}

function convert_column_name($column_name)
{
    // A fixed heading wins, matched whatever its case and spacing ("Price",
    // "Short Description"), and custom_field_1 to custom_field_4 always mean
    // the custom fields. A custom field labelled "Brand" no longer takes the
    // brand column of an exported file, which holds both Brand and brand.
    $column = pg_products_import_fixed_column($column_name);

    if ($column !== false) {
        // Only where the column exists (2026.11.0): a statement naming a
        // missing column fails, and that stops the whole import.
        if ($column === 'compare_at_price') {
            return pg_compare_at_price_ready() ? 'compare_at_price' : false;
        }

        // Customs data (2026.11.0), on the same condition.
        if (($column === 'hs_code') || ($column === 'origin_country')) {
            return pg_product_customs_ready() ? $column : false;
        }

        if (($column === 'maximum_quantity_scope') || ($column === 'maximum_quantity_days')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_limit.php');

            return pg_customer_quantity_ready() ? $column : false;
        }

        if ($column === 'on_behalf') {
            return pg_schema_has('products', 'on_behalf') ? $column : false;
        }

        if ($column === 'access_when_paid') {
            return pg_schema_has('products', 'access_when_paid') ? $column : false;
        }

        if ($column === 'proof_required') {
            return pg_schema_has('products', 'proof_required') ? $column : false;
        }

        if ($column === 'withdrawal_exempt') {
            return pg_schema_has('products', 'withdrawal_exempt') ? $column : false;
        }

        return $column;
    }

    // A custom field's label, when the heading is no fixed one.
    $labels = array(
        1 => ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL,
        2 => ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL,
        3 => ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL,
        4 => ECOMMERCE_CUSTOM_PRODUCT_FIELD_4_LABEL);

    foreach ($labels as $slot => $label) {
        if (($label != '') && (mb_strtolower($column_name) == mb_strtolower($label))) {
            return 'custom_field_' . $slot;
        }
    }

    return false;
}
?>