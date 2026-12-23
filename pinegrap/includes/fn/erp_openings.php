<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a store brings into Accounting on the day it starts: the opening
 * balances of the accounts that have none (Accounts, Opening balances:
 * erp_accounts.php?view=openings).
 *
 * Add Account books one opening balance with the card. The accounts opened
 * from contacts, by the CSV import or by an order's invoice have none, and
 * this screen is where they get it.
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

/**
 * How many rows one page of an opening form shows; the search finds the rest.
 *
 * @return int
 */
function erp_openings_limit()
{
    return 100;
}

/**
 * The FROM and WHERE of the active accounts that have no opening entry.
 *
 * @param string $search      Part of the name or the tax number
 * @param int    $account_id  One account only, 0 for all
 * @return string
 */
function erp_openings_accounts_sql($search = '', $account_id = 0)
{
    $like = escape(escape_like((string) $search));

    return "FROM erp_accounts a
        WHERE a.status = 'active'
          AND NOT EXISTS (SELECT 1 FROM erp_account_transactions t WHERE t.account_id = a.id AND t.kind = 'opening')"
        . (((int) $account_id > 0) ? " AND a.id = '" . (int) $account_id . "'" : '')
        . (((string) $search !== '') ? " AND (a.title LIKE '%" . $like . "%' OR a.tax_number LIKE '%" . $like . "%')" : '');
}

/**
 * How many active accounts have no opening entry.
 *
 * @param string $search
 * @param int    $account_id
 * @return int
 */
function erp_openings_missing_count($search = '', $account_id = 0)
{
    return (int) db_value("SELECT COUNT(*) " . erp_openings_accounts_sql($search, $account_id));
}

/**
 * The day the form starts on: the day the last opening was booked, so the
 * second batch carries the date of the first, else today. A day the period
 * lock holds moves to the first open one. Pure.
 *
 * @param string $last   Y-m-d of the newest opening entry, or ''
 * @param string $lock   erp_lock_date()
 * @param string $today  Y-m-d
 * @return string  Y-m-d
 */
function erp_openings_start_date($last, $lock, $today)
{
    $date = ((string) $last !== '') ? (string) $last : (string) $today;

    if (((string) $lock !== '') && ($date <= (string) $lock)) {
        $next = date_create((string) $lock);
        $date = ($next === false) ? (string) $today : $next->modify('+1 day')->format('Y-m-d');
    }

    return $date;
}

/**
 * What the typed rows book, and what is wrong with them. A row without a
 * figure books nothing. Pure with $rate_for.
 *
 * @param mixed    $posted    account id => array(side: debit|credit, amount, rate)
 * @param array    $accounts  account id => row (id, title, currency): the ones without an opening
 * @param string   $date      Y-m-d
 * @param string   $base      The base currency
 * @param callable $rate_for  function ($currency, $date): erp_fx_rate_for()'s answer
 * @return array  ['entries' => erp_account_open() data, 'errors' => account id => array(field, message)]
 */
function erp_openings_read($posted, array $accounts, $date, $base, $rate_for)
{
    $entries = array();
    $errors = array();

    foreach (is_array($posted) ? $posted : array() as $account_id => $row) {
        $account_id = (int) $account_id;
        $text = function ($key) use ($row) {
            return (is_array($row) && is_scalar($row[$key] ?? null)) ? trim((string) $row[$key]) : '';
        };
        $amount_text = $text('amount');

        if ($amount_text === '') {
            continue;
        }

        if (!erp_amount_text_valid($amount_text) || (erp_kurus($amount_text) < 0)) {
            $errors[$account_id] = array('field' => 'amount', 'message' => lang('Please enter a valid amount.'));
            continue;
        }

        $amount = erp_kurus($amount_text);

        if ($amount === 0) {
            continue;
        }

        if (!isset($accounts[$account_id])) {
            $errors[$account_id] = array('field' => 'account', 'message' => '');
            continue;
        }

        $currency = (string) $accounts[$account_id]['currency'];
        $rate = array('rate' => 1.0, 'rate_date' => $date, 'source' => 'base');

        if (($currency !== '') && ($currency !== $base)) {
            $rate = erp_openings_rate($text('rate'), $rate_for($currency, $date), $currency, $date);

            if ($rate['error'] !== '') {
                $errors[$account_id] = array('field' => 'rate', 'message' => $rate['error']);
                continue;
            }
        }

        if (($refusal = erp_account_opening_refusal($amount, (float) $rate['rate'])) !== '') {
            $errors[$account_id] = array('field' => 'amount', 'message' => $refusal);
            continue;
        }

        $entries[] = array(
            'account_id' => $account_id,
            'amount' => ($text('side') === 'credit') ? -$amount : $amount,
            'doc_date' => $date,
            'currency' => ($currency !== '') ? $currency : $base,
            'exchange_rate' => $rate['rate'],
            'exchange_rate_date' => $rate['rate_date'],
            'exchange_rate_source' => $rate['source'],
        );
    }

    return array('entries' => $entries, 'errors' => $errors);
}

