<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - one stock count: scan the shelf, correct the counts, apply them. A
 * scanner types the code and Enter, which sends the form; the page comes back
 * with the cursor in the box for the next read. The work lives in
 * includes/erp/stock_counts.php.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_count_screen.php');
include_once('liveform.class.php');
$liveform = new liveform('erp_stock_count');

$count_id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;
$count = erp_stock_count($count_id);

if ($count === null) {
    output_error(lang('The count could not be found.') . ' <a href="erp_stock_counts.php">' . lang('Stock counts') . '</a>');
    exit();
}

$self = PATH . SOFTWARE_DIRECTORY . '/erp_stock_count.php?id=' . $count_id;
$readonly = defined('USER_ERP_READONLY') && USER_ERP_READONLY;
$open = ((string) $count['status'] === 'open') && !$readonly;

if ($_POST) {
    validate_token_field();

    // Every field of the forms but the counted list is one value. One posted
    // as an array counts as not given: (string) read the code and the
    // quantity as "Array" with a notice.
    pg_request_single_values(array('erp_action', 'code', 'quantity', 'set'));

    $action = (string) ($_POST['erp_action'] ?? 'scan');

    // The figure each box showed when the screen was drawn: only the boxes
    // the operator changed are saved, so reads scanned on this count since
    // the screen was opened are not set back.
    $counted_shown = is_array($_POST['counted_shown'] ?? null) ? $_POST['counted_shown'] : array();

    if ($action === 'scan') {
        // Corrections typed in the list and not saved yet come with the scan.
        if (isset($_POST['counted'])) {
            $saved = erp_stock_count_screen_save($count_id, (array) $_POST['counted'], $counted_shown);

            if (!$saved['success']) {
                $liveform->mark_error('_error', h($saved['error']));
            }
        }

        $quantity = erp_stock_count_scan_quantity((string) ($_POST['quantity'] ?? ''));

        if ($quantity === null) {
            $liveform->mark_error('code', h(lang('A count is a whole number of pieces.')));
            go($self);
        }

        $refusal = erp_stock_count_code_refusal((string) ($_POST['code'] ?? ''));

        if ($refusal !== '') {
            $liveform->mark_error('code', h($refusal));
            go($self);
        }

        $scanned = erp_stock_count_scan($count_id, (string) ($_POST['code'] ?? ''), $quantity, !empty($_POST['set']));

        if ($scanned['success']) {
            $liveform->add_notice(h(lang(array('string' => '{var:1}: {var:2} counted.', 'vars' => array($scanned['product'], erp_quantity_text($scanned['counted']))))));
        } else {
            $liveform->mark_error('code', h($scanned['error']));
        }

        go($self);
    }

    if ($action === 'save') {
        $saved = erp_stock_count_screen_save($count_id, (array) ($_POST['counted'] ?? array()), $counted_shown);

        if (!$saved['success']) {
            $liveform->mark_error('_error', h($saved['error']));
        } else {
            $liveform->add_notice(h(lang('The counts were saved.')));
        }

        go($self);
    }

    if ($action === 'apply') {
        // What is typed in the boxes counts as saved: the operator applies
        // what the screen shows.
        if (isset($_POST['counted'])) {
            $saved = erp_stock_count_screen_save($count_id, (array) $_POST['counted'], $counted_shown);

            if (!$saved['success']) {
                $liveform->mark_error('_error', h($saved['error']));
                go($self);
            }
        }

        $applied = erp_stock_count_apply($count_id, (int) $user['id']);

        if (!$applied['success']) {
            $liveform->mark_error('_error', h($applied['error']));
            go($self);
        }

        log_activity(lang(array('string' => 'erp stock count ({var:1}) was applied: {var:2} of {var:3} product(s) changed', 'vars' => array((string) $count['title'], $applied['changed'], $applied['lines']))), $_SESSION['sessionusername']);
        $liveform->add_notice(h(lang(array('string' => 'The count was applied: the stock of {var:1} of {var:2} product(s) changed.', 'vars' => array($applied['changed'], $applied['lines'])))));

        foreach (pg_stock_waiting_texts() as $waiting_text) {
            $liveform->add_notice(h($waiting_text));
        }

        if ($applied['skipped'] > 0) {
            $liveform->add_warning(h(lang(array('string' => '{var:1} product(s) on the count were left as they are: they no longer track stock or are bundles now.', 'vars' => $applied['skipped']))));
        }

        $above = erp_stock_count_above_notice($applied['above']);

        if ($above !== '') {
            $liveform->add_warning(h($above));
        }
        go($self);
    }

    if ($action === 'cancel') {
        if (erp_stock_count_cancel($count_id)) {
            log_activity(lang(array('string' => 'erp stock count ({var:1}) was cancelled', 'vars' => (string) $count['title'])), $_SESSION['sessionusername']);
            $liveform->add_notice(h(lang('The count was cancelled; no stock was changed.')));
        } else {
            $liveform->mark_error('_error', h(lang('Only an open count can be changed.')));
        }

        go($self);
    }

    go($self);
}

