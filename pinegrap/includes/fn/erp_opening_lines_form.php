<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The screens of an opening balance in lines (erp_opening_lines.php):
 * Accounts, Opening balances, "In lines" at an account
 * (erp_accounts.php?view=openings&lines_of=<account>) takes one row for each
 * document that was open on the day the books start, and shows the lines there
 * already; "Change" at a line (&lines_of=<account>&line=<line>) corrects it.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_line_reminder.php');

/** Empty rows on the form; saving it opens the same screen for more. */
const ERP_OPENING_LINES_ROWS = 5;

/**
 * The boxes of one line.
 *
 * @param string|int $key       Its key in lines[]
 * @param array      $typed     number, date, due_date, side, amount as typed
 * @param array      $error     [field, message], or empty
 * @param string     $currency
 * @param string     $side      The side an empty row starts with
 * @param string     $attributes  For every box, e.g. ' disabled'
 * @return string  HTML
 */
function erp_opening_line_boxes($key, array $typed, array $error, $currency, $side = 'debit', $attributes = '')
{
    $typed = array_filter($typed, 'is_scalar');
    $side = (string) ($typed['side'] ?? $side);
    $id = 'opening_line_' . $key;
    $wrong = erp_openings_box_error($id, (string) ($error[1] ?? ''));
    $mark = function ($field) use ($error, $wrong) {
        return (($error[0] ?? '') === $field) ? $wrong : array('class' => '', 'attributes' => '');
    };
    $box = function ($field, $label, $width, $more) use ($typed, $mark, $key, $id, $attributes) {
        $state = $mark($field);

        return '
                                <div class="' . $width . '">
                                    <label class="form-label" for="' . $id . '_' . $field . '">' . $label . '</label>
                                    <input type="text" class="form-control' . $state['class'] . '" id="' . $id . '_' . $field . '" name="lines[' . $key . '][' . $field . ']" value="' . h($typed[$field] ?? '') . '" autocomplete="off"' . $more . $state['attributes'] . $attributes . ' />
                                </div>';
    };
    $amount = $mark('amount');

    return '
                            <div class="row g-3">' . $box('number', lang('Document number'), 'col-12 md:col-4', ' maxlength="' . ERP_OPENING_NUMBER_LENGTH . '"')
        . $box('date', lang('Document date'), 'col-6 md:col-4', ' data-pg-date maxlength="10"')
        . $box('due_date', lang('Due date'), 'col-6 md:col-4', ' data-pg-date maxlength="10"') . '
                                <div class="col-6 md:col-4">
                                    <label class="form-label" for="' . $id . '_side">' . lang('Who owes') . '</label>
                                    <select class="form-control" id="' . $id . '_side" name="lines[' . $key . '][side]"' . $attributes . '>
                                        <option value="debit"' . (($side !== 'credit') ? ' selected' : '') . '>' . lang('owes you') . '</option>
                                        <option value="credit"' . (($side === 'credit') ? ' selected' : '') . '>' . lang('you owe') . '</option>
                                    </select>
                                </div>
                                <div class="col-6 md:col-4">
                                    <label class="form-label" for="' . $id . '_amount">' . lang('Amount') . '</label>
                                    <div class="form-control form-adorn form-adorn-end' . $amount['class'] . '">
                                        <span class="form-adorn-text" aria-hidden="true">' . h($currency) . '</span>
                                        <input type="text" class="form-ghost text-end" id="' . $id . '_amount" name="lines[' . $key . '][amount]" value="' . h($typed['amount'] ?? '') . '" maxlength="' . erp_account_amount_box_width() . '" inputmode="decimal" autocomplete="off"' . $amount['attributes'] . $attributes . ' />
                                    </div>
                                </div>
                                ' . $wrong['line'] . '
                            </div>';
}

/**
 * Posted rows with their days as erp_opening_lines_read() takes them: null for
 * a day nobody can read.
 *
 * @param mixed $posted
 * @return array
 */
