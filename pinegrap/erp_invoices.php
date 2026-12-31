<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the invoice register.
 *
 * This screen only lists. Raising an invoice from an order is
 * add_erp_invoice.php, typing one in is add_erp_manual_invoice.php, a draft
 * is edited on edit_erp_invoice_draft.php and a document is read on
 * edit_erp_invoice.php.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/drawer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/list_export.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_search.php');
include_once('liveform.class.php');
$liveform = new liveform('erp_invoices');

// Repeating invoices that have come due are written on a visit too, so a
// store without a crontab still bills its contracts; one indexed read
// otherwise.
if (function_exists('erp_invoice_recurring_ready') && erp_invoice_recurring_ready() && !(defined('USER_ERP_READONLY') && USER_ERP_READONLY)) {
    $recurring_run = erp_invoice_recurring_run();

    if ($recurring_run['written'] > 0) {
        $liveform->add_notice(h(lang(array('string' => '{var:1} repeating invoice(s) were written.', 'vars' => (int) $recurring_run['written']))));
    }
}

// The e-document view in the address, checked against the keys the screen
// knows. It narrows the register on its own or together with a due-date view.
$edoc_filters = (erp_edoc_installed() && erp_edoc_in_use()) ? erp_edoc_filters() : array();
$edoc_filter = is_string($_GET['edoc'] ?? null) ? $_GET['edoc'] : '';
$edoc_filter = isset($edoc_filters[$edoc_filter]) ? $edoc_filter : '';

// Ticking rows and acting on them is offered only where there is a provider
// to act through, and not to the read-only accountant.
$edoc_provider = erp_edoc_installed() ? erp_edoc_active() : '';
$readonly = defined('USER_ERP_READONLY') && USER_ERP_READONLY;
$edoc_bulk = ($edoc_provider !== '') && !$readonly;

// The address this screen was opened at, rebuilt from the values it knows,
// so a bulk action comes back to the same view.
$self_query = array();
foreach (array('filter', 'direction', 'account_id', 'bucket', 'as_of', 'edoc', 'closed', 'search') as $self_key) {
    if (isset($_GET[$self_key]) && is_string($_GET[$self_key]) && ($_GET[$self_key] !== '')) {
        $self_query[$self_key] = (string) $_GET[$self_key];
    }
}

// The days the list is read between, by the issue date. They live in the
// address alone, as read: a list opened anew is whole, and a range that is on
// always shows in its fields and in the line over the list.
$period = erp_invoice_list_period($_GET['from'] ?? '', $_GET['to'] ?? '');
foreach (array('from', 'to') as $self_key) {
    if ($period[$self_key] !== '') {
        $self_query[$self_key] = $period[$self_key];
    }
}
$self_url = 'erp_invoices.php' . (!empty($self_query) ? ('?' . http_build_query($self_query)) : '');

// Bulk e-document work on the ticked rows: send, hand the provider's draft to
// GİB, or ask where each one stands. Every document goes through the same
// function its own screen's button calls, so the gates are the same ones; a
// document an action does not apply to is counted as skipped, not as a
// failure, and uses no place of the cap. The number per click is capped
// because each document is at least one call to the provider, and a request
// has to finish. The action is one value; one posted as an array is no action.
pg_request_single_values(array('erp_action', 'counter_invoice_id'));