$statuses = erp_stock_count_statuses();
$status = $statuses[(string) $count['status']] ?? array((string) $count['status'], 'secondary');
$applied = ((string) $count['status'] === 'applied');
$items = erp_stock_count_items($count_id);
$bundles = pg_bundle_ids_among(array_column($items, 'product_id'));

// What an applied count really changed, where the stock history knows it.
$moved = $applied ? erp_stock_count_moved($count) : null;

// With several stock locations the count is of all of them together.
$stock_locations = $open ? pg_stock_locations() : array();
$locations_text = erp_stock_count_locations_text($stock_locations);

// The products some order already waits for, read once for the open count.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');
$waiting_ids = $open ? array_flip(array_column(pg_stock_waiting_lines(array_column($items, 'product_id')), 'product_id')) : array();

// The pieces orders hold on the shelf, read once for the lines whose note
// names them.
$held = $open ? pg_stock_count_held(array_column($items, 'product_id')) : array();

$output_rows = '';
$value_lines = array();
$total_diff = 0;
$unkept = 0;

foreach ($items as $item) {
    $name = (trim((string) $item['product_name']) !== '') ? (string) $item['product_name'] : (string) $item['product_sku'];
    $system = $applied ? (int) $item['system_before'] : (int) $item['inventory_quantity'];
    // A product that stopped tracking stock or became a bundle while the
    // count was open is not applied: it has no difference to set.
    $skip = erp_stock_count_line_skip((string) $item['inventory'] === '1', isset($bundles[(int) $item['product_id']]));

    // One the apply did change shows it, whatever became of it since.
    if (isset($moved[(int) $item['product_id']])) {
        $skip = '';
    }

    // The difference is what the apply changes (or changed): the count
    // moved by what was sold or received since the line was counted.
    $scan_stock = erp_stock_count_line_scan_stock($item);
    $diff = ($skip === '') ? erp_stock_count_target((int) $item['counted'], $scan_stock, $system) - $system : 0;
    $note = '';
    $places = '';
    $waiting_note = '';

    if ($applied && ($skip === '')) {
        list($diff, $note) = erp_stock_count_line_made($moved, (int) $item['product_id'], $system, $diff);
        $note = (($note === '') && ($scan_stock !== null)) ? erp_stock_count_applied_note((int) $item['counted'], $system + $diff) : $note;
    }

    $total_diff += abs($diff);

    if ($open && ($skip === '')) {
        $places = ($locations_text !== '') ? erp_stock_count_places_text($stock_locations, pg_stock_rows((int) $item['product_id']), $system) : '';
        $note = erp_stock_count_line_note((int) $item['counted'], $scan_stock, $system, $held[(int) $item['product_id']]);
        $unkept += ($scan_stock === null) ? 1 : 0;

        // Pieces the apply brings in go to the orders that already wait.
        if (($diff > 0) && isset($waiting_ids[(int) $item['product_id']])) {
            $given = array_sum(array_column(pg_stock_waiting_plan_now((int) $item['product_id'], $system + $diff), 'units'));
            $waiting_note = erp_stock_count_waiting_note($given, $system + $diff);
        }
    }

    $value = erp_stock_count_value(erp_stock_cost((int) $item['product_id']), $diff, BASE_CURRENCY_CODE);
    $value_lines[] = array('diff' => $diff, 'value' => $value);

    $output_rows .= '
        <tr>
            <td class="text-wrap text-break" style="max-width:14rem">' . h($name) . ((trim((string) $item['product_sku']) !== '' && trim((string) $item['product_sku']) !== trim($name)) ? '<div class="pg-text-2 font-monospace">' . h((string) $item['product_sku']) . '</div>' : '') . '</td>
            <td class="text-end" data-sort="' . $system . '">' . h(erp_quantity_text($system)) . (($skip !== '') ? '<div class="pg-text-2 fg-warning">' . h(erp_stock_count_line_skip_text($skip)) . '</div>' : '') . (($places !== '') ? '<div class="pg-text-2 fg-secondary">' . h($places) . '</div>' : '') . (($note !== '') ? '<div class="pg-text-2 fg-secondary">' . h($note) . '</div>' : '') . (($waiting_note !== '') ? '<div class="pg-text-2 fg-secondary">' . h($waiting_note) . '</div>' : '') . '</td>
            <td style="width:6rem" data-sort="' . (int) $item['counted'] . '">' . ($open
                ? '<input type="text" class="form-control form-control-sm text-end" name="counted[' . (int) $item['product_id'] . ']" value="' . (int) $item['counted'] . '" inputmode="numeric" maxlength="7" aria-label="' . h(lang('Counted')) . '" />'
                    . '<input type="hidden" name="counted_shown[' . (int) $item['product_id'] . ']" value="' . (int) $item['counted'] . '" />'
                : '<span class="d-block text-end">' . h(erp_quantity_text((int) $item['counted'])) . '</span>') . '</td>
            <td class="text-end fw-semibold ' . (($diff < 0) ? 'fg-danger' : (($diff > 0) ? 'fg-success' : 'fg-secondary')) . '" data-sort="' . $diff . '">' . (($skip !== '') ? '&ndash;' : (($diff > 0) ? '+' : '') . h(erp_quantity_text($diff))) . '</td>
            ' . erp_stock_count_value_cell($diff, $value) . '
        </tr>';
}

