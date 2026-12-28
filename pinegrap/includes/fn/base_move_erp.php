<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The ERP's part of the move to another base currency (base_move.php).
 *
 * A document, a ledger row and a till movement keep their currency, their
 * own amounts, their date and their number. What is kept in the base is
 * expressed in the new one: every *_base figure and every exchange rate
 * times the move's rate, row by row, whatever currency the row names and
 * whether or not its period is closed. No dated entry is written, so nothing
 * passes the period lock and the lock is not moved. A row or a till without
 * a currency was in the old base and gets its code; an account's balance is
 * added up again from its converted rows.
 *
 * The part takes the rows there are when it begins. No writer of the ERP
 * adds one between the opening of the move and the end of this part:
 * erp_tx_begin() asks pg_base_move_erp_refusal(), which reads the move's
 * record under a shared lock, so a move is not opened either while a
 * document is being written. A request that began before the change still
 * counts in the old base and is refused afterwards too.
 *
 * When the ERP holds a row of the old base its foreign currency is switched
 * on at the end, with the old base among the allowed currencies: switched
 * off, a receipt in the new base would close an old invoice one to one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Bytes of JSON the writes of one batch may take: the record they are kept
// in (config_text, 65,535 bytes) holds the rest of the move too.
define('PG_BASE_MOVE_ERP_BYTES', 48000);

// The highest converted amount: whole numbers are exact in a float up to it.
define('PG_BASE_MOVE_ERP_MAX', 9007199254740991);

/**
 * The tables, in the order they are converted.
 *   key    the key column, 'id' when not named
 *   code   the row names its currency; empty means the old base
 *   rate   the row keeps a rate to the base
 *   plain  figures in the base, rounded also to 0: a balance is their sum
 *   unit   costs and figures without a currency: never 0 from one that was not
 *   fine   those of 'unit' kept in two columns, hundredths => millionths
 *          (erp_price_pair()): moved together, with every decimal
 *   millionths  costs kept in millionths alone; NULL where there is none
 *   settings  the row is no document: it does not ask for foreign currency
 * The accounts are last: their balances are added up from the ledger.
 *
 * @return array  table => description
 */
function pg_base_move_erp_tables()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_cost.php');

    $fine = function (array $columns) {
        $pairs = array();

        foreach ($columns as $column) {
            $pairs += pg_stock_cost_fine($column) ? array($column => $column . '_fine') : array();
        }

        return $pairs;
    };

    return array(
        'erp_cash_accounts' => array('code' => true),
        'erp_cash_transactions' => array('code' => true, 'rate' => true, 'plain' => array('amount_base')),
        'erp_invoices' => array('code' => true, 'rate' => true, 'plain' => array('grand_total_base')),
        'erp_account_transactions' => array('code' => true, 'rate' => true, 'plain' => array('amount_base')),
        'erp_settlements' => array('plain' => array('amount_base')),
        'erp_cheques' => array('code' => true, 'plain' => array('amount_base')),
        'erp_expenses' => array('code' => true, 'rate' => true, 'plain' => array('net_base', 'tax_base', 'total_base')),
        'erp_quotes' => array('code' => true, 'rate' => true, 'plain' => array('grand_total_base')),
        'erp_purchase_orders' => array('code' => true, 'rate' => true, 'plain' => array('grand_total_base')),
        'erp_expense_recurrences' => array('code' => true),
        'erp_invoice_recurrences' => array('code' => true),
        'erp_edoc_inbox' => array('code' => true, 'settings' => true),
        'erp_product_costs' => array('key' => 'product_id', 'unit' => array('avg_cost', 'last_cost'), 'fine' => $fine(array('avg_cost', 'last_cost'))),
        'erp_stock_moves' => array('unit' => array('cost_total', 'unit_cost'), 'fine' => $fine(array('unit_cost')),
            'millionths' => pg_schema_has('erp_stock_moves', 'average_before_fine') ? array('average_before_fine') : array()),
        // What went into a make and what came out of it (erp_makes).
        'erp_make_items' => array('unit' => array('cost_total')),
        // What the parts of a set cost when it was sold. Their unit_price,
        // and the kept_amount of a returned set's part
        // (order_return_item_parts), are in the order's own currency as its
        // lines are, and the move leaves an order's amounts as they are.
        'order_item_components' => array('unit' => array('unit_cost')),
        'erp_reconciliation_log' => array('unit' => array('balance_base')),
        'erp_accounts' => array('code' => true),
    );
}

