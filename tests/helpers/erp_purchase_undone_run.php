<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Writes the purchases, returns and cancellations given as JSON in the first
 * argument through includes/erp/stock.php, on an in-memory SQLite copy of the
 * tables it reads, and prints what is left after each step, for
 * tests/erp_purchase_undone_test.php. $shop: products, documents_on,
 * components, and steps, each one of
 *   array('buy', invoice id, array(line id => array(product, quantity, net)), currency and rate)
 *   array('give back', return id, array(parent line id => quantity))
 *   array('sell', invoice id, array(line id => array(product, quantity))), array('count', product, units)
 *   array('cancel', document id), array('sql', statement), array('switch', 0 or 1)
 *   array('make', make id, array(item id => array(product, quantity)) of what went in,
 *     array(item id => array(product, quantity, cost, or null for the sum of what went in)))
 *   array('undo make', make id), for tests/erp_make_ledger_test.php
 *   array('history', seed, moves, most units a purchase brings): product 1
 *     bought and sold at random, nothing undone
 * With 'whole' every step gives the cost rows and the moves as they are stored;
 * with 'old' the columns of a cost finer than a hundredth are not there; with
 * 'no_before' those of the average from before a return.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$shop = json_decode((string) $argv[1], true);

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_ERP_ENTRY', true);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

foreach (array(
    'products' => 'id INTEGER PRIMARY KEY, inventory INTEGER DEFAULT 1, inventory_quantity INTEGER DEFAULT 0, bundle INTEGER DEFAULT 0',
    'erp_invoices' => 'id INTEGER PRIMARY KEY, direction DEFAULT \'purchase\', doc_type DEFAULT \'invoice\', order_id INTEGER DEFAULT 0, issue_date, currency DEFAULT \'TRY\', exchange_rate REAL DEFAULT 1',
    'erp_invoice_items' => 'id INTEGER PRIMARY KEY, invoice_id INTEGER, line_no INTEGER DEFAULT 1, product_id INTEGER, quantity REAL, line_total INTEGER DEFAULT 0, discount_amount INTEGER DEFAULT 0, parent_line_id INTEGER DEFAULT 0, order_id INTEGER DEFAULT 0',
    'erp_invoice_item_components' => 'id INTEGER PRIMARY KEY, invoice_id INTEGER, line_id INTEGER, product_id INTEGER, quantity INTEGER',
    'erp_make_items' => 'id INTEGER PRIMARY KEY, make_id INTEGER, product_id INTEGER, direction, quantity REAL',
    'stock_locations' => 'id INTEGER PRIMARY KEY, name DEFAULT \'L\', address DEFAULT \'\', enabled INTEGER DEFAULT 1, is_default INTEGER DEFAULT 0, sort_order INTEGER DEFAULT 0, closed_to_sale INTEGER DEFAULT 0',
    'product_stock' => 'product_id INTEGER, location_id INTEGER, quantity INTEGER',
    'supplier_feed_items' => 'product_id INTEGER, active INTEGER DEFAULT 1, dismissed INTEGER DEFAULT 0',
    'orders' => 'id INTEGER PRIMARY KEY, status DEFAULT \'complete\', order_date INTEGER DEFAULT 0',
    'order_items' => 'id INTEGER PRIMARY KEY, order_id INTEGER, product_id INTEGER, quantity INTEGER, saved_for_later INTEGER DEFAULT 0',
    'order_item_components' => 'order_item_id INTEGER, product_id INTEGER, quantity INTEGER',
    'erp_stock_counts' => 'id INTEGER PRIMARY KEY, status, applied_at INTEGER',
    'erp_stock_count_items' => 'count_id INTEGER, product_id INTEGER',
    'order_refunds' => 'order_id INTEGER',
    'erp_product_costs' => 'product_id INTEGER PRIMARY KEY, avg_cost INTEGER DEFAULT 0, costed_quantity REAL DEFAULT 0, last_cost INTEGER DEFAULT 0, last_cost_date DEFAULT \'0000-00-00\', last_move_id INTEGER DEFAULT 0, updated_at INTEGER DEFAULT 0',
    'erp_stock_moves' => 'id INTEGER PRIMARY KEY, product_id INTEGER, invoice_id INTEGER, line_id INTEGER, kind, direction, quantity REAL, cost_total INTEGER, unit_cost INTEGER,'
        . ' stock_wanted INTEGER, stock_applied INTEGER DEFAULT 0, stock_after INTEGER DEFAULT 0, reverses_id INTEGER DEFAULT 0, doc_date, created_by INTEGER, created_at INTEGER, UNIQUE (kind, line_id, product_id)',
) as $table => $columns) {
    $pdo->exec('CREATE TABLE ' . $table . ' (' . $columns . ')');
}