/**
 * The rate of a foreign-currency opening: the typed one, else the recorded
 * rate of the day; with neither, why it cannot be booked.
 *
 * @param string      $typed     The rate box
 * @param array|false $recorded  erp_fx_rate_for() of the currency and day
 * @param string      $currency
 * @param string      $date      Y-m-d
 * @return array ['rate', 'rate_date', 'source', 'error']
 */
function erp_openings_rate($typed, $recorded, $currency, $date)
{
    $typed = trim((string) $typed);

    if (($typed !== '') && !erp_fx_rate_typed_ok($typed)) {
        return array('rate' => 0.0, 'rate_date' => $date, 'source' => '', 'error' => lang('Enter the exchange rate as a number.'));
    }

    $rate = erp_fx_rate_pick(erp_fx_rate_in($typed), $recorded, $date);

    return array('rate' => $rate['rate'], 'rate_date' => $rate['rate_date'], 'source' => $rate['source'],
        'error' => $rate['missing'] ? lang(array(
            'string' => 'No exchange rate is recorded for {var:1} on {var:2}. Run Update Exchange Rates or enter the rate.',
            'vars' => array($currency, prepare_form_data_for_output($date, 'date')),
        )) : '');
}

/**
 * Book the openings, all of them or none.
 *
 * The accounts are locked first: two people saving the same page would each
 * find no opening entry and book it twice.
 *
 * @param array $entries  erp_openings_read()'s
 * @param int   $user_id
 * @return string  '' when booked, otherwise the reason
 */
function erp_openings_book(array $entries, $user_id)
{
    if (!erp_tx_begin()) {
        return erp_tx_error();
    }

    $ids = array_map('intval', array_column($entries, 'account_id'));
    sort($ids);

    if (erp_query("SELECT id FROM erp_accounts WHERE id IN (" . implode(',', $ids) . ") ORDER BY id FOR UPDATE") === false) {
        $error = erp_db_error();
        erp_tx_rollback();

        return $error;
    }

    foreach ($entries as $entry) {
        $opened = erp_account_open($entry + array('created_by' => (int) $user_id));

        if (!$opened['success']) {
            erp_tx_rollback();

            return (string) $opened['error'];
        }
    }

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();

        return $error;
    }

    return '';
}

/**
 * One side card of an opening screen: a title and short lines.
 *
 * @param string $title
 * @param array  $lines  Plain text
 * @return string  HTML
 */
function erp_openings_side_card($title, array $lines)
{
    $items = '';

    foreach ($lines as $line) {
        $items .= '<li class="mb-3">' . h($line) . '</li>';
    }

    return '
        <div class="col-12 lg:col-4 2xl:col-3 order-2">
            <div class="position-sticky my-7" style="top:3.3rem;">
                <div class="card pg-card">
                    <h2 class="card-header bg-reset border-0 pg-title-status">' . h($title) . '</h2>
                    <div class="card-body"><ul class="pg-text-2 ps-5 mb-0">' . $items . '</ul></div>
                </div>
            </div>
        </div>';
}

/**
 * The search box of an opening screen.
 *
 * @param string $action       The screen's file
 * @param string $view         Its view
 * @param string $search
 * @param string $placeholder
 * @return string  HTML
 */