function erp_opening_lines_posted($posted)
{
    $rows = array();

    foreach (array_slice(is_array($posted) ? $posted : array(), 0, ERP_OPENING_LINES_MAX, true) as $key => $row) {
        $row = is_array($row) ? array_filter($row, 'is_scalar') : array();

        foreach (array('date', 'due_date') as $field) {
            $text = trim((string) ($row[$field] ?? ''));
            $row[$field] = ($text === '') ? '' : (validate_date($text) ? prepare_form_data_for_input($text, 'date') : null);
        }

        $rows[(int) $key] = $row;
    }

    return $rows;
}

/**
 * The screen of an account's lines, and of one of them. The caller has checked
 * the write right.
 *
 * @param array $user
 * @return void
 */
function erp_opening_lines_screen($user)
{
    $account_id = is_scalar($_REQUEST['lines_of'] ?? null) ? (int) $_REQUEST['lines_of'] : 0;
    $line_id = is_scalar($_REQUEST['line'] ?? null) ? (int) $_REQUEST['line'] : 0;
    $account = db_item("SELECT id, title, kind, currency, status FROM erp_accounts WHERE id = '" . $account_id . "' LIMIT 1");
    $list = PATH . SOFTWARE_DIRECTORY . '/erp_accounts.php?view=openings';

    if (!is_array($account) || !erp_opening_lines_ready() || (erp_opening_entry($account_id) && ($line_id === 0))) {
        $liveform = new liveform('erp_openings');
        $liveform->add_warning(lang('This account already has an opening balance.'));
        go($list);
    }

    $currency = ((string) $account['currency'] !== '') ? strtoupper((string) $account['currency']) : erp_base_currency();
    $label = (string) (erp_account_labels(array($account_id))[$account_id] ?? $account['title']);

    if ($line_id > 0) {
        erp_opening_line_change_screen($user, $account_id, $line_id, $currency, $label);

        return;
    }

    erp_opening_lines_entry_screen($user, $account, $currency, $label);
}

/**
 * The rows for new lines, under the ones the account has.
 *
 * @param array  $user
 * @param array  $account
 * @param string $currency
 * @param string $label
 * @return void
 */
