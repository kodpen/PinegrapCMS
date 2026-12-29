<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - stock and cost.
 *
 * What each product has cost the store - the weighted average of the goods
 * on hand and the last purchase price - and what the stock on hand is worth
 * at that average, in the base currency; below it the movements the ERP's
 * documents made. The arithmetic lives in includes/erp/stock.php. Add
 * product_id= to the address to follow one product's movements.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
if (!validate_erp_access($user)) {
    exit();
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_stock_list.php');
include_once('liveform.class.php');
$liveform = new liveform('erp_stock');
$readonly = defined('USER_ERP_READONLY') && USER_ERP_READONLY;

if (!erp_stock_ready()) {
    $liveform->mark_error('', lang('Stock and cost come with the software update; run the update to use this screen.'));
}

// ?view=costs is the Opening costs screen, for who may write.
if (!$readonly && (($_GET['view'] ?? '') === 'costs') && erp_stock_ready()) {
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/account_form.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_openings.php');
    erp_openings_costs_screen($user);
    exit();
}

// A move whose request ended before the count changed is counted now, so the
// figures below are the counts as they are.
erp_stock_apply_pending();

// One value only: an array (?product_id[]=x) cast to 1 and showed the
// first product's moves.
$product_id = max(0, is_scalar($_GET['product_id'] ?? null) ? (int) $_GET['product_id'] : 0);
$only_supplier = (($_GET['show'] ?? '') === 'supplier') && ($product_id === 0);
$moves = erp_stock_recent_moves($product_id, 200);
$kinds = erp_stock_kinds();

// The list with its first rows; the next ones come as it scrolls
// (includes/fn/erp_stock_list.php). The products whose count is a supplier's
// are worth nothing here; ?show=supplier lists them alone.
$list_source = pg_erp_stock_list_source($user, array('show' => $only_supplier ? 'supplier' : ''));

if ($list_source === null) {
    exit();
}

$list_page = pg_list_table_page($list_source, array());

if ($list_page === false) {
    output_error(lang('Query failed.'));
}

// Of every costed product, whatever the list shows or has read.
$figures = pg_erp_stock_list_figures();
$supplier_count = $figures['supplier'];
$closed_units = $figures['closed_units'];
$total = $figures['worth'];

// The product whose movements are shown; one that is gone says so.
$product_title = '';

if ($product_id > 0) {
    $product_row = db_item("SELECT name AS product_sku, short_description AS product_name FROM products WHERE id = '" . $product_id . "' LIMIT 1");
    $product_title = is_array($product_row) ? erp_stock_product_label($product_row) : '';

    if ($product_title === '') {
        $product_title = lang('Product not found.');
    }
}

$output_moves = '';
$costless = erp_profit_costless_products(array_column($moves, 'product_id'));
$moves_makes = erp_makes_of_items(array_column(array_filter($moves, function ($move) {
    return in_array((string) $move['kind'], array('make_out', 'make_in', 'make_undo'), true);
}), 'line_id'));

foreach ($moves as $move) {
    $name = (trim((string) $move['product_name']) !== '') ? (string) $move['product_name'] : (string) $move['product_sku'];
    $document = (trim((string) $move['full_number']) !== '') ? (string) $move['full_number'] : ('#' . (int) $move['invoice_id']);
    $cost_texts = erp_stock_move_cost_texts($move, $costless);
    // A make's move names no invoice but its make.
    $make = ((int) $move['invoice_id'] === 0) ? ($moves_makes[(int) $move['line_id']] ?? null) : null;
    $output_document = ((int) $move['invoice_id'] > 0)
        ? '<a class="pg-link-body-emphasis" href="edit_erp_invoice.php?id=' . (int) $move['invoice_id'] . '">' . h($document) . '</a>'
        : (($make !== null) ? '<a class="pg-link-body-emphasis" href="erp_make.php?id=' . $make['id'] . '">' . h($make['number']) . '</a>' : '—');

    $output_moves .= '
        <tr>
            <td class="align-middle text-nowrap" data-sort="' . h(str_replace('-', '', (string) $move['doc_date'])) . sprintf('%07d', (int) $move['id'] % 10000000) . '">' . h(prepare_form_data_for_output((string) $move['doc_date'], 'date')) . '</td>
            <td class="align-middle text-nowrap">' . $output_document . '</td>
            <td class="align-middle">' . h($kinds[(string) $move['kind']] ?? (string) $move['kind']) . '</td>
            <td class="align-middle"><a class="pg-link-body-emphasis" href="erp_stock.php?product_id=' . (int) $move['product_id'] . '#erp_stock_moves">' . h($name) . '</a>' . erp_line_code_html($move['product_sku'], $name) . '</td>
            <td class="align-middle" data-sort="' . sprintf('%.4F', (((string) $move['direction'] === 'in') ? 1 : -1) * (float) $move['quantity']) . '">' . h(erp_stock_effect_text($move)) . '</td>
            <td class="align-middle text-end text-nowrap" data-sort="' . erp_stock_cost_millionths($move, 'unit_cost') . '">' . h($cost_texts['unit']) . '</td>
            <td class="align-middle text-end text-nowrap" data-sort="' . (int) $move['cost_total'] . '">' . h($cost_texts['total']) . '</td>
        </tr>';
}

if ($output_moves === '') {
    $output_moves = pg_table_empty_row(7, lang('No movement yet. A purchase invoice with lines linked to products brings goods in.'));
}

$uncosted = erp_stock_uncosted_count();
$output_notes = '';

// The products at or below their minimum, the furthest below first.
$output_low = '';
$low_products = function_exists('erp_stock_low_products') ? erp_stock_low_products(20) : array();

if (!empty($low_products)) {
    $low_count = erp_stock_low_count();
    $closed_note = pg_stock_closed_note(pg_stock_closed_sum()['pieces']);
    $low_rows = '';

    foreach ($low_products as $low) {
        $low_rows .= '
            <tr>
                <td><a class="pg-link-body-emphasis" href="erp_stock.php?product_id=' . (int) $low['product_id'] . '#erp_stock_moves">' . h(erp_stock_product_label($low)) . '</a></td>
                <td class="text-end fg-danger fw-bold">' . h(erp_quantity_text($low['inventory_quantity'])) . '</td>
                <td class="text-end">' . h(erp_quantity_text($low['min_quantity'])) . '</td>
            </tr>';
    }

    $output_low = '
            <div class="card pg-card erp-list-card my-7 border-subtle-danger">
                <div class="card-header bg-reset border-0 d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <h2 class="pg-title-section fg-danger mb-0"><i class="bi bi-exclamation-triangle me-3" aria-hidden="true"></i>' . h(lang(array('string' => 'Low stock: {var:1} product(s)', 'vars' => $low_count))) . '</h2>
                    <a class="pg-button pg-button-quiet m-1" href="erp_stock_minimums.php?show=low">' . lang('All of them') . '</a>
                </div>
                <div class="card-body p-0 table-responsive">
                    <table class="table erp-list-table align-middle mb-0">
                        <thead><tr><th>' . lang('Product') . '</th><th class="text-end">' . lang('Stock') . '</th><th class="text-end">' . lang('Minimum') . '</th></tr></thead>
                        <tbody>' . $low_rows . '</tbody>
                    </table>
                </div>' . (($closed_note !== '') ? '
                <div class="form-text px-5 pb-5">' . h($closed_note) . '</div>' : '') . '
            </div>';
}

if (!erp_stock_documents_on() && erp_stock_ready()) {
    $output_notes .= '<div class="form-text px-5 pb-3">' . lang('Documents do not change stock counts (Site Settings › Accounting › Sales); costs are still kept.') . '</div>';
}

if ($uncosted > 0) {
    $output_notes .= '<div class="form-text px-5 pb-5">' . h(lang(array('string' => '{var:1} product(s) that track stock have no cost yet. A purchase invoice gives them one; the cost of what you already had goes in under Opening costs.', 'vars' => $uncosted))) . '</div>';
}

echo
pg_page_shell(array(
        'title' => lang('Stock and cost'),
        'extra classes' => 'erp erp_stock pg-measure-list',
        'icon' => 'erp',
        'heading' => lang('Stock and cost'),
        'heading_description' => lang('What each product has cost and what the stock on hand is worth at that cost, in the base currency; with the movements the documents made.'),
        // One product's movements go back to the whole stock.
        'cancel' => (($product_id > 0) || $only_supplier) ? array('enable' => 'true', 'url' => 'erp_stock.php', 'title' => lang('Stock and cost')) : false,
        'breadcrumb' => ($product_id > 0) ? array(
            array('label' => lang('Stock and cost'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_stock.php'),
            array('label' => $product_title),
        ) : ($only_supplier ? array(
            array('label' => lang('Stock and cost'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_stock.php'),
            array('label' => lang('At the supplier')),
        ) : array()),
    )) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '

            <nav id="button_bar" class="pg-toolbar navigation" aria-label="' . lang('Button Bar') . '">
                ' . (!$readonly ? '<a class="pg-button pg-button-quiet" href="add_erp_manual_invoice.php?direction=purchase"><i class="bi bi-bag-plus" aria-hidden="true"></i>' . lang('New purchase invoice') . '</a>' : '') . '
                ' . ((!$readonly && erp_stock_ready()) ? '<a class="pg-button pg-button-quiet" href="erp_stock.php?view=costs"><i class="bi bi-tag" aria-hidden="true"></i>' . lang('Opening costs') . '</a>' : '') . '
                ' . ((function_exists('erp_stock_minimums_ready') && erp_stock_minimums_ready()) ? '<a class="pg-button pg-button-quiet" href="erp_stock_minimums.php"><i class="bi bi-sliders" aria-hidden="true"></i>' . lang('Minimum stock') . '</a>' : '') . '
                ' . ((function_exists('erp_stock_counts_ready') && erp_stock_counts_ready()) ? '<a class="pg-button pg-button-quiet" href="erp_stock_counts.php"><i class="bi bi-upc-scan" aria-hidden="true"></i>' . lang('Stock counts') . '</a>' : '') . '
                ' . (erp_make_ready() ? '<a class="pg-button pg-button-quiet" href="erp_makes.php"><i class="bi bi-box-seam" aria-hidden="true"></i>' . lang('Make entries') . '</a>' : '') . '
                <div class="pg-toolbar-grow"></div>
                ' . pg_list_table_search_box('erp_stock') . '
                ' . pg_list_sort_menu('erp_stock.php', pg_list_table_sort_columns($list_source['columns']), $list_source['levels'], pg_erp_stock_list_default_sort(), $only_supplier ? array('show' => 'supplier') : (($product_id > 0) ? array('product_id' => $product_id) : array())) . '
                <div class="pg-text-meta w-100">
                    ' . h(lang(array('string' => '{var:1} product(s) with a cost; stock on hand worth {var:2}', 'vars' => array($figures['products'], erp_money_out($total['total']))))) . '
                    ' . (($closed_units > 0) ? '<div>' . h(pg_stock_closed_split_text(erp_money_out($total['sale']), erp_money_out($total['closed']), $closed_units)) . '</div>' : '') . '
                    ' . (($supplier_count > 0) ? '<div><a class="pg-link-body-emphasis" href="erp_stock.php?show=supplier">' . h(erp_stock_supplier_note($supplier_count)) . '</a></div>' : '') . '
                </div>
            </nav>
            ' . $output_low . '

            <div class="card my-7">
                ' . pg_list_table_html($list_source, $list_page, lang('Stock and cost')) . '
                ' . $output_notes . '
            </div>

            <div class="card pg-card erp-list-card my-7" id="erp_stock_moves">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . (($product_id > 0)
                        ? h(lang(array('string' => 'Movements: {var:1}', 'vars' => $product_title)))
                        : lang('Stock movements')) . '</h2>
                <div class="card-body p-0 table-responsive">
                    <table class="table erp-list-table table-hover align-middle mb-0" data-pg-sort>
                        <thead>
                            <tr>
                                <th>' . lang('Date') . '</th>
                                <th>' . lang('Document') . '</th>
                                <th>' . lang('Movement') . '</th>
                                <th>' . lang('Product') . '</th>
                                <th>' . lang('Stock') . '</th>
                                <th class="text-end">' . lang('Unit cost') . '</th>
                                <th class="text-end">' . lang('Cost') . '</th>
                            </tr>
                        </thead>
                        <tbody>' . $output_moves . '</tbody>
                    </table>
                </div>
                <div class="form-text px-5 pb-5">' . lang('The latest 200 movements, newest first. A sales invoice raised from an order moves nothing here: the order took the goods out of stock.') . '</div>
            </div>
        </div>
    </div>
</main>
' . pg_js_bundle_tags('assets/js/pg_list_table.min.js') .
output_footer();

$liveform->remove_form();
