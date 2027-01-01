<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the product writer of the content import, its undo and the check of a
 * file that breaks off on an in-memory SQLite copy of the tables they read, in
 * a PHP of its own so its stubs meet no other test's functions. Prints one
 * JSON object for tests/import_undone_products_test.php and
 * tests/import_cut_file_test.php.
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
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('ECOMMERCE', true);
define('PATH', '/');

$sqlite = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
$pdo = new $sqlite('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$add_function = ($sqlite === 'PDO') ? 'sqliteCreateFunction' : 'createFunction';
$pdo->$add_function('UNIX_TIMESTAMP', 'time', 0);
$pdo->$add_function('GET_LOCK', function () { return 1; }, 2);
$pdo->$add_function('RELEASE_LOCK', function () { return 1; }, 1);

foreach (array(
    'imports (id INTEGER PRIMARY KEY, kind, file_name, status, mapping, counts, report, cursor, user_id INTEGER, created_at INTEGER, started_at INTEGER, finished_at INTEGER)',
    'import_items (id INTEGER PRIMARY KEY, import_id INTEGER, kind, item_id INTEGER, source_key)',
    'recycle_bin (id INTEGER PRIMARY KEY, item_type, item_id INTEGER, original_parent_id INTEGER, deleted_at INTEGER, deleted_by INTEGER, item_data)',
    'products (id INTEGER PRIMARY KEY, name COLLATE NOCASE, short_description, address_name, enabled INTEGER, gtin, recycled INTEGER DEFAULT 0, recycled_enabled INTEGER DEFAULT 0)',
    'product_barcodes (id INTEGER PRIMARY KEY, product_id INTEGER, barcode)',
    'product_groups (id INTEGER PRIMARY KEY, name, short_description, address_name, parent_id INTEGER, display_type, enabled INTEGER, user INTEGER, timestamp INTEGER, recycled INTEGER DEFAULT 0, recycled_enabled INTEGER DEFAULT 0)',
    'products_groups_xref (product INTEGER, product_group INTEGER)',
    'short_links (id INTEGER PRIMARY KEY, name)',
    'user (user_id INTEGER PRIMARY KEY, user_role INTEGER)',
    'style (style_id INTEGER PRIMARY KEY, style_layout)',
    'custom_form_pages (page_id INTEGER)',
    'form_item_view_pages (page_id INTEGER, custom_form_page_id INTEGER, collection)',
    'shared_components (id INTEGER, system_region_config)',
) as $table) {
    $pdo->exec('CREATE TABLE ' . $table);
}

// SQLite has no INSERT ... SET: the same row as columns and values. The
// values written that way here hold no comma.
function pg_test_sql($sql)
{
    global $pdo;
    $sql = str_replace('INSERT IGNORE', 'INSERT OR IGNORE', $sql);

    if (preg_match('/^\s*(INSERT (?:OR IGNORE )?INTO \w+)\s+SET\s+(.*)$/s', $sql, $parts)) {
        $columns = array();
        $values = array();

        foreach (explode(',', $parts[2]) as $pair) {
            list($columns[], $values[]) = array_map('trim', explode('=', $pair, 2));
        }

        $sql = $parts[1] . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $values) . ')';
    }

    return $pdo->query($sql);
}
function db($sql) { return pg_test_sql($sql); }
function db_items($sql) { return pg_test_sql($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = pg_test_sql($sql)->fetch(PDO::FETCH_NUM); return $row ? $row[0] : ''; }
function db_values($sql) { return pg_test_sql($sql)->fetchAll(PDO::FETCH_COLUMN); }
function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) {
    if (!is_array($text)) { return $text; }
    foreach (array_values((array) $text['vars']) as $i => $value) { $text['string'] = str_replace('{var:' . ($i + 1) . '}', $value, $text['string']); }
    return $text['string'];
}
function pg_schema_has($table, $column = null) { return ($column === null) && ((int) db_value("SELECT COUNT(*) FROM sqlite_master WHERE name = '" . $table . "'") > 0); }
function pg_format_number($number, $decimals) { return (string) $number; }
function pg_contact_left_behind_batch($on) {}
function pg_announce($event, $data) {}
function pg_marketplace_product_changed($id) {}
function pg_audit_fetch($table, $id = 0) { return array(); }
function pg_audit_record($action, $table, $id, $before = array()) { return true; }
function pg_audit_brought($table, array $ids) { return count($ids); }
function pg_bundle_is_component($id) { return (int) $id === 40; }
function pg_catalog_bin_ready() { return true; }
function pg_catalog_live_filter($table) { return " AND (" . $table . ".recycled = '0')"; }
function pg_catalog_subtree_ids($id) { return array((int) $id); }
function pg_product_tax_class_drawn() { return false; }
function pg_products_import_decimal_cell($field, $value) { return $value; }
function pg_pb_new_product_zone_ids() { return array(); }
function prepare_rich_text_editor_content_for_input($html) { return $html; }

