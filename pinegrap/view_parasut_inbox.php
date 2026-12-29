<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Parasut e-invoice inbox. Displays three tabs:
 *   1. Incoming e-invoices (purchase_bills)   — invoices received via GIB, the tax authority
 *   2. Outgoing invoices (sales_invoices)     — invoices sent via Parasut
 *   3. VKN lookup (e_invoice_inboxes)         — check whether a tax number is registered for e-invoice
 *
 * Requires ENABLE_PARASUT and PARASUT_COMPANY_ID to be set.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
validate_ecommerce_access($user);

include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/parasut.php');
$liveform = new liveform('view_parasut_inbox');

// A value sent as a list (vkn[]=1, start_date[]=x) counts as not given:
// trim() and h() would throw a TypeError on it.
pg_request_single_values(array('tab', 'pg', 'vkn', 'start_date', 'end_date'));

if (!defined('ENABLE_PARASUT') || !ENABLE_PARASUT || !defined('PARASUT_COMPANY_ID') || PARASUT_COMPANY_ID === '') {
    // The sentence goes on the form of the page the user lands on: left on
    // this screen's form it is not shown there and comes back here later.
    $liveform_welcome = new liveform('welcome');
    $liveform_welcome->mark_error('_error', lang('Parasut integration is not enabled. Please configure it in Site Settings › Accounting › E-Invoice.'));
    go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_settings_return_url('accounting', 'pgset-invoice'));
}

// Determine active tab.
$tab = in_array($_GET['tab'] ?? '', ['incoming', 'outgoing', 'vkn']) ? ($_GET['tab'] ?? 'incoming') : 'incoming';

// ------------------------------------------------------------------
// Tab: VKN lookup — handle AJAX POST
// ------------------------------------------------------------------
$vkn_result = null;
if ($tab === 'vkn' && isset($_POST['vkn_query'])) {
    validate_token_field();
    $vkn = trim($_POST['vkn'] ?? '');
    if ($vkn === '') {
        $liveform->mark_error('vkn', lang('Please enter a VKN or TCKN.'));
    } else {
        $vkn_result = parasut_check_einvoice_address($vkn);
        if ($vkn_result['refused']) {
            // A malformed or mistyped number is not asked: Paraşüt would
            // answer it as "not registered".
            // Keep the refused number in the box so it can be corrected.
            $liveform->assign_field_value('vkn', $vkn);
            $liveform->mark_error('vkn', $vkn_result['error']);
        } elseif (!$vkn_result['success']) {
            $liveform->mark_error('_error', lang('Parasut API Error') . ': ' . h($vkn_result['error']));
        }
    }
}

// ------------------------------------------------------------------
// Pagination helper
// ------------------------------------------------------------------
$per_page = 25;
$page     = max(1, (int)($_GET['pg'] ?? 1));

// The date filter and page of a list, which Refresh keeps.
$list_params = [];
if ($tab !== 'vkn') {
    $list_params = ['start_date' => $_GET['start_date'] ?? '', 'end_date' => $_GET['end_date'] ?? '', 'pg' => ($page > 1) ? $page : ''];
}

// ------------------------------------------------------------------
// Tab: Incoming purchase bills
// ------------------------------------------------------------------
$incoming_result  = null;
$incoming_total   = 0;
$incoming_pages   = 1;
if ($tab === 'incoming') {
    $filters = [];
    if (!empty($_GET['start_date'])) { $filters['start_date'] = $_GET['start_date']; }
    if (!empty($_GET['end_date']))   { $filters['end_date']   = $_GET['end_date']; }
    if (!empty($_GET['vkn_filter'])) { /* Contact VKN — resolved via e_invoice_inboxes if needed */ }

    $incoming_result = parasut_list_purchase_bills($filters, $page, $per_page);
    if (!$incoming_result['success']) {
        $liveform->mark_error('_error', lang('Parasut API Error') . ': ' . h($incoming_result['error']));
    } else {
        $incoming_total = (int)($incoming_result['meta']['total_count'] ?? count($incoming_result['data']));
        $incoming_pages = max(1, (int)ceil($incoming_total / $per_page));
    }
}

