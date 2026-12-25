<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Import Payments: the list a carrier or a payment service sends with the
 * money it collected is read from a CSV file or a workbook, matched to the
 * orders and shown; nothing is recorded before the confirm. The reading, the
 * matching and the confirm are in includes/fn/order_payments_file.php, the
 * recording is the orders list's Payment Received.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
// A file over post_max_size empties the whole request; say so instead of
// answering with the token page.
pg_upload_refuse_discarded_body();

$user = validate_user();
validate_ecommerce_access($user);

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_payments_file.php');
include_once('liveform.class.php');

$title = lang('Import Payments');
$limits = pg_order_payments_file_limits();
$error = '';
$table = null;
// What the file was read as; the steps after the upload carry it on.
$set = null;

if (!pg_schema_has('orders', 'paid_at')) {
    output_error(lang('Payments cannot be recorded until the software update is finished.') . ' <a href="view_orders.php">' . lang('View Orders') . '</a>');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_token_field();

    if (isset($_POST['table'])) {
        $table = pg_order_payments_file_unpack($_POST['table']);
        $error = ($table === null) ? lang('The file could not be read. Choose it again.') : '';
        $read_as = is_string($_POST['read_as'] ?? null) ? (string) pg_csv_picked_set($_POST['read_as']) : '';
        $set = ($read_as !== '') ? pg_csv_read_state($read_as, 'guess') : null;
    } else {
        $sheet = pg_sheet_import_workbook_answer('file', $error);
        $upload = $_FILES['file'] ?? null;
        $upload_limits = pg_upload_limits();

        if ($error === '') {
            $error = pg_upload_file_refusal($upload, $upload_limits['file_max']);
        }

        if (($error === '') && (!$upload || (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) || !pg_sheet_import_file($upload))) {
            $error = lang('Choose a file.');
        }

        if (($error === '') && ($upload['size'] > $limits['bytes'])) {
            $error = lang(array('string' => 'The file is larger than {var:1}; split it into smaller files.', 'vars' => array(convert_bytes_to_string($limits['bytes']))));
        }

        if ($error === '') {
            $error = pg_sheet_import_workbook_ask('file', $title);
        }

        if ($error === '') {
            $read = pg_order_payments_file_read($upload['tmp_name'], (string) $upload['name'], $sheet, pg_csv_set_posted(), $set);
            $error = $read['error'];
            $table = ($error === '') ? $read['table'] : null;
        }
    }
}

$body = '';
$review = ($table !== null) ? pg_order_payments_file_review($table, $_POST) : null;

if (($review !== null) && (($_POST['step'] ?? '') === 'record')) {
    $done = pg_order_payments_file_record($_POST, $review['receipts'], (int) ($user['id'] ?? 0));
    $error = $done['error'];

    if ($error === '') {
        $list = new liveform('view_orders');

        foreach ($done['texts'] as $text) {
            $list->{'add_' . $text['type']}(h($text['text']));
        }

        // Named before the run, so an order it recorded is not among them.
        $left = array_filter($review['judged']['lines'] ?? array(), function ($line) {
            return $line['reason'] !== '';
        });

        if ($left) {
            $list->add_warning(h(lang(array('string' => '{var:1} line(s) of the file were left as they are: {var:2}', 'vars' => array(pg_format_number(count($left), 0), pg_bulk_result_names(array_map('pg_order_payments_file_line_name', $left)))))));
        }

        go(PATH . SOFTWARE_DIRECTORY . '/view_orders.php');
    }
}

$button = '';