// The address as the site makes it unique: a taken one gets a number.
function prepare_catalog_item_address_name($address, $id = '', $type = '')
{
    $address = str_replace(' ', '_', $address);

    foreach (array('products' => 'product', 'product_groups' => 'product_group') as $table => $kind) {
        if (db_value("SELECT id FROM " . $table . " WHERE address_name = '" . e($address) . "' AND id != '" . (($kind === $type) ? (int) $id : 0) . "'")) {
            return $address . '[1]';
        }
    }

    return $address;
}

function pg_test_free_name($table, $name) { return db_value("SELECT id FROM " . $table . " WHERE name = '" . e($name) . "'") ? $name . '[1]' : $name; }

function pg_pb_create_product($row, $relations)
{
    global $pdo;
    db("INSERT INTO products (name, short_description, address_name, enabled) VALUES ('" . e(pg_test_free_name('products', $row['name'])) . "', '" . e($row['short_description']) . "',
        '" . e(prepare_catalog_item_address_name($row['short_description'])) . "', 1)");
    $id = (int) $pdo->lastInsertId();

    foreach ($relations['group_ids'] as $group_id) {
        db("INSERT INTO products_groups_xref VALUES ('" . $id . "', '" . (int) $group_id . "')");
    }

    return $id;
}

function pg_test_group($name, $short, $parent_id, $type)
{
    global $pdo;
    db("INSERT INTO product_groups (name, short_description, address_name, parent_id, display_type, enabled, user, timestamp) VALUES ('" . e(pg_test_free_name('product_groups', $name)) . "', '" . e($short) . "',
        '" . e(prepare_catalog_item_address_name($short)) . "', '" . (int) $parent_id . "', '" . $type . "', 1, 1, " . time() . ")");

    return (int) $pdo->lastInsertId();
}

function pg_catalog_variant_set_create($set, $user_id, $options)
{
    $group_id = pg_test_group($set['name'], $set['short_description'], 1, 'select');
    $ids = array();

    foreach ($set['variants'] as $variant) {
        $ids[] = pg_pb_create_product($variant, array('group_ids' => array($group_id)));
    }

    return array('group_id' => $group_id, 'product_ids' => $ids, 'errors' => array(), 'parent_note' => '');
}

function pg_assign_product_barcode($id, $barcode)
{
    if (db_value("SELECT id FROM product_barcodes WHERE barcode = '" . e($barcode) . "'")) {
        return '';
    }

    db("INSERT INTO product_barcodes (product_id, barcode) VALUES ('" . (int) $id . "', '" . e($barcode) . "')");

    return $barcode;
}
function pg_basename($path) { return basename($path); }
function pg_sheet_shortened_number($value) { return false; }
define('BARCODE_ENABLED', true);
function pg_product_feed_gtin($value) { return $value; }

// The bin and the SKU's holder are read from the module itself.
require_once(__DIR__ . '/function_text.php');
pg_test_functions_define(array('includes/fn/ecommerce.php' => array('pg_catalog_bin_statements', 'pg_catalog_bin_live_sql', 'pg_catalog_keep_ids', 'pg_catalog_product_binned', 'pg_catalog_bin_product', 'pg_catalog_bin_group', 'pg_product_name_holder')));

require PG_FUNCTIONS_DIR . '/includes/fn/importers.php';
pg_import_writer_load('product');
$out = array();

