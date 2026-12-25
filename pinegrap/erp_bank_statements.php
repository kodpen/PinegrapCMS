<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - bank statements: take in the file a bank lets its customers
 * download (CSV or Excel), and the statements taken in so far with the lines still
 * to deal with. The work lives in includes/erp/bank_import.php.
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
include_once('liveform.class.php');
$liveform = new liveform('erp_bank_statements');

$ready = erp_bank_import_ready();
$readonly = defined('USER_ERP_READONLY') && USER_ERP_READONLY;
$self = PATH . SOFTWARE_DIRECTORY . '/erp_bank_statements.php';

// A statement over post_max_size makes PHP throw the whole request away;
// without this the screen drew itself again as if nothing had been sent.
if (pg_post_body_discarded()) {
    $liveform->mark_error('statement', h(erp_upload_discarded_message()));
    go($self);
}

// The statement box's limit, or the server's when that is lower.
$statement_max = erp_upload_max_bytes(5 * 1024 * 1024);

if ($_POST) {
    validate_token_field();

    // The till is one value. One posted as an array counts as not given:
    // (int) read it as till 1 and took the statement in there.
    pg_request_single_values(array('cash_account_id', 'encoding'));

    // A refused file comes back with the bank account still chosen; without
    // it the select fell back to the first account.
    $liveform->add_fields_to_session();

    // An answer to the sheet question puts the kept workbook back in the
    // field, so the checks below see it as on the first post.
    $sheet = pg_sheet_import_workbook_answer('statement', $sheet_refusal);

    if ($sheet_refusal !== '') {
        $liveform->mark_error('statement', h($sheet_refusal));
        go($self);
    }

    $file = $_FILES['statement'] ?? null;

    // An oversize or broken upload is named as such, with the limit, before
    // the empty box's message.
    $refusal = erp_upload_refusal($file, 5 * 1024 * 1024);

    if ($refusal !== '') {
        $liveform->mark_error('statement', h($refusal));
        go($self);
    }

    if (!is_array($file) || ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) || !pg_sheet_import_file($file)) {
        $liveform->mark_error('statement', h(lang('Choose the file the bank gave you.')));
        go($self);
    }

    // A workbook with more than one sheet asks which one holds the statement.
    $sheet_refusal = pg_sheet_import_workbook_ask('statement', lang('Bank statements'));

    if ($sheet_refusal !== '') {
        $liveform->mark_error('statement', h($sheet_refusal));
        go($self);
    }

    $uploaded = erp_bank_statement_upload((int) ($_POST['cash_account_id'] ?? 0), (string) $file['tmp_name'], (string) $file['name'], (int) $user['id'], $sheet, pg_csv_set_posted('statement'), $csv_read);

    if (!$uploaded['success']) {
        $liveform->mark_error('_error', h($uploaded['error']));
        go($self);
    }

    $liveform->remove_form();

    if (pg_csv_read_text($csv_read) !== '') {
        $statement_form = new liveform('erp_bank_statement');
        $statement_form->add_notice(h(pg_csv_read_text($csv_read)));
    }

    log_activity(lang(array('string' => 'erp bank statement (#{var:1}) was taken in', 'vars' => $uploaded['id'])), $_SESSION['sessionusername']);
    go(PATH . SOFTWARE_DIRECTORY . '/erp_bank_statement.php?id=' . (int) $uploaded['id']);
}

if (!$ready) {
    $liveform->mark_error('', lang('Bank statements come with the software update; run the update to use them.'));
}

$tills = '';
$till_count = 0;
foreach ((array) db_items("SELECT id, name, currency, kind FROM erp_cash_accounts WHERE is_active = 1 AND " . erp_bank_statement_kinds_sql() . " ORDER BY (kind = 'bank') DESC, sort_order ASC, id ASC") as $till) {
    $tills .= '<option value="' . (int) $till['id'] . '"' . (((string) $till['id'] === (string) $liveform->get_field_value('cash_account_id')) ? ' selected' : '') . '>' . h(erp_till_option_label($till['name'], $till['currency'], erp_base_currency(), true)) . '</option>';
    $till_count++;
}

