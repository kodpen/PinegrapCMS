<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The ERP accounts list (erp_accounts.php), drawn by the list table driver
 * (includes/fn/list_table.php). One source, pg_erp_account_list_source(),
 * serves the screen, the driver's list_table_rows action and the Excel
 * export alike: the screen prints the first rows, the next ones come in
 * batches as the list scrolls, searched and sorted on the server, so a shop
 * with tens of thousands of accounts opens the list as fast as a small one.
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
 * Whether the user may open the list: validate_erp_access($user) as an
 * answer instead of a page. The accountant's read-only right reads the list.
 *
 * @param mixed $user the signed-in user
 * @return bool
 */
function pg_erp_account_list_allowed($user)
{
    return defined('ERP_ENABLED') && ERP_ENABLED && is_array($user)
        && (((int) ($user['role'] ?? 9) < 3) || !empty($user['manage_erp']));
}

/**
 * The filter the list is narrowed to: 'edoc' (cards an e-document would be
 * refused for), 'over_limit' (past their credit limit), 'address' (an
 * e-mail address other than the linked contact's), 'postal' (a person's
 * postal address other than the linked contact's) or '' for all.
 *
 * @param mixed $filter
 * @return string
 */
function pg_erp_account_list_filter($filter)
{
    return in_array($filter, array('edoc', 'over_limit', 'address', 'postal'), true) ? $filter : '';
}

/**
 * The names the list shows for an account's kind.
 *
 * @return array stored kind => label
 */
function pg_erp_account_list_kinds()
{
    return array(
        'customer' => lang('Customer'),
        'supplier' => lang('Supplier'),
        'both' => lang('Customer and supplier'),
    );
}

/**
 * The condition of an active account past its credit limit, the SQL twin of
 * erp_credit_state()'s 'over'.
 *
 * @param bool $credit_ready erp_credit_ready()
 * @return string
 */
function pg_erp_account_list_over_sql($credit_ready)
{
    return $credit_ready
        ? "(erp_accounts.status = 'active' AND erp_accounts.credit_limit > 0 AND " . erp_credit_owed_sql() . " > erp_accounts.credit_limit)"
        : '(1 = 0)';
}

/**
 * The list's columns for the list table driver (pg_list_table_columns()).
 * Type and direction sort by the words the row shows, the balance signed.
 *
 * @param bool   $credit_ready erp_credit_ready()
 * @param string $tax_label    erp_tax_id_label()
 * @return array key => spec
 */
function pg_erp_account_list_columns($credit_ready, $tax_label)
{
    $side = pg_list_label_order('SIGN(erp_accounts.balance)', array('0' => '', '1' => lang('owes you'), '-1' => lang('you owe')));

    return array(
        'name' => array('heading' => lang('Name'), 'kind' => 'link', 'sort' => 'erp_accounts.title'),
        'kind' => array('heading' => lang('Type'), 'sort' => pg_list_label_order('erp_accounts.kind', pg_erp_account_list_kinds()), 'card' => true),
        'contact' => array('heading' => lang('Contact'), 'kind' => 'check', 'sort' => 'IF(contacts.id IS NULL, 0, 1)'),
        'tax_number' => array('heading' => $tax_label, 'sort' => 'erp_accounts.tax_number'),
        'city' => array('heading' => lang('City'), 'sort' => 'erp_accounts.city', 'card' => true),
        'balance' => array('heading' => lang('Balance'), 'kind' => 'money', 'sort' => 'erp_accounts.balance', 'card' => true),
        // Within a side the accounts over their limit stand together.
        'direction' => array('heading' => lang('Direction'), 'sort' => '(' . $side . ' * 2 + IF(' . pg_erp_account_list_over_sql($credit_ready) . ', 1, 0))', 'card' => true),
        'actions' => array('heading' => lang('Action'), 'kind' => 'actions'),
    );
}

/**
 * A text as an SQL literal in the connection's own collation: one with a
 * character set of its own does not mix with FORMAT()'s answer. A question
 * mark (a symbol lost to a character set) is left out: db_q() would read it
 * as a placeholder.
 *
 * @param string $text
 * @return string
 */
function pg_erp_account_list_text_sql($text)
{
    return "'" . e(str_replace('?', '', (string) $text)) . "'";
}

