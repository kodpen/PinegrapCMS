<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - aging report.
 *
 * What each account owed (receivables) or was owed (payables) on a date, laid
 * out by how far past due it was: not yet due, 1-30, 31-60, 61-90 and over 90
 * days. Every figure is in the base currency at the booked rates; the
 * arithmetic lives in includes/erp/aging.php, shared with the invoice list and
 * the dashboard. Add csv=1 to the same address to get the table as a file.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_openings.php');
include_once('liveform.class.php');
$liveform = new liveform('erp_aging');

// The address carries the whole state, so a view can be bookmarked or linked
// from the dashboard. Anything that is not one of the known values falls back.
$direction = (($_GET['direction'] ?? 'sales') === 'purchase') ? 'purchase' : 'sales';
$as_of = erp_aging_as_of($_GET['as_of'] ?? '');
$is_today = ($as_of === date('Y-m-d'));

$folded = erp_aging_report($direction, $as_of);
$buckets = erp_aging_buckets();

$query = 'direction=' . $direction . '&as_of=' . $as_of;

// The file: the same table, written before any page output.
if (!empty($_GET['csv'])) {
    $csv = erp_aging_csv($folded);
    // Documents counted, then the age buckets, the total and the unallocated
    // money.
    pg_list_excel_capture(array(1 => 'number') + array_fill(2, count($csv['columns']) - 2, 'money'), lang('Aging'));

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="aging_' . $direction . '_' . $as_of . '.csv"');
    header('Cache-Control: no-store');

    erp_export_write_csv($csv['columns'], $csv['rows'], 'php://output');
    exit();
}

$direction_titles = array(
    'sales' => lang('Receivables'),
    'purchase' => lang('Payables'),
);

$output_rows = '';
$output_deposits = '';
$base_currency = erp_base_currency();

foreach ($folded['accounts'] as $account) {
    $account_id = (int) $account['id'];
    $account_query = $query . '&account_id=' . $account_id;

    $output_cells = '';
    foreach (array_keys($buckets) as $key) {
        $amount = (int) $account['buckets'][$key];
        $output_cells .= '<td class="text-end' . (($amount > 0) ? '' : ' fg-secondary') . '" data-sort="' . $amount . '">'
            . ((($amount > 0) && empty($account['lines']))
                ? '<a href="erp_invoices.php?' . h($account_query . '&bucket=' . $key) . '" class="pg-link-body-emphasis">' . h(erp_money_out($amount)) . '</a>'
                : h(erp_money_out(max(0, $amount))))
            . '</td>';
    }

    // In the base currency like the rest of the line; money held in another
    // currency is named in its own under it.
    $output_unallocated_in = '';
    foreach ($account['unallocated_in'] as $code => $amount) {
        if ($code !== $base_currency) {
            $output_unallocated_in .= '<div class="pg-text-meta fg-secondary text-nowrap">' . h(erp_money_out_currency($amount, $code)) . '</div>';
        }
    }

    // A deposit to be given back is named under the table, in no column.
    foreach (erp_held_deposit_staff_texts($account['held_deposit_in'], $direction) as $deposit_text) {
        $output_deposits .= '<li>' . h($account['label'] . ': ' . $deposit_text) . '</li>';
    }

    $output_rows .=
        '<tr>
            <th scope="row" class="text-wrap" data-sort="' . h($account['label']) . '"><a href="edit_erp_account.php?id=' . $account_id . '" class="pg-link-body-emphasis">' . h($account['label']) . '</a>'
                . '<div class="pg-text-meta fg-secondary">' . h(lang(array('string' => '{var:1} document(s)', 'vars' => (int) $account['count']))) . (!empty($account['lines'])
                    ? ' · <a href="erp_accounts.php?view=openings&amp;lines_of=' . $account_id . '">' . h(lang(array('string' => '{var:1} from the opening balance', 'vars' => (int) $account['lines']))) . '</a>'
                    : '') . '</div></th>
            ' . $output_cells . '
            <td class="text-end fw-bold" data-sort="' . (int) $account['total'] . '">' . (empty($account['lines'])
                ? '<a href="erp_invoices.php?' . h($account_query . '&filter=open') . '" class="pg-link-body-emphasis">' . h(erp_money_out((int) $account['total'])) . '</a>'
                : h(erp_money_out((int) $account['total'])))
                . (($account['own_debt'] > 0) ? '<div class="pg-text-meta fg-secondary fw-normal">' . h(lang(array('string' => 'We owe, due: {var:1}', 'vars' => erp_money_out((int) $account['own_debt'])))) . '</div>' : '')
                . (($account['unexplained'] > 0) ? '<div class="pg-text-meta fg-secondary fw-normal text-wrap ms-auto" style="min-width:9rem;max-width:16rem">' . h(lang(array('string' => 'Also owes {var:1} that no invoice explains', 'vars' => erp_money_out((int) $account['unexplained'])))) . '</div>' : '') . '</td>
            <td class="text-end' . (($account['unallocated'] > 0) ? '' : ' fg-secondary') . '" data-sort="' . (int) $account['unallocated'] . '">' . h(erp_money_out((int) $account['unallocated'])) . $output_unallocated_in . '</td>
        </tr>';
}