if ($_POST && $edoc_bulk && in_array((string) ($_POST['erp_action'] ?? ''), array('edoc_bulk_send', 'edoc_bulk_submit', 'edoc_bulk_poll'), true)) {
    validate_token_field();

    $bulk_action = (string) $_POST['erp_action'];
    $bulk_limit = 25;
    $bulk_ids = array();
    // A ticked row is one number; one sent as an array is no row, rather
    // than invoice 1.
    foreach ((array) ($_POST['invoice_ids'] ?? array()) as $bulk_id) {
        if (is_scalar($bulk_id) && ((int) $bulk_id > 0)) {
            $bulk_ids[(int) $bulk_id] = true;
        }
    }
    $bulk_ids = array_keys($bulk_ids);

    if (empty($bulk_ids)) {
        $liveform->mark_error('_error', lang('Tick at least one invoice first.'));
        go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . $self_url);
    }

    pg_time_limit(300);

    // Each document by its number, else its id.
    $bulk_name = function ($id) {
        $number = (string) db_value("SELECT full_number FROM erp_invoices WHERE id = '" . (int) $id . "'");

        return ($number !== '') ? $number : ('#' . (int) $id);
    };

    // Whether the action applies at all, asked before any call is made.
    $bulk_check = function ($id) use ($bulk_action) {
        $invoice = db_item("SELECT * FROM erp_invoices WHERE id = '" . (int) $id . "' LIMIT 1");

        if (!is_array($invoice)) {
            return lang('The invoice could not be found.');
        }

        if ($bulk_action === 'edoc_bulk_send') {
            $gate = erp_edoc_invoice_can_send($invoice);

            if (!$gate['ok']) {
                return (string) $gate['reason'];
            }

            // Asked, and answered, on the invoice's own screen.
            return erp_edoc_invoice_send_unclear($invoice) ? erp_edoc_invoice_unclear_text('send', $gate['provider']) : null;
        }

        if ($bulk_action === 'edoc_bulk_submit') {
            if ((string) $invoice['edoc_status'] !== 'created') {
                return '';
            }

            $refusal = (string) erp_edoc_invoice_submit_refusal($invoice);

            if (($refusal === '') && erp_edoc_invoice_hand_over_unclear($invoice)) {
                $refusal = erp_edoc_invoice_unclear_text('hand_over', (string) $invoice['edoc_provider']);
            }

            return ($refusal === '') ? null : $refusal;
        }

        return ((string) ($invoice['edoc_external_id'] ?? '') !== '') ? null : '';
    };

    $bulk_call = function ($id) use ($bulk_action, $user) {
        if ($bulk_action === 'edoc_bulk_send') {
            return erp_edoc_invoice_send($id, (int) $user['id']);
        }

        return ($bulk_action === 'edoc_bulk_submit') ? erp_edoc_invoice_submit($id, (int) $user['id']) : erp_edoc_invoice_poll($id);
    };

    if ($bulk_action === 'edoc_bulk_poll') {
        $bulk_asked = (array) ($_SESSION['software']['erp_edoc_polled'] ?? array());
        $bulk_ids = erp_edoc_bulk_poll_order($bulk_ids, $bulk_asked);
    }

    $bulk_run = erp_edoc_bulk_run($bulk_ids, $bulk_limit, $bulk_check, $bulk_call);

    if ($bulk_action === 'edoc_bulk_poll') {
        $_SESSION['software']['erp_edoc_polled'] = array_slice(array_fill_keys($bulk_run['asked'], time()) + $bulk_asked, 0, 2000, true);
    }

    $bulk_done = $bulk_run['done'];
    $bulk_skipped = $bulk_run['skipped'] ? count(array_merge(...array_values($bulk_run['skipped']))) : 0;
    $bulk_left = count($bulk_run['left']);
    $bulk_failed = array();

    foreach ($bulk_run['failed'] as $bulk_id => $bulk_error) {
        $bulk_failed[] = $bulk_name($bulk_id) . ': ' . $bulk_error;
    }

    $bulk_words = array(
        'edoc_bulk_send' => lang('sent'),
        'edoc_bulk_submit' => lang('handed to GİB'),
        'edoc_bulk_poll' => lang('asked after'),
    );

    $liveform->add_notice(lang(array('string' => '{var:1} document(s) {var:2}; {var:3} skipped because the action does not apply to them.', 'vars' => array($bulk_done, $bulk_words[$bulk_action], $bulk_skipped))));

    if ($bulk_left > 0) {
        $liveform->add_notice(lang(array('string' => 'Only the first {var:1} ticked documents are handled per click; {var:2} were left for the next one.', 'vars' => array($bulk_limit, $bulk_left))));
    }

    // Which were skipped, by reason.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');

    foreach ($bulk_run['skipped'] as $bulk_reason => $bulk_skipped_ids) {
        $bulk_names = pg_bulk_result_names(array_map($bulk_name, array_slice($bulk_skipped_ids, 0, 10)))
            . ((count($bulk_skipped_ids) > 10) ? ' ' . lang(array('string' => 'and {var:1} more', 'vars' => array(count($bulk_skipped_ids) - 10))) : '');
        $liveform->add_warning(h(lang(array('string' => 'Skipped: {var:1}', 'vars' => array($bulk_names))) . (((string) $bulk_reason !== '') ? ' – ' . $bulk_reason : '')));
    }

    if (!empty($bulk_failed)) {
        // The first few in full; the rest are on each document's own screen.
        $liveform->mark_error('_error', h(implode(' · ', array_slice($bulk_failed, 0, 5)))
            . ((count($bulk_failed) > 5) ? ' ' . h(lang(array('string' => 'and {var:1} more', 'vars' => count($bulk_failed) - 5))) : ''));
    }

    log_activity(lang(array('string' => 'erp e-documents handled in bulk ({var:1}: {var:2} done, {var:3} failed)', 'vars' => array($bulk_action, $bulk_done, count($bulk_failed)))), $_SESSION['sessionusername']);

    go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . $self_url);
}

// "The money was not taken" on a row of "Counter payments to record": the
// right that records the payment also takes the cashier's word back.
$can_record_counter = erp_can_record_receipt();

if ($_POST && ((string) ($_POST['erp_action'] ?? '') === 'counter_not_taken')) {
    validate_token_field();

    if (!$can_record_counter) {
        $liveform->mark_error('_error', lang('Access denied.'));
    } elseif (erp_counter_payment_not_taken((int) ($_POST['counter_invoice_id'] ?? 0))) {
        $liveform->add_notice(lang('The invoice is owed again: the money was not taken at the counter.'));
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_group_left.php');
        $counter_orders = erp_invoice_orders((array) db_item("SELECT id, order_id FROM erp_invoices WHERE id = '" . (int) $_POST['counter_invoice_id'] . "' LIMIT 1") + array('id' => 0, 'order_id' => 0));
        pg_order_group_left_tell($liveform, (count($counter_orders) > 1) ? $counter_orders : (int) reset($counter_orders));
    } else {
        $liveform->mark_error('_error', lang('Nothing was changed: the invoice is no longer waiting for a counter payment to be recorded.'));
    }

    go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . $self_url);
}