// ------------------------------------------------------------------
// Tab: Outgoing sales invoices
// ------------------------------------------------------------------
$outgoing_result = null;
$outgoing_total  = 0;
$outgoing_pages  = 1;
if ($tab === 'outgoing') {
    $filters = [];
    if (!empty($_GET['start_date'])) { $filters['start_date'] = $_GET['start_date']; }
    if (!empty($_GET['end_date']))   { $filters['end_date']   = $_GET['end_date']; }

    $outgoing_result = parasut_list_sales_invoices($filters, $page, $per_page);
    if (!$outgoing_result['success']) {
        $liveform->mark_error('_error', lang('Parasut API Error') . ': ' . h($outgoing_result['error']));
    } else {
        $outgoing_total = (int)($outgoing_result['meta']['total_count'] ?? count($outgoing_result['data']));
        $outgoing_pages = max(1, (int)ceil($outgoing_total / $per_page));
    }
}

// ------------------------------------------------------------------
// Build filter form base URL
// ------------------------------------------------------------------
$base_url  = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_parasut_inbox.php?tab=' . $tab;
$start_date_val = h($_GET['start_date'] ?? '');
$end_date_val   = h($_GET['end_date']   ?? '');

// ------------------------------------------------------------------
// Build tab nav
// ------------------------------------------------------------------
$tab_incoming_active = ($tab === 'incoming') ? ' active" aria-current="page' : '';
$tab_outgoing_active = ($tab === 'outgoing') ? ' active" aria-current="page' : '';
$tab_vkn_active      = ($tab === 'vkn')      ? ' active" aria-current="page' : '';

$output_tab_nav = '
<ul class="nav nav-tabs mb-5" id="parasutTabs">
    <li class="nav-item">
        <a class="nav-link' . $tab_incoming_active . '" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_parasut_inbox.php?tab=incoming">
            <i class="bi bi-inbox me-3"></i>' . lang('Incoming Invoices') . '
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link' . $tab_outgoing_active . '" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_parasut_inbox.php?tab=outgoing">
            <i class="bi bi-send me-3"></i>' . lang('Outgoing Invoices') . '
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link' . $tab_vkn_active . '" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_parasut_inbox.php?tab=vkn">
            <i class="bi bi-search me-3"></i>' . lang('VKN / TCKN Lookup') . '
        </a>
    </li>
</ul>';

// ------------------------------------------------------------------
// Date filter bar (shared for incoming / outgoing)
// ------------------------------------------------------------------
$output_date_filter = '';
if (in_array($tab, ['incoming', 'outgoing'])) {
    $output_date_filter = '
    <form method="get" class="row g-3 align-items-end mb-5">
        <input type="hidden" name="tab" value="' . h($tab) . '" />
        <div class="col-auto">
            <label class="form-label small fg-secondary mb-1" for="parasut_start_date">' . lang('Start Date') . '</label>
            <input type="date" data-pg-date class="form-control form-control-sm" id="parasut_start_date" name="start_date" value="' . $start_date_val . '" />
        </div>
        <div class="col-auto">
            <label class="form-label small fg-secondary mb-1" for="parasut_end_date">' . lang('End Date') . '</label>
            <input type="date" data-pg-date class="form-control form-control-sm" id="parasut_end_date" name="end_date" value="' . $end_date_val . '" />
        </div>
        <div class="col-auto">
            <button type="submit" class="btn btn-sm btn-solid theme-primary"><i class="bi bi-funnel me-1"></i>' . lang('Filter') . '</button>
            <a href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_parasut_inbox.php?tab=' . h($tab) . '" class="btn btn-sm btn-outline theme-secondary ms-1">' . lang('Clear') . '</a>
        </div>
    </form>';
}