/**
 * A figure of a ledger, a till or a document in the new base: rounded to the
 * currency's smallest unit, also to 0. Pure.
 *
 * @param int|string   $minor
 * @param float|string $rate
 * @param string       $code  the new base's code
 * @return int
 */
function pg_base_move_erp_amount($minor, $rate, $code)
{
    return (int) pg_round_to_step((int) round((int) $minor * (float) $rate), pg_currency_minor_step($code));
}

/**
 * A unit cost kept in two columns, in the new base: the exact cost times the
 * rate, to the millionth the columns hold, so what the stock is worth moves at
 * the rate alone. A cost of whole hundredths gets its decimals too. Never 0
 * from one that was not; a unit cost keeps its fraction in a currency without
 * decimals as well. Pure.
 *
 * @param int|string   $cost  hundredths
 * @param int|string   $fine  millionths, 0 for a cost of whole hundredths
 * @param float|string $rate
 * @return array  hundredths, millionths
 */
function pg_base_move_erp_cost($cost, $fine, $rate)
{
    // The gate every file under includes/erp/ checks; the ERP's bootstrap
    // defines it the same way.
    if (!defined('PG_ERP_ENTRY')) {
        define('PG_ERP_ENTRY', true);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');

    $units = erp_price_millionths(erp_price_exact(array('cost' => $cost, 'cost_fine' => $fine), 'cost'));
    $moved = round($units * (float) $rate);

    if (($moved == 0) && ($units != 0)) {
        $moved = ($units < 0) ? -1 : 1;
    }

    // Past the reach of the fine column a cost has no decimals to keep.
    if (abs($moved) >= ERP_MAX_FINE_PRICE * 1000000) {
        return array((int) round($units / 10000 * (float) $rate), 0);
    }

    return array_values(erp_price_pair(erp_price_from_units($moved, 6)));
}

/**
 * A cost kept in millionths alone, in the new base. Never 0 from one that was
 * not. Pure.
 *
 * @param int|string   $cost
 * @param float|string $rate
 * @return int
 */
function pg_base_move_erp_millionths($cost, $rate)
{
    $moved = (int) round((int) $cost * (float) $rate);

    return (($moved === 0) && ((int) $cost !== 0)) ? 1 : $moved;
}

/**
 * What a row had and what it gets. A row that already reads right (no
 * currency to name, no figure) gives an empty 'set'. Pure.
 *
 * @param string $table
 * @param array  $row   the columns pg_base_move_erp_columns() names
 * @param array  $move  old, new, rate
 * @return array  was, set
 */
function pg_base_move_erp_values($table, array $row, array $move)
{
    $about = pg_base_move_erp_tables()[$table];
    $was = array();
    $set = array();

    if (!empty($about['code']) && (trim((string) $row['currency']) === '')) {
        $was['currency'] = (string) $row['currency'];
        $set['currency'] = $move['old'];
    }

    if (!empty($about['rate']) && ((float) $row['exchange_rate'] > 0)) {
        $was['exchange_rate'] = (string) $row['exchange_rate'];
        $set['exchange_rate'] = pg_store_currency_rate_text((float) $row['exchange_rate'] * (float) $move['rate']);
    }

    foreach ($about['plain'] ?? array() as $column) {
        $was[$column] = (int) $row[$column];
        $set[$column] = pg_base_move_erp_amount($row[$column], $move['rate'], $move['new']);
    }

    foreach ($about['unit'] ?? array() as $column) {
        $fine = $about['fine'][$column] ?? '';
        $was[$column] = (int) $row[$column];

        // Both columns are searched for in the write, so a cost written since
        // the plan never ends as half of each.
        if (($fine !== '') && array_key_exists($fine, $row)) {
            $was[$fine] = (int) $row[$fine];
            list($set[$column], $set[$fine]) = pg_base_move_erp_cost($row[$column], $row[$fine], $move['rate']);
            continue;
        }

        $set[$column] = pg_base_move_amount($row[$column], $move['rate'], $move['new']);
    }

    foreach ($about['millionths'] ?? array() as $column) {
        if (($row[$column] ?? null) === null) {
            continue;
        }

        $was[$column] = (int) $row[$column];
        $set[$column] = pg_base_move_erp_millionths($row[$column], $move['rate']);
    }

    // An expense's net is its total less its tax, as when it was saved.
    if (isset($set['net_base']) && ((int) $row['net_base'] === (int) $row['total_base'] - (int) $row['tax_base'])) {
        $set['net_base'] = $set['total_base'] - $set['tax_base'];
    }

    foreach ($set as $column => $value) {
        if ((string) $value === (string) $was[$column]) {
            unset($set[$column]);
        }
    }

    return array('was' => $was, 'set' => $set);
}

/**
 * Whether a row is a record of the old base, for which the ERP's foreign
 * currency has to be on. Pure.
 *
 * @param string $table
 * @param array  $row
 * @param array  $move
 * @return bool
 */
function pg_base_move_erp_row_is_old($table, array $row, array $move)
{
    $about = pg_base_move_erp_tables()[$table];

    return !empty($about['code']) && empty($about['settings'])
        && in_array(strtoupper(trim((string) $row['currency'])), array('', $move['old']), true);
}

/**
 * The writes of the rows read, rows with the same values in one, as many as
 * fit the record. Pure.
 *
 * @param string $table
 * @param array  $rows   each with 'id' (the key), its columns and 'again'
 *                       (planned in an earlier batch: not counted twice)
 * @param array  $move
 * @param int    $bytes  JSON the writes may take
 * @return array  writes, counts, taken (how many of the rows), old (one of
 *                them is of the old base)
 */
function pg_base_move_erp_writes($table, array $rows, array $move, $bytes = PG_BASE_MOVE_ERP_BYTES)
{
    $about = pg_base_move_erp_tables()[$table];
    $writes = array();
    $counts = array();
    $size = 0;
    $taken = 0;
    $old = false;

    foreach ($rows as $row) {
        $values = ($table === 'erp_accounts')
            ? pg_base_move_erp_account_values($row, $move)
            : pg_base_move_erp_values($table, $row, $move);

        if ($values['set'] !== array()) {
            $key = implode('|', $values['was']) . '>' . implode('|', $values['set']);
            $size += strlen((string) $row['id']) + 1;

            if (!isset($writes[$key])) {
                $write = array('table' => $table, 'ids' => array()) + $values;

                if (isset($about['key'])) {
                    $write['key'] = $about['key'];
                }

                $size += strlen((string) json_encode($write)) + 1;
            }

            // The first row always goes in, or the place would never move.
            if (($size > (int) $bytes) && ($taken > 0)) {
                break;
            }

            if (!isset($writes[$key])) {
                $writes[$key] = $write;
            }

            $writes[$key]['ids'][] = (int) $row['id'];

            if (empty($row['again'])) {
                $counts[$table] = ($counts[$table] ?? 0) + 1;
            }
        }

        $old = $old || pg_base_move_erp_row_is_old($table, $row, $move);
        $taken++;
    }

    return array('writes' => array_values($writes), 'counts' => $counts, 'taken' => $taken, 'old' => $old);
}

/**
 * An account's balances from its converted ledger, and its currency when it
 * had none. Pure.
 *
 * @param array $row   currency, balance, balance_fc, ledger, ledger_fc
 * @param array $move
 * @return array  was, set
 */
function pg_base_move_erp_account_values(array $row, array $move)
{
    $values = pg_base_move_erp_values('erp_accounts', $row, $move);

    foreach (array('balance' => 'ledger', 'balance_fc' => 'ledger_fc') as $column => $sum) {
        if ((int) $row[$column] !== (int) $row[$sum]) {
            $values['was'][$column] = (int) $row[$column];
            $values['set'][$column] = (int) $row[$sum];
        }
    }

    return $values;
}

/**
 * The columns a table's rows are read with. Pure.
 *
 * @param string $table
 * @return array
 */
function pg_base_move_erp_columns($table)
{
    $about = pg_base_move_erp_tables()[$table];

    return array_merge(
        empty($about['code']) ? array() : array('currency'),
        empty($about['rate']) ? array() : array('exchange_rate'),
        $about['plain'] ?? array(),
        $about['unit'] ?? array(),
        array_values($about['fine'] ?? array()),
        $about['millionths'] ?? array()
    );
}

/**
 * Whether what a table holds could not be stored in the new base. Pure.
 *
 * @param float|int|string $amount  its highest figure
 * @param float|string     $high    its highest rate, 0 for none
 * @param float|string     $low     its lowest rate above 0, 0 for none
 * @param float|string     $rate    the move's
 * @return bool
 */
function pg_base_move_erp_too_large($amount, $high, $low, $rate)
{
    if ((float) $amount * (float) $rate > PG_BASE_MOVE_ERP_MAX) {
        return true;
    }

    foreach (array($high, $low) as $kept) {
        if (((float) $kept > 0) && (pg_store_currency_rate_storable((float) $kept * (float) $rate) === '')) {
            return true;
        }
    }

    return false;
}

/**
 * The first place, before the first table. The rows are counted off when the
 * part begins: until then an entry that was being saved may still arrive.
 *
 * @param array $move  old, new, rate
 * @return array|string|null  table ('' before the first, 'fx' after the
 *                            last), before (keys below it are still to read),
 *                            tops (table => keys below it are older than the
 *                            move), old (1 when a row of the old base was
 *                            met); a text when a figure would not fit; null
 *                            when a read failed
 */
function pg_base_move_erp_start(array $move)
{
    $tops = array();

    foreach (pg_base_move_erp_tables() as $table => $about) {
        if (!pg_schema_has($table)) {
            continue;
        }

        $asked = array("MAX(" . ($about['key'] ?? 'id') . ")");
        $asked[] = empty($about['rate']) ? "0" : "MAX(exchange_rate)";
        $asked[] = empty($about['rate']) ? "0" : "MIN(IF(exchange_rate > 0, exchange_rate, NULL))";

        foreach (array_merge($about['plain'] ?? array(), $about['unit'] ?? array()) as $column) {
            $asked[] = "MAX(ABS(" . $column . "))";
        }

        $result = db_q("SELECT " . implode(', ', $asked) . " FROM " . $table);

        if (!($result instanceof mysqli_result)) {
            return null;
        }

        $row = mysqli_fetch_row($result);
        $tops[$table] = (int) $row[0] + 1;

        if (pg_base_move_erp_too_large(max(array_map('floatval', array_merge(array(0), array_slice($row, 3)))), (float) $row[1], (float) $row[2], $move['rate'])) {
            return lang(array(
                'string' => 'The shop cannot move to {var:1}: at this rate an accounting figure or exchange rate would be higher or lower than what can be stored.',
                'vars' => array($move['new']),
            ));
        }
    }

    return array('table' => '', 'before' => 0, 'tops' => $tops, 'old' => 0);
}

/**
 * The place at the first row of the table after this one; 'fx' after the
 * last. Pure.
 *
 * @param array $place
 * @return array
 */
function pg_base_move_erp_next(array $place)
{
    $tables = array_keys($place['tops']);
    $next = ($place['table'] === '') ? 0 : (int) array_search($place['table'], $tables, true) + 1;

    $place['table'] = $tables[$next] ?? 'fx';
    $place['before'] = $place['tops'][$place['table']] ?? 0;

    return $place;
}

/**
 * The next batch (base_move.php). A table is left only by a batch that read
 * nothing and had no row to try again: until then the record's "again" is of
 * the place's table.
 *
 * @param array $move
 * @param array $place  pg_base_move_erp_start()
 * @param array $again  keys of rows changed between a plan and its write
 * @param int   $limit
 * @return array|null
 */
function pg_base_move_erp_plan(array $move, array $place, array $again, $limit)
{
    $batch = array('writes' => array(), 'place' => $place, 'done' => false, 'counts' => array());

    if ($place === array()) {
        // The part joined the move after it was opened.
        $batch['place'] = pg_base_move_erp_start($move);

        return is_array($batch['place']) ? $batch : null;
    }

    if ($place['table'] === '') {
        $batch['place'] = pg_base_move_erp_begin($place);

        return ($batch['place'] === null) ? null : $batch;
    }

    if ($place['table'] === 'fx') {
        return pg_base_move_erp_fx($move, $batch);
    }

    $table = $place['table'];
    $rows = pg_base_move_erp_read($table, $move, (int) $place['before'], $again, (int) $limit);

    if ($rows === null) {
        return null;
    }

    if (($rows === array()) && ($again === array())) {
        $batch['place'] = pg_base_move_erp_next($place);

        return $batch;
    }

    // Rows tried again come alone and are not cut: they fitted before.
    $built = pg_base_move_erp_writes($table, $rows, $move, ($again === array()) ? PG_BASE_MOVE_ERP_BYTES : PHP_INT_MAX);

    if ($again === array()) {
        $place['before'] = (int) $rows[$built['taken'] - 1]['id'];
    }

    $place['old'] = ($built['old'] || !empty($place['old'])) ? 1 : 0;

    return array('writes' => $built['writes'], 'place' => $place, 'done' => false, 'counts' => $built['counts']);
}

/**
 * The place at the first table, with the rows there are now: no writer of
 * the ERP was let through since the move was opened. A table that holds no
 * figure of the base keeps the rows it had at the opening, as what names no
 * currency since then is of the new base.
 *
 * @param array $place
 * @return array|null  null when a read failed
 */
function pg_base_move_erp_begin(array $place)
{
    $tables = pg_base_move_erp_tables();

    foreach (array_keys($place['tops']) as $table) {
        if (!isset($tables[$table]['plain']) && !isset($tables[$table]['unit'])) {
            continue;
        }

        $result = db_q("SELECT MAX(" . ($tables[$table]['key'] ?? 'id') . ") FROM " . $table);

        if (!($result instanceof mysqli_result)) {
            return null;
        }

        $place['tops'][$table] = (int) mysqli_fetch_row($result)[0] + 1;
    }

    return pg_base_move_erp_next($place);
}

/**
 * Rows of a table from a key down, or the ones to try again.
 *
 * @param string $table
 * @param array  $move
 * @param int    $before
 * @param array  $again
 * @param int    $limit
 * @return array|null  rows, the key as 'id'; null when the read failed
 */
function pg_base_move_erp_read($table, array $move, $before, array $again, $limit)
{
    $key = pg_base_move_erp_tables()[$table]['key'] ?? 'id';
    $columns = array_merge(array($key . " AS id"), pg_base_move_erp_columns($table));
    $params = array();

    if ($table === 'erp_accounts') {
        // The sums of erp_account_refresh_balance() (includes/erp/ledger.php).
        $sum = "(SELECT COALESCE(SUM(IF(direction = 'debit', %1\$s, -%1\$s)), 0) FROM erp_account_transactions
            WHERE account_id = erp_accounts.id%2\$s)";
        $columns[] = "balance";
        $columns[] = "balance_fc";
        $columns[] = sprintf($sum, 'amount_base', '') . " AS ledger";
        $columns[] = sprintf($sum, 'amount', " AND erp_account_transactions.currency = IF(erp_accounts.currency = '', ?, erp_accounts.currency)") . " AS ledger_fc";
        $params[] = $move['old'];
    }

    $where = $key . " IN (" . implode(', ', array_map('intval', $again)) . ")";

    if ($again === array()) {
        $where = $key . " < ? ORDER BY " . $key . " DESC LIMIT " . max(1, (int) $limit);
        $params[] = (int) $before;
    }

    $result = db_q("SELECT " . implode(', ', $columns) . " FROM " . $table . " WHERE " . $where, $params);

    if (!($result instanceof mysqli_result)) {
        return null;
    }

    $rows = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row + array('again' => ($again !== array()));
    }

    return $rows;
}

