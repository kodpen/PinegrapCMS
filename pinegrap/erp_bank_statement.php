<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - one bank statement: its columns chosen, then its lines - matched to
 * the till's movements where the till has them, and recorded or set aside
 * where it does not. The work lives in includes/erp/bank_import.php.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/bank_guess.php');
include_once('liveform.class.php');
$liveform = new liveform('erp_bank_statement');

$statement_id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;
$statement = erp_bank_statement($statement_id);

if ($statement === null) {
    output_error(lang('The statement could not be found.') . ' <a href="erp_bank_statements.php">' . lang('Bank statements') . '</a>');
    exit();
}

$self = PATH . SOFTWARE_DIRECTORY . '/erp_bank_statement.php?id=' . $statement_id;
$readonly = defined('USER_ERP_READONLY') && USER_ERP_READONLY;

// The first lines as the choices read them, for the column card.
$card = ((string) $statement['till_kind'] === 'credit_card');
$currency = (string) $statement['till_currency'];
// The lines the choices are asked for: without the ones of another currency.
$own_body = function ($rows, $mapping) use ($currency) {
    return erp_bank_own_body($rows, $mapping, $currency)['rows'];
};
$preview_html = function ($mapping, $rows, $ask_sign = false) use ($statement, $card, $currency, $own_body) {
    // The currency stands once, in the title: four columns fit a phone then.
    $html = '<div data-erp-bank-preview' . ($ask_sign ? ' data-erp-bank-ask-sign' : '') . '><h3 class="pg-title-section mb-3">' . lang('How the first lines will be read') . ' · ' . h((string) $statement['till_currency']) . '</h3>';
    $check = erp_bank_mapping_check($mapping, $rows, $card, (string) $statement['till_currency']);

    if (($mapping['date'] < 0) || (($mapping['amount'] < 0) && ($mapping['debit'] < 0) && ($mapping['credit'] < 0))) {
        return $html . '<p class="pg-text-2 mb-0">' . h(lang('Choose the date column and the amount column (or the debit and credit columns).')) . '</p></div>';
    }

    if ($check['errors']) {
        return $html . '<p class="pg-text-2 mb-0">' . implode('<br>', array_map('h', $check['errors'])) . '</p></div>';
    }

    $preview = erp_bank_preview($rows, $check['mapping'], 6, $currency);
    $lines = '';

    foreach ($preview['lines'] as $line) {
        $sum = '<td class="text-end text-nowrap">' . h(erp_money_input($line['amount'], (string) $statement['till_currency'])) . '</td>';
        $lines .= '<tr><td class="text-nowrap">' . h(prepare_form_data_for_output($line['date'], 'date', false)) . '</td><td class="text-break">' . h(mb_substr($line['description'], 0, 120)) . '</td>'
            . (($line['amount'] < 0) ? $sum . '<td></td>' : '<td></td>' . $sum) . '</tr>';
    }

    if ($lines === '') {
        $lines = '<tr><td colspan="4" class="pg-text-2">' . lang('These columns read no line of the file.') . '</td></tr>';
    }

    // Named here, before the lines are taken in; the form sends back what was
    // read, so that a choice made since is shown first.
    if ($check['others']) {
        $html .= '<div class="alert theme-warning small mb-3" data-erp-bank-others>' . h(erp_bank_others_sentence($check['others'], $currency)) . '</div>'
            . '<input type="hidden" name="others_seen" value="' . h(erp_bank_others_text($check['others'])) . '" />';
    }

    // A column of currencies nobody chose is said, not passed over.
    foreach (($check['mapping']['currency'] < 0) ? erp_bank_guess($rows, $card, $currency)['currency_seen'] : array() as $column) {
        $tried = array('currency' => $column, 'currencies' => array(), 'named' => array()) + $check['mapping'];
        // With the signs nobody was asked for.
        $named = erp_bank_own_rows(erp_bank_body($rows, $tried), $tried, $currency)['others']
            + array_column(array_filter(erp_bank_currency_values(erp_bank_body($rows, $tried), $tried, $currency), function ($value) {
                return $value['place'] === 'column';
            }), 'lines', 'label');

        if ($named) {
            $html .= '<div class="alert theme-warning small mb-3" data-erp-bank-currency-unread>' . h(lang(array(
                'string' => 'Column {var:1} names currencies: {var:2}. It is not chosen as the currency column, so these lines are read as {var:3}.',
                'vars' => array($column + 1, erp_bank_others_text($named), $currency),
            ))) . '</div>';
        }
    }

    $refusal = erp_bank_balance_refusal($check['balance'], $currency, $check['others']);

    if ($refusal !== '') {
        $html .= '<div class="alert theme-warning small mb-3" data-erp-bank-differs>' . h($refusal) . '</div>';
    } elseif ($check['balance'] !== null) {
        $html .= '<p class="pg-text-2 mb-3" data-erp-bank-agrees><i class="bi bi-check2 fg-success me-1" aria-hidden="true"></i>' . h(erp_bank_letters_on_balance(erp_bank_letter_values($own_body($rows, $check['mapping']), $check['mapping']), $check['mapping'])
                ? lang('The running balance follows these lines, but it has letters of its own, so it does not prove which letter is money in. Compare a line you know.')
                : lang('The running balance follows these lines from the first to the last.')) . '</p>';
    } else {
        $html .= '<p class="pg-text-2 mb-3" data-erp-bank-unchecked><i class="bi bi-exclamation-triangle fg-warning me-1" aria-hidden="true"></i>' . h(lang('These lines are not checked against a running balance, so compare them with the statement itself before you take them in.')) . '</p>';
    }

    return $html . '<div class="table-responsive"><table class="table table-sm small mb-0"><thead><tr><th>' . lang('Date') . '</th><th>' . lang('Description') . '</th><th class="text-end">' . lang('Money out') . '</th><th class="text-end">' . lang('Money in') . '</th></tr></thead><tbody>' . $lines . '</tbody></table></div>'
        . '<p class="pg-text-2 mt-3 mb-0">' . h(lang(array('string' => 'In the whole file: {var:1} line(s) read, {var:2} left out.', 'vars' => array($preview['read'], $preview['left'])))) . '</p></div>';
};