function erp_opening_lines_entry_screen($user, array $account, $currency, $label)
{
    $liveform = new liveform('erp_opening_lines');
    $account_id = (int) $account['id'];
    $base = erp_base_currency();
    $foreign = ($currency !== $base);
    $self = 'erp_accounts.php?view=openings&lines_of=' . $account_id;
    $has = erp_opening_lines_rows(" AND t.account_id = '" . $account_id . "'");
    $day = $has ? (string) $has[0]['doc_date'] : erp_openings_start_date((string) db_value("SELECT MAX(doc_date) FROM erp_account_transactions WHERE kind = 'opening'"), erp_lock_date(), date('Y-m-d'));
    $day_text = prepare_form_data_for_output($day, 'date');
    $rate_text = '';
    $posted = array();
    $errors = array();
    $wrong = array('day' => '', 'rate' => '');
    $moved = array('text' => $day_text, 'error' => '');

    if ($_POST) {
        validate_token_field();
    }

    // The day of the lines has a form of its own above the rows.
    if ($has && (($_POST['erp_action'] ?? '') === 'opening_day')) {
        $moved = erp_opening_lines_day_act($account_id, $_POST['opening_day'] ?? '', (int) $user['id']);

        if ($moved['error'] === '') {
            $liveform->add_notice($moved['notice']);
            go(PATH . SOFTWARE_DIRECTORY . '/' . $self);
        }
    } elseif ($_POST) {
        $posted = is_array($_POST['lines'] ?? null) ? $_POST['lines'] : array();
        $rate_text = is_scalar($_POST['rate'] ?? null) ? trim((string) $_POST['rate']) : '';
        $rate = array('rate' => 1.0, 'rate_date' => $day, 'source' => 'base', 'error' => '');

        if (!$has) {
            $day_text = is_scalar($_POST['opening_date'] ?? null) ? trim((string) $_POST['opening_date']) : '';
            $day = (($day_text !== '') && validate_date($day_text)) ? prepare_form_data_for_input($day_text, 'date') : '';
        }

        $wrong['day'] = ($day === '') ? lang('Please enter a valid date.') : erp_lock_refusal($day);

        // The box of the day stands here only before the first line.
        if ($has && ($wrong['day'] !== '')) {
            $liveform->mark_error('_error', h($wrong['day']));
        }

        if ($foreign && ($day !== '')) {
            $rate = erp_openings_rate($rate_text, erp_fx_rate_for($currency, $day), $currency, $day);
            $wrong['rate'] = $rate['error'];
        }

        if (($wrong['day'] === '') && ($wrong['rate'] === '')) {
            $read = erp_opening_lines_read(erp_opening_lines_posted($posted), $day, $currency);
            $errors = $read['errors'];

            foreach ($read['lines'] as $key => $line) {
                if (($refusal = erp_account_opening_refusal((int) $line['amount'], (float) $rate['rate'])) !== '') {
                    $errors[$key] = array('amount', $refusal);
                }
            }

            if ($errors) {
                $liveform->mark_error('_error', lang(array('string' => 'Nothing was saved: {var:1} row(s) need a correction.', 'vars' => count($errors))));
            } elseif (!$read['lines']) {
                $liveform->mark_error('_error', lang('Enter at least one document.'));
            } elseif (($refusal = erp_opening_lines_post($account_id, $read['lines'], $day, array(
                'exchange_rate' => $rate['rate'],
                'exchange_rate_date' => $rate['rate_date'],
                'exchange_rate_source' => $rate['source'],
            ), (int) $user['id'])) !== '') {
                $liveform->mark_error('_error', h($refusal));
            } else {
                $sum = erp_opening_lines_sum($read['lines']);
                $total = (($sum < 0) ? lang('you owe') : lang('owes you')) . ' ' . erp_money_out_currency(abs($sum), $currency);
                log_activity(lang(array(
                    'string' => 'erp opening balance of account #{var:1} ({var:2}) was entered in {var:3} line(s): {var:4}, dated {var:5}',
                    'vars' => array($account_id, (string) $account['title'], count($read['lines']), $total, $day),
                )), $_SESSION['sessionusername']);
                $liveform->add_notice(h(lang(array('string' => '{var:1} line(s) were added to the opening balance of {var:2}.', 'vars' => array(count($read['lines']), $label)))));
                go(PATH . SOFTWARE_DIRECTORY . '/' . $self);
            }
        }
    }

    $day_state = erp_openings_box_error('opening_date', $wrong['day']);
    $rate_state = erp_openings_box_error('opening_rate', $wrong['rate']);
    $side = ((string) $account['kind'] === 'supplier') ? 'credit' : 'debit';
    $rows = '';
    $keys = array_keys(array_slice($posted, 0, ERP_OPENING_LINES_MAX, true)) + range(0, ERP_OPENING_LINES_ROWS - 1);

    foreach ($keys as $key) {
        $rows .= '
                        <li class="list-group-item px-5 py-5">' . erp_opening_line_boxes((int) $key, is_array($posted[$key] ?? null) ? $posted[$key] : array(), $errors[(int) $key] ?? array(), $currency, $side) . '
                        </li>';
    }

    $card = '
                <div class="card pg-card my-7 overflow-hidden">
                    <h2 class="card-header bg-reset border-0 pg-title-section text-break">' . h($has ? lang('More lines') : $label) . '</h2>' . (($has && !$foreign) ? '' : '
                    <div class="card-body">
                        <div class="row g-5">' . ($has ? '' : '
                            <div class="col-12 sm:col-6">
                                <label class="form-label" for="opening_date">' . lang('Date') . '</label>
                                <input type="text" class="form-control' . $day_state['class'] . '" id="opening_date" name="opening_date" data-pg-date value="' . h($day_text) . '" maxlength="10" autocomplete="off"' . $day_state['attributes'] . ' />
                                ' . $day_state['line'] . '
                                <div class="form-text">' . lang('The last day before you started here.') . '</div>
                            </div>') . ($foreign ? '
                            <div class="col-12 sm:col-6">
                                <label class="form-label" for="opening_rate">' . lang('Exchange Rate') . '</label>
                                <input type="text" class="form-control text-end' . $rate_state['class'] . '" id="opening_rate" name="rate" value="' . h($rate_text) . '" maxlength="20" inputmode="decimal" autocomplete="off"' . $rate_state['attributes'] . ' />
                                ' . $rate_state['line'] . '
                                <div class="form-text">' . lang('Left empty, the recorded rate of the date is used.') . '</div>
                            </div>' : '') . '
                        </div>
                    </div>') . '
                    <ul class="list-group list-group-flush">' . $rows . '</ul>
                    <div class="card-body text-end">
                        <a class="pg-button pg-button-quiet" href="erp_accounts.php?view=openings">' . lang('Cancel') . '</a>
                        <button type="submit" class="pg-button pg-button-fill"><i class="bi bi-check-circle" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Save') . '</span></button>
                    </div>
                </div>';

    erp_opening_lines_page($liveform, lang('Opening balance in lines'), lang('One row for each document that was open on the day you started. The balance is their sum.'), $self, $card, '',
        erp_opening_lines_list($has, $account_id, $currency, $has ? erp_opening_lines_day_form($has, $foreign ? $currency : '', $self, $moved) : ''));
}

