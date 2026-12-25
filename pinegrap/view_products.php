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

// A cell of the list changed in place (pg_list_edit_request() in
// includes/fn/output.php). Answered in JSON, before anything below draws the
// screen; the write is the product screen's own (pg_pb_quick_update()).
if (pg_list_edit_requested()) {
    include_once('product_builder.php');

    // A page, folder, contact group or zone is one of the user's choices;
    // they are read only for such a cell, and only once the session is known.
    $choices = (defined('USER_LOGGED_IN') && USER_LOGGED_IN && in_array($_POST['field'] ?? '', pg_pb_quick_edit_choice_codes(), true))
        ? pg_pb_quick_edit_choices(validate_user())
        : null;

    $edit = pg_list_edit_request(pg_pb_quick_edit_columns($choices), function ($user) {
        return ($user['role'] < 3) || !empty($user['manage_ecommerce']);
    });

    // Switching a product off says where it goes on being sold, a changed
    // price how many subscriptions follow it. A value applied to the selected
    // rows is one change of many products: each answer is about all of them
    // so far, and the list shows the last.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_price_subscriptions.php');
    $told_ids = pg_product_notice_ids($_POST);
    $on_sale_before = ($edit['field'] === 'enabled') ? array_merge((array) $told_ids, pg_products_on_sale_among(array($edit['id']))) : array();
    $price_renewed = ($edit['field'] === 'price') ? pg_product_price_renewed(array_merge(array($edit['id']), (array) $told_ids)) : array();

    $saved = pg_pb_quick_update($edit['id'], $edit['field'], $edit['value'], $edit['user'], $edit['was'], $_GET['filter'] ?? null);

    // Shippable and the allowed zones decide the row's "No zone" pill.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');
    $saved = pg_product_list_edit_answer($saved, $edit['field'], $edit['id'], $edit['user'], $_GET['filter'] ?? ($_SESSION['software']['view_products']['filter'] ?? ''));

    $notice = '';

    if ($saved['ok'] && $on_sale_before) {
        $notice = pg_product_off_sale_sentence(($told_ids === null) ? pg_product_switched_off_facts($on_sale_before) : pg_products_switched_off_facts_named($on_sale_before));
        $saved['notice_ids'] = $on_sale_before;
    } elseif ($saved['ok'] && $price_renewed) {
        $price_told = pg_product_price_told($price_renewed, $edit['user'], ($told_ids === null) ? $edit['id'] : 0, (array) $told_ids);
        $notice = $price_told['html'];
        $saved['notice_ids'] = $price_told['ids'];
    }

    if ($notice !== '') {
        $saved['notice_html'] = $notice;
    }

    pg_list_edit_reply($saved, $saved['ok'] ? 200 : 422);
}

$liveform = new liveform('view_products');
$user = validate_user();
validate_ecommerce_access($user);

include_once('product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_picture_fetch.php');

// The pictures that could not be fetched: asked again, or no longer named.
if (isset($_POST['failed_pictures'])) {
    validate_token_field();
    pg_product_pictures_failed_answer($_POST['failed_pictures'] === 'again');
    header('Location: view_products.php');
    exit;
}

// Two views of the same catalog: every product, or the variant sets that group
// them. Remembered per session like the filter below it, so returning from an
// edit lands on the list the operator was working in rather than resetting to
// the other one.
//
// Handled before anything else on this screen runs: the product query, the
// filters and the export all belong to the product view and none of it is
// needed to draw the other one.
// An address naming a product view (the dashboard's "Add stock", the main
// menu's links) opens the products even when the variant sets were kept.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');

$_SESSION['software']['view_products']['mode'] = pg_product_list_screen_mode(
    $_GET['mode'] ?? null,
    $_GET['filter'] ?? null,
    $_SESSION['software']['view_products']['mode'] ?? null);

if ($_SESSION['software']['view_products']['mode'] === 'variant_sets') {
    pg_pb_variant_sets_screen();
    exit();
}