// The side of each value of the Direction column and of each letter beside
// the amounts, and what a minus beside one means where the file does not say.
$sides_html = function ($mapping, $rows, $marks = null, $wrong = array()) use ($card, $currency, $own_body) {
    $body = $own_body($rows, $mapping);
    $currencies = erp_bank_currency_asked($rows, $mapping, $currency);

    if (!erp_bank_currency_fits($currencies)) {
        $currencies = array();
    }

    $values = erp_bank_direction_values($body, $mapping);
    $letters = erp_bank_letter_values($body, $mapping);
    // The letters say what a plus means as well: it is not asked beside them.
    $html = '<div data-erp-bank-sides' . (erp_bank_letters_direct($letters, $mapping['letters']) ? ' data-erp-bank-letters' : '');
    $letters = erp_bank_letters_asked($letters);

    if (!erp_bank_direction_fits($values) || in_array($mapping['direction'], array($mapping['amount'], $mapping['date']), true)) {
        $values = array();
    }

    if (!erp_bank_direction_fits($letters)) {
        $letters = array();
    }

    // Without a direction there is nothing to ask, and no gap in its place.
    if (!$values && !$letters && !$currencies) {
        return $html . ' hidden></div>';
    }

    $select = function ($field, $label, $choices, $value, $guessed) use ($wrong) {
        $options = '<option value="">' . lang('Choose') . '</option>';
        foreach ($choices as $key => $choice) {
            $options .= '<option value="' . $key . '"' . (($key === $value) ? ' selected' : '') . '>' . $choice . '</option>';
        }

        return '<div class="col-12 sm:col-6 lg:col-4"><label class="form-label small" for="' . $field . '">' . h($label) . '</label>'
            . ($guessed ? ' <span data-erp-bank-guessed="' . $field . '" id="' . $field . '_guessed">' . pg_pill(lang('Guessed'), 'info') . '</span>' : '')
            . '<select class="form-control form-control-sm' . (in_array($field, $wrong, true) ? ' is-invalid' : '') . '" name="' . $field . '" id="' . $field . '"' . ($guessed ? ' aria-describedby="' . $field . '_guessed"' : '') . '>' . $options . '</select></div>';
    };
    $sides = array('in' => lang('Money in'), 'out' => lang('Money out'));
    $marked = array();
    $boxes = '';

    foreach ($values as $key => $value) {
        $field = erp_bank_direction_field($mapping['direction'], $key);
        $side = (string) ($mapping['directions'][$key] ?? '');
        $guessed = ($side !== '') && in_array($field, (array) $marks, true);
        $marked[] = $guessed ? $field : '';
        $boxes .= $select($field, lang(array('string' => '{var:1} · {var:2} line(s)', 'vars' => array(erp_bank_direction_label($value['label']), $value['lines']))), $sides, $side, $guessed);
    }

    foreach ($letters as $key => $value) {
        $key = (string) $key;
        $field = erp_bank_direction_field(erp_bank_letter_column($mapping), $key);
        $side = (string) ($mapping['letters'][$key] ?? '');
        $guessed = ($side !== '') && in_array($field, (array) $marks, true);
        $marked[] = $guessed ? $field : '';
        $boxes .= $select($field, lang(array('string' => '{var:1} · {var:2} line(s)', 'vars' => array(($key === '') ? lang('Amounts without a letter') : '"' . $value['label'] . '"', $value['lines']))),
            ($key === '') ? $sides : $sides + array('none' => lang('A currency, no direction')), $side, $guessed);
    }

    // Asked only where the file leaves it open.
    if (($mapping['amount'] >= 0) && (erp_bank_direction_minus($body, $mapping) === 'open')) {
        $boxes .= $select('minus', lang('A minus beside a direction'), array('repeat' => lang('says the same once more'), 'turn' => lang('turns the direction round')), $mapping['minus'], false);
    }

    $html .= '>';
    $asked = '';

    // A sign or a name of several currencies: only the person knows.
    foreach ($currencies as $key => $value) {
        $asked .= $select(erp_bank_currency_field(($value['place'] === 'column') ? $mapping['currency'] : -1, $key), lang(array('string' => '{var:1} · {var:2} line(s)', 'vars' => array(erp_bank_direction_label($value['label']), $value['lines']))),
            array('own' => h(lang(array('string' => '{var:1}, as the bank account', 'vars' => $currency))), 'other' => lang('Another currency, left out')), (string) ($mapping['currencies'][$key] ?? ''), false);
    }

    if ($asked !== '') {
        $html .= '<fieldset' . (($values || $letters) ? ' class="mb-5"' : '') . '><legend class="pg-title-section mb-2">' . lang('What the currencies mean') . '</legend><div class="row g-3">' . $asked . '</div></fieldset>';
    }

    if (!$values && !$letters) {
        return $html . '</div>';
    }

    return $html . '<fieldset><legend class="pg-title-section mb-2">' . lang('What the directions mean') . '</legend>'
        . '<p class="pg-text-2">' . lang('A debit on a statement is money out of the account; the books read it the other way round.') . '</p>'
        . '<input type="hidden" name="side_marks" value="' . implode(',', array_filter($marked)) . '" /><div class="row g-3">' . $boxes . '</div></fieldset></div>';
};