$output_total_cells = '';
foreach (array_keys($buckets) as $key) {
    $output_total_cells .= '<td class="text-end">' . h(erp_money_out((int) $folded['totals']['buckets'][$key])) . '</td>';
}

$output_headings = '';
foreach ($buckets as $label) {
    $output_headings .= '<th class="text-end">' . h($label) . '</th>';
}

// The other direction keeps the date (its select sends a form of its own
// through the form attribute); the date form keeps the direction.
$output_direction_options = '';
foreach ($direction_titles as $key => $label) {
    $output_direction_options .= '<option value="' . h($key) . '"' . (($key === $direction) ? ' selected' : '') . '>' . h($label) . '</option>';
}

$output_fx_note = erp_fx_enabled()
    ? '<p class="pg-report-frame-note px-7 py-5 mb-0">' . lang('Foreign-currency documents are counted at the rate they were booked at.') . '</p>'
    : '';

// Only when there is some: what the last column is, and that no figure of the
// table was lowered by it.
$output_unallocated_note = ($folded['totals']['unallocated'] > 0)
    ? '<p class="pg-report-frame-note px-7 py-5 mb-0">' . lang('Unallocated is the money on the account that is not matched to a document yet. It is not taken off the total.') . '</p>'
    : '';

// The firm's own due debt stands under an account's total for the same reason.
$output_own_debt_note = ($folded['totals']['own_debt'] > 0)
    ? '<p class="pg-report-frame-note px-7 py-5 mb-0">' . lang('"We owe, due" is what you owe the account on its own invoices that are due. While it covers what is overdue no reminder goes out; it is not taken off the total.') . '</p>'
    : '';

$output_unexplained_note = ($folded['totals']['unexplained'] > 0)
    ? '<p class="pg-report-frame-note px-7 py-5 mb-0">' . lang('"Also owes" is what the account\'s balance has beyond its open invoices, such as money given back to a customer whose payment was taken back later. It has no due date, so it is not aged and not in the total.') . '</p>'
    : '';

$output_deposit_note = ($output_deposits !== '')
    ? '<ul class="pg-report-frame-note list-unstyled px-7 py-5 mb-0" id="erp_aging_deposits">' . $output_deposits . '</ul>'
    : '';

$openings = erp_openings_left($direction, $as_of);
$output_openings_note = erp_openings_aging_note(count($openings['accounts']), $openings['amount'], $direction);

// Nothing open on the date: a sentence in the table's place. A message row
// spanning every column sat in the middle of a table wider than a phone
// and was cut off at its edge.
$output_table = ($output_rows === '')
    ? '<p class="text-center fg-secondary py-7 px-7 mb-0">' . lang('No invoices were open on this date.') . '</p>'
    : '
                    <table class="pg-report-table" data-pg-sort>
                        <thead>
                            <tr>
                                <th>' . lang('Account') . '</th>
                                ' . $output_headings . '
                                <th class="text-end">' . lang('Total') . '</th>
                                <th class="text-end">' . lang('Unallocated') . '</th>
                            </tr>
                        </thead>
                        <tbody>' . $output_rows . '</tbody>
                        <tfoot>
                            <tr class="pg-report-total">
                                <th scope="row">' . lang('Total') . '</th>
                                ' . $output_total_cells . '
                                <td class="text-end">' . h(erp_money_out((int) $folded['totals']['total'])) . '</td>
                                <td class="text-end">' . h(erp_money_out((int) $folded['totals']['unallocated'])) . '</td>
                            </tr>
                        </tfoot>
                    </table>
                    ';