/**
 * The SQL twin of erp_money_out_currency() for an amount of 0 or more: the
 * figure as the row writes it, so the search box finds "1.234,56".
 *
 * @param string $amount     SQL of the amount in minor units
 * @param string $symbol     SQL of the symbol before the figure
 * @param string $suffix     SQL of the text after it
 * @param array  $separators erp_number_separators()
 * @param int    $decimals   how many are written
 * @return string
 */
function pg_erp_account_list_amount_sql($amount, $symbol, $suffix, array $separators, $decimals = 2)
{
    // FORMAT() writes 1,234.56; the | keeps the two marks apart while they
    // change places.
    return 'CONCAT(' . $symbol . ", REPLACE(REPLACE(REPLACE(FORMAT(" . $amount . " / 100, " . (int) $decimals . "), ',', '|'), '.', "
        . pg_erp_account_list_text_sql($separators['decimal']) . "), '|', " . pg_erp_account_list_text_sql($separators['thousands']) . '), ' . $suffix . ')';
}

/**
 * The search box's columns: the text a row shows, the hidden note of its
 * credit limit included, and the account's e-mail address and phone number,
 * which the row does not show; the number is compared by its digits. What is missing for the e-document joins them when
 * a search runs (pg_erp_account_list_page()).
 *
 * @param array $context array('credit_ready' => bool, 'separators' =>
 *                       erp_number_separators(), 'base' => erp_currency_marks()
 *                       of the base currency, 'foreign' => currency code =>
 *                       erp_currency_marks() of the other currencies shown)
 * @return array array('columns', 'labels') for pg_list_search_where()
 */
function pg_erp_account_list_search(array $context)
{
    $separators = $context['separators'];
    // What stands before and after a figure in a currency.
    $around = function ($marks) {
        return array_map('pg_erp_account_list_text_sql', explode('|', pg_money_placed('|', $marks['symbol'], $marks['suffix'])));
    };
    list($symbol, $suffix) = $around($context['base']);
    $sides = array('1' => lang('owes you'), '-1' => lang('you owe'));

    $columns = array(
        pg_name_search_column('erp_accounts.title'),
        'erp_accounts.tax_number',
        erp_tax_number_search_column('erp_accounts.tax_number'),
        'erp_accounts.city',
        'erp_accounts.email',
        'erp_accounts.phone',
        pg_phone_search_column('erp_accounts.phone'),
        pg_erp_account_list_amount_sql('ABS(erp_accounts.balance)', $symbol, $suffix, $separators),
    );
    $labels = array(
        array('expr' => 'erp_accounts.kind', 'labels' => pg_erp_account_list_kinds()),
        array('expr' => 'SIGN(erp_accounts.balance)', 'labels' => $sides),
    );

    if ($context['credit_ready']) {
        $over = pg_erp_account_list_over_sql(true);
        $columns[] = 'IF(' . $over . ', ' . pg_erp_account_list_amount_sql('erp_accounts.credit_limit', $symbol, $suffix, $separators) . ', NULL)';
        $columns[] = 'IF(' . $over . ', ' . pg_erp_account_list_amount_sql('(' . erp_credit_owed_sql() . ' - erp_accounts.credit_limit)', $symbol, $suffix, $separators) . ', NULL)';
        $labels[] = array('expr' => 'IF(' . $over . ', 1, 0)', 'labels' => array(
            '1' => lang('Over limit') . ' ' . lang(array('string' => 'Credit limit {var:1}, over by {var:2}', 'vars' => array('', ''))),
        ));
    }

    if ($context['foreign']) {
        $foreign_symbol = 'CASE erp_accounts.currency';
        $foreign_suffix = 'CASE erp_accounts.currency';
        $codes = array();

        foreach ($context['foreign'] as $code => $marks) {
            $literal = pg_erp_account_list_text_sql($code);
            $codes[] = $literal;
            list($before, $after) = $around($marks);
            $foreign_symbol .= ' WHEN ' . $literal . ' THEN ' . $before;
            $foreign_suffix .= ' WHEN ' . $literal . ' THEN ' . $after;
        }

        $shown = 'erp_accounts.currency IN (' . implode(', ', $codes) . ')';
        $columns[] = 'IF(' . $shown . ', ' . pg_erp_account_list_amount_sql('ABS(erp_accounts.balance_fc)', $foreign_symbol . ' END', $foreign_suffix . ' END', $separators) . ', NULL)';
        // The side the foreign figure names itself (erp_balance_fc_names_side()).
        $labels[] = array('expr' => 'IF(' . $shown . ' AND SIGN(erp_accounts.balance_fc) <> SIGN(erp_accounts.balance), SIGN(erp_accounts.balance_fc), 0)', 'labels' => $sides);
    }

    return array('columns' => $columns, 'labels' => $labels);
}