// The view is kept in the session; a name that is not a view on this site
// (an SEO view before its upgrade, a stale value) falls back to all products.
$filter_was = pg_product_list_filter_name($_SESSION['software']['view_products']['filter'] ?? '');

if (isset($_GET['filter']) && $_GET['filter']) {
    $_SESSION['software']['view_products']['filter'] = $_GET['filter'];
}

$filter = pg_product_list_filter_name($_SESSION['software']['view_products']['filter'] ?? '');
$_SESSION['software']['view_products']['filter'] = $filter;

// A view with a sort of its own (out of stock, running low) opens on it,
// not on the sort kept from the view before.
pg_product_list_view_switched($filter_was, $filter);

// The view, its columns and its sort (includes/fn/product_list.php).
$view = pg_product_list_site_view($filter);

// A product in the Recycle Bin is not on this list or in its counts: deleting
// one here sends it there, and the Catalog Manager's bin is where it is
// restored or deleted for good.
$catalog_bin = pg_catalog_bin_ready();
$live_products_sql = $catalog_bin ? " AND (products.recycled = '0')" : '';

// if user requested to export products, then export them
if (($_GET['submit_data'] ?? '') == 'Export Products') {

    // export_products_f.php is also what the File Manager and the
    // spreadsheet writer call, so a workbook and a CSV of the same products
    // cannot disagree. The export reads the whole view, in the list's order.
    require_once(dirname(__FILE__) . '/export_products_f.php');

    // The export's query has no impact score, so that level sorts by
    // the last change instead.
    $export_table = pg_products_export_table(
        $view['where'],
        pg_list_order_by($view['sort_levels'], array('impact' => 'products.timestamp') + pg_product_list_sort_sql()) . ', products.id asc');

    pg_products_export_csv($export_table);

    // if at least 1 product was exported, then log activity
    if (pg_products_export_count($export_table) > 0) {
        log_activity(
            lang(array('string' => '{var:1} product(s) were exported', 'vars' => pg_products_export_count($export_table))),
            $_SESSION['sessionusername']);
    }

// else the user did not select to export products, so just list products
} else {
    // Refresh stale SEO scores before the views are counted and the list is
    // fetched (a weak-score view counts only current scores) - newest records
    // first, since those are the likeliest to be on the first screen - capped
    // per request so a large catalog cannot stall the page; leftovers are
    // covered by the nightly job and the refresh button on the Pages screen.
    if (pg_seo_schema_ready()) {
        $stale_product_ids = array();
        $stale_result = mysqli_query(db::$con, "SELECT id FROM products WHERE seo_analysis_current = 0 ORDER BY timestamp DESC LIMIT 200") or output_error('Query failed.');

        while ($stale_row = mysqli_fetch_assoc($stale_result)) {
            $stale_product_ids[] = $stale_row['id'];
        }

        if ($stale_product_ids) {
            // Budgeted for the same reason as the pages screen: this is
            // synchronous work inside the visitor's request.
            pg_seo_recalculate('product', $stale_product_ids, 3);
        }
    }

    // The filter menu, each view with its count.
    $output_filter_options = '';
    $all_products = null;

    foreach (pg_product_list_filters() as $option => $option_view) {
        // The Actions After an Order view lists every product, as All Products does.
        if (($option_view['where'] === '') && ($all_products !== null)) {
            $count = $all_products;
        } else {
            $count = (int) db_value('SELECT COUNT(id) FROM products WHERE ' . (($option_view['where'] !== '') ? $option_view['where'] : '1 = 1') . $live_products_sql);

            if ($option_view['where'] === '') {
                $all_products = $count;
            }
        }

        if (!pg_product_list_filter_offered($option_view, $count, $option == $filter)) {
            continue;
        }

        $output_filter_options .= '<option value="' . h($option) . '"' . (($option == $filter) ? ' selected="selected"' : '') . '>' . h($option_view['label']) . ' (' . pg_format_number($count, 0) . ')</option>';
    }

    // The list table driver prints the first rows; the next ones come from
    // its list_table_rows action (includes/panel/lists.php) as the list
    // scrolls. A cell of an editable column changes in place in its quick
    // edit mode, on this screen's pg_list_edit_request() endpoint above.
    // An address with quick=1 (the dashboard's "Add stock") opens the list
    // with quick edit on, for this visit only.
    $list_source = pg_product_list_source($user, array('filter' => $filter, 'quick' => (($_GET['quick'] ?? '') === '1')));

    if ($list_source === null) {
        output_error(lang('Access denied'));
    }

    $list_page = pg_list_table_page($list_source, array(), null);

    if ($list_page === false) {
        output_error(lang('Query failed.'));
    }

    // The views of what runs out leave out what lies closed to sale.
    $output_closed_note = '';

    if (in_array($filter, array('low_stock_products', 'out_of_stock_products'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_closed_report.php');
        $output_closed_note = pg_stock_closed_note(pg_stock_closed_sum()['pieces']);
        $output_closed_note = ($output_closed_note !== '') ? '<p class="form-text">' . h($output_closed_note) . '</p>' : '';
    }

    // The bulk actions sit in the list's selection bar, which shows while
    // rows are selected, and post the selection to edit_products.php, which
    // reads it with the list's own query and rights. Modify Selected first
    // asks for the changes in its dialog, whose Save submits the form.
    $output_bulk_buttons = '<button type="button" value="Modify Selected" class="no-submit btn btn-sm btn-solid theme-primary" data-pg-modify-open><i class="bi bi-pencil me-1" aria-hidden="true"></i>' . lang('Modify Selected') . '</button>'
        . '<button type="button" value="Delete Selected" class="btn btn-sm btn-solid theme-danger" data-confirm-content="' . h($catalog_bin ? lang(array('string' => 'Selected {var:1} will be moved to the Recycle Bin. They can be restored from the Recycle Bin in the Catalog Manager.', 'vars' => array(lang('products')))) : lang(array('string'=>'WARNING: Selected {var:1} will be permanently deleted.','vars'=>array(lang('products'))))) . '"><i class="bi bi-trash me-1" aria-hidden="true"></i>' . lang('Delete Selected') . '</button>';

    // Pictures on another site are copied by a press of their own, which
    // asks nothing: the products show what they show until a file is here.
    $copy_refusal = '';

    if ($filter === 'outside_picture_products') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_picture_copy.php');
        $copy_refusal = pg_product_pictures_copy_refusal();

        if ($copy_refusal === '') {
            $output_bulk_buttons = '<button type="submit" formaction="copy_product_pictures.php" class="pg-button pg-button-sm"><i class="bi bi-cloud-download" aria-hidden="true"></i>' . lang('Copy into Files') . '</button>' . $output_bulk_buttons;
        }
    }

    $output = '
    <div class="row">
            <div class="col-12">
                ' . pg_screen_toolbar(array(
                    'primary'   => array('label' => lang('Create'), 'url' => 'add_product.php', 'icon' => 'bi-plus-circle'),
                    'secondary' => array(
                        '<a class="btn btn-sm btn-text theme-secondary" href="view_products.php?mode=variant_sets"><i class="bi bi-grid me-2" aria-hidden="true"></i>' . lang('Variant Sets') . '</a>',
                        '<a class="btn btn-sm btn-text theme-secondary" href="import_products.php"><i class="bi bi-box-arrow-in-right me-2" aria-hidden="true"></i>' . lang('Import') . '</a>',
                        '<form id="export_form" class="disable_shortcut d-inline-block" method="get"><input type="hidden" name="filter" value="' . h($filter) . '"><button type="submit" name="submit_data" value="Export Products" class="btn btn-sm btn-text theme-secondary"><i class="bi bi-file-earmark-arrow-down me-2" aria-hidden="true"></i>' . lang('Export') . '</button></form>',
                    ),
                    'search'    => array(
                        pg_list_table_search_box('view_products'),
                        pg_list_sort_menu('view_products.php', $view['sort_columns'], $view['sort_levels'], $view['sort_default']),
                        '<form id="search_form" action="view_products.php" method="get" class="search_form">
                            <div class="input-group input-group-sm">
                                <label class="input-group-text" title="' . h(lang('Products shown')) . '" for="filter_select"><i class="bi bi-eye" aria-hidden="true"></i></label>
                                <select id="filter_select" aria-label="' . h(lang('Products shown')) . '" name="filter" class="form-control" title="' . lang('Products shown') . '" onchange="submit_form(\'search_form\')">' . $output_filter_options . '</select>
                            </div>
                        </form>',
                    ),
                )) . '
                ' . $output_closed_note . '
                <form name="form" id="view_products_form" action="edit_products.php" method="post" class="disable_shortcut">
                    ' . get_token_field() . '
                    <input type="hidden" name="action">
                    <input type="hidden" name="selection">
                    <input type="hidden" name="list_params" value="' . h(encode_json(array('filter' => $filter))) . '">
                    ' . pg_list_table_html($list_source, $list_page, $view['heading'], $output_bulk_buttons) . '
                </form>
            </div>
        </div>
        ' . pg_seo_render_run_script() . '
        ' . pg_product_modify_dialog('view_products_form') . '
    ';

    // What a barcode label needs besides the product, which its button
    // carries (pgPrintProductBarcode()).
    $barcode_print_js = '';
    if (defined('BARCODE_ENABLED') && BARCODE_ENABLED) {
        $barcode_print_js = '
        <script>
        window._pgViewBarcodeOpts = {
            labelTemplate: ' . json_encode(BARCODE_LABEL_TEMPLATE ?: null) . '
        };
        </script>';
    }

    // The list named to the assistant: its heading and the products shown.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
    pg_assistant_panel_view($view['heading'], array(
        lang('Products shown') => ($filter !== 'all_products') ? (pg_product_list_filters()[$filter]['label'] ?? '') : '',
    ));

    // The messages are drawn after the frame has begun: before it they print
    // as site markup, whose warning cannot be read on the dark panel.
    print
    pg_page_shell(
        array(
            'title'=> lang('Products'),
            'extra classes'=>'products pg-measure-list',
            'icon'=>'store',
            'heading'=>$view['heading'],
            'heading_description' => $view['subheading'],
            'head' => (defined('BARCODE_ENABLED') && BARCODE_ENABLED ?
                '<script src="assets/lib/JsBarcode/JsBarcode.all.min.js"></script>' : '')
        )
    ) . '<main id="content" class="container-fluid">
        <div class="row">
            <div class="col-12">
                ' . $liveform->output_errors() . '
                ' . $liveform->get_warnings() . '
                ' . pg_product_pictures_fetch_notice() . '
                ' . (($copy_refusal !== '') ? liveform::alert_box('software_warning', 'warning', '<p class="mb-0">' . h($copy_refusal) . '</p>', true) : '') . '
                ' . $liveform->output_notices() . '
                ' . pg_product_list_store_no_zone_notice() . '
            </div>
        </div>' . $output . $barcode_print_js . ($view['show_image'] ? _pg_lightbox_assets_once() : '') . '</main>
    <script>
        // The bulk actions post what the list has selected (edit_products.php
        // resolves it with the list\'s own query and the user\'s rights).
        (function () {
            var root = document.querySelector(\'.pg-list-table[data-pg-list-table="view_products"]\');

            if (root) {
                root.addEventListener(\'pg-list-table:selection\', function (event) {
                    document.form.selection.value = JSON.stringify(event.detail.payload);
                });
            }
        }());
    </script>
    ' . pg_js_bundle_tags('assets/js/pg_list_table.min.js') . '
    ' . output_footer();
    $liveform->remove_form('view_products');
}