// A due-date view narrows the register to the documents the aging helpers
// pick out, so the list, the aging report and the dashboard agree to the
// document. Everything in the address is checked against the values the
// screen knows; anything else reads as the plain register.
$filter_names = array(
    'overdue' => lang('Overdue'),
    'due_week' => lang('Due this week'),
    'open' => lang('Open'),
    'counter_paid' => lang('Counter payments to record'),
) + (pg_cod_event_on() ? array('on_road' => lang('Paid on delivery, on the road')) : array());
// Each filter is one value; one sent as an array (?filter[]=x) counts as not
// given: it wrote "Array to string conversion" into the log.
$filter = is_string($_GET['filter'] ?? null) ? $_GET['filter'] : '';
$filter_direction = is_string($_GET['direction'] ?? null) ? $_GET['direction'] : '';
$filter_direction = (($filter_direction === 'sales') || ($filter_direction === 'purchase')) ? $filter_direction : '';
$filter_account_id = is_scalar($_GET['account_id'] ?? null) ? (int) $_GET['account_id'] : 0;
$filter_bucket = is_string($_GET['bucket'] ?? null) ? $_GET['bucket'] : '';
$filter_bucket = erp_aging_bucket_valid($filter_bucket) ? $filter_bucket : '';
$filter_as_of = erp_aging_as_of($_GET['as_of'] ?? '');

if (!isset($filter_names[$filter])) {
    $filter = ($filter_bucket !== '') ? 'open' : '';
}

$conditions = erp_invoice_list_period_sql($period, 'i');
$period_text = erp_invoice_list_period_text($period);
$parts = ($period_text !== '') ? array($period_text) : array();
$output_filter_note = '';

// The overdue view names the invoices it leaves out: paid on delivery and
// still on the road. They come with the overdue ones, from one reading.
$names_on_road = ($filter === 'overdue') && ($filter_direction !== 'purchase') && ($filter_bucket === '');
$on_road_count = 0;

if ($filter !== '') {
    $aged = erp_aging_invoices($filter_direction, $filter_as_of, array(
        'account_id' => $filter_account_id,
        'overdue' => ($filter === 'overdue') && !$names_on_road,
        'overdue_or_on_road' => $names_on_road,
        'on_road' => ($filter === 'on_road'),
        'due_within' => ($filter === 'due_week') ? 7 : 0,
        'bucket' => $filter_bucket,
    ));

    if ($filter === 'counter_paid') {
        $aged = erp_counter_payments_to_record($aged, erp_overdue_orders($aged));
    }

    $ids = array();
    foreach ($aged as $aged_row) {
        if ($names_on_road && ($aged_row['on_road'] === 1)) {
            $on_road_count++;
            continue;
        }

        $ids[] = (int) $aged_row['id'];
    }

    // An empty match still has to be a query that returns nothing.
    $conditions[] = 'i.id IN (' . (empty($ids) ? '0' : implode(',', $ids)) . ')';

    $parts[] = $filter_names[$filter];
    if ($filter_bucket !== '') {
        $parts[] = erp_aging_buckets()[$filter_bucket];
    }
    if ($filter_direction !== '') {
        $parts[] = ($filter_direction === 'purchase') ? lang('Purchase') : lang('Sales');
    }
    if ($filter_account_id > 0) {
        $account_label = trim((string) (erp_account_labels(array($filter_account_id))[$filter_account_id] ?? ''));
        $parts[] = ($account_label !== '') ? $account_label : ('#' . $filter_account_id);
    }
    if ($filter_as_of !== date('Y-m-d')) {
        $parts[] = lang(array('string' => 'as of {var:1}', 'vars' => prepare_form_data_for_output($filter_as_of, 'date', false)));
    }
}

if ($edoc_filter !== '') {
    $conditions[] = erp_edoc_filter_sql($edoc_filter, 'i');
    $parts[] = lang('e-Document') . ': ' . $edoc_filters[$edoc_filter]['label'];
}

// Invoices once closed with the same figure in the home currency: the row
// above the list names them, and the view below narrows the list to them.
// Nothing is corrected here.
$same_figure = erp_fx_same_figure_invoices();
$same_figure_view = (($_GET['closed'] ?? '') === 'other_currency');

if ($same_figure_view) {
    $conditions[] = 'i.id IN (' . (empty($same_figure['ids']) ? '0' : implode(',', $same_figure['ids'])) . ')';
    $parts[] = lang('Closed with money of another currency');
}

$output_same_figure = '';

if (!empty($same_figure['ids'])) {
    $output_same_figure = '
            <div class="alert theme-warning d-flex flex-wrap align-items-center gap-3 my-7">
                <span class="d-flex gap-3 flex-grow-1" style="flex-basis:16rem"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><span>' . h(lang(array(
                    'string' => 'Invoices in another currency that were closed with the same figure in {var:1}: {var:2}. The account and the till do not show what they are worth. To put one right, cancel its receipt or payment, then record it again in the invoice\'s currency.',
                    'vars' => array(erp_base_currency(), pg_format_number(count($same_figure['ids']), 0)),
                ))) . (erp_locked($same_figure['first_date']) ? ' ' . h(lang(array(
                    'string' => 'The books are locked up to {var:1}, and a receipt or payment dated in that period cannot be cancelled: ask whoever keeps the books to move the lock back first.',
                    'vars' => array(prepare_form_data_for_output(erp_lock_date(), 'date', false)),
                ))) : '') . '</span></span>' . ($same_figure_view ? '' : '
                <a class="pg-button pg-button-quiet pg-button-sm" href="' . h('erp_invoices.php?' . http_build_query(array('closed' => 'other_currency'))) . '"><i class="bi bi-funnel me-1" aria-hidden="true"></i>' . lang('Show these invoices') . '</a>') . '
            </div>';
}