// ------------------------------------------------------------------
// Build pagination links
// ------------------------------------------------------------------
// The address of the inbox on a tab, relative to the panel's directory,
// with the given query values; an empty value is left out.
function _parasut_inbox_url($tab, $params = []) {
    $url = 'view_parasut_inbox.php?tab=' . urlencode((string) $tab);
    foreach ($params as $k => $v) {
        if ((string) $v !== '') $url .= '&' . urlencode($k) . '=' . urlencode((string) $v);
    }
    return $url;
}

function _parasut_pagination($current, $total, $tab, $extra_params = []) {
    if ($total <= 1) return '';
    $base = h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . _parasut_inbox_url($tab, $extra_params));
    // A disabled arrow and the current page are no links, so Tab skips them;
    // a span carries no aria-label, so the disabled arrow says its name in
    // visually-hidden text.
    $arrow = function ($page, $enabled, $label, $glyph) use ($base) {
        $inner = '<span aria-hidden="true">' . $glyph . '</span>';
        if (!$enabled) {
            return '<li class="page-item disabled"><span class="page-link">' . $inner . '<span class="visually-hidden">' . h($label) . '</span></span></li>';
        }
        return '<li class="page-item"><a class="page-link" href="' . $base . '&amp;pg=' . $page . '" aria-label="' . h($label) . '">' . $inner . '</a></li>';
    };
    $out = '<nav aria-label="' . h(lang('Pagination')) . '"><ul class="pagination pagination-sm justify-content-center mt-5">';
    $out .= $arrow($current - 1, $current > 1, lang('Previous page'), '&laquo;');
    $start = max(1, $current - 2);
    $end   = min($total, $current + 2);
    if ($start > 1) $out .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
    for ($i = $start; $i <= $end; $i++) {
        if ($i === $current) {
            $out .= '<li class="page-item active" aria-current="page"><span class="page-link">' . $i . '</span></li>';
        } else {
            $out .= '<li class="page-item"><a class="page-link" href="' . $base . '&amp;pg=' . $i . '">' . $i . '</a></li>';
        }
    }
    if ($end < $total) $out .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
    $out .= $arrow($current + 1, $current < $total, lang('Next page'), '&raquo;');
    $out .= '</ul></nav>';
    return $out;
}

// ------------------------------------------------------------------
// Build status badge helper
// ------------------------------------------------------------------
// Class and translated label of a Paraşüt payment status code. Paraşüt's
// v4 API gives a sales invoice and a purchase bill paid, overdue, unpaid or
// partially_paid; a code it adds later shows as its own words, untranslated.
function _parasut_status_info($status) {
    $map = [
        'open'         => ['bg-warning fg-black', lang('Open')],
        'unpaid'       => ['bg-warning fg-black', lang('Unpaid')],
        'overdue'      => ['bg-danger',             lang('Overdue')],
        'paid'         => ['bg-success',            lang('Paid')],
        'partially_paid' => ['bg-info fg-black',   lang('Partially Paid')],
        'cancelled'    => ['bg-secondary',          lang('Cancelled')],
        'deleted'      => ['bg-black fg-white',      lang('Deleted')],
    ];
    return $map[$status] ?? ['bg-secondary', ucfirst(str_replace('_', ' ', $status))];
}

function _parasut_status_badge($status) {
    $info = _parasut_status_info($status);
    return '<span class="badge ' . $info[0] . '">' . h($info[1]) . '</span>';
}