$simple = function ($sku, $name, $barcode = '') {
    return array('kind' => 'product', 'source_key' => 'k:' . $sku, 'title' => $name, 'data' => array('type' => 'simple', 'sku' => $sku, 'name' => $name, 'price' => 100, 'compare_at' => null,
        'stock' => null, 'enabled' => true, 'keywords' => '', 'description' => '', 'details' => '', 'barcode' => $barcode, 'variants' => array()));
};
$set = function ($sku, $name, $skus) use ($simple) {
    $item = $simple($sku, $name);
    $item['data']['type'] = 'variable';

    foreach ($skus as $one) {
        $item['data']['variants'][] = array('source_key' => 'k:' . $one, 'sku' => $one, 'name' => $name . ' ' . $one, 'price' => 100, 'compare_at' => null, 'stock' => null, 'enabled' => true, 'images' => array(), 'options' => array());
    }

    return $item;
};
$new_import = function ($id, $kind = 'shopify') {
    db("INSERT INTO imports VALUES ($id, '$kind', 'x.xml', 'running', '', '', '', '', 1, 1, " . time() . ", 0)");

    return array('id' => $id, 'kind' => $kind, 'user_id' => 1, 'mapping' => array('product_group' => 1));
};
$undo = function ($id) {
    db("UPDATE imports SET status = 'done', finished_at = " . time() . " WHERE id = $id");

    return pg_import_undo($id);
};
$row = function ($id) {
    $row = db_item("SELECT name, address_name, recycled FROM products WHERE id = " . (int) $id);

    // SQLite gives a number back as text before PHP 8.1.
    if (is_array($row) && isset($row['recycled'])) {
        $row['recycled'] = (int) $row['recycled'];
    }

    return $row;
};

