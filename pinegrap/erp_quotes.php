<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the quotes: every offer written to a customer, newest first, by what
 * became of it. The work lives in includes/erp/quotes.php.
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
$liveform = new liveform('erp_quotes');

$statuses = erp_quote_statuses();
$state = is_string($_GET['state'] ?? null) ? $_GET['state'] : '';
$state = isset($statuses[$state]) ? $state : '';
$search = mb_substr(trim(is_string($_GET['search'] ?? null) ? $_GET['search'] : ''), 0, 100);
// One value only: an array (?account_id[]=x) cast to 1 and narrowed the
// list to the first account.
$account_id = max(0, is_scalar($_GET['account_id'] ?? null) ? (int) $_GET['account_id'] : 0);
$readonly = defined('USER_ERP_READONLY') && USER_ERP_READONLY;

if (!erp_quotes_ready()) {
    $liveform->mark_error('', lang('Quotes come with the software update; run the update to use them.'));
}

$rows = erp_quote_rows(array('state' => $state, 'search' => $search, 'account_id' => $account_id, 'limit' => 300));
$output_rows = '';

foreach ($rows as $row) {
    $row_state = erp_quote_state($row);
    $status = $statuses[$row_state] ?? array($row_state, 'secondary');

    $output_rows .= '
        <tr>
            <td class="text-nowrap"><a class="pg-link-body-emphasis fw-semibold" href="edit_erp_quote.php?id=' . (int) $row['id'] . h('&send_to=' . urlencode(REQUEST_URL)) . '">' . h((string) $row['full_number']) . '</a></td>
            <td class="text-nowrap" data-sort="' . h(str_replace('-', '', (string) $row['issue_date'])) . '">' . h(prepare_form_data_for_output((string) $row['issue_date'], 'date')) . '</td>
            <td style="min-width:14rem;max-width:280px" class="text-break">' . h((string) $row['account_title']) . '</td>
            <td class="text-nowrap" data-sort="' . h(str_replace('-', '', (string) $row['valid_until'])) . '">' . h(prepare_form_data_for_output((string) $row['valid_until'], 'date')) . '</td>
            <td class="text-end text-nowrap" data-sort="' . (int) $row['grand_total'] . '">' . h(erp_money_out_currency((int) $row['grand_total'], (string) $row['currency'])) . '</td>
            <td>' . pg_pill($status[0], $status[1])
                . (!empty($row['signed']) ? ' <i class="bi bi-pen fg-success" title="' . h(lang('Signed')) . '" aria-hidden="true"></i><span class="visually-hidden">' . h(lang('Signed')) . '</span>' : '')
                . (($row_state === 'invoiced')
                    ? ' <a class="pg-text-2 pg-link-body-emphasis" href="' . (((string) $row['invoice_status'] === 'draft') ? 'edit_erp_invoice_draft.php' : 'edit_erp_invoice.php') . '?id=' . (int) $row['invoice_id'] . '">'
                        . h(((string) $row['invoice_number'] !== '') ? (string) $row['invoice_number'] : lang('Draft')) . '</a>'
                    : '') . '</td>
        </tr>';
}

// No quote, or none found: the look's empty state in place of the table.
// A cell spanning the columns was as wide as the table, which scrolls
// sideways on a phone, so its sentence was cut at the screen's edge.
$output_list = '';

if ($output_rows === '') {
    $output_list = '<div class="ws-empty py-7"><i class="bi bi-file-earmark-text" aria-hidden="true"></i>'
        . ((($state === '') && ($search === '') && ($account_id === 0)) ? lang('No quote yet. "New quote" writes an offer to a customer.') : lang('No quote matches.')) . '</div>';
}

// One account's quotes, from its card: said above the list, with the way
// back to every account's.
$output_filter_note = '';