function erp_openings_search($action, $view, $search, $placeholder)
{
    return '
            <nav id="button_bar" class="pg-toolbar navigation" aria-label="' . lang('Button Bar') . '">
                <div class="pg-toolbar-grow"></div>
                <form method="get" action="' . h($action) . '" class="pg-toolbar-search disable_shortcut" role="search">
                    <input type="hidden" name="view" value="' . h($view) . '" />
                    <label class="form-control form-control-sm form-adorn rounded-pill">
                        <span class="form-adorn-text" aria-hidden="true"><i class="bi bi-search"></i></span>
                        <input type="search" class="form-ghost" name="search" value="' . h($search) . '" placeholder="' . h($placeholder) . '" aria-label="' . h(lang('Search')) . '" autocomplete="off" />
                    </label>
                </form>
            </nav>';
}

/**
 * The card an opening form's rows stand in, with its Save.
 *
 * @param string $head     HTML above the rows
 * @param string $rows     The rows' HTML, '' when there are none
 * @param string $empty    What an empty list says
 * @param int    $shown    Rows on the page
 * @param int    $total    Rows in all
 * @return string  HTML
 */
function erp_openings_card($head, $rows, $empty, $shown, $total)
{
    if ($rows === '') {
        return '<div class="card pg-card my-7"><p class="text-center fg-secondary p-7 mb-0">' . h($empty) . '</p></div>';
    }

    return '
                <div class="card pg-card my-7">
                    ' . $head . '
                    <ul class="list-group list-group-flush border-top">' . $rows . '</ul>
                    ' . (($total > $shown) ? '<p class="form-text px-5 pt-3 mb-0">' . h(lang(array('string' => '{var:1} of {var:2} are shown. The next ones come when these are saved; search to find one.', 'vars' => array($shown, $total)))) . '</p>' : '') . '
                    <div class="card-body text-end">
                        <button type="submit" class="pg-button pg-button-fill"><i class="bi bi-check-circle" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Save') . '</span></button>
                    </div>
                </div>';
}

/**
 * The attributes of a box and its error line.
 *
 * @param string $id     The box's id
 * @param string $error  '' when the box is right
 * @return array ['class', 'attributes', 'line']
 */
function erp_openings_box_error($id, $error)
{
    if ((string) $error === '') {
        return array('class' => '', 'attributes' => '', 'line' => '');
    }

    return array(
        'class' => ' is-invalid',
        'attributes' => ' aria-invalid="true" aria-describedby="' . h($id) . '_error"',
        'line' => '<div class="col-12 fg-danger pg-text-2" id="' . h($id) . '_error">' . h($error) . '</div>',
    );
}

/**
 * One account's row: its name, who owes, the amount and, for an account kept
 * in another currency, the rate.
 *
 * @param array  $account  erp_accounts row
 * @param mixed  $typed    What was posted for it
 * @param array  $error    erp_openings_read()'s error of the row, or empty
 * @param string $base
 * @param string $hint     The recorded rate, for the empty rate box
 * @return string  HTML
 */