/**
 * The lines an account has, their sum and what is open on each.
 *
 * @param array  $lines  erp_opening_lines_rows()
 * @param int    $account_id
 * @param string $currency
 * @param string $day       erp_opening_lines_day_form()
 * @return string  HTML, '' without one
 */
function erp_opening_lines_list(array $lines, $account_id, $currency, $day = '')
{
    if (!$lines) {
        return '';
    }

    $rows = '';
    $snoozed = erp_opening_lines_snoozed(array_column($lines, 'id'), time());
    $side = function ($credit) {
        return '<span class="fg-secondary">' . ($credit ? lang('you owe') : lang('owes you')) . '</span> ';
    };

    foreach ($lines as $line) {
        $open = (int) $line['amount'] - (int) $line['paid'];
        $rows .= '
                        <li class="list-group-item px-5">
                            <div class="d-flex flex-wrap align-items-center gap-3">
                                <div class="flex-grow-1 text-break">' . h($line['opening_number']) . '
                                    <div class="pg-text-meta">' . h(lang(array('string' => '{var:1}, due {var:2}', 'vars' => array(prepare_form_data_for_output((string) $line['opening_date'], 'date'), prepare_form_data_for_output((string) $line['opening_due_date'], 'date'))))) . (($open > 0) ? erp_opening_line_bell_html($snoozed[(int) $line['id']] ?? 0) : '') . '</div></div>
                                <div class="text-end pg-text-2">' . $side((string) $line['direction'] === 'credit') . h(erp_money_out_currency((int) $line['amount'], $currency))
            . (((int) $line['paid'] > 0) ? '<div class="pg-text-meta">' . (($open > 0) ? h(lang(array('string' => 'Open: {var:1}', 'vars' => erp_money_out_currency($open, $currency)))) : lang('Paid')) . '</div>' : '') . '</div>
                                <a class="pg-button pg-button-quiet" href="erp_accounts.php?view=openings&amp;lines_of=' . (int) $account_id . '&amp;line=' . (int) $line['id'] . '" aria-label="' . h(lang(array('string' => 'Change: {var:1}', 'vars' => $line['opening_number']))) . '">' . lang('Change') . '</a>
                            </div>
                        </li>';
    }

    $sum = erp_opening_lines_sum($lines);

    return '
                <div class="card pg-card my-7 overflow-hidden">
                    <div class="card-header bg-reset border-0 d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <h2 class="pg-title-section text-break mb-0"><a class="pg-link-body-emphasis" href="edit_erp_account.php?id=' . (int) $account_id . '">' . h((string) (erp_account_labels(array((int) $account_id))[(int) $account_id] ?? $lines[0]['title'])) . '</a></h2>
                        <span class="fw-bold">' . $side($sum < 0) . h(erp_money_out_currency(abs($sum), $currency)) . '</span>
                    </div>' . $day . '
                    <ul class="list-group list-group-flush">' . $rows . '</ul>
                </div>';
}

/**
 * Change the day of all lines as it was typed.
 *
 * @param int   $account_id
 * @param mixed $typed
 * @param int   $user_id
 * @return array  ['text' => as typed, 'error' => plain text, 'notice' => plain text]
 */