// The report named to the assistant: its side and the day it is read on.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
pg_assistant_panel_view(lang('Aging report'), array(
    lang('Direction') => $direction_titles[$direction],
    lang('Date')      => pg_assistant_panel_view_dates($as_of, $as_of),
));

echo
pg_page_shell(array(
        'title' => lang('Aging report'),
        'extra classes' => 'erp erp_aging pg-measure-report',
        'icon' => 'erp',
        'heading' => lang('Aging report'),
        'heading_description' => lang('Open invoices by account and by how long they have been past due, in the base currency.'),
        'cancel' => false,
    )) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '

            <form method="get" action="erp_aging.php" class="pg-report-tools disable_shortcut" id="erp_aging_as_of">
                <input type="hidden" name="direction" value="' . h($direction) . '" />
                <span class="pg-report-field">
                    <label class="pg-report-label" for="direction">' . lang('Direction') . '</label>
                    <select class="form-control" id="direction" name="direction" form="erp_aging_direction" onchange="this.form.submit()">' . $output_direction_options . '</select>
                </span>
                <span class="pg-report-field">
                    <label class="pg-report-label" for="as_of">' . lang('As of') . '</label>
                    <input type="date" data-pg-date class="form-control" id="as_of" name="as_of" value="' . h($as_of) . '" max="' . h(date('Y-m-d')) . '" />
                </span>
                <button type="submit" class="pg-button pg-button-quiet"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>' . lang('Show') . '</button>
                <span class="pg-report-range text-wrap">' . h(lang(array('string' => '{var:1} as of {var:2}: {var:3} document(s) open on {var:4} account(s)', 'vars' => array($direction_titles[$direction], prepare_form_data_for_output($as_of, 'date', false), (int) $folded['totals']['count'], count($folded['accounts']))))) . '</span>
                <a class="pg-button pg-button-quiet ms-auto" href="erp_invoices.php?' . h($query . '&filter=' . ($is_today ? 'overdue' : 'open')) . '"><i class="bi bi-receipt" aria-hidden="true"></i>' . lang('Invoices') . '</a>
                <a class="pg-button pg-button-quiet" href="erp_aging.php?' . h($query) . '&amp;csv=1"><i class="bi bi-filetype-csv" aria-hidden="true"></i>' . lang('Download CSV') . '</a>
                ' . pg_list_excel_link('erp_aging.php?' . $query . '&csv=1', 'pg-button pg-button-quiet') . '
            </form>
            <form method="get" action="erp_aging.php" class="disable_shortcut" id="erp_aging_direction">' . ((isset($_GET['as_of']) && is_scalar($_GET['as_of']) && ((string) $_GET['as_of'] !== '')) ? '<input type="hidden" name="as_of" value="' . h((string) $_GET['as_of']) . '" />' : '') . '</form>

            <section class="pg-card pg-report-frame">
                <div class="pg-report-frame-head">
                    <h3 class="pg-report-frame-title">' . h($direction_titles[$direction]) . '</h3>
                    <span class="pg-report-frame-note">' . h(prepare_form_data_for_output($as_of, 'date', false)) . '</span>
                </div>
                <div class="pg-report-frame-body">' . $output_table . '</div>
                ' . erp_on_road_line_html(($is_today && ($direction === 'sales')) ? $folded['totals']['on_road'] : 0) . $output_unallocated_note . $output_own_debt_note . $output_unexplained_note . $output_deposit_note . $output_openings_note . $output_fx_note . '
            </section>
        </div>
    </div>
</main>
' . get_date_picker_format() . pg_fields_script() .
output_footer();

$liveform->remove_form();