function erp_openings_row($account, $typed, $error, $base, $hint)
{
    $id = (int) $account['id'];
    $typed = is_array($typed) ? array_filter($typed, 'is_scalar') : array();
    $side = (string) ($typed['side'] ?? (((string) $account['kind'] === 'supplier') ? 'credit' : 'debit'));
    $currency = (string) $account['currency'];
    $foreign = ($currency !== '') && ($currency !== $base);
    $title = (string) $account['title'];
    $box = 'opening_' . $id;
    $field = (string) ($error['field'] ?? '');
    $wrong = erp_openings_box_error($box, (string) ($error['message'] ?? ''));
    $mark = function ($name) use ($field, $wrong) {
        return ($field === $name) ? $wrong : array('class' => '', 'attributes' => '');
    };
    $amount = $mark('amount');
    $rate = $mark('rate');

    return '
                        <li class="list-group-item px-5">
                            <div class="row g-3 align-items-center">
                                <div class="col-12 md:col text-break"><a class="pg-link-body-emphasis" href="edit_erp_account.php?id=' . $id . '">' . h($title) . '</a>'
        . ((trim((string) $account['tax_number']) !== '') ? '<div class="pg-text-meta">' . h($account['tax_number']) . '</div>' : '') . '</div>
                                <div class="col-5 md:col-3">
                                    <select class="form-control" name="openings[' . $id . '][side]" aria-label="' . h(lang(array('string' => 'Who owes: {var:1}', 'vars' => $title))) . '">
                                        <option value="debit"' . (($side !== 'credit') ? ' selected' : '') . '>' . lang('owes you') . '</option>
                                        <option value="credit"' . (($side === 'credit') ? ' selected' : '') . '>' . lang('you owe') . '</option>
                                    </select>
                                </div>
                                <div class="col-7 md:col-3">
                                    <label class="form-control form-adorn form-adorn-end' . $amount['class'] . '">
                                        <span class="form-adorn-text" aria-hidden="true">' . h(($currency !== '') ? $currency : $base) . '</span>
                                        <input type="text" class="form-ghost text-end" name="openings[' . $id . '][amount]" value="' . h($typed['amount'] ?? '') . '" maxlength="' . erp_account_amount_box_width() . '" inputmode="decimal" autocomplete="off" aria-label="' . h(lang(array('string' => 'Amount: {var:1}', 'vars' => $title))) . '"' . $amount['attributes'] . ' />
                                    </label>
                                </div>' . ($foreign ? '
                                <div class="col-7 offset-5 md:col-3 md:offset-9">
                                    <label class="form-control form-adorn' . $rate['class'] . '">
                                        <span class="form-adorn-text" aria-hidden="true">' . lang('Rate') . '</span>
                                        <input type="text" class="form-ghost text-end" name="openings[' . $id . '][rate]" value="' . h($typed['rate'] ?? '') . '" maxlength="20" inputmode="decimal" autocomplete="off" placeholder="' . h($hint) . '" aria-label="' . h(lang(array('string' => 'Exchange rate: {var:1}', 'vars' => $title))) . '"' . $rate['attributes'] . ' />
                                    </label>
                                </div>' : '') . '
                                ' . $wrong['line'] . '
                            </div>
                        </li>';
}

/**
 * The Opening balances screen: reads the form when it was sent and prints
 * the page. The caller has checked the write right.
 *
 * @param array $user
 * @return void
 */
