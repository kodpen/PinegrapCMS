<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the undo of an import's files and the turning of imported links on an
 * in-memory SQLite copy of the tables they read, in a PHP of its own so its
 * stubs meet no other test's functions. Prints one JSON object the tests of
 * tests/import_undo_files_test.php read.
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
define('OUTPUT_PATH', '/');
define('FILE_DIRECTORY_PATH', sys_get_temp_dir() . '/pg-no-such-folder');

$sqlite = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
$pdo = new $sqlite('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$add_function = ($sqlite === 'PDO') ? 'sqliteCreateFunction' : 'createFunction';
$pdo->$add_function('GET_LOCK', function () { return 1; }, 2);
$pdo->$add_function('RELEASE_LOCK', function () { return 1; }, 1);

foreach (array(
    'imports (id INTEGER PRIMARY KEY, kind, file_name, status, mapping, counts, report, cursor, user_id INTEGER, created_at INTEGER, started_at INTEGER, finished_at INTEGER)',
    'import_items (id INTEGER PRIMARY KEY, import_id INTEGER, kind, item_id INTEGER, source_key)',
    'files (id INTEGER PRIMARY KEY, name, folder INTEGER DEFAULT 1, type, design INTEGER DEFAULT 0, attachment INTEGER DEFAULT 0, activated_desktop_theme INTEGER DEFAULT 0, activated_mobile_theme INTEGER DEFAULT 0)',
    'forms (id INTEGER PRIMARY KEY, page_id INTEGER, reference_code)',
    'form_data (id INTEGER PRIMARY KEY, form_id INTEGER, file_id INTEGER DEFAULT 0, type, data)',
    'custom_form_pages (page_id INTEGER, form_name)',
    'page (page_id INTEGER PRIMARY KEY, page_name, page_folder INTEGER, page_type, page_tree_json)',
    'products (id INTEGER PRIMARY KEY, name, short_description, image_name, full_description, details, recycled INTEGER DEFAULT 0)',
    'products_images_xref (product INTEGER, file_name)',
    'recycle_bin (id INTEGER PRIMARY KEY, item_type, item_id INTEGER, item_data)',
    'short_links (id INTEGER PRIMARY KEY, name, destination_type, file_id, url)',
    'contacts (id INTEGER PRIMARY KEY, file_id INTEGER)',
    'ads (id INTEGER PRIMARY KEY, name, ad_region_id, content)',
    'config (id INTEGER, organization_logo)',
    'system_theme_css_rules (file_id INTEGER)',
    'preview_styles (theme_id INTEGER)',
) as $table) {
    $pdo->exec('CREATE TABLE ' . $table);
}

// What db_q() gives back: an object rows are fetched from, false when the
// database refuses the query.
class pg_test_rows
{
    private $rows;
    public function __construct($rows) { $this->rows = $rows; }
    public function fetch_assoc() { return array_shift($this->rows); }
}
function db($sql) { global $pdo; return $pdo->query($sql); }
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db($sql)->fetch(PDO::FETCH_NUM); return $row ? $row[0] : ''; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_q($sql, array $params = array())
{
    global $pdo;

    if (($GLOBALS['pg_test_refused'] !== '') && (strpos($sql, $GLOBALS['pg_test_refused']) !== false)) {
        return false;
    }

    $statement = $pdo->prepare($sql);
    $statement->execute($params);

    return (strpos(ltrim($sql), 'SELECT') === 0) ? new pg_test_rows($statement->fetchAll(PDO::FETCH_ASSOC)) : true;
}
function e($value) { return str_replace("'", "''", (string) $value); }
function escape_like($value) { return $value; }
function lang($text) {
    if (!is_array($text)) { return $text; }
    foreach (array_values((array) $text['vars']) as $i => $value) { $text['string'] = str_replace('{var:' . ($i + 1) . '}', $value, $text['string']); }
    return $text['string'];
}
function pg_schema_has($table, $column = null)
{
    $columns = array_column(db_items('PRAGMA table_info(' . $table . ')'), 'name');

    return $columns && (($column === null) || in_array($column, $columns, true));
}
function pg_format_number($number, $decimals) { return (string) $number; }
function pg_contact_left_behind_batch($on) {}
function pg_audit_fetch($table, $id = 0) { return array(); }
function pg_audit_record($action, $table, $id, $before = array()) { return true; }
function pg_cloudflare_note_files($ids) {}
function pg_picture_load() {}
function pg_file_versions_delete_file($id) { $GLOBALS['pg_test_deleted'][] = (int) $id; }
function pg_image_derivative_forget($ids) {}
function pg_basename($path) { return basename($path); }
function pg_recycle_bin_folder_id() { return 0; }
function pg_recycle_bin_folder_ids() { return array(); }
function pg_widget_load($name) {}
function pg_gal_file_is_photo($file) { return $file['type'] === 'jpg'; }
function pg_gal_folders_showing($folder_id, $parent_of, $bin_id = 0) { return array((int) $folder_id); }
function pg_gal_widget_pages_showing($folders) { return array(); }
function pg_fv_pages_listing_file($file) { return ((int) $file['folder'] === 8) ? array(array('page_name' => 'downloads')) : array(); }
function validate_calendars_access($user, $always = false) { return true; }
$GLOBALS['pg_test_refused'] = '';
$GLOBALS['pg_test_deleted'] = array();

require_once(__DIR__ . '/function_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');
pg_import_writer_load('file');
require_once(PG_FUNCTIONS_DIR . '/includes/import/file_links.php');

$file = function ($import_id, $id, $name, $folder = 1) {
    db("INSERT INTO files (id, name, folder, type) VALUES ($id, '$name', $folder, '" . substr($name, -3) . "')");
    db("INSERT INTO import_items (import_id, kind, item_id, source_key) VALUES ($import_id, 'file', $id, 'media:$id'), ($import_id, 'file', $id, 'old.example:post:$id')");
};
$import = function ($id) {
    db("INSERT INTO imports VALUES ($id, 'wordpress', 'x.xml', 'done', '', '', '', '', 1, 1, 1, " . time() . ")");
};
$undo = function ($id) {
    $GLOBALS['pg_test_deleted'] = array();
    $answer = pg_import_undo($id, 5);
    $row = pg_import_get($id);

    return array(
        'removed' => $answer['removed'],
        'done'    => $answer['done'],
        'status'  => $row['status'],
        'deleted' => $GLOBALS['pg_test_deleted'],
        'kept'    => array_column((array) ($row['report']['lines'] ?? array()), 'reason', 'title'),
        'lines'   => count((array) ($row['report']['lines'] ?? array())),
        'said'    => pg_import_report_counted($row['report'], true),
    );
};
$out = array();

try {
    db("INSERT INTO config VALUES (1, 'logo.png')");

    // ---- What something else shows stays; the rest goes, and goes last ----
    $import(1);
    // Older than every file's row, so undone newest first it would come last.
    db("INSERT INTO import_items (import_id, kind, item_id, source_key) VALUES (1, 'redirect', 50, 'redirect:x')");
    db("INSERT INTO short_links VALUES (50, 'old', 'url', '', '/free.pdf')");
    db("INSERT INTO forms VALUES (1, 5, 'REF1')");
    db("INSERT INTO custom_form_pages VALUES (5, 'Blog')");
    db("INSERT INTO page VALUES (3, 'about', 1, 'standard', '{\"src\":\"/in-page.jpg\"}'), (4, 'album', 7, 'photo gallery', '')");
    $names = array(1 => 'free.jpg', 2 => 'in-text.jpg', 3 => 'by-id.pdf', 4 => 'in-page.jpg', 5 => 'cover.jpg', 6 => 'gallery.jpg', 7 => 'logo.png', 8 => 'linked.pdf', 9 => 'face.jpg', 10 => 'free.pdf');

    foreach ($names as $id => $name) {
        $file(1, $id, $name);
    }

    $file(1, 11, 'album.jpg', 7);
    $file(1, 12, 'listed.pdf', 8);
    db("INSERT INTO form_data (form_id, type, data) VALUES (1, 'html', '<img src=\"/in-text.jpg\">')");
    db("INSERT INTO form_data (form_id, type, data, file_id) VALUES (1, 'standard', '', 3)");
    db("INSERT INTO products (id, name, image_name) VALUES (1, 'MUG', 'cover.jpg')");
    db("INSERT INTO products_images_xref VALUES (1, 'gallery.jpg')");
    db("INSERT INTO short_links VALUES (1, 'prices', 'url', '', '/linked.pdf')");
    db("INSERT INTO contacts VALUES (1, 9)");
    $out['stays'] = $undo(1);
    $out['stays_rows'] = (int) db_value("SELECT COUNT(*) FROM import_items WHERE import_id = 1");

    // ---- Products an undo put into the Recycle Bin hold nothing ----
    $import(2);
    $file(2, 20, 'lamp.jpg');
    $file(2, 21, 'chair.jpg');
    db("INSERT INTO products (id, name, image_name, recycled) VALUES (20, 'LAMP', 'lamp.jpg', 1), (21, 'CHAIR', 'chair.jpg', 1)");
    db("INSERT INTO products_images_xref VALUES (20, 'lamp.jpg')");
    db("INSERT INTO recycle_bin (item_type, item_id, item_data) VALUES ('product', 20, '{\"import_undone\":1}'), ('product', 21, '')");
    $out['binned'] = $undo(2);

    // ---- A search the database refuses ----
    $import(3);
    $file(3, 30, 'unsure.pdf');
    $GLOBALS['pg_test_refused'] = 'FROM ads';
    $out['refused'] = $undo(3);
    $GLOBALS['pg_test_refused'] = '';

    // ---- Links of this import's texts and of an earlier one's ----
    $import(4);
    $import(5);
    $base = 'https://old.example/wp-content/uploads/';
    db("INSERT INTO files (id, name) VALUES (40, 'price-list.pdf'), (41, 'beach.jpg'), (42, 'pgbin_42_gone.pdf')");

    foreach (array(40 => 'price-list.pdf', 41 => 'beach.jpg', 42 => 'gone.pdf') as $id => $name) {
        db("INSERT INTO import_items (import_id, kind, item_id, source_key) VALUES (5, 'file', $id, '" . pg_import_media_key($base . $name) . "')");
    }

    $link = function ($address) { return '<a href="' . $address . '">x</a>'; };
    db("INSERT INTO form_data (id, form_id, type, data) VALUES (400, 400, 'html', '" . $link($base . 'price-list.pdf') . $link($base . 'gone.pdf') . "'),
        (401, 401, 'html', '" . $link('/wp-content/uploads/beach-300x200.jpg') . "'), (402, 402, 'html', '" . $link($base . 'price-list.pdf') . "')");
    db("INSERT INTO products (id, name, full_description, details) VALUES (403, 'CUP', '" . $link($base . 'beach.jpg') . "', 'plain')");
    db("INSERT INTO import_items (import_id, kind, item_id, source_key) VALUES (4, 'record', 400, 'old.example:post:1'), (5, 'record', 401, 'old.example:post:2'), (5, 'product', 403, 'woo:product:1')");
    $stop = microtime(true) + 5;
    $out['links'] = pg_import_links_turn(pg_import_get(5), array(4, 5), 0, $stop);
    $out['texts'] = array_column(db_items("SELECT id, data FROM form_data WHERE id >= 400"), 'data', 'id');
    $out['description'] = db_value("SELECT full_description FROM products WHERE id = 403");
    $out['links_again'] = pg_import_links_turn(pg_import_get(5), array(4, 5), 0, $stop)['turned'];
    $out['links_cut'] = pg_import_links_turn(pg_import_get(5), array(4, 5), 0, microtime(true) - 1);
} catch (\Throwable $error) {
    $out['error'] = $error->getMessage() . ' in ' . $error->getFile() . ':' . $error->getLine();
}

echo json_encode($out);
