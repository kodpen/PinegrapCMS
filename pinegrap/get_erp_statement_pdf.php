<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - an account's statement for a period as a PDF (or, with ?html=1, the
 * HTML it is made from).
 *
 * ?id= is the account. from and to (Y-m-d, or the site's own form of a date)
 * are the period; an empty one leaves that end open. &download=1 saves the
 * file instead of opening it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/statement_pdf.php');

if ($_POST) {
    validate_token_field();
}

$account_id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;

// A date that cannot be read is said: taken as empty, the sheet would show
// the whole account under a period the reader believes they chose.
$read_date = function ($value) {
    $value = is_scalar($value) ? trim((string) $value) : (($value === null) ? '' : '-');

    if (($value === '') || (erp_statement_pdf_day($value) !== '')) {
        return $value;
    }

    $day = validate_date($value) ? erp_statement_pdf_day((string) prepare_form_data_for_input($value, 'date')) : '';

    if ($day === '') {
        output_error(lang('Enter a valid date.'));
        exit();
    }

    return $day;
};

$period = erp_statement_pdf_period($read_date($_REQUEST['from'] ?? null), $read_date($_REQUEST['to'] ?? null));
$html = erp_statement_pdf_html($account_id, $period['from'], $period['to']);

if ($html === false) {
    output_error(lang('The account could not be found.'));
    exit();
}

if (!empty($_REQUEST['html'])) {
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex');
    header('Cache-Control: private, no-store');
    echo !empty($_REQUEST['print']) ? erp_document_print_page($html) : $html;
    exit();
}

$pdf = erp_invoice_pdf($html);

if ($pdf === false) {
    output_error(lang('The PDF library is not installed.'));
    exit();
}

header('Content-Type: application/pdf');
header('Content-Disposition: ' . (!empty($_REQUEST['download']) ? 'attachment' : 'inline') . '; filename="' . erp_statement_pdf_file_name($account_id, $period) . '.pdf"');
header('Content-Length: ' . strlen($pdf));
header('X-Robots-Tag: noindex');
header('Cache-Control: private, no-store');

echo $pdf;
exit();