try {
    db("INSERT INTO product_groups VALUES (1, 'top', 'top', 'top', 0, 'browse', 1, 9, 1, 0, 0)");

    // ---- Import, undo, import again ----
    $mug = $simple('MUG', 'Blue Mug', '8690000000017');
    $tee = $set('TEE', 'Tee', array('TEE-S', 'TEE-M'));
    $import = $new_import(5);
    $first = pg_import_write($import, array(5), $mug);
    $first_set = pg_import_write($import, array(5), $tee);
    $out['undo'] = $undo(5);
    $out['undone_report'] = pg_import_get(5)['report'];
    $out['mug_binned'] = $row($first['id']);

    $import = $new_import(6);
    $out['check_again'] = array(pg_import_precheck('product', $mug), pg_import_precheck('product', $tee));
    $again = pg_import_write($import, pg_import_related_ids($import), $mug);
    $again_set = pg_import_write($import, pg_import_related_ids($import), $tee);
    $out['again'] = array($again['result'], $again_set['result'], $again['reason'], $again_set['reason'], $again['counted'], $again_set['counted']);
    $out['new_mug'] = $row($again['id']);
    $out['old_mug'] = $row($first['id']);
    $out['old_mug_is_first'] = ($first['id'] !== $again['id']);
    $out['barcode_of_new'] = ((int) db_value("SELECT product_id FROM product_barcodes WHERE barcode = '8690000000017'") === (int) $again['id']);
    $out['set_names'] = db_values("SELECT name FROM products WHERE recycled = 0 AND name LIKE 'TEE%' ORDER BY id");
    $out['set_group'] = db_item("SELECT name, address_name FROM product_groups WHERE recycled = 0 AND display_type = 'select'");

    // ---- Undone and imported a third time ----
    $undo(6);
    $third = pg_import_write($new_import(7), array(7), $mug);
    $out['third'] = array($third['result'], $row($third['id'])['name']);

    // ---- A person deleted it ----
    $undo(7);
    $kept = pg_import_write($new_import(8), array(8), $simple('CUP', 'Cup'));
    pg_catalog_bin_product($kept['id'], 1);
    $cup = $simple('CUP', 'Cup');
    $out['person_seen'] = pg_import_write(pg_import_get(8), array(8), $cup)['reason'];
    $other = $new_import(9, 'woocommerce');
    $out['person_check'] = pg_import_precheck('product', $cup);
    $answer = pg_import_write($other, array(9), $cup);
    $out['person'] = array($answer['result'], $answer['reason'], $row($kept['id'])['name']);
    $answer = pg_import_write($other, array(9), $set('CUPS', 'Cups', array('CUP', 'CUP-L')));
    $out['person_left_out'] = $answer['reason'];
    $answer = pg_import_write($other, array(9), $set('CUPX', 'Cups', array('CUP')));
    $out['person_whole_set'] = array($answer['result'], $answer['reason']);

    // A product the person had deleted before the undo stays the person's.
    $undo(8);
    $out['person_then_undo'] = pg_import_write($other, array(9), $cup)['result'];

    // Restored after an undo and deleted by hand.
    $pot = $simple('POT', 'Pot');
    $made = pg_import_write($new_import(10), array(10), $pot);
    $undo(10);
    db("UPDATE products SET recycled = 0 WHERE id = " . (int) $made['id']);
    db("DELETE FROM recycle_bin WHERE item_type = 'product' AND item_id = " . (int) $made['id']);
    $out['restored'] = pg_import_precheck('product', $pot);
    pg_catalog_bin_product($made['id'], 1);
    $out['restored_deleted'] = pg_import_precheck('product', $pot);

    // ---- Pages the site cannot take ----
    $page = array('kind' => 'page', 'source_key' => 'page:1', 'title' => 'About', 'data' => array());
    $pages = $new_import(30, 'wordpress');
    $ask = function () use ($page, $pages) {
        $run = pg_import_write($pages, array(30), $page);

        return array(pg_import_precheck('page', $page, $pages), $run['result'], $run['reason']);
    };
    db("INSERT INTO user VALUES (1, 2)");
    $out['page_manager'] = $ask();
    db("UPDATE user SET user_role = 1");
    $out['page_no_design'] = $ask();
    db("INSERT INTO style VALUES (4, 'visual_designer')");
    $out['page_ready'] = pg_import_precheck('page', $page, $pages);
    $out['page_nobody'] = pg_import_precheck('page', $page, array('user_id' => 77) + $pages);
    db("DELETE FROM user");
    db("DELETE FROM style");

    // ---- Part of a bundle ----
    $new_import(11);
    db("INSERT INTO products (id, name, short_description, address_name, enabled) VALUES (40, 'PART', 'Part', 'Part', 1)");
    db("INSERT INTO import_items VALUES (NULL, 11, 'product', 40, 'k:PART')");
    $undo(11);
    $out['bundle'] = array($row(40)['recycled'], pg_import_get(11)['report']['lines'] ?? array(), pg_import_get(11)['report']['binned'] ?? 0);

    // ---- A file that breaks off, through the check and the run ----
    // Without its authors, whose check asks the users table, and with its
    // attachments as menu items: read and left out, so nothing is fetched.
    $source = str_replace('<![CDATA[attachment]]>', '<![CDATA[nav_menu_item]]>', preg_replace('~<wp:author>.*?</wp:author>~s', '', file_get_contents(dirname(__DIR__) . '/fixtures/import/wordpress.xml')));
    $cut_at = strpos($source, '<title><![CDATA[beach]]>') + 40;

    foreach (array('whole' => $source, 'cut' => substr($source, 0, $cut_at)) as $name => $text) {
        $id = ($name === 'cut') ? 990012 : 990013;
        $new_import($id, 'wordpress');
        $path = pg_import_source_path($id, 'x.xml');

        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }

        file_put_contents($path, $text);
        $out['file'][$name]['check'] = pg_import_dry_run($id, 20)['cut'] ?? null;
        pg_import_start($id, array());

        for ($turn = 0, $status = ''; ($turn < 20) && ($status !== 'done'); $turn++) {
            $status = pg_import_run($id, 5)['status'];
        }

        $out['file'][$name]['status'] = $status;
        $out['file'][$name]['report'] = pg_import_get($id)['report']['cut'] ?? null;
        $out['file'][$name]['found'] = (int) db_value("SELECT (report LIKE '%\"cut\":{%') FROM imports WHERE id = $id");
        unlink($path);
    }
} catch (\Throwable $error) {
    $out = array('error' => $error->getMessage() . ' ' . $error->getFile() . ':' . $error->getLine());
}

echo json_encode($out);