if ($_POST) {
    validate_token_field();

    // Every field of the forms is one value. One posted as an array counts as
    // not given: (int) read an array line, account, invoice or category as
    // record 1 and recorded the line there, an array column as column 1.
    pg_request_single_values(array_merge(array('erp_action', 'header', 'date_order', 'decimal', 'col_date', 'col_description', 'col_amount', 'col_debit', 'col_credit',
        'col_direction', 'col_balance', 'col_currency', 'others_seen', 'amount_sign', 'sign_mark', 'minus', 'side_marks', 'separator', 'line_id', 'account_id', 'invoice_id', 'category_id', 'exchange_rate'), preg_grep('/^side_/', array_map('strval', array_keys($_POST)))));

    // The columns the form holds, as erp_bank_statement_build() takes them. A
    // date order, a decimal mark or a side not chosen stays '' (erp_bank_mapping_check()),
    // and so does one only a running balance said that is no longer chosen.
    $posted_mapping = function ($rows) use ($statement, $currency, $own_body) {
        $mapping = array(
            'header' => !empty($_POST['header']),
            'date_order' => in_array($_POST['date_order'] ?? '', array('dmy', 'mdy', 'ymd', 'ydm'), true) ? $_POST['date_order'] : '',
            'decimal' => in_array($_POST['decimal'] ?? '', array('comma', 'point'), true) ? $_POST['decimal'] : '',
            'date' => (int) ($_POST['col_date'] ?? -1),
            'description' => (int) ($_POST['col_description'] ?? -1),
            'amount' => (int) ($_POST['col_amount'] ?? -1),
            'debit' => (int) ($_POST['col_debit'] ?? -1),
            'credit' => (int) ($_POST['col_credit'] ?? -1),
            'direction' => (int) ($_POST['col_direction'] ?? -1),
            'balance' => (int) ($_POST['col_balance'] ?? -1),
            'currency' => (int) ($_POST['col_currency'] ?? -1),
            'currencies' => array(),
            'sign' => in_array($_POST['amount_sign'] ?? '', array('plus_in', 'plus_out'), true) ? $_POST['amount_sign'] : '',
            'minus' => in_array($_POST['minus'] ?? '', array('repeat', 'turn'), true) ? $_POST['minus'] : '',
            'directions' => array(),
            'letters' => array(),
            // The split shown on the screen, not one posted with the columns.
            'separator' => erp_bank_csv_separator_key(erp_bank_statement_mapping($statement)['separator'] ?? 'auto'),
        );
        $mapping['named'] = erp_bank_statement_named($statement['raw_rows'], $mapping['separator']);

        foreach (erp_bank_currency_asked($rows, $mapping, $currency) as $key => $value) {
            $answer = $_POST[erp_bank_currency_field(($value['place'] === 'column') ? $mapping['currency'] : -1, $key)] ?? '';

            if (in_array($answer, array('own', 'other'), true)) {
                $mapping['currencies'][$key] = $answer;
            }
        }

        $body = $own_body($rows, $mapping);

        foreach (array_keys(erp_bank_direction_values($body, $mapping)) as $key) {
            $side = $_POST[erp_bank_direction_field($mapping['direction'], $key)] ?? '';

            if (in_array($side, array('in', 'out'), true)) {
                $mapping['directions'][$key] = $side;
            }
        }

        // "Amounts without a letter" is asked only beside letters answered.
        for ($pass = 0; $pass < 2; $pass++) {
            foreach (array_keys(erp_bank_letter_values($body, $mapping)) as $key) {
                $side = $_POST[erp_bank_direction_field(erp_bank_letter_column($mapping), $key)] ?? '';

                if (in_array($side, array('in', 'out', 'none'), true)) {
                    $mapping['letters'][$key] = $side;
                }
            }
        }

        $mapping = erp_bank_unproven_answers($mapping, $rows, !empty($_POST['sign_mark']), explode(',', (string) ($_POST['side_marks'] ?? '')), $currency);

        // The side of the money as the letters say it, for the questions.
        if (erp_bank_letters_direct(erp_bank_letter_values($body, $mapping), $mapping['letters'])) {
            $mapping['sign'] = 'letters';
        }

        return $mapping;
    };

    $action = (string) ($_POST['erp_action'] ?? '');

    // A wrong file, or one taken into the wrong bank account, is cleared
    // while nothing of it is in the books; a recorded or matched line keeps it.
    if ($action === 'delete') {
        if ($readonly) {
            go($self);
        }

        $deleted = erp_bank_statement_delete($statement_id);

        if (!$deleted['success']) {
            $liveform->mark_error('_error', h($deleted['error']));
            go($self);
        }

        log_activity(lang(array('string' => 'erp bank statement (#{var:1}) was deleted', 'vars' => $statement_id)), $_SESSION['sessionusername']);
        go(PATH . SOFTWARE_DIRECTORY . '/erp_bank_statements.php');
    }

    // A CSV's lines are split again on the separator chosen; the columns are
    // then chosen on the new split.
    if ($action === 'separator') {
        if (!erp_bank_statement_set_separator($statement_id, (string) ($_POST['separator'] ?? 'auto'))) {
            $liveform->mark_error('_error', h(lang('The statement could not be found.')));
        }

        go($self);
    }

    // The preview under the column choices, asked for again when one changes.
    // It reads the kept lines and writes nothing.
    if ($action === 'preview') {
        header('Content-Type: text/html; charset=utf-8');

        // Another tab may have taken the lines in meanwhile.
        if ((string) $statement['status'] !== 'mapping') {
            exit();
        }

        $rows = erp_bank_statement_rows($statement['raw_rows'], erp_bank_statement_mapping($statement)['separator'] ?? 'auto');
        $mapping = $posted_mapping($rows);
        $marks = explode(',', (string) ($_POST['side_marks'] ?? ''));
        $body = $own_body($rows, $mapping);
        $values = erp_bank_direction_values($body, $mapping);

        // A Direction column just chosen comes with its values guessed.
        if ($values && !array_filter(array_keys($values), function ($key) use ($mapping) {
            return isset($_POST[erp_bank_direction_field($mapping['direction'], $key)]);
        })) {
            $mapping['directions'] = erp_bank_direction_guess($body, $mapping, $values, erp_bank_heading($rows, $mapping, $mapping['direction']), $card);
            $marks = array_map(function ($key) use ($mapping) {
                return erp_bank_direction_field($mapping['direction'], $key);
            }, array_keys($mapping['directions']));
        }

        // So do the letters beside an amount column just chosen.
        $values = erp_bank_letter_values($body, $mapping);
        $letter_field = function ($key) use ($mapping) {
            return erp_bank_direction_field(erp_bank_letter_column($mapping), $key);
        };

        if ($values && !array_filter(array_keys($values), function ($key) use ($letter_field) {
            return isset($_POST[$letter_field($key)]);
        })) {
            $mapping['letters'] = erp_bank_letter_guess($body, $mapping, $values, erp_bank_heading($rows, $mapping, erp_bank_letter_column($mapping)), $card);
            $marks = array_merge($marks, array_map($letter_field, array_keys($mapping['letters'])));
        }

        $ask_sign = ($mapping['sign'] === '') && !empty($_POST['sign_mark']) && (($_POST['amount_sign'] ?? '') !== '');

        echo '<div data-erp-bank-answer>' . $sides_html($mapping, $rows, $marks) . $preview_html($mapping, $rows, $ask_sign) . '</div>';
        exit();
    }

    if ($action === 'map') {
        // The same rule the build checks, checked here so that a refusal
        // keeps the columns just chosen and marks the one missing; the page
        // was drawn again from the bank account's remembered columns.
        $no_date = ((int) ($_POST['col_date'] ?? -1) < 0);
        $no_amount = (((int) ($_POST['col_amount'] ?? -1) < 0) && ((int) ($_POST['col_debit'] ?? -1) < 0) && ((int) ($_POST['col_credit'] ?? -1) < 0));

        if ($no_date || $no_amount) {
            $liveform->add_fields_to_session();
            $message = h(lang('Choose the date column and the amount column (or the debit and credit columns).'));

            if ($no_date) {
                $liveform->mark_error('col_date', $message);
            }

            if ($no_amount) {
                $liveform->mark_error('col_amount', $message);
            }

            go($self);
        }

        // What the file leaves open is asked, not assumed.
        $rows = erp_bank_statement_rows($statement['raw_rows'], erp_bank_statement_mapping($statement)['separator'] ?? 'auto');
        $check = erp_bank_mapping_check($posted_mapping($rows), $rows, $card, (string) $statement['till_currency']);
        // The file's own balance is asked before anything is stored.
        $refusal = erp_bank_balance_refusal($check['balance'], $currency, $check['others']);

        if ($refusal !== '') {
            $check['errors']['_error'] = $refusal;
        } elseif (!$check['errors'] && $check['others'] && ((string) ($_POST['others_seen'] ?? '') !== erp_bank_others_text($check['others']))) {
            // Sent before the preview named them: they are shown first.
            $check['errors']['_error'] = erp_bank_others_sentence($check['others'], $currency) . ' ' . lang('Look at the lines below, then take them in.');
        }

        if ($check['errors']) {
            $liveform->add_fields_to_session();

            foreach ($check['errors'] as $field => $message) {
                $liveform->mark_error($field, h($message));
            }

            go($self);
        }

        $built = erp_bank_statement_build($statement_id, $check['mapping']);

        if (!$built['success']) {
            $liveform->mark_error('_error', h($built['error']));
        } else {
            $liveform->add_notice(h(lang(array('string' => '{var:1} line(s) taken in, {var:2} matched to the books; {var:3} skipped (not a dated amount, or taken in before).', 'vars' => array($built['added'], $built['matched'], $built['skipped'])))
                . ($built['others'] ? ' ' . erp_bank_others_sentence($built['others'], $currency) : '')));
        }

        go($self);
    }

    $line_id = (int) ($_POST['line_id'] ?? 0);

    if (($action === 'record') || ($action === 'expense')) {
        $done = erp_bank_line_record($line_id, array(
            'kind' => ($action === 'expense') ? 'expense' : 'account',
            'account_id' => (int) ($_POST['account_id'] ?? 0),
            'invoice_id' => (int) ($_POST['invoice_id'] ?? 0),
            'category_id' => (int) ($_POST['category_id'] ?? 0),
            'exchange_rate' => trim((string) ($_POST['exchange_rate'] ?? '')),
        ), (int) $user['id']);

        if (!$done['success']) {
            $liveform->mark_error('_error', h($done['error']));
            go($self . '&line=' . $line_id . '#line-' . $line_id);
        }

        if (($action === 'record') && ((int) ($_POST['invoice_id'] ?? 0) === 0)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_openings.php');
            $line_day = (string) db_value("SELECT doc_date FROM erp_bank_statement_lines WHERE id = '" . $line_id . "' LIMIT 1");

            if (($opening_warning = erp_opening_twice_warning((int) ($_POST['account_id'] ?? 0), $line_day, 'money')) !== '') {
                $liveform->add_warning(h($opening_warning));
            }
        }

        go($self . '#line-' . $line_id);
    }

    if ($action === 'record_suggested') {
        $recorded = 0;
        $missed = array();
        $lines = erp_bank_statement_lines($statement_id);
        // Worked out once, as the screen showed them, before the first line
        // is recorded: recording one closes the invoice a later line pointed at.
        $suggestions = erp_bank_statement_suggestions($lines);

        foreach ($lines as $line) {
            if (!isset($suggestions[(int) $line['id']])) {
                continue;
            }

            $suggestion = $suggestions[(int) $line['id']];
            $done = erp_bank_line_record((int) $line['id'], array('kind' => 'account', 'account_id' => $suggestion['account_id'], 'invoice_id' => $suggestion['invoice_id']), (int) $user['id']);

            if ($done['success']) {
                $recorded++;
            } else {
                $missed[] = prepare_form_data_for_output((string) $line['doc_date'], 'date') . ' ' . erp_money_out_currency((int) $line['amount'], (string) $statement['till_currency']) . ' (' . $done['error'] . ')';
            }
        }

        log_activity(lang(array('string' => 'erp bank statement (#{var:1}): {var:2} suggested line(s) recorded', 'vars' => array($statement_id, $recorded))), $_SESSION['sessionusername']);
        $liveform->add_notice(h($missed
            ? lang(array('string' => '{var:1} line(s) recorded as suggested; {var:2} could not be: {var:3}', 'vars' => array($recorded, count($missed), implode('; ', $missed))))
            : lang(array('string' => '{var:1} line(s) recorded as suggested; {var:2} could not be.', 'vars' => array($recorded, 0)))));
        go($self);
    }

    // Lines whose movement was recorded since the statement was taken in: one
    // of them, or all.
    if ($action === 'match') {
        $again = $readonly ? array('success' => false, 'matched' => 0, 'error' => '') : erp_bank_statement_match_again($statement, $line_id);

        if (!$again['success']) {
            if ($again['error'] !== '') {
                $liveform->mark_error('_error', h($again['error']));
            }
        } else {
            log_activity(lang(array('string' => 'erp bank statement (#{var:1}): {var:2} line(s) matched to the books', 'vars' => array($statement_id, $again['matched']))), $_SESSION['sessionusername']);
            $liveform->add_notice(h(lang(array('string' => '{var:1} line(s) matched to the books.', 'vars' => $again['matched']))));
        }

        go($self . (($line_id > 0) ? '#line-' . $line_id : ''));
    }

    if ($action === 'unmatch') {
        if (erp_bank_line_unmatch($line_id)) {
            log_activity(lang(array('string' => 'erp bank statement (#{var:1}): the match of line #{var:2} was undone', 'vars' => array($statement_id, $line_id))), $_SESSION['sessionusername']);
        }
        go($self . '&line=' . $line_id . '#line-' . $line_id);
    }

    if (($action === 'ignore') || ($action === 'unignore')) {
        erp_bank_line_ignore($line_id, $action === 'ignore');
        go($self . '#line-' . $line_id);
    }

    go($self);
}