foreach (array('avg_cost_fine' => 'erp_product_costs', 'last_cost_fine' => 'erp_product_costs', 'unit_cost_fine' => 'erp_stock_moves') as $column => $table) {
    $pdo->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $column . ' INTEGER DEFAULT 0');
}

foreach (array('average_before_fine', 'average_before_units') as $column) {
    $pdo->exec('ALTER TABLE erp_stock_moves ADD COLUMN ' . $column . ' DEFAULT NULL');
}

$changed = 0;

function erp_query($sql)
{
    global $pdo, $changed;

    // MySQL's INSERT … SET a = '1', b = '2' in the words SQLite knows.
    if (preg_match('/^INSERT (?:IGNORE )?INTO (\w+) SET\s+(.*)$/s', $sql, $insert)) {
        preg_match_all("/(\w+) = ('[^']*'|\d+)/", $insert[2], $sets);
        $sql = 'INSERT IGNORE INTO ' . $insert[1] . ' (' . implode(', ', $sets[1]) . ') VALUES (' . implode(', ', $sets[2]) . ')';
    }

    $changed = (int) $pdo->exec(str_replace('INSERT IGNORE', 'INSERT OR IGNORE', $sql));

    return true;
}

function db_items($sql)
{
    global $pdo;

    return $pdo->query(str_replace(' FOR UPDATE', '', $sql))->fetchAll(PDO::FETCH_ASSOC);
}

function db_item($sql)
{
    return db_items($sql)[0] ?? '';
}

function db_values($sql)
{
    global $pdo;

    return $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN);
}

function db_value($sql)
{
    global $pdo, $shop;

    if (strpos($sql, 'erp_stock_documents') !== false) {
        return empty($shop['documents_on']) ? 0 : 1;
    }

    // MySQL's IF(a, b, c) is a CASE in SQLite.
    $value = $pdo->query((string) preg_replace('/\bIF\(([^,()]+), ([^,()]+), ([^,()]+)\)/', 'CASE WHEN $1 THEN $2 ELSE $3 END', $sql))->fetchColumn();

    return ($value === false) ? '' : $value;
}

function escape($value) { return str_replace("'", "''", (string) $value); }
function waf_table_has_column() { return true; }
function pg_schema_has($table, $column = '')
{
    global $shop;

    if (($column === 'average_before_fine') && !empty($shop['no_before'])) {
        return false;
    }

    return ($table !== 'erp_order_profit') && (empty($shop['old']) || (substr($column, -5) !== '_fine'));
}
function pg_bundles_ready() { return true; }
function pg_bundle_items() { return array(); }
function pg_order_item_active_sql() { return ''; }
function pg_returns_ready() { return false; }
function erp_document_in_base($invoice) { return ($invoice['currency'] === 'TRY'); }

if (empty($shop['locations'])) {
    function pg_stock_has_locations() { return false; }
} else {
    // location id => what its row says beside the id.
    foreach ($shop['locations'] as $id => $row) {
        $pdo->exec('INSERT INTO stock_locations (id, is_default, closed_to_sale) VALUES (' . (int) $id . ', ' . (int) ($row['is_default'] ?? 0) . ', ' . (int) ($row['closed_to_sale'] ?? 0) . ')');
    }

    require PG_FUNCTIONS_DIR . '/includes/fn/stock_locations.php';
}

require PG_FUNCTIONS_DIR . '/includes/erp/money.php';

