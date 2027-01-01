<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the content import's writers on an in-memory SQLite copy of the
 * tables they read, in a PHP of its own so its stubs meet no other test's
 * functions. Prints one JSON object the tests of
 * tests/after_wordpress_moved_in_test.php read.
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
define('PATH', '/cms/');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

foreach (array(
    'import_items (id INTEGER PRIMARY KEY, import_id INTEGER, kind, item_id INTEGER, source_key, UNIQUE (import_id, kind, source_key))',
    'forms (id INTEGER PRIMARY KEY, page_id INTEGER, reference_code, address_name, complete INTEGER)',
    'form_fields (id INTEGER PRIMARY KEY, page_id INTEGER, name, type)',
    'form_data (id INTEGER PRIMARY KEY, form_id INTEGER, form_field_id INTEGER, file_id INTEGER, data, name, type)',
    'page (page_id INTEGER PRIMARY KEY, page_name, page_type, page_folder INTEGER, comments INTEGER)',
    'config (recycle_bin_folder_id INTEGER)',
    'folder (folder_id INTEGER PRIMARY KEY, folder_parent INTEGER, folder_access_control_type, folder_archived INTEGER)',
    'form_list_view_pages (page_id INTEGER, custom_form_page_id INTEGER, form_item_view_page_id INTEGER, collection)',
) as $table) {
    $pdo->exec('CREATE TABLE ' . $table);
}

function pg_test_sql($sql)
{
    // MySQL's words in SQLite's: INSERT … SET, and the escape of a LIKE.
    if (preg_match('/^INSERT IGNORE INTO (\w+) SET\s+(.*)$/s', $sql, $insert)) {
        preg_match_all("/(\w+) = ('(?:[^']|'')*')/", $insert[2], $set);
        $sql = 'INSERT OR IGNORE INTO ' . $insert[1] . ' (' . implode(', ', $set[1]) . ') VALUES (' . implode(', ', $set[2]) . ')';
    }

    return $GLOBALS['pdo']->query(preg_replace("/(LIKE '(?:[^']|'')*')/", "$1 ESCAPE '\\'", $sql));
}
function db($sql) { return pg_test_sql($sql); }
function db_q($sql, $values = array()) { $run = $GLOBALS['pdo']->prepare($sql); $run->execute($values); return $run; }
function db_items($sql) { return pg_test_sql($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = pg_test_sql($sql)->fetch(PDO::FETCH_NUM); return $row ? $row[0] : ''; }
function db_values($sql) { return pg_test_sql($sql)->fetchAll(PDO::FETCH_COLUMN); }
function e($value) { return str_replace("'", "''", (string) $value); }
function escape_like($value) { return addcslashes((string) $value, '\\%_'); }
function encode_url_path($path) { return rawurlencode($path); }

// The form 5 has its names on; 7 has them off.
function pg_sw_record_named_on_page($page_id, $form_page_id) { return (int) $form_page_id !== 7; }
function pg_designer_not_binned_sql($column) { return ' AND ' . $column . ' <> 90'; }
function pg_page_is_draft($folder_id) { return (int) $folder_id === 91; }
function pg_reference_views($form_page_id, $all) {
    $pages = array(5 => array(20), 6 => array(21), 7 => array(20), 8 => array(22));
    return array_map(function ($id) { return array('page_id' => $id, 'viewable' => true, 'access' => 'public', 'filters' => array()); }, $pages[(int) $form_page_id]);
}
function pg_sw_filters_compare_viewer($filters) { return false; }
function pg_sw_page_widget($page_id, $type) { return ((int) $page_id === 21) ? array('cfg' => array()) : null; }
function pg_sw_form_widget_form_page_id($cfg) { return 6; }

require PG_FUNCTIONS_DIR . '/includes/fn/importers.php';
require PG_FUNCTIONS_DIR . '/includes/import/write_record.php';
require PG_FUNCTIONS_DIR . '/includes/import/write_redirect.php';
$out = array();

// ---- Where a post's old address leads ----
foreach (array(1, 90, 91, 92, 93) as $folder) {
    db("INSERT INTO folder VALUES ($folder, 0, '" . (($folder === 92) ? 'private' : 'public') . "', " . (($folder === 93) ? 1 : 0) . ")");
}
db("INSERT INTO page VALUES (20, 'blog-post', 'form item view', 1, 1), (21, 'article', 'standard', 1, 1), (22, 'note', 'form item view', 1, 1),
    (29, 'binned', 'form list view', 90, 0), (30, 'draft', 'form list view', 91, 0), (31, 'staff', 'form list view', 92, 0), (32, 'archived', 'form list view', 93, 0),
    (33, 'blog', 'form list view', 1, 0), (34, 'widget', 'form list view', 1, 0)");
foreach (array(29, 30, 31, 32, 33, 34) as $list) {
    db("INSERT INTO form_list_view_pages VALUES ($list, 5, 20, 'a')");
}
db("INSERT INTO form_list_view_pages VALUES (31, 8, 22, 'a'), (33, 8, 22, 'b')");
db("INSERT INTO forms VALUES (1, 5, 'AAA', 'hello', 1), (2, 6, 'BBB', 'hello', 1), (3, 7, 'CCC', 'hello', 1), (4, 8, 'DDD', 'hello', 1), (5, 5, 'EEE', '', 1)");

foreach (array(1, 2, 3, 4, 5) as $id) {
    $out['leads'][$id] = pg_import_redirect_destination('record', $id)['url'];
}

// ---- One picture, the featured image of several posts ----
db("INSERT INTO form_fields VALUES (70, 5, 'picture', 'file upload')");
db("INSERT INTO form_data (form_id, form_field_id, file_id, data, name, type) VALUES (5, 70, 3, '', 'picture', 'standard')");
foreach (array(1, 4, 5) as $id) {
    pg_import_record_wait_keep(array('id' => 9), 'old_site:post:21', $id);
}
pg_import_record_wait_keep(array('id' => 9), 'old_site:post:210', 2);
db("UPDATE forms SET page_id = 5 WHERE id = 4");
pg_import_record_attach_picture(array('id' => 9, 'mapping' => array('picture' => 70)), array(9), 'old_site:post:21', 44);
$out['pictures'] = db_items("SELECT form_id, file_id FROM form_data ORDER BY form_id");
$out['waiting'] = db_values("SELECT item_id FROM import_items WHERE kind = 'record' ORDER BY id");

echo json_encode($out);