// The lines of products deleted since, so the count tells the same number of
// products as the list of counts.
$gone = erp_stock_count_gone_items($count_id);

foreach ($gone as $item) {
    $row = erp_stock_count_gone_row($item, (string) $count['status'], $moved);
    $total_diff += abs($row['diff']);
    $value = erp_stock_count_value(erp_stock_cost((int) $item['product_id']), $row['diff'], BASE_CURRENCY_CODE);
    $value_lines[] = array('diff' => $row['diff'], 'value' => $value);
    $output_rows .= '
        <tr>
            <td class="text-wrap text-break fg-secondary" style="max-width:14rem">' . h($row['name']) . '</td>
            <td class="text-end" data-sort="' . (int) $row['system'] . '">' . (($row['system'] === null) ? '&ndash;' : h(erp_quantity_text($row['system']))) . (($row['note'] !== '') ? '<div class="pg-text-2 fg-secondary">' . h($row['note']) . '</div>' : '') . '</td>
            <td style="width:6rem" data-sort="' . $row['counted'] . '"><span class="d-block text-end">' . h(erp_quantity_text($row['counted'])) . '</span></td>
            <td class="text-end fw-semibold ' . (($row['diff'] < 0) ? 'fg-danger' : (($row['diff'] > 0) ? 'fg-success' : 'fg-secondary')) . '" data-sort="' . $row['diff'] . '">' . ($applied ? (($row['diff'] > 0) ? '+' : '') . h(erp_quantity_text($row['diff'])) : '&ndash;') . '</td>
            ' . erp_stock_count_value_cell($row['diff'], $value) . '
        </tr>';
}

if ($output_rows === '') {
    // Only an open count the user can change has the scan form above.
    $output_rows = '<tr data-pg-sort-fixed><td colspan="5" class="text-center fg-secondary py-7">'
        . ($open ? lang('Nothing counted yet. Scan a barcode or type a product code above.') : lang('There is no product on this count.')) . '</td></tr>';
}

$values = erp_stock_count_value_totals($value_lines);

// The dates the Summary shows; a count not applied has no applied date.
$created_at = prepare_form_data_for_output(date('Y-m-d H:i:s', (int) $count['created_at']), 'date and time');
$applied_at = ((int) $count['applied_at'] > 0) ? prepare_form_data_for_output(date('Y-m-d H:i:s', (int) $count['applied_at']), 'date and time') : '';
$applied_by = $applied_at ? (string) db_value("SELECT user_username FROM user WHERE user_id = '" . (int) $count['applied_by'] . "'") : '';

$form_action = function ($action, $label, $class, $icon, $confirm) use ($count_id) {
    return '<form method="post" action="erp_stock_count.php" class="d-inline disable_shortcut">' . get_token_field()
        . '<input type="hidden" name="id" value="' . $count_id . '" /><input type="hidden" name="erp_action" value="' . $action . '" />'
        . '<button type="submit" class="btn btn-sm ' . $class . '" data-confirm-content="' . h($confirm) . '"><i class="bi ' . $icon . ' me-1" aria-hidden="true"></i>' . $label . '</button></form>';
};

