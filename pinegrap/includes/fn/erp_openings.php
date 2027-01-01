<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a store brings into Accounting on the day it starts: the opening
 * balances of the accounts that have none (Accounts, Opening balances:
 * erp_accounts.php?view=openings) and the cost of the stock on hand (Stock
 * and cost, Opening costs: erp_stock.php?view=costs).
 *
 * Add Account books one opening balance with the card. The accounts opened
 * from contacts, by the CSV import or by an order's invoice have none, and
 * this screen is where they get it. One typed wrong is corrected in
 * includes/fn/erp_opening_change.php.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines.php');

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

        $currency = (string) ($accounts[$account_id]['currency'] ?? '');
        $currency = ($currency !== '') ? $currency : $base;

        if (!erp_amount_text_valid($amount_text) || (erp_kurus($amount_text, $currency) < 0)) {
            $errors[$account_id] = array('field' => 'amount', 'message' => lang('Please enter a valid amount.'));
            continue;
        }

        $amount = erp_kurus($amount_text, $currency);

        if ($amount === 0) {
            continue;
        }

        if (!isset($accounts[$account_id])) {
            $errors[$account_id] = array('field' => 'account', 'message' => '');
            continue;
        }

        $refusal = pg_money_fraction_refusal(lang('Amount'), $amount, $currency, null, $amount_text);

        if ($refusal !== '') {
            $errors[$account_id] = array('field' => 'amount', 'message' => $refusal);
            continue;
        }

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
 * @param array  $more         Further hidden fields: name => value
 * @return string  HTML
 */