// ------------------------------------------------------------------
// Build item_type badge helper
// ------------------------------------------------------------------
// Class and translated label of a Paraşüt item type code. Paraşüt's v4 API
// gives a sales invoice invoice, export, estimate, cancelled, refund or a
// recurring_* code, and a purchase bill purchase_bill, cancelled, refund or
// recurring_purchase_bill. The keys "Export" and "Estimate" alone already
// read as a download button and a time estimate on other screens, so those
// types say what they are.
function _parasut_type_info($type) {
    $map = [
        'invoice'       => ['bg-primary',           lang('Invoice')],
        'export'        => ['bg-primary',           lang('Export invoice')],
        'estimate'      => ['bg-info fg-black',    lang('Sales quote')],
        'purchase_bill' => ['bg-primary',           lang('Purchase invoice')],
        'recurring_invoice'       => ['bg-secondary', lang('Repeating invoice')],
        'recurring_export'        => ['bg-secondary', lang('Repeating export invoice')],
        'recurring_estimate'      => ['bg-secondary', lang('Repeating sales quote')],
        'recurring_purchase_bill' => ['bg-secondary', lang('Repeating purchase invoice')],
        'cancelled'     => ['bg-secondary',         lang('Cancelled')],
        'e_invoice'     => ['bg-success',           lang('E-Invoice')],
        'e_archive'     => ['bg-info fg-black',    lang('E-Archive')],
        'e_smm'         => ['bg-warning fg-black', lang('E-SMM')],
        'basic'         => ['bg-secondary',         lang('Basic')],
        'refund'        => ['bg-danger',             lang('Refund')],
    ];
    return $map[$type] ?? ['bg-secondary', ucfirst(str_replace('_', ' ', $type))];
}

function _parasut_type_badge($type) {
    $info = _parasut_type_info($type);
    return '<span class="badge ' . $info[0] . '">' . h($info[1]) . '</span>';
}

// ------------------------------------------------------------------
// Grand total note helper
// ------------------------------------------------------------------
// What Paraşüt took off the grand total (net_total): the VAT withheld and
// the income tax withheld (stopaj), one muted line each under the figure,
// so a total below the amount before VAT plus the VAT reads right.
function _parasut_total_notes($totals, $currency) {
    $notes = [
        'withheld'        => lang('VAT withholding'),
        'withholding_tax' => lang('Withholding tax'),
    ];
    $out = '';
    foreach ($notes as $key => $label) {
        if ($totals[$key] > 0) {
            $out .= '<div class="small fg-secondary">' . h($label) . ' ' . h(_parasut_amount($totals[$key], $currency)) . '</div>';
        }
    }
    return $out;
}

// ------------------------------------------------------------------
// Invoice number helper
// ------------------------------------------------------------------
// A sales invoice's number as GİB and the ERP's Paraşüt driver read it: the
// series followed by the number Paraşüt gave it, either of them possibly
// missing.
function _parasut_invoice_no($attr) {
    return trim((string) ($attr['invoice_series'] ?? '')) . trim((string) ($attr['invoice_id'] ?? ''));
}

// ------------------------------------------------------------------
// Amount helper
// ------------------------------------------------------------------
// An amount of a Paraşüt record in the site's number format, plain text.
// A record in US dollars, euros or pounds names its currency code after the
// figure; the lira (Paraşüt's TRL), what the panel's other amounts are in,
// names none. A value that is not a three-letter code is not printed.
function _parasut_amount($amount, $currency) {
    $code = strtoupper(trim((string) $currency));
    $text = pg_format_number($amount, 2);
    if (!preg_match('/^[A-Z]{3}$/', $code) || in_array($code, ['TRL', 'TRY'], true)) {
        return $text;
    }
    return $text . ' ' . $code;
}

// ------------------------------------------------------------------
// Tab content: Incoming invoices
// ------------------------------------------------------------------
$output_tab_content = '';