/**
 * The currencies the ERP allows once the old base is one of them. The new
 * base is no foreign currency any more and gives way when the column would
 * be too short (64 characters). Pure.
 *
 * @param string $codes  config.erp_fx_currencies
 * @param string $old
 * @param string $new
 * @return string
 */
function pg_base_move_erp_fx_codes($codes, $old, $new)
{
    $codes = array_filter(array_map('trim', explode(',', strtoupper((string) $codes))));
    $codes = array_values(array_unique(array_merge(array($old), $codes)));

    if (strlen(implode(',', $codes)) > 64) {
        $codes = array_slice(array_values(array_diff($codes, array($new))), 0, 16);
    }

    return implode(',', $codes);
}

/**
 * The last steps: with a row of the old base in the ERP its foreign currency
 * is switched on. What was stored is noted in one batch and written in the
 * next, so a run that ends between the two still knows what it changed; the
 * write itself may be made twice.
 *
 * @param array $move
 * @param array $batch  an empty batch of this place
 * @return array|null
 */
function pg_base_move_erp_fx(array $move, array $batch)
{
    if (empty($batch['place']['old'])) {
        return array('done' => true) + $batch;
    }

    $result = db_q("SELECT erp_fx_enabled, erp_fx_currencies FROM config LIMIT 1");
    $row = ($result instanceof mysqli_result) ? mysqli_fetch_assoc($result) : null;

    if (!is_array($row)) {
        return null;
    }

    if (!isset($batch['place']['off'])) {
        $batch['place']['off'] = ((int) $row['erp_fx_enabled'] === 1) ? 0 : 1;

        return $batch;
    }

    if (!db_q("UPDATE config SET erp_fx_enabled = 1, erp_fx_currencies = ?", array(pg_base_move_erp_fx_codes($row['erp_fx_currencies'], $move['old'], $move['new'])))) {
        return null;
    }

    return array('done' => true, 'counts' => array('fx' => (int) $batch['place']['off'])) + $batch;
}