function erp_openings_search($action, $view, $search, $placeholder, array $more = array())
{
    $hidden = '';

    foreach ($more as $name => $value) {
        $hidden .= '
                    <input type="hidden" name="' . h($name) . '" value="' . h($value) . '" />';
    }

    return '
            <nav id="button_bar" class="pg-toolbar navigation" aria-label="' . lang('Button Bar') . '">
                <div class="pg-toolbar-grow"></div>
                <form method="get" action="' . h($action) . '" class="pg-toolbar-search disable_shortcut" role="search">
                    <input type="hidden" name="view" value="' . h($view) . '" />' . $hidden . '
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
 * @param string $label    The name with what tells it from another account of
 *                         the same name (erp_account_labels()), '' for the name
 * @return string  HTML
 */
function erp_openings_row($account, $typed, $error, $base, $hint, $label = '')
{
    $id = (int) $account['id'];
    $typed = is_array($typed) ? array_filter($typed, 'is_scalar') : array();
    $side = (string) ($typed['side'] ?? (((string) $account['kind'] === 'supplier') ? 'credit' : 'debit'));
    $currency = (string) $account['currency'];
    $foreign = ($currency !== '') && ($currency !== $base);
    $title = ((string) $label !== '') ? (string) $label : (string) $account['title'];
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
        . ((trim((string) $account['tax_number']) !== '') ? '<div class="pg-text-meta">' . h($account['tax_number']) . '</div>' : '')
        . (erp_opening_lines_ready() ? '<div class="pg-text-meta"><a href="erp_accounts.php?view=openings&amp;lines_of=' . $id . '" aria-label="' . h(lang(array('string' => 'In lines: {var:1}', 'vars' => $title))) . '">' . lang('In lines') . '</a></div>' : '') . '</div>
                                <div class="col-12 sm:col-5 md:col-3">
                                    <select class="form-control" name="openings[' . $id . '][side]" aria-label="' . h(lang(array('string' => 'Who owes: {var:1}', 'vars' => $title))) . '">
                                        <option value="debit"' . (($side !== 'credit') ? ' selected' : '') . '>' . lang('owes you') . '</option>
                                        <option value="credit"' . (($side === 'credit') ? ' selected' : '') . '>' . lang('you owe') . '</option>
                                    </select>
                                </div>
                                <div class="col-12 sm:col-7 md:col-3">
                                    <label class="form-control form-adorn form-adorn-end' . $amount['class'] . '">
                                        <span class="form-adorn-text" aria-hidden="true">' . h(($currency !== '') ? $currency : $base) . '</span>
                                        <input type="text" class="form-ghost text-end" name="openings[' . $id . '][amount]" value="' . h($typed['amount'] ?? '') . '" maxlength="' . erp_account_amount_box_width() . '" inputmode="decimal" autocomplete="off" aria-label="' . h(lang(array('string' => 'Amount: {var:1}', 'vars' => $title))) . '"' . $amount['attributes'] . ' />
                                    </label>
                                </div>' . ($foreign ? '
                                <div class="col-12 sm:col-7 sm:offset-5 md:col-3 md:offset-9">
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
 * Print an opening screen: its heading, search, form and side card.
 *
 * @param liveform $liveform
 * @param array    $page  title, description, class, file, view, parent, search
 *                        (null draws none), placeholder, hidden (name =>
 *                        value), card, side; tabs, search_hidden, scripts, action
 *                        (the form's own address) and after (a card with
 *                        forms of its own, under this one) where a screen
 *                        has them
 * @return void
 */
function erp_openings_page($liveform, array $page)
{
    $hidden = '';

    foreach ($page['hidden'] as $name => $value) {
        $hidden .= '<input type="hidden" name="' . h($name) . '" value="' . h($value) . '" />';
    }

    echo pg_page_shell(array(
        'title' => $page['title'],
        'extra classes' => 'erp ' . $page['class'] . ' pg-measure-list',
        'icon' => 'erp',
        'heading' => $page['title'],
        'heading_description' => $page['description'],
        'cancel' => array('enable' => 'true', 'url' => $page['file']),
        'breadcrumb' => array(
            array('label' => $page['parent'], 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . $page['file']),
            array('label' => $page['title']),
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
            ' . ($page['tabs'] ?? '') . (isset($page['search']) ? erp_openings_search($page['file'], $page['view'], $page['search'], $page['placeholder'], $page['search_hidden'] ?? array()) : '') . '
            ' . ($page['before'] ?? '') . '
            <form method="post" action="' . h($page['action'] ?? ($page['file'] . '?view=' . $page['view'])) . '">
                ' . get_token_field() . $hidden . '
                ' . $page['card'] . '
            </form>' . ($page['after'] ?? '') . '
        </div>
        ' . $page['side'] . '
    </div>
</main>' . get_date_picker_format() . pg_fields_script() . ($page['scripts'] ?? '') . output_footer();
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
    $labels = erp_account_labels(array_column($accounts, 'id'));

    foreach ($accounts as $account) {
        $id = (int) $account['id'];
        $hint = '';

        if (((string) $account['currency'] !== '') && ((string) $account['currency'] !== $base)) {
            $known = erp_fx_rate_for((string) $account['currency'], $date);
            $hint = is_array($known) ? erp_fx_rate_text($known['rate']) : lang('no rate recorded');
        }

        $rows .= erp_openings_row($account, $posted[$id] ?? array(), $errors[$id] ?? array(), $base, $hint, (string) ($labels[$id] ?? ''));
    }

    $date_wrong = $liveform->check_field_error('opening_date');
    $head = '
                    <div class="card-body">
                        <label class="form-label" for="opening_date">' . lang('Date') . '</label>
                        <input type="text" class="form-control' . ($date_wrong ? ' is-invalid' : '') . '" style="max-width:12rem" id="opening_date" name="opening_date" data-pg-date value="' . h($date_text) . '" maxlength="10" autocomplete="off"' . ($date_wrong ? ' aria-invalid="true"' : '') . ' />
                        <div class="form-text">' . lang('The last day before you started here. Leave an account empty when nothing was owed.') . '</div>
                    </div>';

    erp_openings_page($liveform, array(
        'title' => lang('Opening balances'),
        'description' => lang('What each account owed you, or you owed it, on the day you started keeping your books here.'),
        'class' => 'erp_accounts',
        'file' => 'erp_accounts.php',
        'view' => 'openings',
        'parent' => lang('Accounts'),
        'search' => $search,
        'placeholder' => lang('Name or tax number'),
        'hidden' => array('search' => $search, 'account_id' => $account_id),
        'tabs' => erp_opening_change_tabs(false),
        'card' => erp_openings_card($head, $rows, (($search !== '') || ($account_id > 0)) ? lang('No account without an opening balance matches.') : lang('Every active account has an opening balance.'), count($accounts), $total),
        'side' => erp_openings_side_card(lang('So that nothing counts twice'), array(
            lang('A sale you will still invoice here from its order stays out of the figure: the invoice adds it.'),
            lang('A cheque you still hold stays in what the customer owes: entering it under Cheques takes it off.'),
            lang('A saved figure is entered once. One typed wrong is corrected under Entered, until money covers it.'),
            erp_opening_not_aged_text(),
        )),
    ));

    $liveform->remove_form();
}

/**
 * Whether a product has goods from a make that was not undone: its average
 * holds their cost, though a make sets no last_move_id.
 *
 * @param string $product_id  SQL: the column or the number of the product
 * @return string  SQL condition
 */
function erp_openings_made_sql($product_id)
{
    return "EXISTS (SELECT 1 FROM erp_stock_moves made
        WHERE made.product_id = " . $product_id . " AND made.kind = 'make_in'
          AND NOT EXISTS (SELECT 1 FROM erp_stock_moves undoing WHERE undoing.reverses_id = made.id))";
}

/**
 * The FROM and WHERE of the products whose stock has no purchase behind it:
 * they track stock, wait in no Recycle Bin, no purchase invoice has set
 * their last cost and no make brought them in. A bundle's cost is its parts', so it is not asked for one:
 * its row stays only while a cost typed before can be taken away.
 *
 * @param string $search  Part of the name or of a code (pg_product_search_sql())
 * @return string
 */
function erp_openings_costs_sql($search = '')
{
    return "FROM products p
        LEFT JOIN erp_product_costs c ON c.product_id = p.id
        WHERE p.inventory = '1' AND COALESCE(c.last_move_id, 0) = 0 AND NOT " . erp_openings_made_sql('p.id') . pg_catalog_bin_live_sql('p')
        . (pg_bundles_ready() ? ' AND (p.bundle = 0 OR COALESCE(' . pg_stock_cost_sql('avg_cost', 'c') . ', 0) > 0)' : '')
        . (((string) $search !== '') ? ' AND ' . pg_product_search_sql($search, 'p') : '');
}

/**
 * What the typed costs change, and what is wrong with them. A cost has as many
 * decimals as a unit price (ERP_PRICE_DECIMALS), two until the site's update
 * has added the column for more. A box left as it was drawn changes nothing.
 *
 * @param mixed $posted    product id => the typed unit cost
 * @param array $products  product id => row (the columns of avg_cost), the ones no purchase has costed
 * @return array  ['costs' => product id => exact price ('0' takes the cost away), 'errors' => product id => message]
 */
function erp_openings_costs_read($posted, array $products)
{
    $costs = array();
    $errors = array();

    foreach (is_array($posted) ? $posted : array() as $product_id => $typed) {
        $product_id = (int) $product_id;

        if (!isset($products[$product_id]) || !is_scalar($typed)) {
            continue;
        }

        $typed = trim((string) $typed);
        $stored = erp_stock_cost_shown($products[$product_id], 'avg_cost');
        $cost = '0';

        if ($typed !== '') {
            if (($refusal = erp_price_decimals_refusal(lang('Unit cost'), $typed, erp_base_currency(), false, ERP_PRICE_DECIMALS)) !== '') {
                $errors[$product_id] = $refusal;
                continue;
            }

            $cost = erp_amount_text_valid($typed) ? erp_price_typed($typed) : null;

            if (($cost === null) || ($cost[0] === '-')) {
                $errors[$product_id] = lang('Please enter a valid amount.');
                continue;
            }

            if ($cost === $stored) {
                continue;
            }

            $pair = erp_price_pair($cost);

            if (!erp_price_fits($cost, 1) || (($refusal = erp_account_opening_refusal($pair['price'])) !== '')) {
                $errors[$product_id] = ($refusal !== '') ? $refusal : lang('The amount is too large.');
                continue;
            }

            if (($pair['fine'] !== 0) && !pg_stock_cost_fine()) {
                $errors[$product_id] = lang(array('string' => '{var:1}: {var:2} has more than two decimals.', 'vars' => array(lang('Unit cost'), erp_price_text($cost, ''))));
                continue;
            }
        }

        if ($cost !== $stored) {
            $costs[$product_id] = $cost;
        }
    }

    return array('costs' => $costs, 'errors' => $errors);
}

/**
 * Write the opening costs. A row whose last_move_id is not 0 has been costed
 * by a purchase since the form was opened and is left as it is, as one a make
 * has costed is; the first purchase after an opening cost is averaged with it
 * (erp_stock_record()).
 *
 * @param array $costs  product id => exact price
 * @return bool
 */
function erp_openings_costs_save(array $costs)
{
    if (!erp_tx_begin()) {
        return false;
    }

    // A make locks the cost row of what it makes, so every row is locked before
    // the makes are asked for: the first plain read fixes what this transaction
    // sees, and a make saved after it would be missed. By product id, the order
    // a make takes them in.
    ksort($costs);

    if ($costs && (erp_query("SELECT product_id FROM erp_product_costs
        WHERE product_id IN (" . implode(',', array_map('intval', array_keys($costs))) . ") ORDER BY product_id FOR UPDATE") === false)) {
        erp_tx_rollback();

        return false;
    }

    $fine = pg_stock_cost_fine();

    foreach ($costs as $product_id => $cost) {
        if ((int) db_value("SELECT " . erp_openings_made_sql("'" . (int) $product_id . "'")) === 1) {
            continue;
        }

        $pair = erp_price_pair($cost);
        $saved = ((string) $cost !== '0')
            ? erp_query("INSERT INTO erp_product_costs (product_id, avg_cost, " . ($fine ? 'avg_cost_fine, ' : '') . "updated_at)
                VALUES ('" . (int) $product_id . "', '" . $pair['price'] . "', " . ($fine ? "'" . $pair['fine'] . "', " : '') . "'" . time() . "')
                ON DUPLICATE KEY UPDATE avg_cost = IF(last_move_id = 0, VALUES(avg_cost), avg_cost)," . ($fine ? "
                    avg_cost_fine = IF(last_move_id = 0, VALUES(avg_cost_fine), avg_cost_fine)," : '') . " updated_at = VALUES(updated_at)")
            : erp_query("DELETE FROM erp_product_costs WHERE product_id = '" . (int) $product_id . "' AND last_move_id = 0");

        if ($saved === false) {
            erp_tx_rollback();

            return false;
        }
    }

    if (!erp_tx_commit()) {
        erp_tx_rollback();

        return false;
    }

    return true;
}

/**
 * One product's row: its name and code, the stock on hand (what lies closed to
 * sale too: it cost as much) and the cost box.
 *
 * @param array       $product  product_id, product_name, product_sku, inventory_quantity, the columns of avg_cost
 * @param string|null $typed    What was posted, null for the stored cost
 * @param string      $error
 * @return string  HTML
 */
function erp_openings_cost_row($product, $typed, $error)
{
    $id = (int) $product['product_id'];
    $title = erp_stock_product_label($product);
    $wrong = erp_openings_box_error('cost_' . $id, $error);
    $shown = erp_stock_cost_shown($product, 'avg_cost');
    $box = '';

    foreach (erp_price_box_attributes() as $name => $value) {
        $box .= ' ' . $name . '="' . h($value) . '"';
    }

    return '
                        <li class="list-group-item px-5">
                            <div class="row g-3 align-items-center">
                                <div class="col-12 md:col text-break">' . h($title)
        . ((trim((string) $product['product_sku']) !== '') ? '<div class="pg-text-meta font-monospace">' . h($product['product_sku']) . '</div>' : '') . '</div>
                                <div class="col-5 md:col-3 md:text-end pg-text-2 fg-secondary">' . h(lang(array('string' => '{var:1} on hand', 'vars' => erp_quantity_text((int) $product['inventory_quantity'] + (int) ($product['closed_quantity'] ?? 0))))) . '</div>
                                <div class="col-7 md:col-3">
                                    <label class="form-control form-adorn form-adorn-end' . $wrong['class'] . '">
                                        <span class="form-adorn-text" aria-hidden="true">' . h(erp_base_currency()) . '</span>
                                        <input type="text" class="form-ghost text-end" name="costs[' . $id . ']" value="' . h(($typed !== null) ? $typed : (($shown !== '0') ? erp_price_box_text($shown) : '')) . '" maxlength="24" inputmode="decimal" autocomplete="off"' . $box . ' aria-label="' . h(lang(array('string' => 'Unit cost: {var:1}', 'vars' => $title))) . '"' . $wrong['attributes'] . ' />
                                    </label>
                                </div>
                                ' . $wrong['line'] . '
                            </div>
                        </li>';
}

/**
 * The Opening costs screen. The caller has checked the write right and
 * erp_stock_ready().
 *
 * @param array $user
 * @return void
 */
function erp_openings_costs_screen($user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/price_box.php');
    $liveform = new liveform('erp_opening_costs');
    $source = $_POST ?: $_GET;
    $search = mb_substr(trim(is_string($source['search'] ?? null) ? $source['search'] : ''), 0, 100);
    $posted = array();
    $errors = array();

    if ($_POST) {
        validate_token_field();

        $posted = is_array($_POST['costs'] ?? null) ? array_filter($_POST['costs'], 'is_scalar') : array();
        $ids = array_filter(array_map('intval', array_keys($posted)));
        $products = array();

        foreach (empty($ids) ? array() : (array) db_items("SELECT p.id AS product_id, " . pg_stock_cost_columns('avg_cost', 'c') . " " . erp_openings_costs_sql() . " AND p.id IN (" . implode(',', $ids) . ")") as $row) {
            $products[(int) $row['product_id']] = $row;
        }

        $read = erp_openings_costs_read($posted, $products);
        $errors = $read['errors'];

        if (!empty($errors)) {
            $liveform->mark_error('_error', lang(array('string' => 'Nothing was saved: {var:1} row(s) need a correction.', 'vars' => count($errors))));
        } elseif (!empty($read['costs']) && !erp_openings_costs_save($read['costs'])) {
            $liveform->mark_error('_error', h(erp_db_error()));
        } else {
            if (!empty($read['costs'])) {
                log_activity(lang(array('string' => 'erp opening costs were changed for {var:1} product(s)', 'vars' => count($read['costs']))), $_SESSION['sessionusername']);
            }

            $liveform->add_notice(lang(array('string' => 'Opening costs saved for {var:1} product(s).', 'vars' => count($read['costs']))));
            go(PATH . SOFTWARE_DIRECTORY . '/erp_stock.php?' . http_build_query(array_filter(array('view' => 'costs', 'search' => $search))));
        }
    }

    $total = (int) db_value("SELECT COUNT(*) " . erp_openings_costs_sql($search));
    // The ones without a cost first, so each save brings the next ones up.
    $products = (array) db_items("SELECT p.id AS product_id, p.name AS product_sku, p.short_description AS product_name, p.inventory_quantity, " . pg_stock_cost_columns('avg_cost', 'c') . "
        " . erp_openings_costs_sql($search) . "
        ORDER BY COALESCE(" . pg_stock_cost_sql('avg_cost', 'c') . ", 0) > 0, COALESCE(NULLIF(p.short_description, ''), p.name) ASC, p.id ASC
        LIMIT " . erp_openings_limit());
    $rows = '';
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_closed_report.php');

    foreach (pg_stock_closed_attach($products) as $product) {
        $id = (int) $product['product_id'];
        $rows .= erp_openings_cost_row($product, isset($posted[$id]) ? (string) $posted[$id] : null, $errors[$id] ?? '');
    }

    erp_openings_page($liveform, array(
        'title' => lang('Opening costs'),
        'description' => lang('What one unit of the stock you already had has cost you, before the first purchase invoice here.'),
        'class' => 'erp_stock',
        'file' => 'erp_stock.php',
        'view' => 'costs',
        'parent' => lang('Stock and cost'),
        'search' => $search,
        'placeholder' => lang('Product or code'),
        'hidden' => array('search' => $search),
        'card' => erp_openings_card('<h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Unit cost') . '</h2>', $rows, ($search !== '') ? lang('No product without a purchase matches.') : lang('No product that tracks stock is waiting for a cost.'), count($products), $total),
        'side' => erp_openings_side_card(lang('What an opening cost does'), array(
            lang('Enter it without VAT. The stock count does not change.'),
            lang('The first purchase invoice is averaged with it; from then on the product leaves this list.'),
            lang('Sales already invoiced without a cost take it too in Profit and loss.'),
        )),
        'scripts' => erp_price_box_scripts(),
    ));

    $liveform->remove_form();
}

/**
 * The day of each account's opening balance, by account and by the contact
 * linked to it. A zero opening holds no sale and is left out.
 *
 * @param int $account_id  One account only, 0 for all
 * @param int $contact_id  And the account of this contact
 * @return array ['account' => id => Y-m-d, 'contact' => id => Y-m-d,
 *               'since' => contact => the day its number became its holder's]
 */
function erp_openings_dates($account_id = 0, $contact_id = 0)
{
    $dates = array('account' => array(), 'contact' => array(), 'since' => pg_contact_since_all());
    $one = array();
    $linked = array();

    if ((int) $account_id > 0) {
        $one[] = "a.id = '" . (int) $account_id . "'";
    }

    if ((int) $contact_id > 0) {
        $one[] = "a.contact_id = '" . (int) $contact_id . "'";
    }

    foreach ((array) db_items("SELECT a.id, a.contact_id, MAX(t.doc_date) AS opened
        FROM erp_accounts a
        INNER JOIN erp_account_transactions t ON t.account_id = a.id AND t.kind = 'opening' AND t.amount <> 0
        " . (empty($one) ? '' : 'WHERE ' . implode(' OR ', $one)) . "
        GROUP BY a.id, a.contact_id") as $row) {
        $dates['account'][(int) $row['id']] = (string) $row['opened'];

        if ((int) $row['contact_id'] > 0) {
            $linked[(int) $row['id']] = (int) $row['contact_id'];
        }
    }

    $theirs = pg_contact_accounts_all($linked);

    foreach ($linked as $id => $number) {
        if (in_array($id, $theirs[$number] ?? array(), true)) {
            $dates['contact'][$number] = $dates['account'][$id];
        }
    }

    return $dates;
}

/**
 * The day of the opening balance an order may already be part of: the order
 * was placed on or before it. The account named on the order is the one
 * billed, else that of whoever had the contact's number that day.
 *
 * @param array $order     orders row: erp_account_id, contact_id, order_date
 * @param array $openings  erp_openings_dates()
 * @return string  Y-m-d, or '' when the order came after it or there is none
 */
function erp_opening_covers_order($order, array $openings)
{
    $account_id = (int) ($order['erp_account_id'] ?? 0);
    $contact_id = (int) ($order['contact_id'] ?? 0);

    if (($account_id <= 0) && ((int) $order['order_date'] <= ($openings['since'][$contact_id] ?? -1))) {
        $account_id = pg_contact_account_of_order($order)['id'];
        $contact_id = 0;
    }

    $opened = (string) (($account_id > 0)
        ? ($openings['account'][$account_id] ?? '')
        : ($openings['contact'][$contact_id] ?? ''));

    return (($opened !== '') && (date('Y-m-d', (int) $order['order_date']) <= $opened)) ? $opened : '';
}

/**
 * The day of an account's opening balance when a document of the account is
 * dated on or before it, so the balance may already hold it.
 *
 * @param int        $account_id
 * @param string     $doc_date  Y-m-d
 * @param array|null $openings  erp_openings_dates(), null to read them
 * @return string  Y-m-d, or '' when the document came after it or there is none
 */
function erp_opening_covers_day($account_id, $doc_date, $openings = null)
{
    if (((int) $account_id <= 0) || ((string) $doc_date === '')) {
        return '';
    }

    $openings = is_array($openings) ? $openings : erp_openings_dates($account_id);
    $opened = (string) ($openings['account'][(int) $account_id] ?? '');

    return (($opened !== '') && ((string) $doc_date <= $opened)) ? $opened : '';
}

/**
 * What the screen says after a document dated on or before the opening
 * balance was written. Pure.
 *
 * @param string $opened  erp_opening_covers_day()
 * @param string $what    'invoice', or 'money' for a receipt or a payment
 * @return string  Plain text, '' when there is nothing to say
 */
function erp_opening_twice_text($opened, $what)
{
    if ((string) $opened === '') {
        return '';
    }

    return lang(array(
        'string' => ($what === 'invoice')
            ? 'This invoice is not dated after the account\'s opening balance of {var:1}. If that balance already holds what was owed for it, it is now counted twice: cancel this invoice.'
            : 'This movement is not dated after the account\'s opening balance of {var:1}. If that balance was already without this money, it is now counted twice: cancel the movement.',
        'vars' => prepare_form_data_for_output($opened, 'date', false),
    ));
}

/**
 * erp_opening_twice_text() of one document.
 *
 * @param int    $account_id
 * @param string $doc_date  Y-m-d
 * @param string $what      'invoice' or 'money'
 * @return string  Plain text, '' when there is nothing to say
 */
function erp_opening_twice_warning($account_id, $doc_date, $what)
{
    return erp_opening_twice_text(erp_opening_covers_day($account_id, $doc_date), $what);
}

/**
 * What is still open of the opening balances of one side on a day: the part
 * of an account's position no open document explains, never more than it
 * brought in. A payment covers the opening before it counts as money on the
 * account (erp_aging_unallocated()), so the two never name the same money.
 *
 * @param string     $direction   'sales' (they owe you) or 'purchase'
 * @param string     $as_of       Y-m-d
 * @param int        $account_id  One account only, 0 for all
 * @param array|null $open_rows   erp_aging_invoices('', $as_of), null to read them
 * @return array  erp_openings_left_fold()
 */
function erp_openings_left($direction, $as_of, $account_id = 0, $open_rows = null)
{
    $as_of = erp_aging_as_of($as_of);
    $openings = (array) db_items("SELECT t.account_id, a.title, t.currency, (t.exchange_rate = 1) AS at_par, t.amount, t.amount_base
        FROM erp_account_transactions t
        INNER JOIN erp_accounts a ON a.id = t.account_id
        WHERE t.doc_type = '' AND t.kind = 'opening' AND t.amount <> 0" . erp_opening_lines_sql('t', false) . "
          AND t.direction = '" . (($direction === 'purchase') ? 'credit' : 'debit') . "'
          AND t.doc_date <= '" . escape($as_of) . "'" . (((int) $account_id > 0) ? " AND t.account_id = '" . (int) $account_id . "'" : '') . "
        ORDER BY t.amount_base DESC, t.account_id ASC");

    if (!$openings) {
        return array('accounts' => array(), 'amount' => 0);
    }

    return erp_openings_left_fold(
        $openings,
        (array) db_items(erp_aging_unallocated_sql(array_unique(array_column($openings, 'account_id')), $direction, $as_of)),
        ($open_rows === null) ? erp_aging_invoices('', $as_of, array('account_id' => (int) $account_id)) : $open_rows,
        $direction,
        erp_base_currency(),
        erp_fx_enabled()
    );
}

/**
 * erp_openings_left() without the database. Pure.
 *
 * @param array  $openings   Opening entries: account_id, title, currency, at_par, amount, amount_base
 * @param array  $moves      rows of erp_aging_unallocated_sql()
 * @param array  $open_rows  erp_aging_invoices(), both directions
 * @param string $direction
 * @param string $base       erp_base_currency()
 * @param bool   $fx_on      erp_fx_enabled()
 * @return array ['accounts' => id => ['id', 'title', 'amount' => kurus in the
 *               home currency at the opening's rate, 'currency', 'left' => minor
 *               units in it], 'amount' => their sum]
 */
function erp_openings_left_fold($openings, $moves, $open_rows, $direction, $base, $fx_on)
{
    $currency_of = function ($currency, $rate) use ($base, $fx_on) {
        $code = erp_fx_money_currency(array('currency' => $currency, 'exchange_rate' => $rate), $fx_on);

        return ($code === '') ? $base : $code;
    };
    $sums = array();

    foreach ($moves as $move) {
        $key = (int) $move['account_id'] . ' ' . $currency_of($move['currency'], ((int) $move['at_par'] === 1) ? 1 : 0);
        $sums[$key]['position'] = ($sums[$key]['position'] ?? 0) + (int) $move['position'];
    }

    foreach ($open_rows as $row) {
        $key = (int) $row['account_id'] . ' ' . $currency_of($row['currency'], $row['exchange_rate']);
        $side = ((string) $row['direction'] === 'purchase') ? 'purchase' : 'sales';
        $sums[$key][$side] = ($sums[$key][$side] ?? 0) + (int) $row['open'];
    }

    $result = array('accounts' => array(), 'amount' => 0);
    $step = pg_currency_minor_step($base);

    foreach ($openings as $opening) {
        $id = (int) $opening['account_id'];
        $sum = $sums[$id . ' ' . $currency_of($opening['currency'], ((int) $opening['at_par'] === 1) ? 1 : 0)] ?? array();
        // What the other side would call its money: more owed than the open
        // documents say.
        $left = min((int) $opening['amount'], erp_open_deposit_credit($sum['position'] ?? 0, $sum['sales'] ?? 0, $sum['purchase'] ?? 0, (string) $direction === 'purchase'));

        if ($left <= 0) {
            continue;
        }

        $amount = erp_aging_open_base($left, (int) $opening['amount'], (int) $opening['amount_base'], $step);
        $result['accounts'][$id] = array('id' => $id, 'title' => (string) $opening['title'], 'amount' => $amount,
            'currency' => $currency_of($opening['currency'], ((int) $opening['at_par'] === 1) ? 1 : 0), 'left' => $left);
        $result['amount'] += $amount;
    }

    return $result;
}

/**
 * The note under the aging report: it ages invoices, so what is left of the
 * opening balances is not in it.
 *
 * @param int    $accounts   How many accounts have some left (erp_openings_left())
 * @param int    $amount     Kurus in the home currency
 * @param string $direction
 * @return string  HTML, '' when nothing is left of them
 */
function erp_openings_aging_note($accounts, $amount, $direction)
{
    if ((int) $accounts <= 0) {
        return '';
    }

    $vars = array((int) $accounts, erp_money_out((int) $amount));
    $text = ($direction === 'purchase')
        ? lang(array('string' => 'Only invoices and opening balances in lines are aged. You still owe {var:1} account(s) {var:2} of opening balances in one amount; that is not in this report but in their balance:', 'vars' => $vars))
        : lang(array('string' => 'Only invoices and opening balances in lines are aged. {var:1} account(s) still owe you {var:2} of opening balances in one amount; that is not in this report but in their balance:', 'vars' => $vars));

    return '<p class="pg-report-frame-note px-7 py-5 mb-0">' . h($text) . ' <a href="erp_accounts.php">' . lang('Accounts') . '</a></p>';
}

/**
 * The line under a Receivables or Payables figure, which counts invoices
 * alone, with what is left of the opening balances. Plain text.
 *
 * @param string $note  The line as it is without them
 * @param array  $left  erp_openings_left()
 * @return string
 */
function erp_openings_card_note($note, array $left)
{
    return empty($left['accounts']) ? (string) $note : lang(array(
        'string' => '{var:1}; {var:2} of opening balances not counted',
        'vars' => array($note, erp_money_out((int) $left['amount'])),
    ));
}
