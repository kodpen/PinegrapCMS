<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the audit trail: who did what in the books, when and from where,
 * one entry per action. The lines are written by includes/erp/audit.php.
 * Add type= and id= to the address to follow one record.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
if (!validate_erp_access($user, 'read')) {
    exit();
}

// Who changed what is for the people who answer for the books: the ERP
// settings managers and the accountant.
if (((int) $user['role'] >= 3) && empty($user['manage_erp_settings']) && !(defined('USER_ERP_READONLY') && USER_ERP_READONLY)) {
    log_activity(lang('access denied to erp audit trail'), $_SESSION['sessionusername']);
    output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    exit();
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
include_once('liveform.class.php');
$liveform = new liveform('erp_audit');

// Every filter is one value; one sent as an array (?from[]=x) counts as not
// given: it wrote "Array to string conversion" into the log, and a record
// number (?id[]=x) cast to 1 narrowed the trail to the first record.
$date_or_empty = function ($value) {
    $value = is_string($value) ? trim($value) : '';

    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : '';
};

$types = erp_audit_object_types();
$type = is_string($_GET['type'] ?? null) ? $_GET['type'] : '';
$filters = array(
    'from' => $date_or_empty($_GET['from'] ?? ''),
    'to' => $date_or_empty($_GET['to'] ?? ''),
    'user' => mb_substr(trim(is_string($_GET['user'] ?? null) ? $_GET['user'] : ''), 0, 100),
    'type' => (isset($types[$type]) || ($type === 'log')) ? $type : '',
    'id' => max(0, is_scalar($_GET['id'] ?? null) ? (int) $_GET['id'] : 0),
    'search' => mb_substr(trim(is_string($_GET['search'] ?? null) ? $_GET['search'] : ''), 0, 100),
);

// A range given the wrong way round is read the right way round.
if (($filters['from'] !== '') && ($filters['to'] !== '') && ($filters['from'] > $filters['to'])) {
    list($filters['from'], $filters['to']) = array($filters['to'], $filters['from']);
}

$query = array_filter($filters, function ($value) {
    return ($value !== '') && ($value !== 0);
});

if (!erp_audit_ready()) {
    $liveform->mark_error('', lang('The audit trail comes with the software update; run the update to use it.'));
} elseif (($_GET['format'] ?? '') === 'csv') {
    log_activity(lang('erp audit trail was exported'), $_SESSION['sessionusername']);
    pg_list_excel_capture(array(0 => 'date', 6 => 'number', 8 => 'money'), lang('Audit trail'));
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="erp-audit-' . date('Ymd-His') . '.csv"');
    header('Cache-Control: no-store');
    erp_audit_csv($filters);
    exit();
}

// One number: an array (?before[]=x) cast to 1 and showed an empty page
// (nothing comes before the first entry); it is not given, the first page.
$before = max(0, is_scalar($_GET['before'] ?? null) ? (int) $_GET['before'] : 0);
$page = erp_audit_entries($filters, $before, 100);
$sources = erp_audit_sources();
$people = erp_audit_people();

$output_rows = '';

foreach ($page['entries'] as $entry) {
    $first = $entry['rows'][0];
    $lines = '';
    $records = '';

    foreach ($entry['rows'] as $row) {
        if ((string) $row['event'] === 'log') {
            $lines .= '<div class="text-break">' . h((string) $row['description']) . '</div>';
            continue;
        }

        $type = (string) $row['object_type'];
        $label = ((string) $row['label'] !== '') ? (string) $row['label'] : ('#' . (int) $row['object_id']);
        // Receipts open on a cash-gated screen the trail's readers may lack.
        if (($type === 'receipt') && ((int) $row['object_id'] > 0)) {
            $link = erp_receipt_link_html((int) $row['object_id'], $label, 'pg-link-body-emphasis');
        } else {
            $link = (isset($types[$type]) && ($types[$type][1] !== '') && ((int) $row['object_id'] > 0))
                ? '<a class="pg-link-body-emphasis" href="' . h($types[$type][1] . (int) $row['object_id']) . '">' . h($label) . '</a>'
                : h($label);
        }

        $records .= '<div class="pg-text-2 d-flex flex-wrap gap-3 align-items-baseline">'
            . pg_pill(erp_audit_event_text($row), 'secondary')
            . '<span class="text-break">' . $link . '</span>'
            . (((int) $row['amount'] !== 0) ? '<span class="fg-secondary">' . h(erp_money_out_currency((int) $row['amount'], (string) $row['currency'])) . '</span>' : '')
            . '</div>';
    }

    $kind = erp_audit_actor_kind($first);
    $who = (($kind === 'job') || ($kind === 'link')) ? '<span class="fg-secondary">' . h($sources[$kind]) . '</span>' : '<span class="text-break">' . h((string) $first['username']) . '</span>';

    $output_rows .= '
        <tr>
            <td class="text-nowrap align-top" data-sort="' . (int) $first['created_at'] . '">' . h(prepare_form_data_for_output(date('Y-m-d H:i:s', (int) $first['created_at']), 'date and time')) . '</td>
            <td class="align-top">' . $who
                . (((string) $first['source'] === 'api') ? ' ' . pg_pill($sources['api'], 'info') : '')
                . (((string) $first['ip'] !== '') ? '<div class="pg-text-meta font-monospace">' . h((string) $first['ip']) . '</div>' : '') . '</td>
            <td class="align-top">' . $lines . $records . '</td>
        </tr>';
}

if ($output_rows === '') {
    $output_rows = '<tr data-pg-sort-fixed><td colspan="3" class="text-center fg-secondary py-7">'
        . (empty($query) ? lang('Nothing has been recorded yet. Every document, receipt and change made in the ERP from now on is listed here.') : lang('Nothing matches these filters.')) . '</td></tr>';
}

$user_options = '<option value="">' . lang('Everyone') . '</option><option value="@job"' . (($filters['user'] === '@job') ? ' selected' : '') . '>' . h($sources['job']) . '</option>'
    . '<option value="@link"' . (($filters['user'] === '@link') ? ' selected' : '') . '>' . h($sources['link']) . '</option>';
foreach ($people as $name => $source) {
    $user_options .= '<option value="' . h($name) . '"' . (($filters['user'] === $name) ? ' selected' : '') . '>' . h($name . (($source === 'api') ? ' (' . $sources['api'] . ')' : '')) . '</option>';
}

$type_options = '<option value="">' . lang('All records') . '</option>';
foreach ($types as $code => $type) {
    $type_options .= '<option value="' . h($code) . '"' . (($filters['type'] === $code) ? ' selected' : '') . '>' . h($type[0]) . '</option>';
}
$type_options .= '<option value="log"' . (($filters['type'] === 'log') ? ' selected' : '') . '>' . lang('Screen log lines') . '</option>';

$output_record = '';
if (($filters['id'] > 0) && isset($types[$filters['type']])) {
    $output_record = '<div class="alert theme-info d-flex flex-wrap gap-3 align-items-center">'
        . '<span>' . h(lang(array('string' => 'Only the entries for this record: {var:1} #{var:2}', 'vars' => array($types[$filters['type']][0], $filters['id'])))) . '</span>'
        . '<a class="ms-auto" href="erp_audit.php">' . lang('All entries') . '</a></div>';
}

$output_more = ($page['next'] > 0)
    ? '<div class="text-center mb-7"><a class="btn btn-sm btn-outline theme-secondary" href="erp_audit.php?' . h(http_build_query($query + array('before' => $page['next']))) . '">' . lang('Older entries') . '</a></div>'
    : '';

echo
pg_page_shell([
    'title' => lang('Audit trail'),
    'extra classes' => 'erp erp_audit pg-measure-list',
    'icon' => 'erp',
    'heading' => lang('Audit trail'),
    'heading_description' => lang('Who did what in the ERP, when and from where: documents, receipts, accounts, expenses and every change the ERP screens record. Kept for as long as the books are, unlike the site log, which is emptied after six months.'),
    'cancel' => false,
]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12 2xl:col-10">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '

            <nav id="button_bar" class="pg-toolbar navigation" aria-label="' . lang('Button Bar') . '">
                ' . (erp_audit_ready() ? '<a class="btn btn-sm btn-outline theme-secondary" href="erp_audit.php?' . h(http_build_query($query + array('format' => 'csv'))) . '"><i class="bi bi-filetype-csv me-1" aria-hidden="true"></i>' . lang('Download as CSV') . '</a>' . pg_list_excel_link('erp_audit.php?' . http_build_query($query + array('format' => 'csv'))) : '') . '
                ' . (!empty($query) ? '<a class="btn btn-sm btn-outline theme-secondary" href="erp_audit.php">' . lang('Clear filters') . '</a>' : '') . '
                <div class="pg-toolbar-grow pg-text-meta">' . lang('Newest first; the lines one action wrote are shown together.') . '</div>
            </nav>

            <form method="get" action="erp_audit.php" class="card pg-card my-7" role="search">
                <div class="card-body">
                    <div class="row g-3 align-items-end">
                    <div class="col-6 md:col-2">
                        <label class="pg-field-label" for="audit_from">' . lang('Start date') . '</label>
                        <input type="date" data-pg-date class="form-control form-control-sm" id="audit_from" name="from" value="' . h($filters['from']) . '" />
                    </div>
                    <div class="col-6 md:col-2">
                        <label class="pg-field-label" for="audit_to">' . lang('End date') . '</label>
                        <input type="date" data-pg-date class="form-control form-control-sm" id="audit_to" name="to" value="' . h($filters['to']) . '" />
                    </div>
                    <div class="col-6 md:col-2">
                        <label class="pg-field-label" for="audit_user">' . lang('User') . '</label>
                        <select class="form-control form-control-sm" id="audit_user" name="user">' . $user_options . '</select>
                    </div>
                    <div class="col-6 md:col-2">
                        <label class="pg-field-label" for="audit_type">' . lang('Record') . '</label>
                        <select class="form-control form-control-sm" id="audit_type" name="type">' . $type_options . '</select>
                        ' . (($filters['id'] > 0) ? '<input type="hidden" name="id" value="' . (int) $filters['id'] . '" />' : '') . '
                    </div>
                    <div class="col-12 md:col-4">
                        <label class="pg-field-label" for="audit_search">' . lang('Search') . '</label>
                        <div class="input-group input-group-sm">
                            <input type="search" class="form-control" id="audit_search" name="search" value="' . h($filters['search']) . '" placeholder="' . h(lang('Number, name, user or IP')) . '" />
                            <button type="submit" class="btn btn-outline theme-secondary"><i class="bi bi-search" aria-hidden="true"></i><span class="visually-hidden">' . lang('Search') . '</span></button>
                        </div>
                    </div>
                    </div>
                </div>
            </form>

            ' . $output_record . '

            <div class="card pg-card erp-list-card my-7">
                <div class="card-body p-0 table-responsive">
                    <table class="table erp-list-table table-hover mb-0" data-pg-sort>
                        <thead>
                            <tr>
                                <th style="width:11rem">' . lang('Date') . '</th>
                                <th style="width:14rem">' . lang('User') . '</th>
                                <th>' . lang('Action') . '</th>
                            </tr>
                        </thead>
                        <tbody>' . $output_rows . '</tbody>
                    </table>
                </div>
            </div>
            ' . $output_more . '
        </div>
    </div>
</main>
' . get_date_picker_format() . pg_fields_script() .
output_footer();

$liveform->remove_form();