/**
 * The columns erp_edoc_account_missing() reads of an account.
 *
 * @return string
 */
function pg_erp_account_list_card_sql()
{
    return 'erp_accounts.id, erp_accounts.kind, erp_accounts.title, erp_accounts.is_person, erp_accounts.tax_number, erp_accounts.tax_office,
        erp_accounts.email, erp_accounts.phone, erp_accounts.address, erp_accounts.district, erp_accounts.city, erp_accounts.country_code, erp_accounts.postcode';
}

/**
 * What an account's e-document lacks, as one text ('' for nothing). A
 * passive account is not asked about.
 *
 * @param array $account an erp_accounts row with its status
 * @return string the missing fields, separated by commas
 */
function pg_erp_account_list_missing(array $account)
{
    if ((string) $account['status'] !== 'active') {
        return '';
    }

    return implode(', ', erp_edoc_account_missing($account)['fields']);
}

/**
 * The note a card with a gap carries.
 *
 * @param string $fields pg_erp_account_list_missing()'s answer
 * @return string
 */
function pg_erp_account_list_edoc_text($fields)
{
    return lang(array('string' => 'Missing for the e-document: {var:1}', 'vars' => $fields));
}

/**
 * Every account an e-document would be refused for, by what it lacks. The
 * rule is the active provider's own PHP, so the cards are walked, 2,000 at
 * a time and only their ids kept; without a provider that has the rule
 * nothing is read. Asked of the database once a request.
 *
 * @return array missing fields => list of account ids
 */