if ($account_id > 0) {
    $account_title = (string) db_value("SELECT title FROM erp_accounts WHERE id = '" . $account_id . "' LIMIT 1");
    $clear_query = http_build_query(array_filter(array('state' => $state, 'search' => $search)));
    $output_filter_note = '
            <div class="alert theme-secondary d-flex align-items-center gap-3 py-3 mb-5" role="status">
                <i class="bi bi-funnel" aria-hidden="true"></i>
                <span>' . h(lang(array('string' => 'Showing: {var:1}', 'vars' => ($account_title !== '') ? $account_title : ('#' . $account_id)))) . '</span>
                <span class="fg-secondary">(' . ((count($rows) >= 300) ? '300+' : count($rows)) . ')</span>
                <a href="erp_quotes.php' . (($clear_query !== '') ? '?' . h($clear_query) : '') . '" class="ms-auto pg-link-body-emphasis">' . lang('Clear the filter') . '</a>
            </div>';
}

$filter_options = array('' => lang('All'));
foreach ($statuses as $code => $status) {
    $filter_options[$code] = $status[0] . (($code === 'open') ? ' (' . (int) erp_quote_open_count($account_id) . ')' : '');
}
$output_filters = pg_filter_select('state', $filter_options, $state, array('label' => lang('Status'), 'icon' => 'funnel', 'action' => 'erp_quotes.php', 'keep' => array('search', 'account_id')));

// The list named to the assistant: the status and the account it is
// narrowed to; the search box's text stays on the screen.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
pg_assistant_panel_view(lang('Quotes'), array(
    lang('Status')  => ($state !== '') ? (string) ($statuses[$state][0] ?? '') : '',
    lang('Account') => ($account_id > 0) ? (($account_title !== '') ? $account_title : '#' . $account_id) : '',
));

echo
pg_page_shell([
    'title' => lang('Quotes'),
    'extra classes' => 'erp erp_invoices pg-measure-list',
    'icon' => 'erp',
    'heading' => lang('Quotes'),
    'heading_description' => lang('Priced offers to customers, and what became of them. A quote moves no money and no stock until it becomes an invoice.'),
    'cancel' => false,
]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '

            <nav id="button_bar" class="pg-toolbar navigation" aria-label="' . lang('Button Bar') . '">
                ' . ((!$readonly && erp_quotes_ready()) ? '<a class="pg-button pg-button-fill" href="add_erp_quote.php' . (($account_id > 0) ? '?account_id=' . $account_id : '') . '"><i class="bi bi-plus-lg" aria-hidden="true"></i>' . lang('New quote') . '</a>' : '') . '
                <div class="pg-toolbar-grow"></div>
                <form method="get" action="erp_quotes.php" class="pg-toolbar-search disable_shortcut" role="search">
                    ' . (($state !== '') ? '<input type="hidden" name="state" value="' . h($state) . '" />' : '') . '
                    ' . (($account_id > 0) ? '<input type="hidden" name="account_id" value="' . $account_id . '" />' : '') . '
                    <label class="form-control form-control-sm form-adorn rounded-pill">
                        <span class="form-adorn-text" aria-hidden="true"><i class="bi bi-search"></i></span>
                        <input type="search" class="form-ghost" name="search" value="' . h($search) . '" placeholder="' . h(lang('Number or account')) . '" aria-label="' . h(lang('Search')) . '" autocomplete="off" />
                    </label>
                </form>
                ' . $output_filters . '
            </nav>
            ' . $output_filter_note . '

            <div class="card pg-card erp-list-card my-7">
                ' . (($output_list !== '') ? $output_list : '
                <div class="card-body p-0 table-responsive position-relative">
                    <table class="table erp-list-table table-hover align-middle mb-0" data-pg-sort>
                        <thead>
                            <tr>
                                <th>' . lang('Quote No') . '</th>
                                <th>' . lang('Date') . '</th>
                                <th>' . lang('Account') . '</th>
                                <th>' . lang('Valid until') . '</th>
                                <th class="text-end">' . lang('Total') . '</th>
                                <th>' . lang('Status') . '</th>
                            </tr>
                        </thead>
                        <tbody>' . $output_rows . '</tbody>
                    </table>
                </div>
                <div class="form-text px-5 pb-5">' . h(lang(array('string' => 'The latest {var:1} quotes; search or pick a status to narrow the list.', 'vars' => 300))) . '</div>') . '
            </div>
        </div>
    </div>
</main>' .
output_footer();

$liveform->remove_form();
