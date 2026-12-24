<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Every file a buyer sent with an order's product forms, in one zip: View
 * Order's "Download files". GET id=N, read only, so no CSRF token.
 *
 * Open to whoever may open View Order, and each file is asked about as
 * get_file.php asks (pg_pfu_access_verdict()), so nothing is handed out here
 * that its own address would refuse.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
validate_ecommerce_access($user);

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_excel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/http_range.php');

$id = is_scalar($_GET['id'] ?? '') ? (int) ($_GET['id'] ?? 0) : 0;
$order_number = ($id > 0) ? (string) db_value("SELECT order_number FROM orders WHERE id = '" . $id . "'") : '';
$rows = pg_order_file_rows($id);
$back = ' <a href="view_order.php?id=' . $id . '">' . lang('Go back') . '</a>.';

if (pg_order_files_offered($rows, $order_number, class_exists('ZipArchive')) === 0) {
    output_error(lang('There are no files to download.') . $back, 404);
}

$viewer = pg_pfu_viewer($user, (int) ($_SESSION['ecommerce']['order_id'] ?? 0), (int) ($_SESSION['ecommerce']['completed_order_id'] ?? 0));
$workspace_folders = pg_order_file_workspace_folders($rows);

// Copying a large order's files takes longer than a page may, and the
// person's other screens must not wait for it.
if (function_exists('set_time_limit')) {
    @set_time_limit(0);
}

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$directory = PG_FUNCTIONS_DIR . '/data/temp';
$zip_path = (is_dir($directory) || @mkdir($directory, 0755, true)) ? @tempnam($directory, 'order_files_') : false;

if ($zip_path === false) {
    output_error(lang('The zip could not be made. Free some disk space on the server and try again.') . $back, 500);
}

// Runs however the request ends, the reader closing the page included.
register_shutdown_function(function () use ($zip_path) {
    if (is_file($zip_path)) {
        @unlink($zip_path);
    }
});

$zip = pg_order_files_zip(pg_order_files_named($rows, $order_number), $zip_path, function ($row) use ($viewer, $workspace_folders) {
    return (pg_order_file_by_order($row, $workspace_folders) && pg_pfu_access_verdict(pg_pfu_file_lines($row['file_id']), $viewer))
        ? pg_file_reader_path($row['file_name'])
        : '';
});

$handle = $zip['ok'] ? @fopen($zip_path, 'rb') : false;

if ($handle === false) {
    if (($zip['added'] === 0) && $zip['left_out']) {
        output_error(h(lang(array('string' => 'These files could not be added: {var:1}', 'vars' => array(implode(', ', $zip['left_out']))))) . $back, 404);
    }

    output_error(lang('The zip could not be made. Free some disk space on the server and try again.') . $back, 500);
}

// Gone from the disk while it is still being sent, where the system allows.
@unlink($zip_path);

pg_audit('export', 'orders', $id, array(), array('files' => $zip['added'], 'left_out' => count($zip['left_out'])), $order_number);

while (ob_get_level() > 0) {
    if (!@ob_end_clean()) {
        break;
    }
}

header('Content-Type: application/zip');
header('Content-Disposition: ' . pg_http_content_disposition(pg_order_file_name_part($order_number . ' – ' . lang('Files')) . '.zip', false));
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex');
header('Cache-Control: private, no-store');

pg_list_excel_send_stream($handle);
exit();
