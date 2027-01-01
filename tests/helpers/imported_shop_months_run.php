<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the content import's writers on an in-memory SQLite copy of the
 * tables they read, in a PHP of its own so its stubs meet no other test's
 * functions. Prints one JSON object the tests of
 * tests/imported_shop_following_months_test.php read.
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
define('BARCODE_ENABLED', true);
define('PATH', '/');

$sqlite = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
$pdo = new $sqlite('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$add_function = ($sqlite === 'PDO') ? 'sqliteCreateFunction' : 'createFunction';
$pdo->$add_function('UNIX_TIMESTAMP', 'time', 0);

foreach (array(
    'imports (id INTEGER PRIMARY KEY, kind, status)',
    'import_items (id INTEGER PRIMARY KEY, import_id INTEGER, kind, item_id INTEGER, source_key)',
    'products (id INTEGER PRIMARY KEY, name COLLATE NOCASE, short_description, enabled INTEGER, maximum_quantity INTEGER DEFAULT 0, gtin, recycled INTEGER DEFAULT 0)',
    'product_barcodes (id INTEGER PRIMARY KEY, product_id INTEGER, barcode)',
    'product_groups (id INTEGER PRIMARY KEY, name, short_description, address_name, parent_id INTEGER, display_type, recycled INTEGER DEFAULT 0)',
    'recycle_bin (id INTEGER PRIMARY KEY, item_type, item_id INTEGER, item_data)',
    'contacts (id INTEGER PRIMARY KEY, first_name, last_name, nickname, email_address, opt_in INTEGER, user INTEGER, timestamp INTEGER)',
    'user (user_id INTEGER PRIMARY KEY, user_username, user_email, user_contact INTEGER, user_disabled_at INTEGER)',
    'forms (id INTEGER PRIMARY KEY, page_id INTEGER, complete INTEGER, user_id INTEGER, contact_id INTEGER DEFAULT 0, reference_code, submitted_timestamp INTEGER, last_modified_user_id INTEGER, last_modified_timestamp INTEGER)',
    'custom_form_pages (page_id INTEGER)',
    'form_data (form_id INTEGER, form_field_id INTEGER, file_id INTEGER, data, name, type)',
    'form_fields (id INTEGER PRIMARY KEY, page_id INTEGER, name, type, wysiwyg INTEGER, multiple INTEGER, sort_order INTEGER)',
) as $table) {
    $pdo->exec('CREATE TABLE ' . $table);
}

// SQLite has no INSERT ... SET; the values written that way here hold no comma.
function pg_test_sql($sql)
{
    if (preg_match('/^\s*(INSERT INTO \w+)\s+SET\s+(.*)$/s', str_replace('INSERT IGNORE', 'INSERT', $sql), $parts)) {
        $columns = array();
        $values = array();

        foreach (explode(',', $parts[2]) as $pair) {
            list($columns[], $values[]) = array_map('trim', explode('=', $pair, 2));
        }

        $sql = $parts[1] . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $values) . ')';
    }

    return $GLOBALS['pdo']->query($sql);
}
function db($sql) { return pg_test_sql($sql); }
function db_items($sql) { return pg_test_sql($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = pg_test_sql($sql)->fetch(PDO::FETCH_NUM); return $row ? $row[0] : ''; }
function db_values($sql) { return pg_test_sql($sql)->fetchAll(PDO::FETCH_COLUMN); }
function e($value) { return str_replace("'", "''", (string) $value); }
function escape($value) { return e($value); }
function lang($text) {
    if (!is_array($text)) { return $text; }
    foreach (array_values((array) $text['vars']) as $i => $value) { $text['string'] = str_replace('{var:' . ($i + 1) . '}', $value, $text['string']); }
    return $text['string'];
}
function pg_schema_has($table, $column = null) { return $table === 'short_links'; }
function pg_audit_brought($table, array $ids) { return count($ids); }
function pg_catalog_bin_live_sql($table) { return " AND " . $table . ".recycled = 0"; }
function pg_catalog_bin_ready() { return true; }
function pg_catalog_group_top_id() { return 1; }
function pg_catalog_open_parent($id) { return array('id' => (int) $id, 'reason' => '', 'live' => array()); }
function pg_catalog_group_create($row, $user_id) { return pg_test_insert('product_groups', array('name' => $row['name'], 'short_description' => $row['short_description'], 'parent_id' => $row['parent_id'], 'display_type' => 'browse')); }
function get_unique_name($asked) { return $asked['name']; }
function pg_product_name_holder($code, $except = 0) { return null; }
function pg_product_tax_class_drawn() { return false; }
function pg_products_import_decimal_cell($field, $value) { return $value; }
function pg_pb_new_product_zone_ids() { return array(); }
function prepare_rich_text_editor_content_for_input($html) { return $html; }
function pg_sheet_shortened_number($value) { return false; }
function pg_product_feed_gtin($value) { return preg_match('/^\d{13}$/D', $value) ? $value : ''; }
function pg_assign_product_barcode($id, $barcode) { pg_test_insert('product_barcodes', array('product_id' => $id, 'barcode' => $barcode)); return $barcode; }
function pg_user_has_disabled_at() { return true; }
function validate_email_address($email) { return strpos($email, '@') !== false; }
function get_unique_username($name) { return $name; }
function pg_contact_opt_in_sql($asked, $new, $value) { return "opt_in = '" . (int) $value . "'"; }
function pg_audit_created_rows($ids) { return array_fill_keys($ids, array()); }
function generate_form_reference_code() { return 'ABC'; }
function pg_record_revisions_forget($id) {}
function pg_coll_field_kinds() { return array(); }
function pg_coll_ready() { return false; }
function check_if_pretty_urls_are_enabled($page_id) { return false; }
function db_q($sql, $values = array()) { $run = $GLOBALS['pdo']->prepare($sql); $run->execute($values); return $run; }

function pg_test_insert($table, $row)
{
    $run = $GLOBALS['pdo']->prepare('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')');
    $run->execute(array_values($row));

    return (int) $GLOBALS['pdo']->lastInsertId();
}

function pg_pb_create_product($row, $relations)
{
    $GLOBALS['filed'][] = $relations['group_ids'];

    return pg_test_insert('products', array_intersect_key($row, array('name' => 1, 'short_description' => 1, 'enabled' => 1, 'maximum_quantity' => 1)));
}

function pg_catalog_variant_set_create($set, $user_id, $options)
{
    $ids = array();
    $GLOBALS['set_parent'] = $set['parent_id'];

    foreach ($set['variants'] as $variant) {
        $ids[] = pg_pb_create_product(array_merge($set['common'], array_intersect_key($variant, array('name' => 1, 'short_description' => 1)), array('enabled' => 1)), array('group_ids' => array()));
    }

    return array('group_id' => 9, 'product_ids' => $ids, 'errors' => array(), 'parent_note' => '');
}

function create_member_user($data)
{
    return pg_test_insert('user', array('user_username' => $data['username'], 'user_email' => $data['email'], 'user_contact' => $data['contact_id'] ?? null, 'user_disabled_at' => $data['disabled_at']));
}


require PG_FUNCTIONS_DIR . '/includes/fn/importers.php';
pg_import_writer_load('product');
require PG_FUNCTIONS_DIR . '/includes/import/woocommerce.php';
require PG_FUNCTIONS_DIR . '/includes/import/write_redirect.php';
$out = array();
$import = array('id' => 5, 'kind' => 'woocommerce', 'user_id' => 1, 'mapping' => array('product_group' => 1));
$product = function ($data) use ($import) {
    $data += array('type' => 'simple', 'price' => 100, 'compare_at' => null, 'stock' => null, 'enabled' => true, 'keywords' => '', 'description' => '', 'details' => '', 'variants' => array());
    $answer = pg_import_write_product(array('kind' => 'product', 'source_key' => 'k', 'title' => $data['name'], 'data' => $data), $import);
    $row = db_item("SELECT enabled, maximum_quantity, gtin FROM products WHERE id = " . (int) $answer['id']);

    return array('reason' => $answer['reason'], 'enabled' => (int) $row['enabled'], 'most' => (int) $row['maximum_quantity'], 'gtin' => (string) $row['gtin'],
        'barcode' => (string) db_value("SELECT barcode FROM product_barcodes WHERE product_id = " . (int) $answer['id']));
};

try {
    db("INSERT INTO product_groups (id, name, short_description, parent_id, display_type) VALUES (1, 'top', 'top', 0, 'browse')");
    db("INSERT INTO imports VALUES (5, 'woocommerce', 'done'), (6, 'woocommerce', 'undone')");

    $out['no_price'] = $product(array('sku' => 'KILN', 'name' => 'Kiln', 'price' => null));
    $out['no_price_draft'] = $product(array('sku' => 'KILN-2', 'name' => 'Kiln 2', 'price' => null, 'enabled' => false));
    $out['free'] = $product(array('sku' => 'SAMPLE', 'name' => 'Sample', 'price' => 0));
    $out['barcode'] = $product(array('sku' => 'MUG', 'name' => 'Mug', 'barcode' => '4006381333931'));
    $out['own_code'] = $product(array('sku' => 'CUP', 'name' => 'Cup', 'barcode' => 'CUP-77'));
    $out['one'] = $product(array('sku' => 'ONE', 'name' => 'One', 'one_per_order' => true));

    $variant = function ($sku, $name) {
        return array('source_key' => 'k:' . $sku, 'sku' => $sku, 'name' => $name, 'price' => 100, 'compare_at' => null, 'stock' => null, 'enabled' => true, 'images' => array(), 'options' => array());
    };
    $out['set'] = $product(array('type' => 'variable', 'sku' => 'TEE', 'name' => 'Tee', 'one_per_order' => true, 'variants' => array($variant('TEE-S', 'Tee - S'), $variant('TEE-M', 'Tee - M')),
        'categories' => array(array('Clothing'), array('Clothing', 'Tees'), array('Gifts'), array('Sale'))));
    $out['set_under'] = db_value("SELECT name FROM product_groups WHERE id = " . (int) $GLOBALS['set_parent']);
    $out['groups'] = db_values("SELECT name FROM product_groups ORDER BY id");

    // ---- Where a product of the WordPress export leads ----
    $mug = (int) db_value("SELECT id FROM products WHERE name = 'MUG'");
    $tee = (int) db_value("SELECT id FROM products WHERE name = 'TEE-S'");
    $cup = (int) db_value("SELECT id FROM products WHERE name = 'CUP'");
    db("INSERT INTO import_items (import_id, kind, item_id, source_key) VALUES (5, 'product', $mug, 'woo:product:101'), (5, 'product', $tee, 'woo:product:111'), (6, 'product', $cup, 'woo:product:102')");
    $leads = function ($key, $sku, $name) {
        return (int) pg_import_redirect_woo_product(array('key' => $key, 'sku' => $sku, 'name' => $name));
    };
    $out['leads'] = array(
        'by number and SKU'           => $leads('woo:product:101', 'mug', 'Renamed there') === $mug,
        'a set by its name'           => $leads('woo:product:111', 'TEE', 'Tee') === $tee,
        'another shop, same number'   => $leads('woo:product:101', 'BOWL', 'Bowl') === 0,
        'an undone import'            => $leads('woo:product:102', '', 'Cup') === 0,
        'rows swept, the SKU is left' => $leads('woo:product:999', 'MUG', 'Mug') === $mug,
        'nothing to go by'            => $leads('woo:product:999', '', '') === 0,
    );
    $refused = pg_import_write_redirect(array('data' => array('from' => 'https://old.example/product/x/', 'product' => array('key' => 'woo:product:7', 'sku' => '', 'name' => 'X'))), $import);
    $out['no_product'] = $refused['result'] . ': ' . $refused['reason'];

    // ---- The author's name ----
    pg_import_writer_load('user');
    pg_import_writer_load('record');

    // Numbers taken ahead, as an import does: no lock is asked for.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_number.php');
    $numbers = &pg_contact_numbers_held();
    $numbers = array('on' => true, 'size' => 9, 'next' => 1, 'last' => 9);
    $wordpress = array('id' => 7, 'kind' => 'wordpress', 'user_id' => 1, 'mapping' => array('authors' => 'users', 'form' => 40));
    db("INSERT INTO imports VALUES (7, 'wordpress', 'running')");
    db("INSERT INTO custom_form_pages VALUES (40)");

    foreach (array('mara' => 'Mara Kiln', 'team' => 'Team Clay', 'bot' => 'bot') as $login => $name) {
        $made = pg_import_write_user(array('data' => array('login' => $login, 'name' => $name, 'email' => $login . '@old.example', 'first' => ($login === 'mara') ? 'Mara' : '', 'last' => ($login === 'mara') ? 'Kiln' : '')), $wordpress);
        db("INSERT INTO import_items (import_id, kind, item_id, source_key) VALUES (7, 'user', " . (int) $made['id'] . ", 'old:author:$login')");

        // The row is written, then MySQL is asked for its number, which is not there.
        try {
            pg_import_write_record(array('source_key' => 'old:post:' . $login, 'title' => 'T', 'data' => array('author' => array('login' => $login, 'name' => $name), 'status' => 'published')), $wordpress);
        } catch (Error $no_mysql) {
            // PHP 7 writes the class's name in single quotes, PHP 8 in double ones.
            if (!preg_match('/^Class ["\']db["\'] not found/', $no_mysql->getMessage())) {
                throw $no_mysql;
            }
        }

        $out['byline'][$login] = db_item("SELECT first_name, last_name, nickname, email_address, opt_in FROM forms JOIN contacts ON contacts.id = forms.contact_id WHERE forms.user_id = " . (int) $made['id']);
        $out['posts'][$login] = (int) db_value("SELECT COUNT(*) FROM forms WHERE user_id = " . (int) $made['id']);
    }
} catch (Throwable $error) {
    $out['error'] = $error->getMessage() . ' at ' . $error->getFile() . ':' . $error->getLine();
}

echo json_encode($out);
