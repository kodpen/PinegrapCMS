<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - edit a till, and read its cash book.
 *
 * A till that has movements behind it cannot be deleted, because its balance is
 * made of them and other documents point at them. One that is no longer used is
 * set to passive, which keeps it out of the way without rewriting history.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/account_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/till_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/till_book.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/statement_print.php');
include_once('liveform.class.php');
$liveform = new liveform('edit_erp_till');

$list_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_cash.php';

if (!$_POST) {

    // One number: an array (?id[]=x) cast to 1 and opened the first till.
    $till_id = is_scalar($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;
    $till = ($till_id > 0) ? db_item("SELECT * FROM erp_cash_accounts WHERE id = '" . $till_id . "' LIMIT 1") : null;

    if (!is_array($till)) {
        output_error(lang('The till could not be found.') . ' <a href="' . h($list_url) . '">' . lang('Cash and Bank') . '</a>');
        exit();
    }

    if ($liveform->field_in_session('id') == false) {
        $liveform->assign_field_value('id', (string) $till_id);
        $liveform->assign_field_value('name', $till['name']);
        $liveform->assign_field_value('kind', $till['kind']);
        $liveform->assign_field_value('is_active', ((int) $till['is_active'] === 1) ? '1' : '0');
        $liveform->assign_field_value('bank_name', $till['bank_name']);
        $liveform->assign_field_value('iban', $till['iban']);
        $liveform->assign_field_value('number_kind', erp_till_number_choice($till['iban'], erp_default_country_code()));
        $liveform->assign_field_value('routing_code', $till['routing_code'] ?? '');
        $liveform->assign_field_value('swift_code', $till['swift_code'] ?? '');
        // A plain figure: the box already names the currency beside it. The
        // sign stays on: erp_kurus() reads a leading minus back, and an
        // opening balance shown without it would be saved as a positive figure.
        $liveform->assign_field_value('opening_balance', (((int) $till['opening_balance'] < 0) ? '-' : '') . erp_money_input((int) $till['opening_balance'], (string) $till['currency']));
        $liveform->assign_field_value('currency', strtoupper(trim((string) $till['currency'])));
    }

    // Every figure on this screen is in the till's own currency.
    $till_currency = strtoupper(trim((string) $till['currency']));
    $money = function ($kurus, $show_sign = true) use ($till_currency) {
        return h(erp_fx_enabled() ? erp_money_out_currency((int) $kurus, $till_currency, $show_sign) : erp_money_out((int) $kurus, $show_sign));
    };

    // The whole till, whatever period its book is read for: these say whether
    // it can be deleted, its currency changed and its opening figure edited.
    $till_totals = db_item("SELECT COUNT(*) AS movements, MIN(doc_date) AS first_date, MAX(doc_date) AS last_date,
        COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END), 0) AS total
        FROM erp_cash_transactions WHERE cash_account_id = '" . $till_id . "'");
    $movement_count = (int) ($till_totals['movements'] ?? 0);
    $has_movements = ($movement_count > 0);
    $first_movement_date = (string) ($till_totals['first_date'] ?? '');

    // The two days the Cash Book is read between; none is the whole book.
    $period = erp_till_book_period(
        is_string($_GET['from'] ?? null) ? trim($_GET['from']) : '',
        is_string($_GET['to'] ?? null) ? trim($_GET['to']) : '',
        $first_movement_date,
        (string) ($till_totals['last_date'] ?? '')
    );
    $in_period = ($period['from'] !== '');
    $sql_period = '';
    $start_balance = (int) $till['opening_balance'];

    if ($in_period) {
        $sql_period = " AND c.doc_date BETWEEN '" . escape($period['from']) . "' AND '" . escape($period['to']) . "'";
        $start_balance += (int) db_value("SELECT COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END), 0)
            FROM erp_cash_transactions WHERE cash_account_id = '" . $till_id . "' AND doc_date < '" . escape($period['from']) . "'");
    }

    // Without a period a till of many movements shows its latest, the older
    // ones on request: read from the end and turned round.
    $book_shown = erp_till_book_shown($_GET['movements'] ?? null, $movement_count, $in_period);
    $book_order = ($book_shown > 0) ? 'DESC' : 'ASC';

    // A receipt that was cancelled is still in the book, struck through, next
    // to the reversal that cancelled it; the reversal row is what says so.
    $movements = (array) db_items("SELECT c.*, " . erp_account_copy_select('erp_cash_transactions', 'c', 'a') . ",
            (SELECT r.id FROM erp_cash_transactions r WHERE r.doc_type = 'cancel' AND r.doc_id = c.id LIMIT 1) AS reversal_id
        FROM erp_cash_transactions c
        LEFT JOIN erp_accounts a ON c.account_id = a.id
        WHERE c.cash_account_id = '" . $till_id . "'" . $sql_period . "
        ORDER BY c.doc_date " . $book_order . ", c.id " . $book_order . (($book_shown > 0) ? ' LIMIT ' . $book_shown : ''));

    $start_label = $in_period ? lang('Balance brought forward') : lang('Opening Balance');

    if ($book_shown > 0) {
        $movements = array_reverse($movements);
        $start_balance = erp_till_book_carried($start_balance, $till_totals['total'], $movements);
        $start_label = lang('Balance carried forward');
    }

    // Deliberately not a sortable list: a cash book is read down the page in date
    // order, and the running balance on each line only means anything in that
    // order.
    $book = erp_till_book_rows($start_balance, $movements);

    // The way back from a movement opens the same period again.
    $send_to_query = $in_period ? h('&send_to=' . urlencode(REQUEST_URL)) : '';
    $output_movements = '
        <tr class="fg-secondary" data-pg-sort-fixed="top">
            <td colspan="4">' . $start_label . '</td>
            <td class="text-end">' . $money($start_balance) . '</td>
        </tr>';

    foreach ($book['rows'] as $movement) {
        $in = ((string) $movement['direction'] === 'in');
        $amount = (int) $movement['amount'];
        $running = (int) $movement['running'];

        $is_receipt = in_array((string) $movement['doc_type'], array('collection', 'payment'), true);
        $is_cancelled = ((int) $movement['reversal_id'] > 0);

        $output_description = h(erp_receipt_line_text($movement['full_number'] ?? '', $movement['description']));
        if ($is_receipt) {
            $output_description = '<a href="erp_receipt.php?id=' . (int) $movement['id'] . $send_to_query . '" class="pg-link-body-emphasis">' . (($output_description !== '') ? $output_description : ('#' . (int) $movement['id'])) . '</a>';
        } elseif (((string) $movement['doc_type'] === 'expense') && ((int) $movement['doc_id'] > 0)) {
            $output_description = '<a href="edit_erp_expense.php?id=' . (int) $movement['doc_id'] . $send_to_query . '" class="pg-link-body-emphasis">' . (($output_description !== '') ? $output_description : ('#' . (int) $movement['doc_id'])) . '</a>';
        }
        if ($is_cancelled) {
            $output_description = '<span class="text-decoration-line-through fg-secondary">' . $output_description . '</span> <span class="badge theme-secondary">' . lang('Cancelled') . '</span>';
        }

        $output_movements .= '
        <tr>
            <td class="align-middle text-nowrap" data-sort="' . h(str_replace('-', '', (string) $movement['doc_date'])) . '">' . h(prepare_form_data_for_output($movement['doc_date'], 'date')) . '</td>
            <td class="align-middle">' . $output_description . '</td>
            <td class="align-middle">' . h($movement['account_title']) . '</td>
            <td class="align-middle text-end ' . ($in ? 'fg-success' : 'fg-danger') . '" data-sort="' . ($in ? $amount : -$amount) . '">'
                . ($in ? '+' : '&minus;') . $money($amount, false) . '</td>
            <td class="align-middle text-end" data-sort="' . (int) $running . '">' . $money($running) . '</td>
        </tr>';
    }

    if (empty($movements)) {
        $output_movements .= pg_table_empty_row(5, $has_movements ? lang('There were no movements in this period.') : lang('There are no movements in this till yet.'));
    }

    $output_closing = $in_period ? '
                        <tfoot>
                            <tr class="fw-bold">
                                <td colspan="4">' . lang('Closing Balance') . '</td>
                                <td class="text-end">' . $money($book['closing']) . '</td>
                            </tr>
                        </tfoot>' : '';

    // The period lock holds the opening figure once it covers a movement of
    // the till: the field is drawn read only with the lock's sentence.
    $opening_lock_note = erp_till_opening_lock_note(erp_lock_date(), $first_movement_date);

    $balance = (int) $till['balance'];
    $kind_labels = array('cash' => lang('Cash'), 'bank' => lang('Bank'), 'pos' => lang('Card terminal'), 'credit_card' => lang('Credit card'));

    $book_title = lang('Cash Book');
    if ($in_period) {
        $book_title .= ' · ' . (($period['from'] === $period['to'])
            ? prepare_form_data_for_output($period['from'], 'date', false)
            : erp_profit_period_title($period['from'], $period['to']));
    }

    // The head of the printed cash book: the form above it is not printed.
    // A period's sheet carries the balance at its end, not today's.
    $output_paper_head = erp_statement_print_head($book_title, (string) $till['name'], array(
        lang('Type') => $kind_labels[(string) $till['kind']] ?? (string) $till['kind'],
        lang('Bank') => (string) $till['bank_name'],
        pg_bank_number_label($till['iban']) => (string) $till['iban'],
        pg_bank_country_rules(erp_default_country_code())['code'] => (string) ($till['routing_code'] ?? ''),
        lang('SWIFT code') => (string) ($till['swift_code'] ?? ''),
        lang('Balance') => html_entity_decode($money($in_period ? $book['closing'] : $balance), ENT_QUOTES, 'UTF-8'),
        lang('Period') => erp_statement_print_period($movements, $period),
    ), (string) prepare_form_data_for_output(date('Y-m-d H:i:s'), 'date and time', false));

    // The read-only accountant sees the till's details without a way to
    // change or delete it.
    $readonly = defined('USER_ERP_READONLY') && USER_ERP_READONLY;

    echo
    pg_page_shell([
        'title' => lang('Edit Till'),
        'extra classes' => 'erp erp_cash pg-measure-edit erp-paper-screen',
        'icon' => 'erp',
        'heading' => h($till['name']),
        'heading_description' => lang('The till, and every movement through it.'),
        'cancel' => array('enable' => 'true', 'url' => 'erp_cash.php'),
        'breadcrumb' => array(
            array('label' => lang('Cash and Bank'), 'url' => $list_url),
            array('label' => $till['name']),
        ),
    ]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '
        </div>
    </div>

    ' . ($readonly ? '<fieldset disabled>' : '<form name="form" action="edit_erp_till.php" method="post">
        ' . get_token_field() . '
        ' . $liveform->field(array('type' => 'hidden', 'name' => 'id')) . ($in_period ? '
        <input type="hidden" name="from" value="' . h($period['from']) . '" />
        <input type="hidden" name="to" value="' . h($period['to']) . '" />' : '')) . '
    <div class="row">
        <!-- The form column; what is read sits beside it, as on the other ERP edit screens. -->
        <div class="col-12 lg:col-8 2xl:col-9 order-1">
            ' . erp_till_form_cards($liveform, $has_movements, true, $opening_lock_note) . '
        </div>

        <!--
            What is read, not filled. Sticky under the fixed header, and after
            the form column in source order so a phone shows it below the form.
        -->
        <div class="col-12 lg:col-4 2xl:col-3 order-2">
            <div class="position-sticky" style="top:3.3rem;">
                <div class="card my-7">
                    <div class="card-body">
                        <div class="row">
                            <div class="col-6 sm:col-4 lg:col-12 my-3">
                                <div class="form-label fg-secondary">' . lang('Balance') . '</div>
                                <div class="h4 mb-0 ' . (($balance < 0) ? 'fg-danger' : 'fg-success') . '">' . $money($balance) . '</div>
                            </div>
                            <div class="col-6 sm:col-4 lg:col-12 my-3">
                                <div class="form-label fg-secondary">' . lang('Type') . '</div>
                                <div>' . h($kind_labels[(string) $till['kind']] ?? (string) $till['kind']) . '</div>
                            </div>
                            <div class="col-6 sm:col-4 lg:col-12 my-3">
                                <div class="form-label fg-secondary">' . lang('Movements') . '</div>
                                <div>' . $movement_count . '</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        ' . ($readonly ? '' : '
        <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
            <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                <div class="container">
                    <div class="btn-group flex-wrap justify-content-center">
                        ' . pg_save_bar_return_button() . '
                        ' . (!$has_movements
                            ? '<button type="submit" id="delete_button" name="submit_delete" value="Delete" class="btn my-1 btn-outline theme-danger" data-confirm-content="' . h(lang(array('string' => 'Delete the till {var:1}? This cannot be undone.', 'vars' => $till['name']))) . '"><i class="bi bi-trash me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang(array('string' => 'Delete')) . '</span></button>'
                            : '') . '
                        <button type="submit" id="save_button" name="submit_save" value="Save" class="btn my-1 btn-solid theme-success"><i class="bi bi-check-circle me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang(array('string' => 'Save')) . '</span></button>
                    </div>
                </div>
            </nav>
        </div>') . '
    </div>
    ' . ($readonly ? '</fieldset>' : '</form>') . '

    <form method="get" action="edit_erp_till.php#erp_till_period" class="pg-report-tools mt-7" id="erp_till_period">
        <input type="hidden" name="id" value="' . $till_id . '" />
        <span class="pg-report-field">
            <label class="pg-report-label" for="from">' . lang('Start') . '</label>
            <input type="date" data-pg-date class="form-control" id="from" name="from" min="' . ERP_PROFIT_FIRST_YEAR . '-01-01" max="' . ERP_PROFIT_LAST_YEAR . '-12-31" value="' . h($period['from']) . '" />
        </span>
        <span class="pg-report-field">
            <label class="pg-report-label" for="to">' . lang('End') . '</label>
            <input type="date" data-pg-date class="form-control" id="to" name="to" min="' . ERP_PROFIT_FIRST_YEAR . '-01-01" max="' . ERP_PROFIT_LAST_YEAR . '-12-31" value="' . h($period['to']) . '" />
        </span>
        <button type="submit" class="pg-button pg-button-quiet"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>' . lang('Show') . '</button>
        ' . ($in_period ? '<a class="pg-button pg-button-quiet" href="edit_erp_till.php?id=' . $till_id . '#erp_till_period"><i class="bi bi-x-lg" aria-hidden="true"></i>' . lang('Whole book') . '</a>' : '') . '
        ' . (($period['error'] !== '') ? '<span class="fg-danger" role="alert">' . h($period['error']) . '</span>' : '') . '
    </form>

    <div class="row erp-paper">
        <div class="col-12">' . $output_paper_head . '
            <div class="card pg-card erp-list-card mb-7" id="erp_till_book">
                <h2 class="card-header bg-reset border-0 pg-title-section">
                    ' . h($book_title) . '
                </h2>
                ' . erp_till_book_tools_html($movement_count, $book_shown, 'edit_erp_till.php?id=' . $till_id) . '<div class="card-body p-0 position-relative table-responsive">
                    <table class="table table-hover align-middle mb-0" data-pg-sort>
                        <thead>
                            <tr>
                                <th>' . lang('Date') . '</th>
                                <th>' . lang('Description') . '</th>
                                <th>' . lang('Account') . '</th>
                                <th class="text-end">' . lang('Amount') . '</th>
                                <th class="text-end">' . lang('Balance') . '</th>
                            </tr>
                        </thead>
                        <tbody>' . $output_movements . '</tbody>' . $output_closing . '
                    </table>
                </div>
            </div>
        </div>
    </div>
</main>
' . get_date_picker_format() . pg_fields_script() .
    output_footer();

    $liveform->remove_form();

} else {

    validate_token_field();

    // Every field of the form is one value. One posted as an array counts as
    // not given: (int) read an array id as 1, so Delete removed till 1 and
    // Save wrote over it; (string) wrote "Array" into the name, bank or IBAN.
    pg_request_single_values(array('id', 'name', 'kind', 'currency', 'is_active', 'bank_name', 'number_kind', 'iban', 'routing_code', 'swift_code', 'opening_balance', 'submit_delete', 'from', 'to'));

    $liveform->add_fields_to_session();

    $till_id = (int) $liveform->get_field_value('id');

    // A refused Save or Delete opens the till again on the period it showed.
    $period_query = '';
    if (((string) ($_POST['from'] ?? '') !== '') && ((string) ($_POST['to'] ?? '') !== '')) {
        $period_query = '&' . http_build_query(array('from' => (string) $_POST['from'], 'to' => (string) $_POST['to']));
    }

    // This screen only changes the till it was opened for. Without one behind
    // the id, Delete and Save would announce a change that never happened.
    if (($till_id <= 0) || !db_value("SELECT id FROM erp_cash_accounts WHERE id = '" . $till_id . "' LIMIT 1")) {
        $liveform->remove_form();
        $liveform_list = new liveform('erp_cash');
        $liveform_list->mark_error('_error', lang('The till could not be found.'));
        go(PATH . SOFTWARE_DIRECTORY . '/erp_cash.php');
    }

    if ($liveform->get_field_value('submit_delete') == 'Delete') {

        $movement_count = (int) db_value("SELECT COUNT(*) FROM erp_cash_transactions WHERE cash_account_id = '" . $till_id . "'");

        if ($movement_count > 0) {
            $liveform->mark_error('_error', lang('This till has movements in it, so it cannot be deleted. Set it to passive instead.'));
            go(PATH . SOFTWARE_DIRECTORY . '/edit_erp_till.php?id=' . $till_id . $period_query);
        }

        db("DELETE FROM erp_cash_accounts WHERE id = '" . $till_id . "'");

        log_activity(lang(array('string' => 'erp till ({var:1}) was deleted', 'vars' => $liveform->get_field_value('name'))), $_SESSION['sessionusername']);

        $liveform->remove_form();
        $liveform_list = new liveform('erp_cash');
        $liveform_list->add_notice(lang('The till has been deleted.'));

        go(PATH . SOFTWARE_DIRECTORY . '/erp_cash.php');
    }

    $liveform->validate_required_field('name', lang(array('string' => '{var:1} is required', 'vars' => lang('Name'))));

    // A typo in the opening figure would be saved as 0, and an IBAN with a
    // wrong check digit would be kept: both are refused on their field.
    if (($refusal = erp_till_opening_refusal($liveform->get_field_value('opening_balance'))) !== '') {
        $liveform->mark_error('opening_balance', $refusal);
    }
    erp_till_bank_check($liveform);

    // In the currency the till is saved with.
    $opening_currency = erp_fx_enabled() ? trim((string) $liveform->get_field_value('currency')) : '';
    $opening_currency = ($opening_currency !== '') ? $opening_currency : (string) db_value("SELECT currency FROM erp_cash_accounts WHERE id = '" . $till_id . "' LIMIT 1");

    // Every balance of the till's book rests on the opening figure: while the
    // period lock covers a movement of the till, another figure is refused.
    // The same figure passes, so the rest of the form can still be saved.
    $first_movement_date = (string) db_value("SELECT MIN(doc_date) FROM erp_cash_transactions WHERE cash_account_id = '" . $till_id . "'");
    $stored_opening = (int) db_value("SELECT opening_balance FROM erp_cash_accounts WHERE id = '" . $till_id . "' LIMIT 1");
    if (($refusal = erp_till_opening_lock_refusal(erp_lock_date(), $first_movement_date, $stored_opening, erp_kurus($liveform->get_field_value('opening_balance'), $opening_currency))) !== '') {
        $liveform->mark_error('opening_balance', $refusal);
    }

    // A stored fraction stays.
    if (($refusal = pg_money_fraction_refusal(lang('Opening Balance'), erp_kurus($liveform->get_field_value('opening_balance'), $opening_currency), $opening_currency, $stored_opening, $liveform->get_field_value('opening_balance'))) !== '') {
        $liveform->mark_error('opening_balance', h($refusal));
    }

    $kinds = array('cash', 'bank', 'pos', 'credit_card');
    $kind = in_array($liveform->get_field_value('kind'), $kinds, true) ? $liveform->get_field_value('kind') : 'cash';

    // A bank, POS or card till below zero cannot become a cash till: the
    // balance it would have is the opening figure being saved plus every
    // movement, as erp_cash_refresh_balance() will write it.
    $stored_kind = (string) db_value("SELECT kind FROM erp_cash_accounts WHERE id = '" . $till_id . "' LIMIT 1");
    if (($kind === 'cash') && ($stored_kind !== 'cash')) {
        $movement_sum = (int) db_value("SELECT COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END), 0)
            FROM erp_cash_transactions WHERE cash_account_id = '" . $till_id . "'");
        if (($refusal = erp_till_kind_refusal($stored_kind, $kind, erp_kurus($liveform->get_field_value('opening_balance'), $opening_currency) + $movement_sum)) !== '') {
            $liveform->mark_error('kind', $refusal);
        }
    }

    // A till taken off leaves every total, so it has to be empty first: the
    // balance it would have is the opening figure being saved plus every
    // movement.
    if ($liveform->get_field_value('is_active') === '0') {
        $stored_active = (int) db_value("SELECT is_active FROM erp_cash_accounts WHERE id = '" . $till_id . "' LIMIT 1");
        $passive_balance = erp_kurus($liveform->get_field_value('opening_balance'), $opening_currency) + (int) db_value("SELECT COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END), 0)
            FROM erp_cash_transactions WHERE cash_account_id = '" . $till_id . "'");
        if (($refusal = erp_till_passive_refusal($stored_active, '0', $passive_balance)) !== '') {
            $liveform->mark_error('is_active', $refusal);
        }
    }

    if ($liveform->check_form_errors() == true) {
        go(PATH . SOFTWARE_DIRECTORY . '/edit_erp_till.php?id=' . $till_id . $period_query);
    }

    // The currency may only change while nothing has moved through the till:
    // its balance is a plain sum of movements in one currency.
    $sql_currency = '';
    if (erp_fx_enabled()) {
        $stored_currency = strtoupper(trim((string) db_value("SELECT currency FROM erp_cash_accounts WHERE id = '" . $till_id . "' LIMIT 1")));
        $chosen = strtoupper(trim((string) $liveform->get_field_value('currency')));
        $has_movements = ((int) db_value("SELECT COUNT(*) FROM erp_cash_transactions WHERE cash_account_id = '" . $till_id . "'") > 0);

        if (($chosen !== '') && ($chosen !== $stored_currency)) {
            if ($has_movements) {
                $liveform->mark_error('currency', lang('Cannot be changed once there are movements.'));
            } elseif (!erp_fx_currency_allowed($chosen)) {
                $liveform->mark_error('currency', lang('That currency is not enabled for the ERP.'));
            } else {
                $sql_currency = "currency = '" . escape($chosen) . "',";
            }

            if ($liveform->check_form_errors() == true) {
                go(PATH . SOFTWARE_DIRECTORY . '/edit_erp_till.php?id=' . $till_id . $period_query);
            }
        }
    }

    $till_before = db_item("SELECT iban, is_active FROM erp_cash_accounts WHERE id = '" . $till_id . "' LIMIT 1");

    erp_query("UPDATE erp_cash_accounts SET
        name = '" . escape(trim((string) $liveform->get_field_value('name'))) . "',
        kind = '" . escape($kind) . "',
        " . $sql_currency . "
        " . erp_till_bank_sql($liveform) . ",
        opening_balance = '" . erp_kurus($liveform->get_field_value('opening_balance'), $opening_currency) . "',
        is_active = '" . (($liveform->get_field_value('is_active') === '0') ? 0 : 1) . "',
        updated_at = '" . time() . "'
        WHERE id = '" . $till_id . "'");

    erp_cash_refresh_balance($till_id);

    log_activity(lang(array('string' => 'erp till ({var:1}) was changed', 'vars' => $liveform->get_field_value('name'))), $_SESSION['sessionusername']);

    $liveform->remove_form();
    $liveform_list = new liveform('erp_cash');
    $liveform_list->add_notice(lang('The till has been saved.'));

    // The invoice template, a receipt or a page may tell customers to pay
    // into the old IBAN: the save says where it is still written.
    $till_after = db_item("SELECT iban, is_active FROM erp_cash_accounts WHERE id = '" . $till_id . "' LIMIT 1");
    if (is_array($till_before) && is_array($till_after) && ((int) $till_before['is_active'] === 1)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/company_renamed.php');

        foreach (pg_company_iban_changed_lines($till_before['iban'], ((int) $till_after['is_active'] === 1) ? $till_after['iban'] : '') as $till_line) {
            $liveform_list->add_warning(h($till_line));
        }
    }

    go(PATH . SOFTWARE_DIRECTORY . '/erp_cash.php');
}