/**
 * The tables as the Site Log names them.
 *
 * @return array  table => name
 */
function pg_base_move_erp_names()
{
    return array(
        'erp_cash_accounts' => lang('Tills'),
        'erp_cash_transactions' => lang('Till movements'),
        'erp_invoices' => lang('Invoices'),
        'erp_account_transactions' => lang('Account movements'),
        'erp_settlements' => lang('Allocations'),
        'erp_cheques' => lang('Cheques and notes'),
        'erp_expenses' => lang('Expenses'),
        'erp_quotes' => lang('Quotes'),
        'erp_purchase_orders' => lang('Purchase orders'),
        'erp_expense_recurrences' => lang('Repeating expenses'),
        'erp_invoice_recurrences' => lang('Repeating invoices'),
        'erp_edoc_inbox' => lang('Incoming e-invoices'),
        'erp_product_costs' => lang('Product costs'),
        'order_item_components' => lang('Product costs'),
        'erp_stock_moves' => lang('Stock moves'),
        'erp_make_items' => lang('Goods made and used'),
        'erp_reconciliation_log' => lang('Reconciliation letters'),
        'erp_accounts' => lang('Accounts'),
    );
}

/**
 * How many records the part would write now, for the question before a move.
 * Reads only.
 *
 * @return array  table => rows
 */
