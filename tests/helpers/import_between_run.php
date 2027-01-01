<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the content import framework on an in-memory SQLite copy of the
 * tables it reads, in a PHP of its own so its stubs meet no other test's
 * functions. Prints one JSON object the tests of
 * tests/import_between_test.php read.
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

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

foreach (array(
    'imports (id INTEGER PRIMARY KEY, kind, file_name, status, mapping, counts, report, cursor, user_id INTEGER, created_at, started_at, finished_at)',
    'import_items (id INTEGER PRIMARY KEY, import_id INTEGER, kind, item_id INTEGER, source_key)',
    'contacts (id INTEGER PRIMARY KEY, first_name, last_name, company, email_address, opt_in INTEGER, business_country)',
    'consent_log (id INTEGER PRIMARY KEY, person_token, contact_id INTEGER, channel, purpose, status, source)',
    'audit_log (id INTEGER PRIMARY KEY, action, entity_type, entity_id INTEGER, after_json)',
    'contacts_contact_groups_xref (contact_id INTEGER)',
    'opt_in (contact_id INTEGER)',
    'user (user_id INTEGER PRIMARY KEY, user_contact INTEGER)',
    'orders (id INTEGER PRIMARY KEY, contact_id INTEGER)',
    'forms (id INTEGER PRIMARY KEY, page_id INTEGER, contact_id INTEGER, address_name)',
    'ws_refs (id INTEGER PRIMARY KEY, ref_type, ref_id INTEGER)',
    'email_recipients (id INTEGER PRIMARY KEY, contact_id INTEGER)',
    'products (id INTEGER PRIMARY KEY, name, short_description, address_name, enabled INTEGER)',
    'product_groups (id INTEGER PRIMARY KEY, address_name, enabled INTEGER)',
    'short_links (id INTEGER PRIMARY KEY, name)',
    'page (page_id INTEGER PRIMARY KEY, page_name, page_type, layout_type)',
) as $table) {
    $pdo->exec('CREATE TABLE ' . $table);
}