echo
pg_page_shell([
    'title' => h((string) $count['title']),
    'extra classes' => 'erp erp_stock pg-measure-edit',
    'icon' => 'erp',
    'heading' => h((string) $count['title']) . ' <span class="badge theme-' . h($status[1]) . ' ms-1 align-middle fs-md">' . h($status[0]) . '</span>',
    'heading_description' => $applied
        ? lang('Applied: the stock of the products below was set to what was counted, keeping what was sold or received after each product was counted. The stock column is what the store had before.')
        : (((string) $count['status'] === 'cancelled')
            ? lang('This count was cancelled; no stock was changed.')
            : ($open
                ? lang('Scan each piece, or type a code and a quantity. The stock column is what the store has now; applying sets it to what was counted, keeping what was sold or received after each product was counted.')
                : lang('This count is open; you can view it but not change it. The stock column is what the store has now.'))),
    'cancel' => array('enable' => 'true', 'url' => 'erp_stock_counts.php'),
    'breadcrumb' => array(
        array('label' => lang('Stock counts'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_stock_counts.php'),
        array('label' => (string) $count['title']),
    ),
]) . '
<main id="content" class="container-fluid">
    ' . ($open ? pg_screen_toolbar(array(
        'secondary' => $form_action('cancel', lang('Cancel the count'), 'btn-text theme-secondary', 'bi-x-circle', lang('Cancel this count? No stock is changed.')),
    )) : '') . '
    ' . $liveform->output_errors() . '
    ' . $liveform->get_warnings() . '
    ' . $liveform->output_notices() . '
    ' . (($locations_text !== '') ? '<div class="alert theme-info mb-7" role="note">' . h($locations_text) . '</div>' : '') . '
    <div class="row">
        <div class="col-12 lg:col-8 2xl:col-9 order-1">
            ' . ($open ? '<form method="post" action="erp_stock_count.php" id="erp_stock_count_scan" class="card mb-7 disable_shortcut" autocomplete="off">
                ' . get_token_field() . '
                <input type="hidden" name="id" value="' . $count_id . '" />
                <input type="hidden" name="erp_action" value="scan" />
                <h2 class="card-header bg-reset border-0 pg-title-section">
                    ' . lang('Scan') . '
                </h2>
                <div class="card-body pt-0">
                    <div class="row g-3 align-items-end">
                    <div class="col-12 md:col-4">
                        <label class="form-label" for="code">' . lang('Barcode or product code') . '</label>
                        <label class="form-control form-control-lg form-adorn">
                            <span class="form-adorn-text" aria-hidden="true"><i class="bi bi-upc-scan"></i></span>
                            <input type="text" class="form-ghost" id="code" name="code" maxlength="100" autofocus required />
                        </label>
                    </div>
                    <div class="col-6 md:col-3">
                        <label class="form-label" for="quantity">' . lang('Quantity') . '</label>
                        <input type="text" class="form-control form-control-lg text-end" id="quantity" name="quantity" inputmode="numeric" maxlength="7" placeholder="1" />
                    </div>
                    <div class="col-6 md:col-4">
                        <div class="form-field mb-3">
                            <input class="check" type="checkbox" id="set" name="set" value="1" />
                            <label class="" for="set">' . lang('Set the count to this quantity') . '</label>
                        </div>
                        <button type="submit" class="btn btn-solid theme-primary w-100">' . lang('Add to the count') . '</button>
                    </div>
                    </div>
                    <p class="form-text mt-3 mb-0">' . lang('Count the pieces of orders waiting to be sent or for their payment too: they stay reserved for those orders.') . '</p>
                </div>
            </form>' : '') . '

            <form method="post" action="erp_stock_count.php" id="erp_stock_count_lines" class="card mb-7">
                ' . get_token_field() . '
                <input type="hidden" name="id" value="' . $count_id . '" />
                    <div class="card-body p-0 table-responsive">
                        <table class="table table-hover align-middle mb-0" data-pg-sort>
                            <thead>
                                <tr>
                                    <th>' . lang('Product') . '</th>
                                    <th class="text-end">' . lang('Stock') . '</th>
                                    <th class="text-end">' . lang('Counted') . '</th>
                                    <th class="text-end">' . lang('Difference') . '</th>
                                    <th class="text-end">' . lang('Value') . '</th>
                                </tr>
                            </thead>
                            <tbody>' . $output_rows . '</tbody>
                        </table>
                    </div>
                    <div class="form-text px-5 pb-5">' . h(lang(array('string' => '{var:1} product(s) on the count; {var:2} piece(s) of difference in all. Products not on the count are left as they are.', 'vars' => array(count($items) + count($gone), erp_quantity_text($total_diff))))) . '</div>
            </form>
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
                                <dt class="fw-normal">' . lang('Status') . '</dt>
                                <dd class="mb-0 text-end"><span class="badge theme-' . h($status[1]) . '">' . h($status[0]) . '</span></dd>
                            </div>
                            <div class="d-flex justify-content-between gap-3 py-2 border-bottom">
                                <dt class="fw-normal">' . lang('Products') . '</dt>
                                <dd class="mb-0 fw-bold text-end">' . (count($items) + count($gone)) . '</dd>
                            </div>
                            <div class="d-flex justify-content-between gap-3 py-2 border-bottom">
                                <dt class="fw-normal">' . lang('Difference') . '</dt>
                                <dd class="mb-0 fw-bold text-end">' . h(erp_quantity_text($total_diff)) . '</dd>
                            </div>
                            ' . erp_stock_count_value_summary($values, $applied, $total_diff > 0) . '
                            <div class="d-flex justify-content-between gap-3 py-2' . ($applied_at ? ' border-bottom' : '') . '">
                                <dt class="fw-normal">' . lang('Created') . '</dt>
                                <dd class="mb-0 text-end">' . h($created_at) . ((string) $count['created_by_name'] !== '' ? '<div class="pg-text-2">' . h((string) $count['created_by_name']) . '</div>' : '') . '</dd>
                            </div>
                            ' . ($applied_at ? '<div class="d-flex justify-content-between gap-3 py-2">
                                <dt class="fw-normal">' . lang('Applied') . '</dt>
                                <dd class="mb-0 text-end">' . h($applied_at) . (($applied_by !== '') ? '<div class="pg-text-2">' . h($applied_by) . '</div>' : '') . '</dd>
                            </div>' : '') . '
                        </dl>
                    </div>
                </div>
            </div>
        </div>
        ' . ($open ? '<div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
            <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                <div class="container">
                    <div class="btn-group flex-wrap justify-content-center">
                        <button type="submit" form="erp_stock_count_lines" name="erp_action" value="save" data-pg-save-shortcut class="btn my-1 btn-outline theme-secondary"' . (empty($items) ? ' disabled' : '') . '><i class="bi bi-save me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Save the counts') . '</span></button>
                        <button type="submit" form="erp_stock_count_lines" name="erp_action" value="apply" class="btn my-1 btn-solid theme-success"' . (empty($items) ? ' disabled' : '') . ' data-confirm-content="' . h(lang('Set the stock of every product on the count to what was counted, keeping what was sold or received after each product was counted? What it had before is kept on the count.')
                            . (($unkept > 0) ? ' ' . lang(array('string' => '{var:1} line(s) were counted before the stock at the scan was kept: they are set to the counted figure.', 'vars' => $unkept)) : '')
                            . (($locations_text !== '') ? ' ' . $locations_text : '')) . '"><i class="bi bi-check2-all me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Apply the count') . '</span></button>
                    </div>
                </div>
            </nav>
        </div>' : '') . '
    </div>
</main>' . ($open ? '
<script>
// The scan form is sent on its own: the boxes of the list that were changed
// and not saved yet go with it, or the page would come back without them.
(function () {
    var scan = document.getElementById("erp_stock_count_scan");

    scan.addEventListener("submit", function () {
        scan.querySelectorAll("[data-count-carried]").forEach(function (field) { field.remove(); });

        document.querySelectorAll("#erp_stock_count_lines input[name^=\"counted[\"]").forEach(function (box) {
            if (box.value === box.defaultValue) {
                return;
            }

            [[box.name, box.value], [box.name.replace("counted[", "counted_shown["), box.defaultValue]].forEach(function (pair) {
                var field = document.createElement("input");
                field.type = "hidden";
                field.name = pair[0];
                field.value = pair[1];
                field.setAttribute("data-count-carried", "");
                scan.appendChild(field);
            });
        });
    });
})();
</script>' : '') .
output_footer();

$liveform->remove_form();