function pg_base_move_erp_ahead()
{
    $counts = array();

    foreach (pg_base_move_erp_tables() as $table => $about) {
        if (!pg_schema_has($table)) {
            continue;
        }

        $where = empty($about['code']) ? array() : array("currency = ''");

        if (!empty($about['rate'])) {
            $where[] = "exchange_rate > 0";
        }

        foreach (array_merge($about['plain'] ?? array(), $about['unit'] ?? array(), $about['millionths'] ?? array()) as $column) {
            $where[] = $column . " <> 0";
        }

        $counts[$table] = (int) db_value("SELECT COUNT(*) FROM " . $table . " WHERE " . implode(' OR ', $where));
    }

    return array_filter($counts);
}

/**
 * The part's line of the Site Log, kept in the ERP's audit trail too.
 *
 * @param array $move
 * @param array $counts  table => rows; fx is 1 when foreign currency was
 *                       switched on
 * @return string
 */
function pg_base_move_erp_log(array $move, array $counts)
{
    $names = pg_base_move_erp_names();
    $told = array();

    foreach ($names as $table => $name) {
        if (!empty($counts[$table])) {
            $told[] = $name . ' ' . (int) $counts[$table];
        }
    }

    $text = pg_log_lang(array(
        'string' => 'Move from {var:1} to {var:2}, accounting records expressed in {var:2} at the rate {var:3}: {var:4}.',
        'vars' => array($move['old'], $move['new'], $move['rate'], ($told === array()) ? '0' : implode(', ', $told)),
    ));

    if (!empty($counts['fx'])) {
        $text .= ' ' . pg_log_lang(array(
            'string' => 'Foreign-currency invoices and accounts were switched on in the Accounting settings, with {var:1} allowed on documents, because the older records are in {var:1}.',
            'vars' => array($move['old']),
        ));
    }

    if (class_exists('db') && !empty(db::$con)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
        erp_audit_write(array('event' => 'log', 'description' => $text, 'detail' => $counts));
    }

    return $text;
}

