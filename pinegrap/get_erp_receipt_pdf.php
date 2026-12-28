<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the paper of a receipt or a payment as a PDF (or, with ?html=1, the
 * HTML it is made from; ?print=1 opens the browser's print over it).
 *
 * Drawn from the books at every opening, never kept: what is left to pay on
 * the documents it names changes with them. Whoever may open the receipt's
 * screen may open its paper.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
if (!validate_erp_access($user, 'cash')) {
    exit();
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/receipt_paper.php');

// One number: an array (?id[]=x) cast to 1 and printed the first movement.
$paper = erp_receipt_paper(is_scalar($_GET['id'] ?? null) ? (int) $_GET['id'] : 0);

if ($paper === null) {
    output_error(lang('The receipt could not be found.'));
    exit();
}

if (($refusal = erp_receipt_paper_refusal($paper)) !== '') {
    output_error(h($refusal));
    exit();
}

$html = erp_receipt_paper_html((int) $paper['receipt']['id'], $paper);

if (!empty($_GET['html'])) {
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex');
    header('Cache-Control: private, no-store');
    echo !empty($_GET['print']) ? erp_document_print_page($html) : $html;
    exit();
}

$pdf = erp_invoice_pdf($html);

if ($pdf === false) {
    output_error(lang('The PDF library is not installed.'));
    exit();
}

header('Content-Type: application/pdf');
header('Content-Disposition: ' . (!empty($_GET['download']) ? 'attachment' : 'inline') . '; filename="' . erp_receipt_file_name($paper['receipt']) . '.pdf"');
header('Content-Length: ' . strlen($pdf));
header('X-Robots-Tag: noindex');
header('Cache-Control: private, no-store');

echo $pdf;
exit();