function pg_erp_account_list_edoc_gaps()
{
    static $gaps = null;

    if ($gaps !== null) {
        return $gaps;
    }

    $gaps = array();

    if (!erp_edoc_installed() || (erp_edoc_active() === '') || !erp_edoc_supports('party_missing', erp_edoc_active())) {
        return $gaps;
    }

    $last = 0;
    $batch = 2000;

    do {
        // Only a buyer's card is held to the rule (erp_edoc_account_missing()).
        $cards = (array) db_items('SELECT ' . pg_erp_account_list_card_sql() . ", erp_accounts.status FROM erp_accounts
            WHERE erp_accounts.id > " . $last . " AND erp_accounts.status = 'active' AND erp_accounts.kind IN ('customer', 'both')
            ORDER BY erp_accounts.id LIMIT " . $batch);

        foreach ($cards as $card) {
            $last = (int) $card['id'];
            $fields = pg_erp_account_list_missing($card);

            if ($fields !== '') {
                $gaps[$fields][] = $last;
            }
        }
    } while (count($cards) === $batch);

    return $gaps;
}

/**
 * The accounts whose e-mail address is not their contact's. Asked of the
 * database once a request.
 *
 * @return int[]
 */
function pg_erp_account_list_address_ids()
{
    static $ids = null;

    if ($ids === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_address.php');
        $ids = array_keys(pg_erp_account_addresses());
    }

    return $ids;
}

/**
 * The people's accounts whose postal address is not their contact's. Walked
 * once a request.
 *
 * @return int[]
 */
function pg_erp_account_list_postal_ids()
{
    static $ids = null;

    if ($ids === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_postal.php');
        $ids = pg_erp_account_postal_ids();
    }

    return $ids;
}

/**
 * How many accounts each filter holds, of all accounts.
 *
 * @return array array('edoc' => int, 'over_limit' => int, 'address' => int,
 *               'postal' => int)
 */
function pg_erp_account_list_counts()
{
    return array(
        'edoc' => array_sum(array_map('count', pg_erp_account_list_edoc_gaps())),
        'over_limit' => erp_credit_ready() ? (int) db_value('SELECT COUNT(*) FROM erp_accounts WHERE ' . pg_erp_account_list_over_sql(true)) : 0,
        'address' => count(pg_erp_account_list_address_ids()),
        'postal' => count(pg_erp_account_list_postal_ids()),
    );
}

/**
 * The currencies other than the base one that the rows show a second figure
 * in, with what the figure is written with.
 *
 * @return array currency code => erp_currency_marks()
 */
function pg_erp_account_list_foreign()
{
    $foreign = array();

    if (erp_fx_enabled()) {
        foreach ((array) db_items('SELECT DISTINCT currency FROM erp_accounts') as $row) {
            $code = erp_account_own_currency($row['currency']);

            if ($code !== erp_base_currency()) {
                $foreign[$code] = erp_currency_marks($code);
            }
        }
    }

    return $foreign;
}

/**
 * The notes of the cards with an e-document gap, for the search box.
 *
 * @param array $gaps pg_erp_account_list_edoc_gaps()
 * @return array array('expr', 'labels') for pg_list_search_where()
 */
function pg_erp_account_list_gap_search(array $gaps)
{
    $cases = '';
    $labels = array();

    foreach (array_keys($gaps) as $number => $fields) {
        $cases .= ' WHEN erp_accounts.id IN (' . implode(',', array_map('intval', $gaps[$fields])) . ') THEN ' . ($number + 1);
        $labels[$number + 1] = pg_erp_account_list_edoc_text($fields);
    }

    return array('expr' => ($cases === '') ? '0' : 'CASE' . $cases . ' ELSE 0 END', 'labels' => $labels);
}

/**
 * A batch of the list. The cards are walked for their e-document gaps only
 * when something is searched, so scrolling reads its hundred rows alone.
 *
 * @param array       $source pg_erp_account_list_source(); an export adds
 *                            its 'selection'
 * @param array       $terms  pg_list_search_terms()
 * @param string|null $cursor
 * @param int         $batch
 * @return array|bool pg_list_table_page()
 */
function pg_erp_account_list_page(array $source, array $terms, $cursor, $batch)
{
    $selection = (isset($source['selection']) && is_array($source['selection'])) ? $source['selection'] : null;
    $source['page'] = null;

    if ($terms || (($selection !== null) && ($selection['mode'] !== 'ids') && pg_list_search_terms($selection['search']))) {
        $source['search']['labels'][] = pg_erp_account_list_gap_search(pg_erp_account_list_edoc_gaps());
    }

    if ($selection !== null) {
        $chosen = pg_list_table_selection_where($source, $selection);
        $source['where'] = '(' . $source['where'] . ') AND ' . $chosen['sql'];
        $source['params'] = array_merge($source['params'], $chosen['params']);
        // The selection holds the search it was made under.
        $terms = array();
    }

    return pg_list_table_page($source, $terms, $cursor, $batch);
}

/**
 * The rows of a batch.
 *
 * @param array  $records         records of pg_erp_account_list_source()'s read
 * @param array  $user            the signed-in user
 * @param bool   $contacts_access validate_contacts_access($user, true)
 * @param string $list_url        the list's address, for the way back
 * @return array list of array('id', 'class', 'cells')
 */
function pg_erp_account_list_rows(array $records, $user, $contacts_access, $list_url)
{
    $kind_labels = pg_erp_account_list_kinds();
    $deposits = erp_held_deposit_beside(array_column($records, 'balance', 'id'));
    $rows = array();

    foreach ($records as $account) {
        $id = (int) $account['id'];
        $balance = (int) $account['balance'];

        // The details sit in visually-hidden text too: the title is a hover
        // popover only.
        $credit_state = ((string) $account['status'] === 'active') ? erp_credit_state($account) : null;
        $output_credit_flag = '';
        if (($credit_state !== null) && $credit_state['over']) {
            $credit_text = lang(array('string' => 'Credit limit {var:1}, over by {var:2}', 'vars' => array(erp_money_out($credit_state['limit']), erp_money_out($credit_state['owed'] - $credit_state['limit'])))) . erp_credit_deposit_text($credit_state['deposit']);
            $output_credit_flag = ' ' . pg_pill(lang('Over limit'), 'danger', 'title="' . h($credit_text) . '"') . '<span class="visually-hidden"> ' . h($credit_text) . '</span>';
        }

        // The gap is named in the tooltip and in visually-hidden text: "not
        // ready" without saying what is missing only moves the question one
        // click further away.
        $edoc_missing = pg_erp_account_list_missing($account);
        $output_edoc_flag = '';
        if ($edoc_missing !== '') {
            $edoc_gap_text = pg_erp_account_list_edoc_text($edoc_missing);
            $output_edoc_flag = ' <i class="bi bi-exclamation-triangle-fill fg-warning" aria-hidden="true" title="' . h($edoc_gap_text) . '"></i><span class="visually-hidden">' . h($edoc_gap_text) . '</span>';
        }

        // Positive is money owed to the shop. Saying which way round it is beats a
        // minus sign the reader has to read the sign convention off.
        $balance_class = ($balance > 0) ? 'fg-success' : (($balance < 0) ? 'fg-danger' : 'fg-secondary');
        $balance_side = ($balance > 0) ? lang('owes you') : (($balance < 0) ? lang('you owe') : '');

        // As the credit flag: the pill for the eye, the sentence for all.
        $output_deposit_flag = '';
        if (isset($deposits[$id])) {
            $output_deposit_flag = ' ' . pg_pill(lang('Deposit held'), 'info', 'title="' . h($deposits[$id]) . '"') . '<span class="visually-hidden"> ' . h($deposits[$id]) . '</span>';
        }

        // A foreign-currency account shows its own-currency position too; the
        // base figure stays the one the list sorts on.
        $account_currency = erp_account_own_currency($account['currency']);
        $output_balance_fc = '';
        if (erp_fx_enabled() && ($account_currency !== erp_base_currency())) {
            $output_balance_fc = '<div class="small fw-normal">' . h(erp_balance_fc_text($account['balance_fc'], $balance, $account_currency)) . '</div>';
        }

        $status_class = ((string) $account['status'] === 'passive') ? ' fg-secondary text-decoration-line-through' : '';

        // The contact behind the card, when there is one: the link is where the
        // orders come from. Deleting a contact leaves erp_accounts.contact_id
        // behind, so the joined id is read: a contact that is gone reads as
        // none. A viewer edit_contact.php would refuse sees the mark without
        // the link.
        $contact_id = (int) $account['live_contact_id'];
        if ($contact_id < 1) {
            $output_contact = '<span class="fg-secondary" title="' . h(lang('No contact is linked to this account.')) . '">—</span>';
        } elseif (pg_can_open_contact($user, $contact_id, $contacts_access)) {
            $output_contact = '<a href="edit_contact.php?id=' . $contact_id . '" class="pg-link-body-emphasis d-inline-flex align-items-center justify-content-center p-1" style="min-width:1.5rem;min-height:1.5rem" title="' . h(lang('Contact')) . '" aria-label="' . h(lang('Contact')) . '"><i class="bi bi-person-check" aria-hidden="true"></i></a>';
        } else {
            $output_contact = '<span class="fg-secondary d-inline-flex align-items-center justify-content-center p-1" title="' . h(lang('Contact')) . '"><i class="bi bi-person-check" aria-hidden="true"></i><span class="visually-hidden">' . h(lang('Contact')) . '</span></span>';
        }

        $rows[] = array(
            'id' => $id,
            'class' => '',
            'cells' => erp_list_export_account(array(
                'name' => pg_list_cell('<a href="' . h('edit_erp_account.php?id=' . $id . '&send_to=' . urlencode($list_url)) . '" class="' . trim('pg-link-body-emphasis' . $status_class) . '" data-pg-open>' . h($account['title']) . '</a>' . $output_edoc_flag, 'align-middle text-wrap text-break'),
                'kind' => pg_list_cell(h($kind_labels[$account['kind']] ?? $account['kind'])),
                'contact' => pg_list_cell($output_contact),
                'tax_number' => pg_list_cell(h($account['tax_number']), 'align-middle text-nowrap'),
                'city' => pg_list_cell(h($account['city'])),
                'balance' => pg_list_cell(h(erp_money_out(abs($balance))) . $output_balance_fc, 'align-middle ' . $balance_class),
                'direction' => pg_list_cell(h($balance_side) . $output_deposit_flag . $output_credit_flag),
                'actions' => pg_list_cell(erp_drawer_button($id)),
            ), $account),
        );
    }

    return $rows;
}

/**
 * The accounts list as the list table driver's source
 * (includes/fn/list_table.php), for the screen, the rows action and the
 * export. It is the screen's gate too (pg_erp_account_list_allowed()), asked
 * on every batch.
 *
 * @param array $user   the signed-in user
 * @param array $params the list's parameters: 'filter'
 * @return array|null pg_list_table_source(), or null when the user may not
 *                    open the list
 */
function pg_erp_account_list_source($user, $params)
{
    if (!pg_erp_account_list_allowed($user)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/drawer.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/list_export.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

    $filter = pg_erp_account_list_filter(is_array($params) ? ($params['filter'] ?? '') : '');
    $credit_ready = erp_credit_ready();
    $contacts_access = validate_contacts_access($user, true);
    // The rows after the first batch are built by another address, so the way
    // back is written out instead of read from the request.
    $list_url = PATH . SOFTWARE_DIRECTORY . '/erp_accounts.php' . (($filter !== '') ? '?filter=' . $filter : '');
    $where = '1 = 1';

    if ($filter === 'over_limit') {
        $where = pg_erp_account_list_over_sql($credit_ready);
    } elseif ($filter === 'edoc') {
        $edoc_gaps = pg_erp_account_list_edoc_gaps();
        $where = $edoc_gaps ? 'erp_accounts.id IN (' . implode(',', array_merge(...array_values($edoc_gaps))) . ')' : '1 = 0';
    } elseif ($filter === 'address') {
        $address_ids = pg_erp_account_list_address_ids();
        $where = $address_ids ? 'erp_accounts.id IN (' . implode(',', $address_ids) . ')' : '1 = 0';
    } elseif ($filter === 'postal') {
        $postal_ids = pg_erp_account_list_postal_ids();
        $where = $postal_ids ? 'erp_accounts.id IN (' . implode(',', $postal_ids) . ')' : '1 = 0';
    }

    $columns = pg_erp_account_list_columns($credit_ready, erp_tax_id_label());
    $state = pg_list_state('erp_accounts', pg_list_table_sort_columns(pg_list_table_columns($columns)), pg_erp_account_list_default_sort());

    return pg_list_table_source(array(
        'list' => 'erp_accounts',
        'records' => 'erp_account',
        'columns' => $columns,
        'from' => pg_erp_account_list_from(),
        'where' => $where,
        'id' => 'erp_accounts.id',
        'id_order' => 'asc',
        'select' => pg_erp_account_list_card_sql() . ', erp_accounts.status, erp_accounts.currency, erp_accounts.balance, erp_accounts.balance_fc, '
            . ($credit_ready ? 'erp_accounts.credit_limit, ' : '') . 'contacts.id AS live_contact_id'
            . ($credit_ready ? erp_credit_held_select() : ''),
        'search' => pg_erp_account_list_search(array(
            'credit_ready' => $credit_ready,
            'separators' => erp_number_separators(),
            'base' => erp_currency_marks(erp_base_currency()),
            'foreign' => pg_erp_account_list_foreign(),
        )),
        'page' => 'pg_erp_account_list_page',
        'levels' => $state['sorts'],
        'created' => 'erp_accounts.created_at',
        'rows' => function ($records) use ($user, $contacts_access, $list_url) {
            return pg_erp_account_list_rows($records, $user, $contacts_access, $list_url);
        },
        'params_out' => array('filter' => $filter),
    ));
}

/**
 * The accounts, each with the contact pg_contact_of_account() answers for it.
 * The contact is joined by its key, so an account stays one row, and no
 * account is asked about on its own.
 *
 * @return string the FROM part of the list's query
 */
function pg_erp_account_list_from()
{
    $since = pg_contact_since_all();
    $again = $since ? implode(',', array_keys($since)) : '0';
    $theirs = $since ? array_merge(array(0), ...array_values(pg_contact_accounts_all(array_keys($since)))) : array(0);

    return "erp_accounts LEFT JOIN contacts ON contacts.id = erp_accounts.contact_id AND (erp_accounts.id IN (" . implode(',', $theirs) . ")
        OR (contacts.id NOT IN (" . $again . ") AND EXISTS (SELECT 1 FROM erp_accounts named WHERE named.id = contacts.erp_account_id AND named.contact_id = contacts.id)))";
}

/**
 * The sort a first visit opens with.
 *
 * @return array array('sort', 'order')
 */
function pg_erp_account_list_default_sort()
{
    return array('sort' => 'name', 'order' => 'asc');
}
