<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the invoice as a PDF.
 *
 * ?id=N streams the document inline; &download=1 sends it as an attachment
 * and &html=1 returns the rendered HTML for a look in the browser. A POST that
 * carries a template renders that template instead of the saved one, so the
 * settings screen can show a draft before it is kept. A cancelled invoice is
 * drawn live with a CANCELLED ribbon instead of the copy kept at issue (its
 * public link answers 404 and it is never e-mailed). No panel chrome is
 * printed: the output is the document and nothing else.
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

$invoice_id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;
$preview_template = null;

// The draft template is one value. One posted as an array counts as not given:
// (string) previewed it as "Array" with a notice.
pg_request_single_values(array('template'));

// A draft template is a settings matter, and it is only ever posted from the
// settings form, so it takes the settings gate and the form token.
if ($_POST && isset($_POST['template'])) {
    validate_token_field();

    if (!validate_erp_access($user, 'settings')) {
        exit();
    }

    $preview_template = str_replace("\r\n", "\n", (string) $_POST['template']);

    if ($invoice_id <= 0) {
        $invoice_id = (int) db_value(erp_invoice_template_sample_query());
    }
}

$invoice = ($invoice_id > 0)
    ? db_item("SELECT id, full_number, status, direction FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1")
    : null;

// A plain page with one sentence, in place of the document.
$notice_page = function ($message) {
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex');
    echo '<!DOCTYPE html><html lang="' . h(defined('SOFTWARE_LANGUAGE') ? SOFTWARE_LANGUAGE : 'tr') . '"><head><meta charset="utf-8"><title>' . lang('Invoice') . '</title></head>'
        . '<body style="font-family:sans-serif;padding:2rem;">' . h($message) . '</body></html>';
    exit();
};

if (!is_array($invoice)) {
    $notice_page(($preview_template !== null) ? lang('There is no invoice to preview yet.') : lang('The invoice could not be found.'));
}

// A purchase invoice has no document of the store's own: the sales layout
// would show the store as its seller. A copy kept for one by an earlier
// version stays in the files table and is not served.
if (!erp_archive_keeps_rendering((string) $invoice['direction'])) {
    $notice_page(lang('A purchase invoice has no document of the store\'s own; the supplier\'s document is the invoice.'));
}

// The list of hours that goes with the invoice (includes/erp/hours_list.php):
// the one kept, or with ?preview=1 one drawn with the names and rates asked
// for. It is read by the people of the hours' channel alone.
if (!empty($_GET['hours']) && ($preview_template === null)) {
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/hours_list.php');

    if (!erp_hours_list_may_read($user, erp_hours_list_tasks($invoice_id, erp_hours_list_entries($invoice_id)))) {
        $notice_page(lang('The hours are seen by the people of their channel alone.'));
    }

    if (empty($_GET['preview'])) {
        $hours = erp_hours_list_file($invoice_id);

        if ($hours['file'] === null) {
            $notice_page(($hours['error'] !== '') ? $hours['error'] : lang('No list of hours goes with this invoice.'));
        }

        erp_archive_send($hours['file'], erp_hours_list_name((string) $invoice['full_number'], $invoice_id), !empty($_GET['download']));
    }

    $drawn = erp_hours_list_html($invoice_id, array('names' => !empty($_GET['names']), 'rates' => !empty($_GET['rates'])));

    if ($drawn['error'] !== '') {
        $notice_page(erp_hours_list_refusal($drawn['error']));
    }

    erp_template_preview_send($drawn['html']);
}

// The copy kept at issue is the document; a live rendering is only for a
// template preview, ?html=1 and a cancelled invoice. A cancelled one is drawn
// as it stands with the CANCELLED ribbon (label.cancelled), so the panel
// never hands out the unmarked copy; it is never kept either.
$cancelled = ((string) $invoice['status'] === 'cancelled');
$live = (($preview_template !== null) || !empty($_GET['html']) || $cancelled);
$kept = $live ? null : erp_archive_file('invoice', $invoice_id);

if ($kept !== null) {
    erp_archive_send($kept, ((string) $invoice['full_number'] !== '' ? (string) $invoice['full_number'] : 'invoice_' . $invoice_id) . '.pdf', !empty($_GET['download']));
}

$html = erp_invoice_html($invoice_id, $preview_template);

if ($html === false) {
    output_error(lang('The invoice could not be found.'));
    exit();
}

// A template preview is the PDF the template makes, never kept.
if ($preview_template !== null) {
    erp_template_preview_send($html);
}

if (!empty($_GET['html'])) {
    $html = !empty($_GET['print']) ? erp_document_print_page($html) : $html;
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex');
    echo $html;
    exit();
}

$pdf = erp_invoice_pdf($html);

if ($pdf === false) {
    output_error(lang('The PDF library is not installed.'));
    exit();
}

// An issued sales invoice with no kept copy is one from before copies were
// kept, or one whose copy could not be written at issue: this rendering
// becomes it. A cancelled invoice's marked rendering never does.
if (((string) $invoice['status'] !== 'draft') && !$cancelled) {
    erp_archive_store('invoice', $invoice_id, $pdf, (string) $invoice['full_number'], 'pdf', (int) $user['id']);
}

// The document number is the file name; anything that is not safe in a header
// or on a disk is replaced rather than escaped.
$file_name = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $invoice['full_number']);
if (trim($file_name, '_') === '') {
    $file_name = 'invoice_' . $invoice_id;
}

$disposition = !empty($_GET['download']) ? 'attachment' : 'inline';

header('Content-Type: application/pdf');
header('Content-Disposition: ' . $disposition . '; filename="' . $file_name . '.pdf"');
header('Content-Length: ' . strlen($pdf));
header('X-Robots-Tag: noindex');
header('Cache-Control: private, no-store');

echo $pdf;
exit();
