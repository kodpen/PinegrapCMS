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
 *   settings  the row is no document: it does not ask for foreign currency
 * The accounts are last: their balances are added up from the ledger.
 *
 * @return array  table => description
 */
function pg_base_move_erp_tables()
{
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
        'erp_product_costs' => array('key' => 'product_id', 'unit' => array('avg_cost', 'last_cost')),
        'erp_stock_moves' => array('unit' => array('cost_total', 'unit_cost')),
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
        $was[$column] = (int) $row[$column];
        $set[$column] = pg_base_move_amount($row[$column], $move['rate'], $move['new']);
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
