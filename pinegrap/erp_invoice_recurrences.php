<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - repeating invoices: every invoice set to be written again, when the
 * next one is due, how it is written and what stood in its way. Started and
 * stopped on the invoice itself; the work lives in
 * includes/erp/invoice_recurring.php.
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
include_once('liveform.class.php');
$liveform = new liveform('erp_invoice_recurrences');

$ready = erp_invoice_recurring_ready();
$show_stopped = !empty($_GET['all']);

if (!$ready) {
    $liveform->mark_error('', lang('Repeating invoices come with the software update; run the update to use them.'));
}

$periods = erp_expense_recurring_periods();
$modes = erp_invoice_recurring_modes();
$output_rows = '';
$recurrences = erp_invoice_recurrences(!$show_stopped);
$recurrences_count = (count($recurrences) < 500) ? count($recurrences) : erp_invoice_recurrences_count(!$show_stopped);

// The invoice screens' back arrow returns here, to the same view.
$output_send_to = '&send_to=' . urlencode(REQUEST_URL);

foreach ($recurrences as $row) {
    $active = ((string) $row['status'] === 'active');

    $output_rows .= '
        <tr' . ($active ? '' : ' class="opacity-75"') . '>
            <td style="min-width:14rem;max-width:260px" class="text-break">' . h((string) $row['account_title']) . '</td>
            <td class="text-nowrap"><a class="pg-link-body-emphasis" href="' . h('edit_erp_invoice.php?id=' . (int) $row['source_invoice_id'] . $output_send_to . '#erp-recurring') . '">' . h((string) $row['source_number']) . '</a></td>
            <td data-sort="' . (int) $row['every_months'] . '">' . h($periods[(int) $row['every_months']] ?? '') . '</td>
            <td>' . h($modes[(string) $row['mode']] ?? '') . '</td>
            <td class="text-nowrap" data-sort="' . ($active ? h(str_replace('-', '', (string) $row['next_date'])) : '') . '">' . ($active ? h(prepare_form_data_for_output((string) $row['next_date'], 'date')) : pg_pill(lang('Stopped'), 'secondary'))
                . (((string) $row['end_date'] !== '0000-00-00') ? '<div class="pg-text-meta">' . h(lang(array('string' => 'Until {var:1}.', 'vars' => prepare_form_data_for_output((string) $row['end_date'], 'date', false)))) . '</div>' : '') . '</td>
            <td class="text-end text-nowrap" data-sort="' . (int) $row['next_total'] . '">' . h(erp_money_out_currency((int) $row['next_total'], (string) $row['currency'])) . '</td>
            <td class="text-end">' . (int) $row['occurrences'] . '</td>
            <td>' . (((int) ($row['last_id'] ?? 0) > 0)
                ? '<a class="pg-link-body-emphasis" href="' . h((((string) $row['last_status'] === 'draft') ? 'edit_erp_invoice_draft.php' : 'edit_erp_invoice.php') . '?id=' . (int) $row['last_invoice_id'] . $output_send_to) . '">' . h(((string) $row['last_number'] !== '') ? (string) $row['last_number'] : lang('Draft')) . '</a>'
                : '—')
                . (((string) $row['last_error'] !== '') ? '<div class="pg-text-meta fg-warning">' . h((string) $row['last_error']) . '</div>' : '')
                . ($row['rate_differs'] ? '<div class="pg-text-meta fg-warning">' . h(lang('A line\'s tax rate differs from the product\'s rate today. To follow it, stop this repeat and repeat an invoice that has today\'s rate.')) . '</div>' : '') . '</td>
        </tr>';
}

// The look's empty state in place of the table: a cell spanning the columns
// was as wide as the table and cut at a phone's edge.
$output_list = '';

if ($output_rows === '') {
    // Nothing running, but stopped repeats exist: point to the view that
    // shows them instead of saying there are none.
    $output_empty = (!$show_stopped && (erp_invoice_recurrences_count(false) > 0))
        ? lang('No invoice repeats right now. Choose "All" to see the stopped ones.')
        : lang('No invoice repeats yet. Open an issued invoice typed in the ERP and use "Repeat this invoice".');
    $output_list = '<div class="ws-empty py-7"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>' . $output_empty . '</div>';
}

echo
pg_page_shell([
    'title' => lang('Repeating invoices'),
    'extra classes' => 'erp erp_invoices pg-measure-list',
    'icon' => 'erp',
    'heading' => lang('Repeating invoices'),
    'heading_description' => lang('Invoices written again every month, every three months or every year: maintenance contracts, rents, subscriptions.'),
    'cancel' => array('enable' => 'true', 'url' => 'erp_invoices.php', 'title' => lang('Invoices')),
    'breadcrumb' => array(
        array('label' => lang('Invoices'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_invoices.php'),
        array('label' => lang('Repeating invoices')),
    ),
]) . '
<main id="content" class="container-fluid">
    ' . pg_screen_toolbar(array(
        'grow'   => '<span class="pg-text-meta">' . h(lang(array('string' => '{var:1} repeating invoice(s)', 'vars' => array(pg_format_number($recurrences_count, 0))))) . '</span>',
        'search' => pg_filter_select('all', array('' => lang('Running'), '1' => lang('All')), $show_stopped ? '1' : '', array('label' => lang('Show'), 'icon' => 'funnel', 'action' => 'erp_invoice_recurrences.php')),
    )) . '
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '

            <div class="card pg-card erp-list-card my-7">
                ' . (($output_list !== '') ? $output_list : '
                <div class="card-body p-0 table-responsive">
                    <table class="table erp-list-table table-hover align-middle mb-0" data-pg-sort>
                        <thead>
                            <tr>
                                <th>' . lang('Account') . '</th>
                                <th>' . lang('From invoice') . '</th>
                                <th>' . lang('Repeats') . '</th>
                                <th>' . lang('Each invoice is') . '</th>
                                <th>' . lang('Next invoice on') . '</th>
                                <th class="text-end">' . lang('Total') . '</th>
                                <th class="text-end">' . lang('Written') . '</th>
                                <th>' . lang('Last one') . '</th>
                            </tr>
                        </thead>
                        <tbody>' . $output_rows . '</tbody>
                    </table>
                </div>
                <div class="form-text px-5 pb-5">' . lang('The total is what the next invoice comes to at today\'s tax rates; a stopped one shows its source invoice\'s. A day in a locked period is skipped; anything else that stands in the way is retried the next day.')
                    . (($recurrences_count > count($recurrences)) ? ' ' . h(lang(array('string' => 'The first {var:1} of {var:2} are listed, by the date of their next invoice.', 'vars' => array(pg_format_number(count($recurrences), 0), pg_format_number($recurrences_count, 0))))) : '') . '</div>') . '
            </div>
        </div>
    </div>
</main>' .
output_footer();

$liveform->remove_form();