if ($tab === 'incoming') {
    $rows = '';
    $extra_params = ['start_date' => $_GET['start_date'] ?? '', 'end_date' => $_GET['end_date'] ?? ''];

    if ($incoming_result && $incoming_result['success'] && !empty($incoming_result['data'])) {
        foreach ($incoming_result['data'] as $bill) {
            $attr    = $bill['attributes'] ?? [];
            $bid     = $bill['id'];
            $contact_id = $bill['relationships']['supplier']['data']['id'] ?? null;
            $contact_name = $contact_id ? ($incoming_result['contacts'][$contact_id] ?? '—') : '—';

            $issue_date = prepare_form_data_for_output((string) ($attr['issue_date'] ?? ''), 'date', false);
            $due_date   = prepare_form_data_for_output((string) ($attr['due_date'] ?? ''), 'date', false);
            $totals     = parasut_inbox_totals($attr);
            $currency   = (string) ($attr['currency'] ?? '');
            $before_vat = _parasut_amount($totals['before_vat'], $currency);
            $vat        = _parasut_amount($totals['vat'], $currency);
            $withheld   = ($totals['withheld'] > 0) ? _parasut_amount($totals['withheld'], $currency) : '';
            $withholding_tax = ($totals['withholding_tax'] > 0) ? _parasut_amount($totals['withholding_tax'], $currency) : '';
            $total      = _parasut_amount($totals['total'], $currency);
            $item_type  = $attr['item_type']  ?? '';
            $status     = $attr['payment_status'] ?? ($attr['status'] ?? '');
            $description = (string) ($attr['description'] ?? '');

            $js_detail_id = 'detail_' . preg_replace('/[^a-z0-9]/i', '_', $bid);

            $rows .= '
            <tr>
                <td class="align-middle">' . h($issue_date) . '</td>
                <td class="align-middle">' . h($contact_name) . '</td>
                <td class="align-middle">' . _parasut_type_badge($item_type) . '</td>
                <td class="align-middle text-end">' . h($before_vat) . '</td>
                <td class="align-middle text-end">' . h($total) . _parasut_total_notes($totals, $currency) . '</td>
                <td class="align-middle">' . _parasut_status_badge($status) . '</td>
                <td class="align-middle text-end">
                    <button type="button" class="btn btn-sm btn-outline theme-secondary"
                        data-bs-toggle="dialog" data-bs-target="#detailModal"
                        aria-label="' . h(lang('Invoice Detail')) . '"
                        data-bill-id="' . h($bid) . '"
                        data-contact="' . h($contact_name) . '"
                        data-date="' . h($issue_date) . '"
                        data-due="' . h($due_date) . '"
                        data-type="' . h($item_type) . '"
                        data-type-label="' . h(_parasut_type_info($item_type)[1]) . '"
                        data-status="' . h($status) . '"
                        data-status-label="' . h(_parasut_status_info($status)[1]) . '"
                        data-before-vat="' . h($before_vat) . '"
                        data-vat="' . h($vat) . '"
                        data-withheld="' . h($withheld) . '"
                        data-withholding-tax="' . h($withholding_tax) . '"
                        data-total="' . h($total) . '"
                        data-desc="' . h($description) . '">
                        <i class="bi bi-eye"></i>
                    </button>
                </td>
            </tr>';
        }
    } elseif ($incoming_result && $incoming_result['success']) {
        $rows = '<tr><td colspan="7" class="text-center fg-secondary py-7">' . lang('No records found.') . '</td></tr>';
    } elseif (!$incoming_result) {
        $rows = '<tr><td colspan="7" class="text-center fg-secondary py-7">—</td></tr>';
    }

    $output_tab_content = $output_date_filter . '
    <div class="card">
        <div class="card-body p-0 table-responsive">
            <table class="table table-hover table-sm mb-0">
                <thead class="pg-table-light">
                    <tr>
                        <th>' . lang('Date') . '</th>
                        <th>' . lang('Supplier') . '</th>
                        <th>' . lang('Type') . '</th>
                        <th class="text-end">' . lang('Total before VAT') . '</th>
                        <th class="text-end">' . lang('Grand total (incl. VAT)') . '</th>
                        <th>' . lang('Status') . '</th>
                        <th class="text-end">' . lang('Action') . '</th>
                    </tr>
                </thead>
                <tbody>' . $rows . '</tbody>
            </table>
        </div>
    </div>
    ' . _parasut_pagination($page, $incoming_pages, $tab, $extra_params);
}