function erp_openings_screen($user)
{
    $liveform = new liveform('erp_openings');
    $base = erp_base_currency();
    $source = $_POST ?: $_GET;
    $search = mb_substr(trim(is_string($source['search'] ?? null) ? $source['search'] : ''), 0, 100);
    $account_id = is_scalar($source['account_id'] ?? null) ? max(0, (int) $source['account_id']) : 0;
    $self = 'erp_accounts.php?' . http_build_query(array_filter(array('view' => 'openings', 'search' => $search, 'account_id' => $account_id)));
    $date = erp_openings_start_date((string) db_value("SELECT MAX(doc_date) FROM erp_account_transactions WHERE kind = 'opening'"), erp_lock_date(), date('Y-m-d'));
    $date_text = prepare_form_data_for_output($date, 'date');
    $posted = array();
    $errors = array();

    if ($_POST) {
        validate_token_field();

        $posted = is_array($_POST['openings'] ?? null) ? $_POST['openings'] : array();
        $date_text = is_scalar($_POST['opening_date'] ?? null) ? trim((string) $_POST['opening_date']) : '';
        $date_error = '';

        if (($date_text === '') || !validate_date($date_text)) {
            $date_error = lang('Please enter a valid date.');
        } else {
            $date = prepare_form_data_for_input($date_text, 'date');
            $date_error = erp_lock_refusal($date);
        }

        if ($date_error !== '') {
            $liveform->mark_error('opening_date', h($date_error));
        } else {
            $ids = array_filter(array_map('intval', array_keys($posted)));
            $accounts = array();

            foreach (empty($ids) ? array() : (array) db_items("SELECT a.id, a.title, a.currency " . erp_openings_accounts_sql() . " AND a.id IN (" . implode(',', $ids) . ")") as $row) {
                $accounts[(int) $row['id']] = $row;
            }

            $read = erp_openings_read($posted, $accounts, $date, $base, 'erp_fx_rate_for');
            $errors = $read['errors'];

            if (!empty($errors)) {
                $liveform->mark_error('_error', lang(array('string' => 'Nothing was saved: {var:1} row(s) need a correction.', 'vars' => count($errors)))
                    . (in_array('account', array_column($errors, 'field'), true) ? ' ' . lang('An account among them was given its opening balance meanwhile, so it is no longer listed.') : ''));
            } elseif (empty($read['entries'])) {
                $liveform->mark_error('_error', lang('Enter an amount for at least one account.'));
            } elseif (($refusal = erp_openings_book($read['entries'], (int) $user['id'])) !== '') {
                $liveform->mark_error('_error', h($refusal));
            } else {
                $count = count($read['entries']);
                log_activity(lang(array('string' => 'erp opening balances were entered for {var:1} account(s), dated {var:2}', 'vars' => array($count, $date))), $_SESSION['sessionusername']);
                $liveform->add_notice(lang(array('string' => 'Opening balances entered for {var:1} account(s).', 'vars' => $count)));
                go(PATH . SOFTWARE_DIRECTORY . '/' . (($account_id > 0) ? 'erp_accounts.php?view=openings' : $self));
            }
        }
    }

    $total = erp_openings_missing_count($search, $account_id);
    $accounts = (array) db_items("SELECT a.id, a.title, a.kind, a.tax_number, a.currency " . erp_openings_accounts_sql($search, $account_id) . "
        ORDER BY a.title ASC, a.id ASC LIMIT " . erp_openings_limit());
    $rows = '';

    foreach ($accounts as $account) {
        $id = (int) $account['id'];
        $hint = '';

        if (((string) $account['currency'] !== '') && ((string) $account['currency'] !== $base)) {
            $known = erp_fx_rate_for((string) $account['currency'], $date);
            $hint = is_array($known) ? erp_fx_rate_out($known['rate']) : lang('no rate recorded');
        }

        $rows .= erp_openings_row($account, $posted[$id] ?? array(), $errors[$id] ?? array(), $base, $hint);
    }

    $date_wrong = $liveform->check_field_error('opening_date');
    $head = '
                    <div class="card-body">
                        <label class="form-label" for="opening_date">' . lang('Date') . '</label>
                        <input type="text" class="form-control' . ($date_wrong ? ' is-invalid' : '') . '" style="max-width:12rem" id="opening_date" name="opening_date" data-pg-date value="' . h($date_text) . '" maxlength="10" autocomplete="off"' . ($date_wrong ? ' aria-invalid="true"' : '') . ' />
                        <div class="form-text">' . lang('The last day before you started here. Leave an account empty when nothing was owed.') . '</div>
                    </div>';

    echo pg_page_shell(array(
        'title' => lang('Opening balances'),
        'extra classes' => 'erp erp_accounts pg-measure-list',
        'icon' => 'erp',
        'heading' => lang('Opening balances'),
        'heading_description' => lang('What each account owed you, or you owed it, on the day you started keeping your books here.'),
        'cancel' => array('enable' => 'true', 'url' => 'erp_accounts.php'),
        'breadcrumb' => array(
            array('label' => lang('Accounts'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_accounts.php'),
            array('label' => lang('Opening balances')),
        ),
    )) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '
        </div>
        <div class="col-12 lg:col-8 2xl:col-9 order-1">
            ' . erp_openings_search('erp_accounts.php', 'openings', $search, lang('Name or tax number')) . '
            <form method="post" action="erp_accounts.php?view=openings">
                ' . get_token_field() . '
                <input type="hidden" name="search" value="' . h($search) . '" />
                <input type="hidden" name="account_id" value="' . $account_id . '" />
                ' . erp_openings_card($head, $rows, (($search !== '') || ($account_id > 0)) ? lang('No account without an opening balance matches.') : lang('Every active account has an opening balance.'), count($accounts), $total) . '
            </form>
        </div>
        ' . erp_openings_side_card(lang('So that nothing counts twice'), array(
            lang('A sale you will still invoice here from its order stays out of the figure: the invoice adds it.'),
            lang('A cheque you still hold stays in what the customer owes: entering it under Cheques takes it off.'),
            lang('A saved figure stays in the account\'s statement and cannot be entered a second time.'),
        )) . '
    </div>
</main>' . get_date_picker_format() . pg_fields_script() . output_footer();

    $liveform->remove_form();
}