// The search box asks for every invoice, not only the rows printed below,
// and reads what a row does not show: the note, the lines, the account's
// phone number. The assistant is told the view without the searched text.
$view_parts = $parts;
$search = erp_invoice_search_text($_GET['search'] ?? '');
$search_labels = array(
    array('expr' => 'i.status', 'labels' => erp_invoice_status_labels()),
    array('expr' => 'i.direction', 'labels' => array('sales' => lang('Sales'), 'purchase' => lang('Purchase'))),
    array('expr' => 'i.doc_type', 'labels' => array('return' => lang('Return'))),
);

if (!empty($edoc_filters)) {
    $search_labels[] = array('expr' => 'i.edoc_status', 'labels' => array_map(function ($label) {
        return $label[0];
    }, erp_edoc_status_labels()));
}

$search_where = erp_invoice_search_where($search, $search_labels);

if ($search_where['sql'] !== '') {
    $conditions[] = pg_db_bind($search_where['sql'], $search_where['params'], 'escape');
    $parts[] = '"' . $search . '"';
}

$where = !empty($conditions) ? (' WHERE ' . implode(' AND ', $conditions)) : '';

// The register reads at most $invoice_limit rows, newest first. A list that
// came back full is counted over the same conditions, so the note and the
// line under the table name how many invoices the view holds; the badges and
// the dashboard links that open it count the whole register.
$invoice_limit = 500;