// ------------------------------------------------------------------
// Tab content: Outgoing invoices
// ------------------------------------------------------------------
if ($tab === 'outgoing') {
    $rows = '';
    $extra_params = ['start_date' => $_GET['start_date'] ?? '', 'end_date' => $_GET['end_date'] ?? ''];

    if ($outgoing_result && $outgoing_result['success'] && !empty($outgoing_result['data'])) {
        foreach ($outgoing_result['data'] as $inv) {
            $attr    = $inv['attributes'] ?? [];
            $iid     = $inv['id'];
            $contact_id = $inv['relationships']['contact']['data']['id'] ?? null;
            $contact_name = $contact_id ? ($outgoing_result['contacts'][$contact_id] ?? '—') : '—';

            $issue_date  = prepare_form_data_for_output((string) ($attr['issue_date'] ?? ''), 'date', false);
            $due_date    = prepare_form_data_for_output((string) ($attr['due_date'] ?? ''), 'date', false);
            $invoice_no  = _parasut_invoice_no($attr);
            $totals      = parasut_inbox_totals($attr);
            $currency   = (string) ($attr['currency'] ?? '');
            $before_vat  = _parasut_amount($totals['before_vat'], $currency);
            $vat         = _parasut_amount($totals['vat'], $currency);
            $withheld    = ($totals['withheld'] > 0) ? _parasut_amount($totals['withheld'], $currency) : '';
            $withholding_tax = ($totals['withholding_tax'] > 0) ? _parasut_amount($totals['withholding_tax'], $currency) : '';
            $total       = _parasut_amount($totals['total'], $currency);
            $item_type   = $attr['item_type']   ?? '';
            $status      = $attr['payment_status'] ?? ($attr['status'] ?? '');
            $description = (string) ($attr['description'] ?? '');

            $rows .= '
            <tr>
                <td class="align-middle">' . h($issue_date) . '</td>
                <td class="align-middle">' . h($invoice_no) . '</td>
                <td class="align-middle">' . h($contact_name) . '</td>
                <td class="align-middle">' . _parasut_type_badge($item_type) . '</td>
                <td class="align-middle text-end">' . h($before_vat) . '</td>
                <td class="align-middle text-end">' . h($total) . _parasut_total_notes($totals, $currency) . '</td>
                <td class="align-middle">' . _parasut_status_badge($status) . '</td>
                <td class="align-middle text-end">
                    <button type="button" class="btn btn-sm btn-outline theme-secondary"
                        data-bs-toggle="dialog" data-bs-target="#detailModal"
                        aria-label="' . h(lang('Invoice Detail')) . '"
                        data-bill-id="' . h($iid) . '"
                        data-contact="' . h($contact_name) . '"
                        data-date="' . h($issue_date) . '"
                        data-due="' . h($due_date) . '"
                        data-type="' . h($item_type) . '"
                        data-type-label="' . h(_parasut_type_info($item_type)[1]) . '"
                        data-status="' . h($status) . '"
                        data-status-label="' . h(_parasut_status_info($status)[1]) . '"
                        data-before-vat="' . h($before_vat) . '"
                        data-vat="' . h($vat) . '"
                        data-withheld="' . h($withheld) . '"
                        data-withholding-tax="' . h($withholding_tax) . '"
                        data-total="' . h($total) . '"
                        data-desc="' . h($description) . '">
                        <i class="bi bi-eye"></i>
                    </button>
                </td>
            </tr>';
        }
    } elseif ($outgoing_result && $outgoing_result['success']) {
        $rows = '<tr><td colspan="8" class="text-center fg-secondary py-7">' . lang('No records found.') . '</td></tr>';
    } else {
        $rows = '<tr><td colspan="8" class="text-center fg-secondary py-7">—</td></tr>';
    }

    $output_tab_content = $output_date_filter . '
    <div class="card">
        <div class="card-body p-0 table-responsive">
            <table class="table table-hover table-sm mb-0">
                <thead class="pg-table-light">
                    <tr>
                        <th>' . lang('Date') . '</th>
                        <th>' . lang('Invoice No') . '</th>
                        <th>' . lang('Customer') . '</th>
                        <th>' . lang('Type') . '</th>
                        <th class="text-end">' . lang('Total before VAT') . '</th>
                        <th class="text-end">' . lang('Grand total (incl. VAT)') . '</th>
                        <th>' . lang('Status') . '</th>
                        <th class="text-end">' . lang('Action') . '</th>
                    </tr>
                </thead>
                <tbody>' . $rows . '</tbody>
            </table>
        </div>
    </div>
    ' . _parasut_pagination($page, $outgoing_pages, $tab, $extra_params);
}

