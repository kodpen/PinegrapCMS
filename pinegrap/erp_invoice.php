<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The public address of an issued invoice's PDF
 * (includes/erp/invoice_public_link.php): what a marketplace keeps with the
 * order and the buyer opens without signing in.
 *
 *   GET erp_invoice.php?i=<invoice id>&t=<token>.pdf
 *
 * Serves the PDF the invoice was issued with (erp_archive_invoice(), which
 * keeps it on the first opening when it was never kept) and nothing else; where
 * no copy can be kept or fetched it is drawn for this request alone. A
 * missing or wrong token, an address taken back, a cancelled, draft or
 * deleted invoice all get the same 404 page. Counted on the firewall's
 * sensitive allowance (waf_sensitive_scripts()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_link_landing.php');

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, private');
header('X-Frame-Options: DENY');

if (defined('ERP_ENABLED') && ERP_ENABLED) {
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
}

$invoice = function_exists('erp_invoice_public_for_request')
    ? erp_invoice_public_for_request($_GET['i'] ?? 0, $_GET['t'] ?? '')
    : null;

$file = is_array($invoice) ? erp_archive_invoice((int) $invoice['id']) : null;

// The address is good and only the copy is not to be had (a file directory
// that cannot be written, an object store that does not answer): the buyer
// gets the invoice as get_account_document.php hands it out, not a 404 that
// reads as an invoice that does not exist.
$pdf = false;

if (is_array($invoice) && !is_array($file)) {
    $html = erp_invoice_html((int) $invoice['id']);
    $pdf = ($html !== false) ? erp_invoice_pdf($html) : false;
}

if ($pdf !== false) {
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="invoice-' . preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $invoice['full_number']) . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit();
}

if (!is_array($file)) {
    // Only this answer: the invoice above keeps the language it is printed in.
    pg_guest_page_language();
    http_response_code(404);
    print output_header_secure(array('title' => lang('Invoice')))
        . pg_secure_card('bi-receipt', lang('Invoice'), '<p>' . h(lang('This invoice cannot be opened here. Please ask the seller for a new copy.')) . '</p>' . pg_mail_link_way_on_html())
        . output_footer_secure();
    exit();
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/archive.php');
erp_archive_send($file, 'invoice-' . (string) $invoice['full_number'] . '.pdf');