$output_rows = '';

// The list holds the latest 200 statements (erp_bank_statements_list()).
// The summary counts every statement: summed from the drawn rows, it left
// out the lines still to do of the older ones.
$statements_shown = 200;
$summary = $ready ? db_item("SELECT COUNT(*) AS statements, COALESCE(SUM(line_count), 0) AS line_count FROM erp_bank_statements") : null;
$summary_statements = is_array($summary) ? (int) $summary['statements'] : 0;
$summary_lines = is_array($summary) ? (int) $summary['line_count'] : 0;
$summary_open = $ready ? (int) db_value("SELECT COUNT(*) FROM erp_bank_statement_lines l
    INNER JOIN erp_bank_statements s ON s.id = l.statement_id
    WHERE l.status = 'new'") : 0;
$statements = erp_bank_statements_list();

foreach ($statements as $row) {
    $output_rows .= '
        <tr>
            <td class="text-nowrap" data-sort="' . (int) $row['created_at'] . '"><a class="pg-link-body-emphasis fw-semibold" href="erp_bank_statement.php?id=' . (int) $row['id'] . '">' . h(prepare_form_data_for_output(date('Y-m-d H:i:s', (int) $row['created_at']), 'date and time')) . '</a></td>
            <td>' . h((string) $row['till_name']) . '</td>
            <td class="small text-break">' . h((string) $row['file_name']) . '</td>
            <td class="text-end">' . (int) $row['line_count'] . '</td>
            <td class="text-end">' . (((string) $row['status'] === 'mapping') ? pg_pill(lang('Columns to choose'), 'warning') : (((int) $row['open_lines'] > 0) ? pg_pill((string) (int) $row['open_lines'], 'warning') : pg_pill(lang('Done'), 'success'))) . '</td>
        </tr>';
}

if ($output_rows === '') {
    $output_rows = '<tr data-pg-sort-fixed><td colspan="5" class="text-center fg-secondary py-7">' . lang('No statement taken in yet.') . '</td></tr>';
}

echo
pg_page_shell([
    'title' => lang('Bank statements'),
    'extra classes' => 'erp erp_cash pg-measure-list',
    'icon' => 'erp',
    'heading' => lang('Bank statements'),
    'heading_description' => lang('Take in the statement your bank lets you download: lines the books already have are matched, the rest are recorded here as collections, payments or expenses, or set aside.'),
    'cancel' => array('enable' => 'true', 'url' => 'erp_cash.php'),
    'breadcrumb' => array(
        array('label' => lang('Cash and Bank'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_cash.php'),
        array('label' => lang('Bank statements')),
    ),
]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '
        </div>
        <div class="col-12 lg:col-8 2xl:col-9 order-1">
            <div class="card pg-card erp-list-card my-7" id="erp_bank_statements">
                <div class="card-body p-0 table-responsive">
                    <table class="table erp-list-table table-hover align-middle mb-0" data-pg-sort>
                        <thead>
                            <tr>
                                <th>' . lang('Taken in on') . '</th>
                                <th>' . lang('Bank account') . '</th>
                                <th>' . lang('File') . '</th>
                                <th class="text-end">' . lang('Lines') . '</th>
                                <th class="text-end">' . lang('To do') . '</th>
                            </tr>
                        </thead>
                        <tbody>' . $output_rows . '</tbody>
                    </table>
                </div>
                ' . ((count($statements) >= $statements_shown) ? '<div class="form-text px-5 pb-5">' . h(lang(array('string' => 'The latest {var:1} statements are shown.', 'vars' => $statements_shown))) . '</div>' : '') . '
            </div>
        </div>
        <div class="col-12 lg:col-4 2xl:col-3 order-2">
            <div class="position-sticky my-7" style="top:3.3rem;">
                ' . (($ready && !$readonly) ? '<form method="post" action="erp_bank_statements.php" enctype="multipart/form-data" class="card pg-card mb-7" data-erp-send-once>
                    ' . get_token_field() . '
                    <h2 class="card-header bg-reset border-0 pg-title-status">' . h(lang('Take in')) . '</h2>
                    <div class="card-body">
                        <div class="form-field mb-5">
                            <label class="form-label" for="cash_account_id">' . lang('Bank account') . '</label>
                            <select class="form-control" id="cash_account_id" name="cash_account_id">' . $tills . '</select>
                            ' . erp_no_till_hint($till_count) . '
                        </div>
                        <div class="form-field">
                            <label class="form-label" for="statement">' . lang('Statement file (Excel, ODS or CSV)') . '</label>
                            <input type="file" class="form-control" id="statement" name="statement" accept=".xlsx,.xls,.ods,.csv,.txt,text/csv" required />
                            <div class="form-text">' . lang('Download the statement from internet banking as Excel (.xlsx or .xls), OpenDocument (.ods) or CSV and take it in as it is; the first sheet is read and the bank\'s title rows above the transactions are skipped. You choose the columns on the next screen; they are remembered for this bank account. A line already taken in is not added twice.') . ' ' . h(lang(array('string' => 'Up to {var:1} MB.', 'vars' => erp_upload_mb_text($statement_max)))) . '</div>
                        </div>
                        ' . pg_csv_set_field($liveform->get_field_value('encoding')) . '
                        <button type="submit" class="btn btn-solid theme-primary w-100 mt-5"><i class="bi bi-upload me-3" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Take in')) . '</span></button>
                        <p class="small fg-secondary mt-3 mb-0" role="status" aria-live="polite" data-erp-send-once-status></p>
                    </div>
                </form>' : '') . '
                <div class="card pg-card">
                    <h2 class="card-header bg-reset border-0 pg-title-status">' . h(lang('Summary')) . '</h2>
                    <div class="card-body">
                        <dl class="row small mb-0">
                            <dt class="col-8 fw-normal fg-secondary">' . h(lang('Bank statements')) . '</dt>
                            <dd class="col-4 text-end mb-2">' . pg_format_number($summary_statements, 0) . '</dd>
                            <dt class="col-8 fw-normal fg-secondary">' . h(lang('Lines')) . '</dt>
                            <dd class="col-4 text-end mb-2">' . pg_format_number($summary_lines, 0) . '</dd>
                            <dt class="col-8 fw-normal fg-secondary">' . h(lang('To do')) . '</dt>
                            <dd class="col-4 text-end mb-0">' . pg_format_number($summary_open, 0) . '</dd>
                        </dl>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>
<script>
(function () {
    // Take in is sent once: reading a large workbook can take longer than the
    // 3 seconds the window guard covers, and a second press took the file in
    // again as another statement. The button is never disabled; a submit a handler
    // cancelled does not count.
    var sent = [];
    window.addEventListener("submit", function (event) {
        var form = event.target;
        if (!form || !form.hasAttribute || !form.hasAttribute("data-erp-send-once")) { return; }
        if (sent.indexOf(form) !== -1) { event.preventDefault(); return; }
        if (event.defaultPrevented) { return; }
        sent.push(form);
        form.setAttribute("aria-busy", "true");
        var status = form.querySelector("[data-erp-send-once-status]");
        if (status) { status.textContent = "' . escape_javascript(lang('Working on it. Wait for the answer before leaving this page.')) . '"; }
    });
    window.addEventListener("pageshow", function (event) {
        if (!event.persisted) { return; }
        sent.forEach(function (form) {
            form.removeAttribute("aria-busy");
            var status = form.querySelector("[data-erp-send-once-status]");
            if (status) { status.textContent = ""; }
        });
        sent = [];
    });
})();
</script>' .
output_footer();

$liveform->remove_form();