function erp_opening_lines_day_act($account_id, $typed, $user_id)
{
    $text = is_scalar($typed) ? trim((string) $typed) : '';

    if (($text === '') || !validate_date($text)) {
        return array('text' => $text, 'error' => lang('Please enter a valid date.'), 'notice' => '');
    }

    $done = erp_opening_change($account_id, array('all_lines' => true, 'doc_date' => prepare_form_data_for_input($text, 'date')), $user_id);

    return array('text' => $text, 'error' => $done['error'], 'notice' => $done['changed'] ? lang('The opening day of all lines was changed.') : lang('Nothing was changed.'));
}

/**
 * The day the lines are booked on, with its own form.
 *
 * @param array  $lines    erp_opening_lines_rows(), at least one
 * @param string $foreign  the account's currency where it is not the base
 *                         currency, else ''
 * @param string $action   the screen's own address
 * @param array  $typed    text and error (erp_opening_lines_day_act())
 * @return string  HTML
 */
function erp_opening_lines_day_form(array $lines, $foreign, $action, array $typed)
{
    $wrong = erp_openings_box_error('opening_day', $typed['error']);
    // Told before anything is typed where it cannot change at all.
    $closed = ($typed['error'] !== '') ? '' : erp_opening_lines_day_held($lines, erp_opening_lines_day_money($lines), $foreign);
    $held = ($closed !== '') ? ' disabled' : '';

    return '
                    <div class="card-body">
                        <form action="' . h($action) . '" method="post">
                            ' . get_token_field() . '
                            <input type="hidden" name="erp_action" value="opening_day" />
                            <label class="form-label" for="opening_day">' . lang('Opening day') . '</label>
                            <div class="d-flex flex-wrap gap-3">
                                <div><input type="text" class="form-control' . $wrong['class'] . '" id="opening_day" name="opening_day" data-pg-date value="' . h($typed['text']) . '" maxlength="10" autocomplete="off"' . $wrong['attributes'] . $held . ' /></div>
                                <button type="submit" class="pg-button pg-button-quiet flex-shrink-0"' . $held . '><i class="bi bi-calendar-check" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Change the day') . '</span></button>
                            </div>
                            ' . $wrong['line'] . (($closed !== '') ? '<p class="fg-secondary mt-3 mb-0" id="opening_day_closed">' . h($closed) . '</p>' : '') . '
                            <div class="form-text">' . lang('The last day before you started here. It changes for all lines together; their own dates and amounts stay.') . '</div>
                        </form>
                    </div>';
}

/**
 * The form of one line.
 *
 * @param array  $user
 * @param int    $account_id
 * @param int    $line_id
 * @param string $currency
 * @param string $label
 * @return void
 */