$invoices = (array) db_items("SELECT i.*, a.title AS live_account_title,
        " . erp_aging_due_sql('i') . " AS effective_due
    FROM erp_invoices i
    LEFT JOIN erp_accounts a ON i.account_id = a.id
    " . $where . "
    ORDER BY i.issue_date DESC, i.id DESC
    LIMIT " . $invoice_limit);

$invoice_total = count($invoices);

if (count($invoices) >= $invoice_limit) {
    $invoice_total = (int) db_value("SELECT COUNT(*) FROM erp_invoices i" . $where);
}

$output_invoice_count = ($invoice_total > count($invoices))
    ? lang(array('string' => '{var:1} of {var:2}', 'vars' => array(pg_format_number(count($invoices), 0), pg_format_number($invoice_total, 0))))
    : pg_format_number(count($invoices), 0);

$output_cap_note = '';

$output_on_road = erp_on_road_line_html($on_road_count, $filter_account_id);

if ($invoice_total > count($invoices)) {
    $output_cap_note = '
                <div class="form-text px-5 pb-5">' . h(lang(array('string' => 'Only the latest {var:1} of the {var:2} matching invoices are shown; pick dates, a due-date view or an e-document view to narrow the list.', 'vars' => array(pg_format_number(count($invoices), 0), pg_format_number($invoice_total, 0))))) . '</div>';
}

if (!empty($parts)) {
    $output_filter_note = '
            <div class="alert theme-secondary d-flex align-items-center gap-3 py-3 mb-5" role="status">
                <i class="bi bi-funnel"></i>
                <span>' . h(lang(array('string' => 'Showing: {var:1}', 'vars' => implode(' · ', $parts)))) . '</span>
                <span class="fg-secondary">(' . h($output_invoice_count) . ')</span>
                <a href="erp_invoices.php" class="ms-auto pg-link-body-emphasis">' . lang('Clear the filter') . '</a>
            </div>';
}

$today = date('Y-m-d');
$now = time();

// The e-document column is drawn only where there is something to say: the
// provider table has to be there (4.61), and the screen has to know the
// words. A register on an installation that never turned e-documents on
// keeps the columns it always had.
// Only for a store that works with e-documents; elsewhere every invoice
// would carry a "not sent" badge for a step that does not exist.
$edoc_column = erp_edoc_installed() && erp_edoc_in_use();
$edoc_labels = $edoc_column ? erp_edoc_status_labels() : array();

$status_labels = erp_invoice_status_labels();

// The status pill's colour, by the status.
$status_themes = array(
    'draft' => 'secondary',
    'issued' => 'primary',
    'partially_paid' => 'warning',
    'paid' => 'success',
    'cancelled' => 'danger',
);

$direction_labels = array(
    'sales' => lang('Sales'),
    'purchase' => lang('Purchase'),
);

// The invoices read are printed: the list table driver sorts them in the
// browser (browser mode) and keeps a heading's sort.
$list_rows = array();

// The file adds up the amount columns only while every document is in the
// home currency; a list holding a foreign one keeps their shown text.
$money_typed = erp_list_one_currency(array_column($invoices, 'currency'), erp_base_currency());

// The invoices whose order is paid at the door and still on its way: past
// their due date, yet not overdue.
$on_road = erp_invoices_on_road(array_column($invoices, 'id'), $today);

// What the returns of the rows give back, one read for the whole list.
$returned_totals = erp_invoices_returned_totals($invoices);

$invoice_orders = erp_invoice_orders_read($invoices);

foreach ($invoices as $invoice) {
    $id = (int) $invoice['id'];
    $status = (string) $invoice['status'];

    // A draft has no number yet and opens in the editor rather than as a document.
    $is_draft = ($status === 'draft');

    // Nothing is owed on a draft: no movement has been posted for it.
    $open = $is_draft ? 0 : erp_invoice_open_amount($invoice, $returned_totals[$id] ?? 0);

    // The title as it was when the document was issued; the live card for
    // documents written before the copy existed.
    $account_title = (trim((string) $invoice['account_title']) !== '') ? (string) $invoice['account_title'] : (string) $invoice['live_account_title'];
    $output_link_url = h(($is_draft ? 'edit_erp_invoice_draft.php?id=' : 'edit_erp_invoice.php?id=') . $id . '&send_to=' . urlencode(REQUEST_URL));
    $output_number = '<a href="' . $output_link_url . '" class="pg-link-body-emphasis" data-pg-open>'
        . ($is_draft ? '<span class="fg-secondary fst-italic">' . lang('Draft') . '</span>' : h($invoice['full_number'])) . '</a>';

    $order_cell = erp_invoice_orders_links($invoice_orders[$id]);

    // Figures in the document's own currency; a foreign document also shows
    // what its total came to in the base currency.
    $currency = strtoupper(trim((string) $invoice['currency']));
    $is_foreign = ($currency !== erp_base_currency());

    // The term, and how it stands today. Only a document with money owing on
    // it can be late; a return or a draft has no term to keep.
    $effective_due = (string) $invoice['effective_due'];
    $output_due = '';
    $output_term = '';
    if (!$is_draft && ((string) $invoice['doc_type'] === 'invoice')) {
        $output_due = h(prepare_form_data_for_output($effective_due, 'date'));

        if ($open > 0) {
            $days = erp_aging_days($effective_due, $today);

            if (($days > 0) && isset($on_road[$id])) {
                $output_due .= '<div>' . pg_pill(lang('Payment on delivery'), 'secondary') . '</div>';
            } elseif ($days > 0) {
                // Reminders put off: the bell is crossed out until the date.
                $snoozed_until = (int) ($invoice['overdue_snoozed_until'] ?? 0);
                $snoozed_text = ($snoozed_until > $now)
                    ? lang(array('string' => 'Reminders put off until {var:1}', 'vars' => prepare_form_data_for_output(date('Y-m-d', $snoozed_until), 'date')))
                    : '';
                $output_snoozed = ($snoozed_text !== '')
                    ? ' <i class="bi bi-bell-slash fg-secondary" aria-hidden="true" title="' . h($snoozed_text) . '"></i><span class="visually-hidden">' . h($snoozed_text) . '</span>'
                    : '';
                $output_term = pg_pill(lang(array('string' => '{var:1} day{suffix:1} overdue', 'vars' => $days, 'suffix' => ($days == 1) ? '' : 's')), 'danger') . $output_snoozed;
            } elseif ($days === 0) {
                $output_term = pg_pill(lang('Due today'), 'warning');
            } elseif (-$days <= 7) {
                $output_term = pg_pill(lang(array('string' => 'due in {var:1} day{suffix:1}', 'vars' => -$days, 'suffix' => ($days == -1) ? '' : 's')), 'warning');
            }

            if ($output_term !== '') {
                $output_due .= '<div>' . $output_term . '</div>';
            }
        }
    }

    $status_text = $status_labels[$status] ?? $status;

    // Where the document stands with the tax authority. A sales invoice that
    // has not been sent says so plainly; a purchase invoice or a draft has
    // nothing to say here at all.
    $cells_edoc = array();

    if ($edoc_column) {
        $edoc_status = (string) ($invoice['edoc_status'] ?? 'none');
        $edoc_sendable = (!$is_draft && ((string) $invoice['direction'] === 'sales') && ((string) $invoice['status'] !== 'cancelled'));

        if (($edoc_status === 'none') && !$edoc_sendable) {
            $cells_edoc['edoc'] = pg_list_cell('&mdash;', 'align-middle fg-secondary', array('data-pg-sort-value' => ''));
        } else {
            $edoc_label = $edoc_labels[$edoc_status] ?? array($edoc_status, 'secondary');
            $cells_edoc['edoc'] = pg_list_cell(pg_pill($edoc_label[0], $edoc_label[1])
                . (((string) ($invoice['gib_number'] ?? '') !== '') ? '<div class="small fg-secondary">' . h($invoice['gib_number']) . '</div>' : ''),
                'align-middle text-nowrap', array('data-pg-sort-value' => $edoc_status));
        }
    }

    $output_counter_actions = '';

    if (($filter === 'counter_paid') && $can_record_counter) {
        $output_counter_actions = '<a class="pg-icon-button" href="add_erp_receipt.php?direction=collection&amp;invoice_id=' . $id . '" title="' . h(erp_record_receipt_label('sales')) . '" aria-label="' . h(erp_record_receipt_label('sales')) . '"><i class="bi bi-cash-coin" aria-hidden="true"></i></a>'
            . (((int) $invoice['paid_total'] === 0)
                ? '<button type="submit" form="erp_counter_not_taken" name="counter_invoice_id" value="' . $id . '" class="pg-icon-button" title="' . h(lang('The money was not taken')) . '" aria-label="' . h(lang('The money was not taken')) . '" data-confirm-content="'
                    . h(lang(array('string' => 'Was no money taken at the counter for invoice {var:1}? The amount is owed again, and overdue reminders can go out for it. Access the sale opened stays open.', 'vars' => array((string) $invoice['full_number'])))) . '"><i class="bi bi-x-circle" aria-hidden="true"></i></button>'
                : '');
    }

    $list_rows[] = array(
        'id' => $id,
        'cells' => erp_list_export_invoice(array(
            // A draft has no number: it sorts after the numbered documents.
            'number' => pg_list_cell($output_number, 'align-middle text-nowrap', array('data-pg-sort-value' => $is_draft ? ('~' . $id) : (string) $invoice['full_number'])),
            'date' => pg_list_cell(h(prepare_form_data_for_output($invoice['issue_date'], 'date')), 'align-middle text-nowrap', array('data-pg-sort-value' => (string) $invoice['issue_date'])),
            'due' => pg_list_cell($output_due, 'align-middle text-nowrap', array('data-pg-sort-value' => $effective_due)),
            'account' => pg_list_cell('<span class="d-inline-block text-truncate pg-cell-truncate" title="' . h($account_title) . '">' . h($account_title) . '</span>', 'align-middle text-nowrap', array('data-pg-sort-value' => $account_title)),
            'direction' => pg_list_cell(erp_invoice_direction_html($direction_labels[$invoice['direction']] ?? $invoice['direction'], $invoice['doc_type'])),
            // The phone card has no Due Date: the term stands under the status there.
            'status' => pg_list_cell(pg_pill($status_text, $status_themes[$status] ?? 'secondary') . pg_list_cell_phone_line($output_term), 'align-middle', array('data-pg-sort-value' => $status_text)),
        ) + $cells_edoc + array(
            'order' => pg_list_cell($order_cell),
            'tax' => pg_list_cell(h(erp_money_out_currency((int) $invoice['tax_total'], $currency)), 'align-middle', array('data-pg-sort-value' => (int) $invoice['tax_total'])),
            'total' => pg_list_cell(h(erp_money_out_currency((int) $invoice['grand_total'], $currency))
                . ($is_foreign ? '<div class="fg-secondary small fw-normal">' . h(erp_money_out((int) $invoice['grand_total_base'])) . '</div>' : ''),
                'align-middle fw-bold', array('data-pg-sort-value' => (int) $invoice['grand_total_base'])),
            'outstanding' => pg_list_cell(h(erp_money_out_currency($open, $currency)), 'align-middle ' . (($open > 0) ? 'fg-danger' : 'fg-secondary'), array('data-pg-sort-value' => $open)),
            'actions' => pg_list_cell($output_counter_actions . erp_drawer_button($id)),
        ), $invoice, $open, $money_typed),
    );
}

$columns = array(
    'number' => array('heading' => lang('Document Number'), 'kind' => 'link'),
    'date' => array('heading' => lang('Date'), 'kind' => 'date'),
    'due' => array('heading' => lang('Due Date'), 'kind' => 'date'),
    'account' => array('heading' => lang('Account'), 'card' => true),
    'direction' => array('heading' => lang('Direction'), 'card' => true),
    'status' => array('heading' => lang('Status'), 'kind' => 'badge', 'card' => true),
) + ($edoc_column ? array('edoc' => array('heading' => lang('e-Document'), 'kind' => 'badge')) : array()) + array(
    'order' => array('heading' => lang('Order')),
    // The amount holds both taxes of a document that carries two.
    'tax' => array('heading' => erp_line_tax_label('tax', (bool) array_filter(array_column($invoices, 'tax2_total'))), 'kind' => 'money'),
    'total' => array('heading' => lang('Total'), 'kind' => 'money', 'card' => true),
    'outstanding' => array('heading' => lang('Outstanding'), 'kind' => 'money'),
    'actions' => array('heading' => lang('Action'), 'kind' => 'actions'),
);
$sort_columns = pg_list_table_printed_sort_columns($columns);
$sort_default = array('sort' => 'date', 'order' => 'desc');
$list_state = pg_list_state('erp_invoices', $sort_columns, $sort_default);

// Bulk e-document work posts the selected ids as invoice_ids[], the list the
// handler above has always read. A document the action does not apply to
// (a draft, a purchase, a cancelled one) is counted there as skipped.
$list = pg_list_table_printed(array(
    'list' => 'erp_invoices',
    'columns' => $columns,
    'levels' => $list_state['sorts'],
    'rows' => $list_rows,
    'ids_field' => $edoc_bulk ? 'invoice_ids[]' : '',
));

// The e-document views, each with how many documents stand in it. Counted
// over the whole register between the chosen days, not the rows on screen, so
// the number matches the list the line opens.
$output_edoc_menu = '';

if (!empty($edoc_filters)) {
    $edoc_counts = erp_edoc_filter_counts(erp_invoice_list_period_sql($period, 'erp_invoices'));
    $output_edoc_items = '';

    // Each view keeps the rest of the address (due-date view, direction,
    // account, aging bucket); "All" drops only the e-document view.
    $edoc_base_query = $self_query;
    unset($edoc_base_query['edoc']);

    foreach ($edoc_filters as $edoc_key => $edoc_item) {
        $output_edoc_items .= '
                        <li><a class="menu-item d-flex align-items-center gap-3 pg-link-body-emphasis' . (($edoc_filter === $edoc_key) ? ' active" aria-current="page' : '') . '" href="' . h('erp_invoices.php?' . http_build_query($edoc_base_query + array('edoc' => $edoc_key))) . '"><i class="bi ' . $edoc_item['icon'] . '" aria-hidden="true"></i><span class="me-auto">' . h($edoc_item['label']) . '</span><span class="badge rounded-pill theme-' . (($edoc_counts[$edoc_key] > 0) ? $edoc_item['tone'] : 'secondary') . '">' . pg_format_number($edoc_counts[$edoc_key], 0) . '</span></a></li>';
    }

    $output_edoc_menu = '
                <div class="pg-menu-wrap">
                    <button class="btn btn-sm btn-text theme-secondary pg-menu-caret' . (($edoc_filter !== '') ? ' active' : '') . '" type="button" data-bs-toggle="menu" data-bs-placement="bottom-end" aria-expanded="false"><i class="bi bi-send-check me-1" aria-hidden="true"></i>' . (($edoc_filter !== '') ? h($edoc_filters[$edoc_filter]['label']) : lang('e-Document')) . '</button>
                    <ul class="menu pg-menu-end">' . $output_edoc_items . '
                        <li><hr class="menu-divider"></li>
                        <li><a class="menu-item pg-link-body-emphasis" href="' . h('erp_invoices.php' . (!empty($edoc_base_query) ? ('?' . http_build_query($edoc_base_query)) : '')) . '">' . lang('All') . '</a></li>
                    </ul>
                </div>';
}

// The bulk actions act on the selected rows. They sit in one menu in the
// list's selection bar, shown while rows are selected; the submit buttons
// post the bulk form the list sits in by its id.
$output_bulk_menu = '';

if ($edoc_bulk) {
    $output_bulk_menu = '<span class="pg-menu-wrap">'
        . '<button class="btn btn-sm btn-text theme-secondary pg-menu-caret" type="button" data-bs-toggle="menu" data-bs-display="static" aria-expanded="false"><i class="bi bi-send me-1" aria-hidden="true"></i>' . lang('e-Document') . '</button>'
        . '<ul class="menu">'
        . '<li><button type="submit" form="erp_edoc_bulk" name="erp_action" value="edoc_bulk_send" class="menu-item pg-link-body-emphasis" data-confirm-content="' . h(lang('Send the ticked invoices to the e-document provider? Invoices that were already sent are skipped.')) . '"><i class="bi bi-send me-3" aria-hidden="true"></i>' . lang('Send selected') . '</button></li>'
        . '<li><button type="submit" form="erp_edoc_bulk" name="erp_action" value="edoc_bulk_submit" class="menu-item pg-link-body-emphasis" data-confirm-content="' . h(lang('Hand the ticked drafts to GİB? Only documents waiting as a draft at the provider are handed over.')) . '"><i class="bi bi-bank me-3" aria-hidden="true"></i>' . lang('Hand to GİB') . '</button></li>'
        . '<li><button type="submit" form="erp_edoc_bulk" name="erp_action" value="edoc_bulk_poll" class="menu-item pg-link-body-emphasis"><i class="bi bi-arrow-repeat me-3" aria-hidden="true"></i>' . lang('Ask status') . '</button></li>'
        . '</ul></span>';
}

// The related screens share one menu, so the bar keeps to one line.
$output_tool_items = ($readonly ? '' : '
                        <li><a class="menu-item pg-link-body-emphasis" href="add_erp_invoice.php"><i class="bi bi-receipt me-3" aria-hidden="true"></i>' . lang(array('string' => 'Invoice an Order')) . '</a></li>') . '
                        <li><a class="menu-item pg-link-body-emphasis" href="erp_export.php?entity=invoices"><i class="bi bi-box-arrow-up me-3" aria-hidden="true"></i>' . lang('Export') . '</a></li>
                        <li><a class="menu-item pg-link-body-emphasis" href="erp_aging.php"><i class="bi bi-hourglass-split me-3" aria-hidden="true"></i>' . lang('Aging report') . '</a></li>'
    . ((function_exists('erp_invoice_recurring_ready') && erp_invoice_recurring_ready()) ? '
                        <li><a class="menu-item pg-link-body-emphasis" href="erp_invoice_recurrences.php"><i class="bi bi-arrow-repeat me-3" aria-hidden="true"></i>' . lang('Repeating invoices') . '</a></li>' : '');

$output_tools_menu = '
                <div class="pg-menu-wrap">
                    <button class="btn btn-sm btn-text theme-secondary pg-menu-caret" type="button" data-bs-toggle="menu" data-bs-display="static" aria-expanded="false"><i class="bi bi-grid me-1" aria-hidden="true"></i>' . lang('Tools') . '</button>
                    <ul class="menu">' . $output_tool_items . '
                    </ul>
                </div>';

// The box keeps the view it searches in.
$output_search_keep = '';

foreach ($self_query as $keep_key => $keep_value) {
    if ($keep_key !== 'search') {
        $output_search_keep .= '<input type="hidden" name="' . h($keep_key) . '" value="' . h($keep_value) . '">';
    }
}

$output_search = '
                <form method="get" action="erp_invoices.php" class="pg-toolbar-search disable_shortcut" role="search">' . $output_search_keep . '
                    <label class="form-control form-control-sm form-adorn rounded-pill">
                        <span class="form-adorn-text" aria-hidden="true"><i class="bi bi-search"></i></span>
                        <input type="search" class="form-ghost" name="search" value="' . h($search) . '" maxlength="200" placeholder="' . h(lang('Search')) . '" aria-label="' . h(lang('Search')) . '" title="' . h(lang('Number, account, phone, note or line')) . '" autocomplete="off">
                    </label>
                </form>';

$output_toolbar = pg_screen_toolbar(array(
    'primary' => $readonly ? '' : array('label' => lang('New Invoice'), 'url' => 'add_erp_manual_invoice.php', 'icon' => 'bi-plus-lg'),
    'secondary' => array($output_tools_menu),
    // A kept bucket would force the due-date view back to "Open", so "All"
    // could never be picked; every other part of the view is kept.
    'search' => array($output_search, pg_list_sort_menu('erp_invoices.php', $sort_columns, $list_state['sorts'], $sort_default, $self_query), $output_edoc_menu, pg_filter_select('filter', array('' => lang('All')) + $filter_names, $filter, array('label' => lang('Due date'), 'icon' => 'calendar-week', 'action' => 'erp_invoices.php', 'keep' => array('edoc', 'direction', 'account_id', 'as_of', 'closed', 'search', 'from', 'to')))),
));

// The days, in a row of their own under the toolbar: its tools scroll
// sideways on a phone, and both fields have to be in sight there. The form
// keeps the rest of the view.
$period_rest = array_diff_key($self_query, array('from' => 1, 'to' => 1));
$output_period_keep = '';

foreach ($period_rest as $keep_key => $keep_value) {
    $output_period_keep .= '<input type="hidden" name="' . h($keep_key) . '" value="' . h($keep_value) . '">';
}

$output_period_field = function ($name, $label) use ($period) {
    return '
        <span class="pg-report-field">
            <label class="pg-report-label" for="' . $name . '">' . h($label) . '</label>
            <input type="date" data-pg-date class="form-control" id="' . $name . '" name="' . $name . '" min="' . ERP_PROFIT_FIRST_YEAR . '-01-01" max="' . ERP_PROFIT_LAST_YEAR . '-12-31" value="' . h($period[$name]) . '">
        </span>';
};

$output_period = '
    <form method="get" action="erp_invoices.php" class="pg-report-tools disable_shortcut" id="erp_invoices_period" aria-label="' . h(lang('Issue date')) . '">' . $output_period_keep
        . $output_period_field('from', lang('Start')) . $output_period_field('to', lang('End')) . '
        <button type="submit" class="pg-button pg-button-quiet"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>' . lang('Show') . '</button>'
        . (($period_text !== '') ? '
        <a class="pg-button pg-button-ghost" href="' . h('erp_invoices.php' . (!empty($period_rest) ? ('?' . http_build_query($period_rest)) : '')) . '">' . lang('All dates') . '</a>' : '')
        . (($period['error'] !== '') ? '
        <span class="fg-danger" role="alert">' . h($period['error']) . '</span>' : '') . '
    </form>';

// The list named to the assistant: what the filter note shows; the search
// box's text stays on the screen.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
pg_assistant_panel_view(lang('Invoices'), array(lang('Showing') => implode(', ', $view_parts)));

echo
pg_page_shell([
        'title' => lang('Invoices'),
        'extra classes' => 'erp erp_invoices pg-measure-list',
        'icon' => 'erp',
        'heading' => lang('Invoices'),
        'heading_description' => lang('Sales and purchase invoices, their e-document status and their returns.'),
        'cancel' => false,
    ]) . '
<main id="content" class="container-fluid">
    ' . $output_toolbar . $output_period . '
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '
            ' . $output_same_figure . '
            ' . $output_filter_note . '
            ' . ($edoc_bulk ? '<form id="erp_edoc_bulk" method="post" action="' . h($self_url) . '">' . get_token_field() : '') . '
            <div class="card my-7">
                ' . pg_list_table_html($list['source'], $list['page'], lang('Invoices'), $output_bulk_menu) . $output_cap_note . $output_on_road . '
            </div>
            ' . ($edoc_bulk ? '</form>' : '') . ((($filter === 'counter_paid') && $can_record_counter) ? '
            <form id="erp_counter_not_taken" method="post" action="' . h($self_url) . '">' . get_token_field() . '<input type="hidden" name="erp_action" value="counter_not_taken"></form>' : '') . '
        </div>
    </div>
</main>
' . get_date_picker_format() . pg_fields_script() . erp_drawer_markup('invoice') . pg_js_bundle_tags('assets/js/pg_list_table.min.js') .
output_footer();

$liveform->remove_form();