// ------------------------------------------------------------------
// Tab content: VKN lookup
// ------------------------------------------------------------------
if ($tab === 'vkn') {
    $output_vkn_results = '';

    if ($vkn_result !== null && $vkn_result['success']) {
        if (!empty($vkn_result['data'])) {
            $output_vkn_results = '<div class="mt-5">';
            foreach ($vkn_result['data'] as $inbox) {
                $attr    = $inbox['attributes'] ?? [];
                $vkn_val = h($attr['vkn'] ?? '');
                $addr    = h($attr['e_invoice_address'] ?? '');
                $output_vkn_results .= '
                <div class="alert theme-success d-flex align-items-start gap-5 mb-3">
                    <i class="bi bi-check-circle-fill fs-xl fg-success"></i>
                    <div>
                        <div class="fw-semibold">' . lang('Registered for E-Invoice') . '</div>
                        <div class="small"><strong>' . lang('VKN / TCKN') . ':</strong> ' . $vkn_val . '</div>
                        <div class="small"><strong>' . lang('E-Invoice Address') . ':</strong> ' . $addr . '</div>
                    </div>
                </div>';
            }
            $output_vkn_results .= '</div>';
        } elseif (isset($_POST['vkn_query'])) {
            $output_vkn_results = '
            <div class="alert theme-warning mt-5 d-flex align-items-start gap-5">
                <i class="bi bi-exclamation-triangle-fill fs-xl fg-warning"></i>
                <div>
                    <div class="fw-semibold">' . lang('Not registered for E-Invoice') . '</div>
                    <div class="small">' . lang('This VKN/TCKN is not registered in the GIB e-invoice system. You should issue an e-archive invoice instead.') . '</div>
                </div>
            </div>';
        }
    }

    // output_field() escapes the value itself.
    $vkn_input_val = (string) ($_POST['vkn'] ?? '');
    $output_tab_content = '
    <div class="card">
        <div class="card-header">
            <h6 class="mb-0">' . lang('Check if a VKN or TCKN is registered for e-invoice in the GIB system.') . '</h6>
        </div>
        <div class="card-body">
            <form method="post" action="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_parasut_inbox.php?tab=vkn">
                ' . get_token_field() . '
                <input type="hidden" name="vkn_query" value="1" />
                <div class="row g-3 align-items-end">
                    <div class="col-12 sm:col-6 lg:col-4">
                        <label class="form-label" for="vkn">' . lang('VKN / TCKN') . '</label>
                        ' . $liveform->output_field(['type' => 'text', 'id' => 'vkn', 'name' => 'vkn', 'class' => 'form-control', 'value' => $vkn_input_val, 'maxlength' => '20', 'inputmode' => 'numeric', 'placeholder' => '1234567890']) . '
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn btn-solid theme-primary">
                            <i class="bi bi-search me-1"></i>' . lang('Query') . '
                        </button>
                    </div>
                </div>
            </form>
            ' . $output_vkn_results . '
        </div>
    </div>';
}