function erp_opening_line_change_screen($user, $account_id, $line_id, $currency, $label)
{
    $liveform = new liveform('erp_opening_lines');
    $self = 'erp_accounts.php?view=openings&lines_of=' . (int) $account_id;
    $entry = erp_opening_entry($account_id, false, $line_id);

    if (!$entry) {
        $liveform->add_warning(lang('That line does not belong to this account.'));
        go(PATH . SOFTWARE_DIRECTORY . '/' . $self);
    }

    $typed = array(
        'number' => (string) $entry['opening_number'],
        'date' => prepare_form_data_for_output((string) $entry['opening_date'], 'date'),
        'due_date' => prepare_form_data_for_output((string) $entry['opening_due_date'], 'date'),
        'side' => (string) $entry['direction'],
        'amount' => erp_money_input((int) $entry['amount'], $currency),
    );
    $error = array();
    $here = $self . '&line=' . (int) $line_id;
    $reminded = isset($_POST['erp_action']) ? erp_overdue_line($account_id, $line_id) : null;
    $reminder_error = '';

    if ($_POST) {
        validate_token_field();
    }

    // The reminders' card has forms of its own beside the line's.
    if ($reminded) {
        $done = erp_opening_line_reminder_act($account_id, $reminded, $_POST);

        if ($done['error'] === '') {
            $liveform->add_notice(h($done['notice']));
            go(PATH . SOFTWARE_DIRECTORY . '/' . $here);
        }

        $reminder_error = $done['error'];
        $liveform->mark_error('_error', h($done['error']));
    } elseif (isset($_POST['lines'])) {
        $typed = is_array($_POST['lines'][0] ?? null) ? $_POST['lines'][0] : array();
        $rows = erp_opening_lines_posted(array($typed));
        $nothing = is_scalar($typed['amount'] ?? null) && erp_amount_text_valid(trim((string) $typed['amount'])) && (erp_kurus((string) $typed['amount'], $currency) === 0);
        // 0 is a figure here: the document was not open after all.
        $read = erp_opening_lines_read(array($nothing ? array('amount' => '1') + $rows[0] : $rows[0]), (string) $entry['doc_date'], $currency);
        $error = $read['errors'][0] ?? ($read['lines'] ? array() : array('number', lang('Enter the number of the old document.')));

        if (!$error) {
            $line = $read['lines'][0];
            $amount = $nothing ? 0 : (int) $line['amount'];
            $refusal = erp_account_opening_refusal($amount, (float) $entry['exchange_rate']);
            $error = ($refusal !== '') ? array('amount', $refusal) : array();
        }

        if (!$error) {
            $done = erp_opening_change($account_id, array(
                'line_id' => $line_id,
                'amount' => ($line['direction'] === 'credit') ? -$amount : $amount,
                'direction' => $line['direction'],
                'number' => $line['number'],
                'date' => $line['date'],
                'due_date' => $line['due_date'],
            ) + $entry, (int) $user['id']);

            if ($done['error'] === '') {
                $liveform->add_notice($done['changed'] ? h(lang(array('string' => 'The opening balance of {var:1} was changed.', 'vars' => $label))) : lang('Nothing was changed.'));
                go(PATH . SOFTWARE_DIRECTORY . '/' . $self);
            }

            $liveform->mark_error('_error', h($done['error']));
        }
    }

    $closed = isset($_POST['lines']) ? '' : (erp_lock_refusal((string) $entry['doc_date']) ?: erp_opening_change_covered_refusal($entry));
    $held = ($closed !== '') ? ' disabled' : '';

    $card = '
                <div class="card pg-card my-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section text-break">' . h($label) . '</h2>
                    <div class="card-body">
                        ' . (($closed !== '') ? '<p class="fg-secondary" id="opening_change_closed">' . h($closed) . '</p>' : '')
        . erp_opening_line_boxes(0, $typed, $error, $currency, 'debit', $held) . '
                        <div class="form-text">' . lang('Enter 0 when nothing was owed.') . '</div>
                    </div>
                    <div class="card-body text-end">
                        <a class="pg-button pg-button-quiet" href="' . h($self) . '">' . lang('Cancel') . '</a>
                        <button type="submit" class="pg-button pg-button-fill"' . $held . '><i class="bi bi-check-circle" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Save') . '</span></button>
                    </div>
                </div>';

    erp_opening_lines_page($liveform, lang('Change a line'), lang('The entry itself is corrected; no second movement is added to the account.'), $here, $card,
        ($line = erp_overdue_line($account_id, $line_id)) ? erp_opening_line_reminder_card($line, $here,
            (($reminder_error !== '') && is_scalar($_POST['snooze_until'] ?? null)) ? trim((string) $_POST['snooze_until']) : '', $reminder_error) : '');
}

/**
 * Print a screen of the lines.
 *
 * @param liveform $liveform
 * @param string   $title
 * @param string   $description
 * @param string   $action  The form's own address
 * @param string   $card    HTML
 * @param string   $after   HTML under the form, with forms of its own
 * @param string   $before  the same above it
 * @return void
 */
function erp_opening_lines_page($liveform, $title, $description, $action, $card, $after = '', $before = '')
{
    erp_openings_page($liveform, array(
        'title' => $title,
        'description' => $description,
        'class' => 'erp_accounts',
        'file' => 'erp_accounts.php',
        'view' => 'openings',
        'action' => $action,
        'parent' => lang('Accounts'),
        'search' => null,
        'placeholder' => '',
        'hidden' => array(),
        'card' => $card,
        'before' => $before,
        'after' => $after,
        'side' => erp_openings_side_card(lang('What a line does'), array(
            lang('Each line is aged by its own due date. Without one it is due on the date of the document.'),
            lang('A receipt or a payment is allocated to a line on its own screen, as to an invoice.'),
            lang('A line can be corrected until money is allocated to it and while the opening date is outside the locked period.'),
            lang('The number is the old document\'s own. It is not part of the numbers given here.'),
        )),
    ));

    $liveform->remove_form();
}