/**
 * Whether an ERP entry may not be written now. Pure.
 *
 * @param array|null $move  the move's record
 * @param string     $base  the base this request counts in
 * @return string  'open' while a move is under way and this part is not
 *                 through; 'old' when the request may have begun before the
 *                 change of the base; '' when it may be written
 */
function pg_base_move_erp_state($move, $base)
{
    if (pg_base_move_is_open($move) && !array_key_exists('erp', $move['done'])) {
        return 'open';
    }

    return (is_array($move) && (pg_order_currency_code($base) === $move['old'])) ? 'old' : '';
}

/**
 * Why the ERP does not take an entry now, '' when it does. Asked by
 * erp_tx_begin() inside the transaction it has just opened: the shared lock
 * on the move's record keeps a move from being opened until that entry is
 * committed.
 *
 * @param bool $hold  false only asks: for what writes no transaction, or
 *                    must not be worked out from half-converted figures
 * @return string  plain text
 */
function pg_base_move_erp_refusal($hold = false)
{
    if (!pg_schema_has('config_text')) {
        return '';
    }

    $result = db_q("SELECT value FROM config_text WHERE name = 'base_currency_move'" . ($hold ? " LOCK IN SHARE MODE" : ""));

    if (!($result instanceof mysqli_result)) {
        return lang('Could not start a database transaction.');
    }

    $row = mysqli_fetch_row($result);
    $move = is_array($row) ? pg_base_move_decode((string) $row[0]) : null;
    $state = pg_base_move_erp_state($move, defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');

    if ($state === 'open') {
        return lang(array(
            'string' => 'The shop is moving from {var:1} to {var:2}, and the accounting records are being carried over. Nothing can be saved in accounting until that is done; try again in a few minutes.',
            'vars' => array($move['old'], $move['new']),
        ));
    }

    // The base may have been set back since by hand: only a request whose
    // base is not the shop's any more is refused.
    if (($state === 'old') && (pg_order_currency_code(db_value("SELECT code FROM currencies WHERE base = 1 ORDER BY id LIMIT 1")) === $move['new'])) {
        return lang(array(
            'string' => 'The base currency changed from {var:1} to {var:2} while this was being saved. Nothing was saved; try again.',
            'vars' => array($move['old'], $move['new']),
        ));
    }

    return '';
}

/**
 * What an accountant pack says about days before the shop's last move: its
 * base figures are converted ones. Pure but for lang().
 *
 * @param string     $from  the first day of the pack, Y-m-d
 * @param string     $base  the base currency now
 * @param array|null $move  the move's record, kept after its end
 * @return string  '' when there is nothing to say
 */
function pg_base_move_erp_note($from, $base, $move)
{
    if (!is_array($move) || !array_key_exists('erp', $move['done']) || ($move['new'] !== pg_order_currency_code($base))
        || ((string) $from > date('Y-m-d', (int) $move['at']))) {
        return '';
    }

    return lang(array(
        'string' => 'Until {var:1} the base currency was {var:2}. Base figures of earlier records were converted at the rate 1 {var:2} = {var:3} {var:4}; the documents\' own amounts are unchanged.',
        'vars' => array(date('Y-m-d', (int) $move['at']), $move['old'], $move['rate'], $move['new']),
    ));
}

/**
 * Whether the ERP's records were carried over to this base by the shop's
 * last move. One read a request.
 *
 * @param string $base
 * @return bool
 */
function pg_base_move_erp_carried($base)
{
    static $moved = null;

    if ($moved === null) {
        $move = pg_base_move_decode((string) pg_base_move_read());
        $moved = (is_array($move) && array_key_exists('erp', $move['done'])) ? $move['new'] : '';
    }

    return ($moved !== '') && ($moved === pg_order_currency_code($base));
}