// The database's own functions answer for SQLite.
eval('?>' . str_replace(
    array('mysqli_affected_rows(db::$con)', 'mysqli_insert_id(db::$con)', 'static $on = null;', 'static $cache = array();'),
    array('$GLOBALS[\'changed\']', '$GLOBALS[\'pdo\']->lastInsertId()', '$on = null;', '$cache = array();'),
    (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/stock.php')));

foreach ($shop['products'] as $id => $product) {
    $pdo->prepare('INSERT INTO products (id, inventory, inventory_quantity, bundle) VALUES (?, ?, ?, ?)')
        ->execute(array($id, $product['tracked'] ?? 1, $product['stock'] ?? 0, $product['bundle'] ?? 0));
}

foreach ($shop['components'] ?? array() as $row) {
    $pdo->prepare('INSERT INTO erp_invoice_item_components (invoice_id, line_id, product_id, quantity) VALUES (?, ?, ?, ?)')->execute($row);
}

$out = array();
$line_id = 1000;

// What erp_stock_apply_pending() does to the count.
$count = function () use ($pdo) {
    foreach (db_items('SELECT * FROM erp_stock_moves WHERE stock_wanted = 1 AND stock_applied = 0') as $move) {
        $pdo->exec('UPDATE products SET inventory_quantity = MAX(0, inventory_quantity ' . (($move['direction'] === 'in') ? '+ ' : '- ') . (int) $move['quantity'] . ') WHERE id = ' . (int) $move['product_id']);
        $pdo->exec('UPDATE erp_stock_moves SET stock_applied = 1, stock_after = (SELECT inventory_quantity FROM products WHERE id = ' . (int) $move['product_id'] . ') WHERE id = ' . (int) $move['id']);
    }
};

// Issues a typed sales invoice.
$sell = function ($id, array $lines, $date) use ($pdo) {
    $pdo->prepare('INSERT INTO erp_invoices (id, direction, issue_date) VALUES (?, \'sales\', ?)')->execute(array($id, $date));

    foreach ($lines as $line => $sold) {
        $pdo->prepare('INSERT INTO erp_invoice_items (id, invoice_id, product_id, quantity) VALUES (?, ?, ?, ?)')->execute(array_merge(array($line, $id), $sold));
    }

    erp_stock_post_invoice($id);
};

foreach ($shop['steps'] as $number => $step) {
    list($what, $id) = $step;
    $date = date('Y-m-d', strtotime('2026-03-01 +' . $number . ' days'));

    if ($what === 'buy') {
        $document = ($step[3] ?? array()) + array('currency' => 'TRY', 'rate' => 1);
        $pdo->prepare('INSERT INTO erp_invoices (id, issue_date, currency, exchange_rate) VALUES (?, ?, ?, ?)')
            ->execute(array($id, $date, $document['currency'], $document['rate']));

        foreach ($step[2] as $line => $bought) {
            $pdo->prepare('INSERT INTO erp_invoice_items (id, invoice_id, product_id, quantity, line_total) VALUES (?, ?, ?, ?, ?)')
                ->execute(array_merge(array($line, $id), $bought));
        }

        erp_stock_post_invoice($id);
    } elseif ($what === 'give back') {
        $pdo->prepare('INSERT INTO erp_invoices (id, doc_type, issue_date) VALUES (?, \'return\', ?)')->execute(array($id, $date));

        foreach ($step[2] as $parent => $quantity) {
            $pdo->prepare('INSERT INTO erp_invoice_items (id, invoice_id, product_id, quantity, parent_line_id) VALUES (?, ?, 0, ?, ?)')
                ->execute(array(++$line_id, $id, $quantity, $parent));
        }

        erp_stock_post_return($id);
    } elseif ($what === 'sell') {
        $sell($id, $step[2], $date);
    } elseif ($what === 'history') {
        mt_srand($id);

        for ($move = 1; $move <= $step[2]; $move++) {
            $stock = (int) db_value('SELECT inventory_quantity FROM products WHERE id = 1');
            $document = 5000 + $move;

            if (($stock < $step[3] / 4) || (mt_rand(0, 2) === 0)) {
                $units = mt_rand(1, $step[3]);
                $pdo->exec('INSERT INTO erp_invoices (id, issue_date) VALUES (' . $document . ', \'' . $date . '\')');
                $pdo->exec('INSERT INTO erp_invoice_items (id, invoice_id, product_id, quantity, line_total) VALUES (' . $document . ', ' . $document . ', 1, ' . $units . ', '
                    . erp_price_line_total(erp_price_from_units(mt_rand(40, 400), 4), $units) . ')');
                erp_stock_post_invoice($document);
            } else {
                $sell($document, array($document => array(1, mt_rand(0, 1) ? 1 : mt_rand(1, $stock))), $date);
            }

            $count();
        }
    } elseif ($what === 'count') {
        $pdo->exec('UPDATE products SET inventory_quantity = ' . (int) $step[2] . ' WHERE id = ' . (int) $id);
        $pdo->exec('INSERT INTO erp_stock_counts (status, applied_at) VALUES (\'applied\', ' . time() . ')');
        $pdo->exec('INSERT INTO erp_stock_count_items VALUES (last_insert_rowid(), ' . (int) $id . ')');
    } elseif ($what === 'cancel') {
        erp_stock_post_cancel($id);
    } elseif ($what === 'make') {
        $sum = 0;

        foreach (array('out' => $step[2], 'in' => $step[3]) as $direction => $lines) {
            foreach ($lines as $line => $made) {
                $pdo->prepare('INSERT INTO erp_make_items (id, make_id, product_id, direction, quantity) VALUES (?, ?, ?, ?, ?)')
                    ->execute(array($line, $id, $made[0], $direction, $made[1]));
                erp_stock_record(array('product_id' => $made[0], 'invoice_id' => 0, 'line_id' => $line, 'kind' => 'make_' . $direction, 'direction' => $direction,
                    'quantity' => $made[1], 'cost_total' => ($direction === 'out') ? null : ($made[2] ?? $sum), 'stock_wanted' => erp_stock_whole($made[1]), 'doc_date' => $date));
            }

            $sum = (int) db_value("SELECT SUM(m.cost_total) FROM erp_stock_moves m INNER JOIN erp_make_items i ON i.id = m.line_id AND i.make_id = " . (int) $id . " WHERE m.kind = 'make_out'");
        }
    } elseif ($what === 'undo make') {
        foreach (db_items("SELECT m.* FROM erp_stock_moves m INNER JOIN erp_make_items i ON i.id = m.line_id AND i.make_id = " . (int) $id . "
            WHERE m.kind IN ('make_out', 'make_in') ORDER BY m.id") as $move) {
            erp_stock_record(array('kind' => 'make_undo', 'direction' => ($move['direction'] === 'in') ? 'out' : 'in', 'cost_total' => (int) $move['cost_total'],
                'unit_cost' => erp_price_exact($move, 'unit_cost'), 'reverses_id' => (int) $move['id'], 'doc_date' => $date) + $move);
        }
    } elseif ($what === 'switch') {
        $shop['documents_on'] = $id;
    } else {
        $pdo->exec($id);
    }

    $count();

    if (!empty($shop['whole'])) {
        $out[] = array('costs' => array_column(db_items('SELECT * FROM erp_product_costs'), null, 'product_id'), 'stock' => db_items('SELECT id, inventory_quantity FROM products'),
            'moves' => ($what === 'history') ? db_items('SELECT kind, SUM(cost_total) AS cost_total FROM erp_stock_moves GROUP BY kind') : db_items('SELECT * FROM erp_stock_moves ORDER BY id'));
        continue;
    }

    $left = array();

    foreach (array_keys($shop['products']) as $product_id) {
        $row = db_item('SELECT avg_cost FROM erp_product_costs WHERE product_id = ' . (int) $product_id);
        $hint = erp_stock_price_hint($product_id);
        $left[$product_id] = array(is_array($row) ? (int) $row['avg_cost'] : null, (int) ($hint['last_cost'] ?? 0));
    }

    $out[] = $left;
}

echo json_encode($out);