if ($review !== null) {
    $judged = $review['judged'];
    $columns_card = pg_order_payments_file_columns_html($review, $_POST);

    if (!$review['ready'] || ($judged['ask'] !== '')) {
        $body = (!$review['ready'] ? '<div class="alert theme-warning my-7">' . h(lang('Not every column was recognised by its heading. Choose the column of the amounts and that of the tracking or order numbers, then read the file again.')) . '</div>' : '') . $columns_card;
    } else {
        $confirm = '';

        if ($judged['amounts']) {
            $confirm = '<section class="pg-card p-5 my-7" id="order_payments_body" aria-labelledby="payments_confirm">
                <h2 class="pg-title-section mb-4" id="payments_confirm">' . h(lang('Payment Received')) . '</h2>
                ' . pg_order_payments_dialog_body($judged, $review['receipts']) . '
            </section>';
            $button = '<button type="submit" class="pg-button pg-button-fill" id="order_payments_confirm" name="step" value="record"><i class="bi bi-cash-coin" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Record the Payments')) . '</span></button>';
        }

        $body = (!$judged['amounts'] ? '<div class="alert theme-warning my-7">' . h(lang('No line of the file can be recorded. The list below says why.')) . '</div>' : '')
            . pg_order_payments_file_totals_html($judged) . pg_order_payments_file_lines_html($judged) . $confirm . $columns_card;
    }

    $body = '<form action="import_payments.php" method="post" class="disable_shortcut" id="order_payments_form">
        ' . get_token_field() . '
        <input type="hidden" name="table" value="' . h(pg_order_payments_file_pack($table)) . '">
        ' . ((pg_csv_read_text($set) !== '') ? '<input type="hidden" name="read_as" value="' . h($set['encoding']) . '">
        <p class="small mt-7 mb-0"><i class="bi bi-fonts me-1" aria-hidden="true"></i>' . h(pg_csv_read_text($set)) . '</p>' : '') . '
        <div class="row"><div class="col-12 order-1">' . $body . '</div>
        ' . pg_save_bar('<a class="pg-button pg-button-quiet" href="import_payments.php">' . h(lang('Choose another file')) . '</a>' . $button, array('group' => 'd-flex flex-wrap gap-3 justify-content-end')) . '
        </div>
    </form>' . get_date_picker_format() . pg_fields_script() . pg_order_payments_script() . pg_order_payments_file_script(($error !== '') ? $_POST : array());
} else {
    $body = '<form action="import_payments.php" method="post" enctype="multipart/form-data">
        ' . get_token_field() . '
        <section class="pg-card p-5 my-7" aria-labelledby="payments_file">
            <h2 class="pg-title-section mb-2" id="payments_file">' . h(lang('The list of payments')) . '</h2>
            <p class="pg-card-sub mb-5">' . h(lang('One line for each payment, with a tracking number or an order number and the amount collected. The columns may stand in any order and be named in any language. You see what is found before anything is recorded.')) . '</p>
            <label class="pg-field-label" for="file">' . h(lang('File')) . '</label>
            <input type="file" id="file" name="file" class="form-control" accept=".csv,.txt,.tsv,text/csv,text/plain,' . PG_SHEET_IMPORT_ACCEPT . '" required>
            ' . pg_sheet_import_hint() . pg_upload_limit_hint($limits['bytes']) . '
            ' . pg_csv_set_field($_POST['encoding'] ?? '') . '
            <button type="submit" class="pg-button pg-button-fill mt-5"><i class="bi bi-upload" aria-hidden="true"></i>' . h(lang('Read the file')) . '</button>
        </section>
    </form>';
}

print pg_page_shell(array(
    'title' => $title,
    'extra classes' => 'store pg-measure-edit',
    'icon' => 'store',
    'heading' => $title,
    'heading_description' => lang('Record the money a carrier or a payment service collected, from the list it sends.'),
    'cancel' => array('enable' => 'true', 'url' => 'view_orders.php'),
    'breadcrumb' => array(
        array('label' => lang('View Orders'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_orders.php'),
        array('label' => $title),
    ),
)) . '
<main id="content" class="container-fluid">
    ' . (($error !== '') ? '<div class="alert theme-danger my-5" role="alert">' . h($error) . '</div>' : '') . '
    ' . $body . '
</main>' . output_footer();