$money = function ($kurus) use ($statement) {
    return h(erp_money_out_currency((int) $kurus, (string) $statement['till_currency']));
};

// One label and value line of a status card.
$status_line = function ($label, $value) {
    return '<div class="d-flex justify-content-between gap-3 py-2 border-bottom"><span class="fg-secondary">' . $label . '</span><span class="text-end text-break">' . $value . '</span></div>';
};

// $attributes ' data-erp-send-once' sends the form once (the script at the
// end) and adds the status line it fills.
$post_form = function ($fields, $button, $class, $attributes = '') use ($statement_id) {
    return '<form method="post" action="erp_bank_statement.php" class="d-inline-flex flex-wrap gap-1 align-items-center"' . $attributes . '>' . get_token_field()
        . '<input type="hidden" name="id" value="' . $statement_id . '" />' . $fields
        . '<button type="submit" class="' . ((strpos($class, 'pg-button') === 0) ? '' : 'btn btn-sm ') . $class . '">' . $button . '</button>'
        . (($attributes !== '') ? '<span class="pg-text-2" role="status" aria-live="polite" data-erp-send-once-status></span>' : '') . '</form>';
};

$output_body = '';
// What is read about the statement, drawn in the sticky status column.
$output_status = '';
// A screen-wide action, drawn in the toolbar under the heading.
$output_toolbar = '';
$output_toolbar_primary = '';
$output_toolbar_match = '';