// ------------------------------------------------------------------
// Detail modal (populated via JS from data attributes)
// ------------------------------------------------------------------
$output_detail_modal = '
<dialog class="dialog" id="detailModal" aria-labelledby="detailModalLabel">
            <div class="dialog-header">
                <h5 class="dialog-title" id="detailModalLabel"><i class="bi bi-file-earmark-text me-3"></i>' . lang('Invoice Detail') . '</h5>
                <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
            </div>
            <div class="dialog-body">
                <table class="table table-sm table-borderless mb-0">
                    <tr><td class="fg-secondary">' . lang('Contact') . '</td><td id="modal-contact" class="fw-semibold"></td></tr>
                    <tr><td class="fg-secondary">' . lang('Date') . '</td><td id="modal-date"></td></tr>
                    <tr><td class="fg-secondary">' . lang('Due Date') . '</td><td id="modal-due"></td></tr>
                    <tr><td class="fg-secondary">' . lang('Type') . '</td><td id="modal-type"></td></tr>
                    <tr><td class="fg-secondary">' . lang('Status') . '</td><td id="modal-status"></td></tr>
                    <tr><td class="fg-secondary">' . lang('Total before VAT') . '</td><td id="modal-before-vat"></td></tr>
                    <tr><td class="fg-secondary">' . lang('VAT') . '</td><td id="modal-vat"></td></tr>
                    <tr id="modal-withheld-row"><td class="fg-secondary">' . lang('VAT withholding') . '</td><td id="modal-withheld"></td></tr>
                    <tr id="modal-withholding-tax-row"><td class="fg-secondary">' . lang('Withholding tax') . '</td><td id="modal-withholding-tax"></td></tr>
                    <tr><td class="fg-secondary">' . lang('Grand total (incl. VAT)') . '</td><td id="modal-total"></td></tr>
                    <tr id="modal-desc-row"><td class="fg-secondary">' . lang('Description') . '</td><td id="modal-desc"></td></tr>
                    <tr><td class="fg-secondary">' . lang('Parasut ID') . '</td><td id="modal-id" class="font-monospace small fg-secondary"></td></tr>
                </table>
            </div>
            <div class="dialog-footer">
                <button type="button" class="btn btn-solid theme-secondary" data-bs-dismiss="dialog">' . lang('Close') . '</button>
            </div>
</dialog>

<script>
document.addEventListener("DOMContentLoaded", function () {
    var modal = document.getElementById("detailModal");
    if (!modal) return;
    pgUI.dialog.on(modal, "show", function (e) {
        var btn = e.relatedTarget;
        document.getElementById("modal-contact").textContent = btn.dataset.contact || "—";
        document.getElementById("modal-date").textContent    = btn.dataset.date    || "—";
        document.getElementById("modal-due").textContent     = btn.dataset.due     || "—";
        document.getElementById("modal-type").textContent    = btn.dataset.typeLabel   || "—";
        document.getElementById("modal-status").textContent  = btn.dataset.statusLabel || "—";
        document.getElementById("modal-before-vat").textContent = btn.dataset.beforeVat || "—";
        document.getElementById("modal-vat").textContent     = btn.dataset.vat     || "—";
        document.getElementById("modal-total").textContent   = btn.dataset.total   || "—";
        document.getElementById("modal-id").textContent      = btn.dataset.billId  || "—";
        // The VAT and the income tax withheld are shown only on a record
        // that has some.
        var withheld = btn.dataset.withheld || "";
        document.getElementById("modal-withheld").textContent = withheld;
        document.getElementById("modal-withheld-row").style.display = withheld ? "" : "none";
        var withholdingTax = btn.dataset.withholdingTax || "";
        document.getElementById("modal-withholding-tax").textContent = withholdingTax;
        document.getElementById("modal-withholding-tax-row").style.display = withholdingTax ? "" : "none";
        var desc = btn.dataset.desc || "";
        document.getElementById("modal-desc").textContent    = desc;
        document.getElementById("modal-desc-row").style.display = desc ? "" : "none";
    });
});
</script>';

// ------------------------------------------------------------------
// Output
// ------------------------------------------------------------------
echo pg_page_shell([
    'title'         => lang('Parasut E-Invoice Inbox'),
    'extra classes' => 'store',
    'icon'          => 'store',
    'heading'       => lang('Parasut E-Invoice Inbox'),
    'heading_description' => lang('View and manage e-invoices via Parasut API.'),
    'cancel'        => false,
]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '

            ' . pg_screen_toolbar(array(
                'secondary' => array('label' => lang('Refresh'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . _parasut_inbox_url($tab, $list_params), 'icon' => 'bi-arrow-clockwise'),
            )) . '

            ' . $output_tab_nav . '
            ' . $output_tab_content . '
        </div>
    </div>
' .
$output_detail_modal .
'</main>' . get_date_picker_format() . pg_fields_script() . output_footer();

$liveform->remove_form();