function pg_test_sql($sql)
{
    global $pdo;

    return $pdo->query($sql);
}
function db($sql) { return pg_test_sql($sql); }
function db_items($sql) { return (strpos($sql, 'SHOW COLUMNS') === 0) ? array() : pg_test_sql($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = pg_test_sql($sql)->fetch(PDO::FETCH_NUM); return $row ? $row[0] : ''; }
function db_values($sql) { return pg_test_sql($sql)->fetchAll(PDO::FETCH_COLUMN); }
function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) {
    if (!is_array($text)) { return $text; }
    foreach (array_values((array) $text['vars']) as $i => $value) { $text['string'] = str_replace('{var:' . ($i + 1) . '}', $value, $text['string']); }
    return $text['string'];
}
function pg_schema_has($table, $column = null) { return (int) db_value("SELECT COUNT(*) FROM sqlite_master WHERE name = '" . $table . "'") > 0; }
function pg_audit_ready() { return true; }
function pg_audit_fetch_many($table, $ids) { return array(); }
function pg_audit_record_many($action, $table, $rows) {}
function pg_contact_left_behind($before) {}
function pg_contact_heading_name($row) { return trim($row['first_name'] . ' ' . $row['last_name']); }
function pg_contact_of_address($address) { return (int) db_value("SELECT id FROM contacts WHERE email_address = '" . e($address) . "' ORDER BY id LIMIT 1"); }
function pg_consent_log_ready() { return true; }
function pg_privacy_person_token($email) { return 'token:' . $email; }
function pg_consent_log_record($event) {
    db("INSERT INTO consent_log (person_token, contact_id, channel, purpose, status, source)
        VALUES ('token:" . e($event['email']) . "', '" . (int) $event['contact_id'] . "', '" . $event['channel'] . "', '" . $event['purpose'] . "', '" . $event['status'] . "', '" . $event['source'] . "')");
    return 1;
}
function pg_contact_import_refuse_address($address, $contact_id, array $unaudited) {
    $ids = array_map('intval', db_values("SELECT id FROM contacts WHERE email_address = '" . e($address) . "' AND opt_in != 0"));
    db("UPDATE contacts SET opt_in = 0 WHERE email_address = '" . e($address) . "'");
    return $ids;
}
function pg_catalog_product_binned($id) { return false; }
function pg_import_column_lengths($rows) { return array(); }
function pg_not_found_log_item_named($name) { return $name === 'news/hello'; }
function pg_sw_request_segment($name) { return substr($name, strpos($name, '/') + 1); }
function pg_sw_page_widgets($page_id) { return array(array('cfg' => array('regionType' => ((int) $page_id === 3) ? 'form_item_view' : 'catalog_listing'))); }
function pg_sw_catalog_reads_segment($widgets) { return $widgets[0]['cfg']['regionType'] === 'catalog_listing'; }
function pg_sw_form_list_types() { return array('form_list_view'); }
function pg_sw_form_widget_form_page_id($cfg) { return 5; }
function pg_sw_form_pretty_urls($form_page_id) { return true; }
function pg_sw_record_by_address($form_page_id, $name) { return db_item("SELECT id FROM forms WHERE page_id = '" . $form_page_id . "' AND address_name = '" . e($name) . "'"); }

// The contacts holders are read from the module itself.
$contacts = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/contacts.php');
preg_match('/^function pg_contact_holders\(\)\n\{.*?^\}/ms', $contacts, $holders);
eval($holders[0]);

// What reads a consent cell, out of the modules that need the whole site.
foreach (array('core' => array('pg_csv_formula_starts', 'pg_csv_formula_unguard'), 'list_paging' => array('pg_list_search_fold', 'pg_list_search_bare')) as $module => $names) {
    $module = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');

    foreach ($names as $name) {
        preg_match('/^function ' . $name . '\(.*?^\}/ms', $module, $found);
        eval($found[0]);
    }
}

function pg_test_contact_of($id) { return db_item("SELECT opt_in FROM contacts WHERE id = '" . $id . "'"); }

require_once(PG_FUNCTIONS_DIR . '/includes/authentication.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/unspaced_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pasted_address.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/software_languages.php');
require PG_FUNCTIONS_DIR . '/includes/fn/importers.php';
require PG_FUNCTIONS_DIR . '/includes/import/shopify.php';
$out = array();

pg_import_writer_load('contact');
pg_import_writer_load('product');
pg_import_writer_load('redirect');

$import = array('id' => 9, 'kind' => 'shopify', 'user_id' => 1, 'mapping' => array());
$customer = function ($email, $accepts) {
    return pg_import_shopify_customer(array('first name' => 'Ann', 'last name' => 'B', 'email' => $email, 'accepts email marketing' => $accepts), 2);
};

// ---- The file's no ----
db("INSERT INTO contacts (id, first_name, last_name, company, email_address, opt_in) VALUES (1, 'Ann', 'B', '', 'ann@x.test', 1), (2, 'Bea', 'B', '', 'bea@x.test', 1), (3, 'Cid', 'B', '', 'cid@x.test', 1)");
$out['no'] = pg_import_write($import, array(9), $customer('ann@x.test', 'no'));
$out['no_opt_in'] = (int) pg_test_contact_of(1)['opt_in'];
db("UPDATE contacts SET opt_in = 1 WHERE id = 1");
pg_import_write($import, array(9), $customer('ann@x.test', 'no'));
$out['same_no_after_a_new_yes'] = (int) pg_test_contact_of(1)['opt_in'];
$out['yes'] = pg_import_write($import, array(9), $customer('bea@x.test', 'yes'));
$out['empty'] = pg_import_write($import, array(9), $customer('bea@x.test', ''));
$out['yes_opt_in'] = (int) pg_test_contact_of(2)['opt_in'];
db("INSERT INTO import_items VALUES (NULL, 8, 'contact', 3, 'shopify:email:cid@x.test')");
$out['seen_no'] = pg_import_write($import, array(8, 9), $customer('cid@x.test', 'no'));
$out['seen_no_opt_in'] = (int) pg_test_contact_of(3)['opt_in'];

// ---- Undo of a contact ----
db("INSERT INTO contacts (id, first_name, last_name, company, email_address, opt_in) VALUES (10, 'Free', '', '', 'f@x.test', 1), (11, 'Form', '', '', 'g@x.test', 1), (12, 'Merged', '', '', 'h@x.test', 1), (13, 'Ref', '', '', 'i@x.test', 1), (14, 'Mailed', '', '', 'j@x.test', 1), (15, 'OtherRef', '', '', 'k@x.test', 1)");
db("INSERT INTO forms VALUES (1, 5, 11, 'hello')");
db("INSERT INTO audit_log VALUES (1, 'merge', 'contact', 12, '{}'), (2, 'update', 'contact', 10, '{}')");
db("INSERT INTO ws_refs VALUES (1, 'contact', 13), (2, 'task', 15)");
db("INSERT INTO email_recipients VALUES (1, 14)");
foreach (array(10, 11, 12, 13, 14, 15) as $id) {
    $out['unwrite_' . $id] = is_array(pg_import_unwrite_contact($id));
    $out['there_' . $id] = (int) db_value("SELECT COUNT(*) FROM contacts WHERE id = " . $id);
}

// ---- Two shops, one handle; a deleted item ----
db("INSERT INTO products VALUES (76, 'A-TEE', 'Classic Tee', 'Classic_Tee', 1), (77, 'OFF', 'Off', 'Off', 0)");
db("INSERT INTO import_items VALUES (NULL, 8, 'product', 76, 'shopify:product:classic-tee'), (NULL, 8, 'product', 99, 'shopify:product:gone')");
$product = function ($handle, $sku, $title, $variants = array()) {
    return array('kind' => 'product', 'source_key' => 'shopify:product:' . $handle, 'title' => $title,
        'data' => array('type' => $variants ? 'variable' : 'simple', 'sku' => $sku, 'name' => $title, 'variants' => $variants));
};
$related = array(8, 9);
$out['same_sku'] = pg_import_seen($import, $related, $product('classic-tee', 'a-tee', 'Renamed'));
$out['same_title'] = pg_import_seen($import, $related, $product('classic-tee', 'NEW', 'Classic tee'));
$out['same_variant'] = pg_import_seen($import, $related, $product('classic-tee', 'x', 'Renamed', array(array('sku' => 'A-TEE'))));
$out['other_product'] = pg_import_seen($import, $related, $product('classic-tee', 'B-TEE', 'Firm B Tee'));
$out['gone'] = pg_import_seen($import, $related, $product('gone', 'G', 'Gone'));
$out['new'] = pg_import_seen($import, $related, $product('new', 'N', 'New'));
$out['write_gone'] = pg_import_write($import, $related, $product('gone', 'G', 'Gone'));

// ---- An old address without a redirect ----
$out['note'] = pg_import_skipped_product($product('mug', 'A-TEE', 'Mug'), $import);
db("INSERT INTO short_links VALUES (1, 'products/mug')");
$out['note_link'] = pg_import_skipped_product($product('mug', 'A-TEE', 'Mug'), $import);

// ---- Addresses the site answers ----
db("INSERT INTO page VALUES (1, 'shop', 'catalog detail', 'custom'), (2, 'news', 'form list view', 'system'), (3, 'blog', 'standard', 'system'), (4, 'store', 'standard', 'system'), (5, 'about', 'standard', 'custom')");
db("INSERT INTO product_groups VALUES (1, 'Shirts', 1)");
foreach (array('shop/Classic_Tee', 'shop/Off', 'shop/Shirts', 'shop/none', 'news/hello', 'news/none', 'store/Classic_Tee', 'store/none', 'about/Classic_Tee', 'nopage/x', 'shop', 'blog/hello', 'blog/none') as $name) {
    $out['live'][$name] = pg_import_redirect_address_live($name);
}

// ---- The sweep ----
$old = time() - 40 * 86400;
db("INSERT INTO imports VALUES (20, 'wordpress', 'x.xml', 'done', '', '', '', '', 1, $old, $old, $old)");
foreach (array('record', 'page', 'file', 'comment', 'contact', 'product', 'redirect', 'user') as $i => $kind) {
    db("INSERT INTO import_items VALUES (NULL, 20, '$kind', " . (500 + $i) . ", 'k:$kind')");
}
db(str_replace(' LIMIT 5000', '', pg_import_sweep_sql(20)));
$out['kept_kinds'] = db_values("SELECT kind FROM import_items WHERE import_id = 20 ORDER BY id");

// ---- The authors' rows after 30 days: who still has an account ----
db("INSERT INTO imports VALUES (21, 'squarespace', 'x.xml', 'done', '', '', '', '', 1, $old, $old, $old)");
db("INSERT INTO imports VALUES (22, 'squarespace', 'y.xml', 'running', '', '', '', '', 1, $old, $old, 0)");
db("INSERT INTO user (user_id, user_contact) VALUES (601, 0), (603, 0), (605, 0)");
db("INSERT INTO import_items VALUES (NULL, 21, 'user', 601, 'old.test:author:ada'), (NULL, 21, 'user', 602, 'old.test:author:gone'), (NULL, 21, 'user', 603, 'erased:" . str_repeat('a', 64) . "'), (NULL, 21, 'contact', 601, 'wix:line:1'), (NULL, 20, 'user', 605, 'other.test:author:eve')");
db(str_replace(' LIMIT 5000', '', pg_import_sweep_sql(21)));
$out['kept_authors'] = db_values("SELECT source_key FROM import_items WHERE import_id = 21 ORDER BY id");
$out['sweep_limit'] = substr(pg_import_sweep_sql(21), -11);

require_once(PG_FUNCTIONS_DIR . '/includes/import/write_record.php');
$related = pg_import_related_ids(pg_import_get(22));

foreach (array('ada', 'gone', 'eve') as $login) {
    $item = array('kind' => 'record', 'source_key' => 'old.test:post:9', 'data' => array('author' => array('login' => $login)));
    $out['author_of'][$login] = array(pg_import_record_author_id($item, $related), pg_import_record_ownerless($item, $related));
}

// ---- The account deleted: the statement of pg_user_delete() ----
preg_match('/db\(("DELETE FROM import_items .*?)\);/', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php'), $forget);
$user_id = 601;
db(eval('return ' . $forget[1] . ';'));
$out['after_delete'] = array_map('intval', db_values("SELECT item_id FROM import_items WHERE kind = 'user' ORDER BY id"));

echo json_encode($out);