if ((string) $statement['status'] === 'mapping') {
    // Choosing the columns: the first lines of the file as they are, with a
    // number over each column. A CSV is split on the separator chosen.
    $mapping = erp_bank_statement_mapping($statement);
    $separator_key = erp_bank_csv_separator_key($mapping['separator'] ?? 'auto');
    $rows = erp_bank_statement_rows($statement['raw_rows'], $separator_key);
    // The columns come chosen: the bank account's remembered ones, or a guess
    // from the headings and the values. Nothing of it is stored here.
    $mapping['named'] = erp_bank_statement_named($statement['raw_rows'], $separator_key);
    $mapping = erp_bank_screen_mapping($mapping, $rows, $card, $currency);
    $width = 0;
    foreach (array_slice($rows, 0, 12) as $cells) {
        $width = max($width, count((array) $cells));
    }

    // Only a CSV statement taken in with its lines kept can be split again;
    // a workbook, or a CSV taken in before, holds its cells already.
    $separator_form = '';
    if (!$readonly && erp_bank_statement_is_csv($statement['raw_rows'])) {
        $separator_labels = array(
            'auto' => lang('Automatic'),
            'semicolon' => lang('Semicolon (;)'),
            'comma' => lang('Comma (,)'),
            'tab' => lang('Tab character'),
            'pipe' => lang('Vertical bar (|)'),
        );
        $separator_options = '';
        foreach (array_keys(erp_bank_csv_separators()) as $key) {
            $separator_options .= '<option value="' . h($key) . '"' . (($key === $separator_key) ? ' selected' : '') . '>' . h($separator_labels[$key]) . '</option>';
        }

        $separator_form = '<div class="card-body border-bottom">'
            . $post_form('<input type="hidden" name="erp_action" value="separator" /><label class="small" for="separator">' . lang('Separator') . '</label>'
                . '<select class="form-control form-control-sm w-auto" id="separator" name="separator">' . $separator_options . '</select>', lang('Split again'), 'btn-outline theme-secondary')
            . '<div class="form-text">' . lang('If the columns come out wrong, choose the separator and split the lines again.') . '</div></div>';
    }

    // After a refused choice the columns posted are shown, not the bank
    // account's remembered ones.
    $posted = $liveform->field_in_session('col_date');
    $chosen = function ($key, $field) use ($posted, $liveform, $mapping) {
        return $posted ? $liveform->get_field_value($field) : ($mapping[$key] ?? null);
    };

    // A choice is marked as guessed while it is the guess that is shown.
    $guessed = function ($key, $field) use ($chosen, $mapping) {
        return in_array($key, $mapping['guessed'], true) && ((string) $chosen($key, $field) === (string) $mapping[$key]);
    };
    $mark = function ($field, $guessed) {
        return $guessed ? ' <span data-erp-bank-guessed="' . $field . '" id="' . $field . '_guessed">' . pg_pill(lang('Guessed'), 'info') . '</span>' : '';
    };
    $describe = function ($field, $guessed, $hint) {
        $ids = trim(($guessed ? $field . '_guessed' : '') . (($hint !== '') ? ' ' . $field . '_hint' : ''));

        return ($ids !== '') ? ' aria-describedby="' . $ids . '"' : '';
    };
    // Each column by its number and, where the file has them, its heading.
    $columns = array();
    for ($i = 0; $i < $width; $i++) {
        $heading = $mapping['header'] ? trim((string) (((array) $rows[0])[$i] ?? '')) : '';
        $columns[$i] = lang(array('string' => 'Column {var:1}', 'vars' => $i + 1)) . (($heading !== '') ? ' · ' . mb_substr($heading, 0, 40) : '');
    }

    $select = function ($name, $key, $label, $optional, $hint = '') use ($columns, $chosen, $liveform, $guessed, $mark, $describe) {
        $value = $chosen($key, $name);
        $is_guess = $guessed($key, $name);
        $options = $optional ? '<option value="-1">—</option>' : '<option value="-1">' . lang('Choose') . '</option>';
        foreach ($columns as $i => $column) {
            $options .= '<option value="' . $i . '"' . ((is_scalar($value) && ((string) $value !== '') && ((int) $value === $i)) ? ' selected' : '') . '>' . h($column) . '</option>';
        }

        return '<div class="col-12 sm:col-6 lg:col-4"><label class="form-label small" for="' . $name . '">' . $label . '</label>' . $mark($name, $is_guess) . '<select class="form-control form-control-sm' . ($liveform->check_field_error($name) ? ' is-invalid' : '') . '" name="' . $name . '" id="' . $name . '"' . $describe($name, $is_guess, $hint) . '>' . $options . '</select>'
            . (($hint !== '') ? '<div class="form-text" id="' . $name . '_hint">' . h($hint) . '</div>' : '') . '</div>';
    };

    // A format the file settles, or one only the person can: '' is offered
    // as long as nothing is chosen.
    $format_select = function ($name, $label, $choices, $open, $hint, $key = '') use ($chosen, $liveform, $guessed, $mark, $describe) {
        $key = ($key !== '') ? $key : $name;
        $value = (string) $chosen($key, $name);
        $is_guess = $guessed($key, $name);
        $hint = $open ? $hint : '';
        $options = isset($choices[$value]) ? '' : '<option value="">' . ($open ? lang('Choose') : lang('As the file shows')) . '</option>';
        foreach ($choices as $choice_key => $choice) {
            $options .= '<option value="' . $choice_key . '"' . (($choice_key === $value) ? ' selected' : '') . '>' . $choice . '</option>';
        }

        return '<div class="col-12 sm:col-6 lg:col-4"><label class="form-label small" for="' . $name . '">' . $label . '</label>' . $mark($name, $is_guess) . '<select class="form-control form-control-sm' . ($liveform->check_field_error($name) ? ' is-invalid' : '') . '" id="' . $name . '" name="' . $name . '"' . $describe($name, $is_guess, $hint) . '>' . $options . '</select>'
            . (($hint !== '') ? '<div class="form-text" id="' . $name . '_hint">' . h($hint) . '</div>' : '') . '</div>';
    };

    // Why the amounts were left to the person.
    $amount_hints = array(
        'two_ways' => lang('Two columns hold the amounts, and the file does not say which one is money out.'),
    );
    $sign_hints = array(
        'no_minus' => lang('No amount has a minus, so the file does not say which lines are money out.'),
        'card' => lang('One bank writes a purchase on a card as a plus, another as a minus. Compare a line you know.'),
    );
    $amount_unsure = !$mapping['remembered'] && ($mapping['amount'] < 0) && ($mapping['debit'] < 0) && ($mapping['credit'] < 0);
    $amount_hint = $amount_unsure ? ($amount_hints[$mapping['why']] ?? lang('Not certain from the file, so it is left to you.')) : '';
    $unsure_hint = function ($key) use ($mapping) {
        return (!$mapping['remembered'] && ($mapping[$key] < 0)) ? lang('Not certain from the file, so it is left to you.') : '';
    };

    if ($mapping['refit']) {
        $intro = lang('What was chosen for the last statement of this bank account does not follow the running balance of this file. Look at the choices again before you take the lines in.');
    } elseif ($mapping['reread']) {
        $intro = lang('The headings of this file name the columns otherwise than the last statement of this bank account, so they were read anew. Look at the choices before you take the lines in.');
    } elseif ($mapping['remembered']) {
        $intro = lang('These are the columns the last statement of this bank account was taken in with. Look at the lines below before you take them in.');
    } elseif ($mapping['guessed']) {
        $intro = lang('The choices marked "Guessed" were read from the headings and the values of the file. Look at them, correct what is wrong, then take the lines in.');
    } else {
        $intro = lang('The file does not say which column is which. Choose them once; they are remembered for this bank account.');
    }

    // Asked only where an amount of the file reads both ways.
    $decimal_select = '';
    if ($mapping['decimal_open'] || ($mapping['decimal'] !== '') || $liveform->check_field_error('decimal') || ($posted && ((string) $chosen('decimal', 'decimal') !== ''))) {
        $decimal_select = $format_select('decimal', lang('Decimals are written'), array('comma' => lang('with a comma (1.234,56)'), 'point' => lang('with a point (1,234.56)')),
            $mapping['decimal_open'] || $liveform->check_field_error('decimal'), lang('An amount such as 1,234 can be read two ways in this file.'));
    }

    // The preview starts from what the selects show.
    $shown = array('separator' => $separator_key, 'header' => $posted ? !empty($liveform->get_field_value('header')) : !empty($mapping['header']));
    foreach (array('date' => 'col_date', 'description' => 'col_description', 'amount' => 'col_amount', 'debit' => 'col_debit', 'credit' => 'col_credit', 'direction' => 'col_direction', 'balance' => 'col_balance', 'currency' => 'col_currency') as $key => $field) {
        $shown[$key] = (int) $chosen($key, $field);
    }
    $shown['date_order'] = (string) $chosen('date_order', 'date_order');
    $shown['decimal'] = (string) $chosen('decimal', 'decimal');
    $shown['sign'] = (string) $chosen('sign', 'amount_sign');
    $shown['minus'] = (string) $chosen('minus', 'minus');
    $shown['directions'] = $mapping['directions'];
    $shown['currencies'] = $mapping['currencies'];
    $shown['named'] = $mapping['named'];
    $shown['letters'] = $mapping['letters'];
    $side_marks = array_merge(array_map(function ($key) use ($shown) {
        return erp_bank_direction_field($shown['direction'], $key);
    }, $mapping['directions_guessed']), array_map(function ($key) use ($shown) {
        return erp_bank_direction_field(erp_bank_letter_column($shown), $key);
    }, $mapping['letters_guessed']));
    $side_errors = array();

    if ($posted) {
        foreach (erp_bank_currency_asked($rows, $shown, $currency) as $key => $value) {
            $field = erp_bank_currency_field(($value['place'] === 'column') ? $shown['currency'] : -1, $key);

            if ($liveform->field_in_session($field)) {
                $shown['currencies'][$key] = (string) $liveform->get_field_value($field);
            }

            if ($liveform->check_field_error($field)) {
                $side_errors[] = $field;
            }
        }

        $body = $own_body($rows, $shown);
        $values = erp_bank_direction_values($body, $shown);
        // A Direction column chosen without its values (no script ran) comes
        // back with them guessed.
        $shown['directions'] = erp_bank_direction_guess($body, $shown, $values, erp_bank_heading($rows, $shown, $shown['direction']), $card);
        $side_marks = array();

        foreach (array_keys($values) as $key) {
            $field = erp_bank_direction_field($shown['direction'], $key);

            if ($liveform->field_in_session($field)) {
                $shown['directions'][$key] = (string) $liveform->get_field_value($field);
            } else {
                $side_marks[] = $field;
            }

            if ($liveform->check_field_error($field)) {
                $side_errors[] = $field;
            }
        }

        $shown['letters'] = array();
        $letters = erp_bank_letter_guess($body, $shown, erp_bank_letter_values($body, $shown), erp_bank_heading($rows, $shown, erp_bank_letter_column($shown)), $card);
        $shown['letters'] = $letters;

        foreach (array_keys(erp_bank_letter_values($body, array('letters' => array()) + $shown)) as $key) {
            $field = erp_bank_direction_field(erp_bank_letter_column($shown), $key);

            if ($liveform->field_in_session($field)) {
                $shown['letters'][$key] = (string) $liveform->get_field_value($field);
            } elseif (isset($letters[$key])) {
                $side_marks[] = $field;
            }

            if ($liveform->check_field_error($field)) {
                $side_errors[] = $field;
            }
        }

        if ($liveform->check_field_error('minus')) {
            $side_errors[] = 'minus';
        }
    }

    // What a plus means is asked of a single amount column without a
    // Direction column or a letter beside it.
    $by_letters = erp_bank_letters_direct(erp_bank_letter_values($own_body($rows, $shown), $shown), $shown['letters']);
    $sign_hidden = ($shown['amount'] < 0) || ($shown['direction'] >= 0) || $by_letters;

    // One refused because only a balance no longer chosen said it.
    $sign_refused = $posted && $liveform->check_field_error('amount_sign');
    if ($sign_refused) {
        $liveform->assign_field_value('amount_sign', '');
        $shown['sign'] = '';
    }

    // Filled in and not chosen by a person: the server is told, so that it
    // asks once no balance is there to try it on.
    $sign_mark = ($shown['sign'] !== '') && ($posted ? !empty($liveform->get_field_value('sign_mark')) : !$mapping['sign_asked']);
    $sign_open = ((string) $mapping['sign'] === '') || $sign_refused;
    $sign_hint = $sign_hints[$mapping['why']] ?? lang('No running balance in the file says it. Compare a line you know.');
    $date_orders = array('dmy' => lang('day first'), 'mdy' => lang('month first'));

    foreach (array('ymd' => lang('year first'), 'ydm' => lang('year, day, month')) as $key => $label) {
        if (in_array($key, $mapping['date_orders'], true) || ($shown['date_order'] === $key)) {
            $date_orders[$key] = $label;
        }
    }

    // The sign stands in a box of its own, hidden while it is not asked.
    $sign_select = str_replace('<div class="col-12 sm:col-6 lg:col-4">', '<div class="col-12 sm:col-6 lg:col-4" data-erp-bank-sign' . ($sign_hidden ? ' hidden' : '') . '>',
        $format_select('amount_sign', lang('What a plus means'), array('plus_in' => lang('A plus is money in'), 'plus_out' => lang('A plus is money out')), $sign_open, $sign_hint, 'sign'));

    if ($sign_mark) {
        $sign_select = substr($sign_select, 0, -6) . '<input type="hidden" name="sign_mark" value="1" /></div>';
    }

    if ($shown['sign'] === '') {
        $shown['sign'] = $by_letters ? 'letters' : '';
    }

    $head = '<tr>';
    for ($i = 0; $i < $width; $i++) {
        $head .= '<th class="small text-nowrap">' . h(lang(array('string' => 'Column {var:1}', 'vars' => $i + 1))) . '</th>';
    }
    $head .= '</tr>';

    $body = '';
    foreach (array_slice($rows, 0, 8) as $cells) {
        $body .= '<tr>';
        for ($i = 0; $i < $width; $i++) {
            $body .= '<td class="small text-nowrap">' . h(mb_substr((string) ($cells[$i] ?? ''), 0, 60)) . '</td>';
        }
        $body .= '</tr>';
    }

    $output_status = '
                <div class="card my-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Statement') . '</h2>
                    <div class="card-body pt-0">
                        ' . $status_line(lang('Bank account'), h((string) $statement['till_name'])) . '
                        ' . $status_line(lang('File'), h((string) $statement['file_name'])) . '
                        ' . $status_line(lang('Uploaded'), h(prepare_form_data_for_output(date('Y-m-d H:i:s', (int) $statement['created_at']), 'date and time', false))) . '
                        ' . $status_line(lang('Lines'), '<span data-erp-bank-lines="' . count($rows) . '">' . (count($rows) - ($shown['header'] ? 1 : 0)) . '</span>') . '
                    </div>
                </div>';

    $sides = $sides_html($shown, $rows, $side_marks, $side_errors);

    $output_body = '
            <div class="card my-7">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('The first lines of the file') . '</h2>
                ' . $separator_form . '
                <div class="card-body p-0 table-responsive"><table class="table table-sm table-bordered mb-0"><thead>' . $head . '</thead><tbody>' . $body . '</tbody></table></div>
            </div>
            ' . (!$readonly ? '<form method="post" action="erp_bank_statement.php" class="card my-7" data-erp-send-once>
                ' . get_token_field() . '
                <input type="hidden" name="id" value="' . $statement_id . '" />
                <input type="hidden" name="erp_action" value="map" />
                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Which column is which') . '</h2>
                <div class="card-body">
                    <p class="pg-text-2" data-erp-bank-intro>' . h($intro) . '</p>
                    <div class="row g-3">
                    ' . $select('col_date', 'date', lang('Date'), false, $unsure_hint('date')) . '
                    ' . $format_select('date_order', lang('Dates are written'), $date_orders, $mapping['date_open'] || $liveform->check_field_error('date_order'), ($mapping['date_against'] !== '') ? erp_bank_date_against($mapping['date_against']) : lang('Every date in this file can be read more than one way.')) . '
                    ' . $select('col_description', 'description', lang('Description'), true, $unsure_hint('description')) . '
                    ' . $select('col_amount', 'amount', lang('Amount (+/−)'), true, $amount_hint) . '
                    ' . $sign_select . '
                    ' . $select('col_direction', 'direction', lang('Direction'), true, lang('A column of letters or words beside amounts without a sign, such as D and C.')) . '
                    ' . $select('col_debit', 'debit', lang('Money out'), true) . '
                    ' . $select('col_credit', 'credit', lang('Money in'), true) . '
                    ' . $select('col_balance', 'balance', lang('Running balance'), true, lang('Not taken in: the lines are checked against it.')) . '
                    ' . $select('col_currency', 'currency', lang('Currency'), true, (!$mapping['remembered'] && ($mapping['currency'] < 0) && $mapping['currency_seen']) ? lang('Not certain from the file, so it is left to you.') : lang('Lines in another currency than the bank account are left out.')) . '
                    ' . $decimal_select . '
                    <div class="col-12" data-erp-bank-sides-box' . ((strpos($sides, ' hidden></div>') !== false) ? ' hidden' : '') . '>' . $sides . '</div>
                    <div class="col-12"><div class="form-field"><input class="check" type="checkbox" id="header_row" name="header" value="1"' . (($posted ? !empty($liveform->get_field_value('header')) : !empty($mapping['header'])) ? ' checked' : '') . ' /><label class="" for="header_row">' . lang('The first line is the column names') . '</label></div></div>
                    <div class="col-12 form-text">' . lang('Either one amount column, with its plus and minus, a letter such as D and C or a direction beside it, or a money-out and a money-in column. Lines without a date or an amount (totals, balances, headings) are left out.') . '</div>
                    <div class="col-12" data-erp-bank-preview-box aria-live="polite">' . $preview_html($shown, $rows) . '</div>
                    <div class="col-12 d-flex flex-wrap gap-3 align-items-center"><button type="submit" class="pg-button pg-button-fill">' . lang('Take the lines in') . '</button><span class="pg-text-2" role="status" aria-live="polite" data-erp-send-once-status></span></div>
                    </div>
                </div>
            </form>' : '');
} else {
    $statuses = erp_bank_line_statuses();
    // One number: an array (?line[]=x) cast to 1 and opened the first line.
    $open_line = is_scalar($_GET['line'] ?? null) ? (int) $_GET['line'] : 0;
    $lines = erp_bank_statement_lines($statement_id);
    // One pass for the whole statement, the one Record the suggested lines
    // takes: each open invoice is offered on one line only.
    $suggestions = $readonly ? array() : erp_bank_statement_suggestions($lines);
    // The accounts of one name together, so each button says which one.
    $suggestion_labels = erp_bank_suggestion_labels($suggestions);
    // The open lines the books have a movement for by now.
    $pairs = $readonly ? array() : erp_bank_statement_pairs($lines);
    $suggested = 0;
    // The Summary card: lines by status and the money in and out.
    $status_counts = array_fill_keys(array_keys($statuses), 0);
    $money_in = 0;
    $money_out = 0;

    $all_accounts = null;
    $categories = null;
    $output_bank_quick = '';
    $output_rows = '';

    foreach ($lines as $line) {
        $status = $statuses[(string) $line['status']] ?? array((string) $line['status'], 'secondary');
        $in = ((int) $line['amount'] > 0);
        $action = '';

        if (isset($status_counts[(string) $line['status']])) {
            $status_counts[(string) $line['status']]++;
        }
        if ($in) {
            $money_in += (int) $line['amount'];
        } else {
            $money_out += abs((int) $line['amount']);
        }

        if ((string) $line['status'] === 'new' && !$readonly) {
            $hidden = '<input type="hidden" name="line_id" value="' . (int) $line['id'] . '" />';
            // A line dated inside the locked books cannot be recorded (it posts
            // with its own date): the reason replaces the Record steps.
            $line_locked = erp_lock_refusal((string) $line['doc_date']);
            // Asked beside each Record button where no rate is recorded.
            $rate_box = (($line_locked === '') && erp_bank_line_needs_rate((string) $statement['till_currency'], (string) $line['doc_date']))
                ? '<input type="text" class="form-control form-control-sm text-end" name="exchange_rate" style="max-width:9rem" maxlength="20" inputmode="decimal" autocomplete="off" required aria-label="' . h(lang('Exchange Rate')) . '" placeholder="' . h(lang('Exchange Rate')) . '" />'
                : '';
            $suggestion = $suggestions[(int) $line['id']] ?? array('account_id' => 0);

            // Matching writes nothing in the books, so the lock does not
            // hold it back.
            if (isset($pairs[(int) $line['id']])) {
                $action .= $post_form($hidden . '<input type="hidden" name="erp_action" value="match" />',
                    '<i class="bi bi-check2 me-1" aria-hidden="true"></i>' . lang('Match it'), 'btn-outline theme-success')
                    . '<div class="pg-text-2">' . lang('The books already have a movement of this amount.') . '</div>';
            } elseif ($line_locked !== '') {
                $action .= '<div class="pg-text-2" style="max-width:24rem">' . h(lang(array('string' => 'The books are locked up to {var:1}, so this line cannot be recorded. Set it aside, or ask whoever keeps the books to move the lock.', 'vars' => prepare_form_data_for_output(erp_lock_date(), 'date', false)))) . '</div>';
            } elseif ($suggestion['account_id'] > 0) {
                $suggested++;
                $title = (string) ($suggestion_labels[(int) $suggestion['account_id']] ?? '');
                $action .= $post_form($hidden . '<input type="hidden" name="erp_action" value="record" /><input type="hidden" name="account_id" value="' . (int) $suggestion['account_id'] . '" /><input type="hidden" name="invoice_id" value="' . (int) $suggestion['invoice_id'] . '" />' . $rate_box,
                    '<i class="bi bi-check2 me-1" aria-hidden="true"></i>' . h(lang(array('string' => 'Record for {var:1}', 'vars' => $title))), 'btn-outline theme-success text-wrap text-start')
                    . '<div class="pg-text-2 text-wrap" style="max-width:24rem">' . h($suggestion['why']) . '</div>';
            }

            if ($line_locked !== '') {
                // Only Set aside below, and the match above.
            } elseif ($open_line === (int) $line['id']) {
                if ($all_accounts === null) {
                    $all_accounts = '';
                    foreach (erp_account_list_labels(erp_accounts(array('status' => 'active'))) as $listed_id => $listed_label) {
                        $all_accounts .= '<option value="' . $listed_id . '">' . h($listed_label) . '</option>';
                    }
                }

                $action .= '<div class="mt-1">' . $post_form($hidden . '<input type="hidden" name="erp_action" value="record" /><select class="form-control form-control-sm" data-pg-combobox id="erp_bank_line_account_id" name="account_id" style="max-width:16rem" required aria-label="' . h(lang('Account')) . '"><option value="">' . lang('Choose an account') . '</option>' . $all_accounts . '</select>' . $rate_box,
                    $in ? lang('Record as a collection') : lang('Record as a payment'), 'pg-button pg-button-sm pg-button-fill')
                    . erp_account_quick_link('#erp_bank_line_account_id', $in ? 'customer' : 'supplier') . '</div>';
                $output_bank_quick = erp_account_quick_modal();

                if (!$in) {
                    if ($categories === null) {
                        $categories = '';
                        foreach (erp_expense_categories(true) as $category) {
                            $categories .= '<option value="' . (int) $category['id'] . '">' . h((string) $category['name']) . '</option>';
                        }
                    }
                    $action .= '<div class="mt-1">' . $post_form($hidden . '<input type="hidden" name="erp_action" value="expense" /><select class="form-control form-control-sm" name="category_id" style="max-width:16rem" required aria-label="' . h(lang('Expense category')) . '"><option value="">' . lang('Expense category') . '</option>' . $categories . '</select>' . $rate_box,
                        lang('Record as an expense'), 'pg-button pg-button-sm pg-button-quiet') . '</div>';
                }
            } else {
                $action .= ' <a class="btn btn-sm btn-link" href="erp_bank_statement.php?id=' . $statement_id . '&amp;line=' . (int) $line['id'] . '#line-' . (int) $line['id'] . '">' . lang('Record…') . '</a>';
            }

            $action .= ' ' . $post_form($hidden . '<input type="hidden" name="erp_action" value="ignore" />', lang('Set aside'), 'btn-link fg-secondary');
        } elseif ((string) $line['status'] === 'ignored' && !$readonly) {
            $action = $post_form('<input type="hidden" name="line_id" value="' . (int) $line['id'] . '" /><input type="hidden" name="erp_action" value="unignore" />', lang('Bring back'), 'btn-link');
        } elseif ((int) $line['cash_id'] > 0) {
            $link = in_array((string) $line['cash_doc_type'], array('collection', 'payment'), true) ? 'erp_receipt.php?id=' . (int) $line['cash_id'] : 'erp_cash.php';
            // A payment typed without a description still has to open.
            $cash_words = trim((string) $line['cash_description']);
            $cash_words = ($cash_words !== '') ? $cash_words : (((int) $line['amount'] > 0) ? lang('Money in') : lang('Money out')) . ' #' . (int) $line['cash_id'];
            $action = '<a class="small pg-link-body-emphasis" href="' . h($link) . '">' . h($cash_words) . '</a>'
                . (((string) $line['account_title'] !== '') ? '<div class="pg-text-2">' . h((string) $line['account_title']) . '</div>' : '');

            $entered_again = false;

            if (!empty($line['cash_cancelled'])) {
                // Entered again since, on the right account say, it is.
                $entered_again = (erp_bank_line_movement($line) > 0);
                $action .= '<div class="pg-text-2 ' . ($entered_again ? 'fg-warning' : 'fg-danger') . '">' . h($entered_again
                    ? lang('The movement was cancelled, but the books have another one of this amount.')
                    : lang('The movement was cancelled, so this bank line is not in the books.')) . '</div>';
            }

            // A wrong match (another movement of the same amount), or a
            // movement cancelled since, is undone here, so the line can be
            // recorded.
            if (erp_bank_line_reopenable($line) && !$readonly) {
                $action .= $post_form('<input type="hidden" name="line_id" value="' . (int) $line['id'] . '" /><input type="hidden" name="erp_action" value="unmatch" />',
                    $entered_again ? lang('Match it') : (((string) $line['status'] === 'matched') ? lang('Not this movement') : lang('Record again')), 'btn-link fg-secondary');
            }
        }

        $output_rows .= '
            <tr id="line-' . (int) $line['id'] . '">
                <td class="text-nowrap" data-sort="' . h(str_replace('-', '', (string) $line['doc_date'])) . '">' . h(prepare_form_data_for_output((string) $line['doc_date'], 'date')) . '</td>
                <td class="small" style="max-width:360px">' . h((string) $line['description']) . '</td>
                <td class="text-end text-nowrap fw-semibold ' . ($in ? 'fg-success' : 'fg-danger') . '" data-sort="' . (int) $line['amount'] . '">' . ($in ? '+' : '−') . $money(abs((int) $line['amount'])) . '</td>
                <td><span class="badge theme-' . h($status[1]) . '">' . h($status[0]) . '</span></td>
                <td>' . $action . '</td>
            </tr>';
    }

    if ($output_rows === '') {
        $output_rows = pg_table_empty_row(5, lang('The statement has no new lines.'));
    }

    $output_body = $output_bank_quick . '
            <div class="card my-7">
                <div class="card-body p-0 table-responsive">
                    <table class="table table-hover align-middle mb-0" data-pg-sort>
                        <thead><tr><th>' . lang('Date') . '</th><th>' . lang('Description') . '</th><th class="text-end">' . lang('Amount') . '</th><th>' . lang('Status') . '</th><th data-pg-sort="none"></th></tr></thead>
                        <tbody>' . $output_rows . '</tbody>
                    </table>
                </div>
                <div class="form-text px-5 pb-5">' . lang('Matched: the books already have the movement (same amount and way, within three days). A suggestion comes from a tax number or an account name in the line, or from the one open invoice of that amount; it is written only when you record it.') . '</div>
            </div>';

    $output_status_counts = '';
    foreach ($statuses as $key => $status) {
        $output_status_counts .= $status_line('<span class="badge theme-' . h($status[1]) . '">' . h($status[0]) . '</span>', (string) $status_counts[$key]);
    }

    $output_status = '
                <div class="card my-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Summary') . '</h2>
                    <div class="card-body pt-0">
                        ' . $status_line(lang('Lines'), (string) count($lines)) . '
                        ' . $output_status_counts . '
                        ' . $status_line(lang('Money in'), '<span class="fg-success fw-semibold text-nowrap">+' . $money($money_in) . '</span>') . '
                        ' . $status_line(lang('Money out'), '<span class="fg-danger fw-semibold text-nowrap">−' . $money($money_out) . '</span>') . '
                    </div>
                </div>';

    if (count($pairs) > 0) {
        $output_toolbar_match = $post_form('<input type="hidden" name="erp_action" value="match" />', '<i class="bi bi-check2-all me-1" aria-hidden="true"></i>' . h(lang(array('string' => 'Match {var:1} line(s) to the books', 'vars' => count($pairs)))), 'btn-outline theme-success', ' data-erp-send-once') . ' ';
    }

    if ($suggested > 0 && !$readonly) {
        $output_toolbar_primary = $post_form('<input type="hidden" name="erp_action" value="record_suggested" />', '<i class="bi bi-check2-all me-1" aria-hidden="true"></i>' . h(lang(array('string' => 'Record the {var:1} suggested line(s)', 'vars' => $suggested))), 'btn-solid theme-success', ' data-erp-send-once');
    }
}

if (!$readonly) {
    $output_toolbar = pg_screen_toolbar(array(
        'primary' => $output_toolbar_primary,
        'secondary' => $output_toolbar_match . '<form method="post" action="erp_bank_statement.php" class="d-inline-flex">' . get_token_field()
            . '<input type="hidden" name="id" value="' . $statement_id . '" /><input type="hidden" name="erp_action" value="delete" />'
            . '<button type="submit" class="btn btn-sm btn-text theme-danger" data-confirm-content="' . h(lang('Delete this statement and its lines still to do or set aside? A statement with a recorded or matched line cannot be deleted.')) . '"><i class="bi bi-trash me-1" aria-hidden="true"></i>' . h(lang('Delete statement')) . '</button></form>',
    ));
}

echo
pg_page_shell([
    'title' => lang('Bank statement'),
    'extra classes' => 'erp erp_cash pg-measure-edit',
    'icon' => 'erp',
    'heading' => h(lang(array('string' => 'Statement of {var:1}', 'vars' => (string) $statement['till_name']))),
    'heading_description' => (string) $statement['file_name'] . ' · ' . prepare_form_data_for_output(date('Y-m-d H:i:s', (int) $statement['created_at']), 'date and time', false),
    'cancel' => array('enable' => 'true', 'url' => 'erp_bank_statements.php'),
    'breadcrumb' => array(
        array('label' => lang('Bank statements'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_bank_statements.php'),
        array('label' => (string) $statement['till_name']),
    ),
]) . '
<main id="content" class="container-fluid">
    ' . $output_toolbar . '
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '
        </div>

        <!--
            The work column: the first lines of the file and the column choice, or
            the lines to match and record. No sticky save bar: each step has
            its own button inside its form (Take the lines in, Record on a
            line), and Record the suggested lines sits in the toolbar.
        -->
        <div class="col-12 lg:col-8 2xl:col-9 order-1">
            ' . $output_body . '
        </div>

        <!--
            What is read: the statement and its counts. Sticky under the fixed
            header, and after the work column in source order so a phone shows
            the work first.
        -->
        <div class="col-12 lg:col-4 2xl:col-3 order-2">
            <div class="position-sticky" style="top:3.3rem;">' . $output_status . '
            </div>
        </div>
    </div>
</main>
<script>
(function () {
    // Take the lines in and Record the suggested lines are sent once: either
    // can take longer than the 3 seconds the window guard covers, and a
    // second press then showed a false error or a second notice and log
    // entry. The button is never disabled; a submit a handler cancelled does
    // not count.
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

    // The preview follows the column choices: the server reads the kept
    // lines again with them, so there is one reader. An answer that comes
    // after a newer question is dropped. A choice changed by hand is no
    // longer marked as guessed.
    var box = document.querySelector("[data-erp-bank-preview-box]");
    if (!box || !window.fetch || !window.FormData) { return; }
    var form = box.closest("form");
    var asked = 0;
    var sides = form.querySelector("[data-erp-bank-sides-box]");
    // What a plus means is no question beside a direction, letters or a
    // column pair.
    function follow() {
        form.querySelector("[data-erp-bank-sign]").hidden = Number(form.elements.col_amount.value) < 0 || Number(form.elements.col_direction.value) >= 0 || !!sides.querySelector("[data-erp-bank-letters]");
    }
    // The heading row is no line.
    function count() {
        var lines = document.querySelector("[data-erp-bank-lines]");
        lines.textContent = Number(lines.getAttribute("data-erp-bank-lines")) - (form.elements.header.checked ? 1 : 0);
    }
    form.addEventListener("change", function (event) {
        var mark = form.querySelector("[data-erp-bank-guessed=\"" + event.target.name + "\"]");
        if (mark) { mark.remove(); }
        // A plus chosen by hand stands without a balance.
        if (event.target.name === "amount_sign" && form.elements.sign_mark) { form.elements.sign_mark.remove(); }
        count();
        // The server is told which directions are still the guess.
        var marks = sides.querySelector("[name=side_marks]");
        if (marks) {
            marks.value = Array.prototype.map.call(sides.querySelectorAll("[data-erp-bank-guessed]"), function (left) { return left.getAttribute("data-erp-bank-guessed"); }).join(",");
        }
        follow();
        var turn = ++asked;
        var data = new FormData(form);
        data.set("erp_action", "preview");
        fetch(form.getAttribute("action"), {method: "POST", body: data, credentials: "same-origin"}).then(function (answer) {
            return answer.ok ? answer.text() : "";
        }).catch(function () { return ""; }).then(function (html) {
            if (turn !== asked) { return; }
            var page = new DOMParser().parseFromString(html, "text/html");
            var preview = page.querySelector("[data-erp-bank-answer] > [data-erp-bank-preview]");
            var asks = page.querySelector("[data-erp-bank-answer] > [data-erp-bank-sides]");
            if (preview && asks) {
                box.replaceChildren(preview);
                // The box being answered keeps the focus.
                var at = sides.contains(document.activeElement) ? document.activeElement.id : "";
                sides.replaceChildren(asks);
                sides.hidden = asks.hidden;
                follow();
                // Only the balance said what a plus means, and it is gone.
                var plus = form.elements.amount_sign;
                if (preview.hasAttribute("data-erp-bank-ask-sign")) {
                    if (!plus.querySelector("option[value=\"\"]")) { plus.insertBefore(new Option("' . escape_javascript(lang('Choose')) . '", ""), plus.firstChild); }
                    plus.value = "";
                    if (form.elements.sign_mark) { form.elements.sign_mark.remove(); }
                    mark = form.querySelector("[data-erp-bank-guessed=amount_sign]");
                    if (mark) { mark.remove(); }
                }
                var again = at ? document.getElementById(at) : null;
                if (again) { again.focus(); }
            } else {
                box.textContent = "' . escape_javascript(lang('The preview could not be read. Reload the page.')) . '";
            }
        });
    });
})();
</script>
' . pg_fields_script() .
output_footer();

$liveform->remove_form();
