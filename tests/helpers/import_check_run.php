<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the check and the run of a content import over the same items on an
 * in-memory SQLite copy of the tables they read, in a PHP of its own so its
 * stubs meet no other test's functions. The WordPress reader is replaced by
 * one that hands out a JSON list, so that an order no export has can be
 * tried too. Prints one JSON object the tests of tests/import_check_test.php
 * read.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

// The replaced reader file is this one: loading it again does nothing.
if (defined('PG_FUNCTIONS_DIR')) {
    return;
}

error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PATH', '/');
define('OUTPUT_PATH', '/');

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
    'custom_form_pages (page_id INTEGER)',
    'form_item_view_pages (page_id INTEGER, custom_form_page_id INTEGER, collection)',
    'forms (id INTEGER PRIMARY KEY, page_id INTEGER, complete, user_id, contact_id, reference_code, submitted_timestamp, last_modified_user_id, last_modified_timestamp)',
    'form_fields (id INTEGER PRIMARY KEY, page_id INTEGER, name, type, wysiwyg, multiple, sort_order)',
    'form_data (form_id INTEGER, form_field_id INTEGER, file_id INTEGER, data, name, type)',
    'comments (id INTEGER PRIMARY KEY, page_id INTEGER, item_id INTEGER, item_type, name, message, published, created_user_id, created_timestamp, last_modified_user_id, last_modified_timestamp)',
    'files (id INTEGER PRIMARY KEY, name)',
    'user (user_id INTEGER PRIMARY KEY, user_role INTEGER, user_contact INTEGER)',
    'style (style_id INTEGER PRIMARY KEY, style_layout)',
    'page (page_id INTEGER PRIMARY KEY, page_name, comments INTEGER, page_tree_json)',
    'shared_components (id INTEGER PRIMARY KEY, system_region_config)',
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
function db_q($sql, $values = array())
{
    global $pdo;
    $statement = $pdo->prepare($sql);

    return $statement->execute($values);
}
function db_items($sql) { return pg_test_sql($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = pg_test_sql($sql)->fetch(PDO::FETCH_NUM); return $row ? $row[0] : ''; }
function db_values($sql) { return pg_test_sql($sql)->fetchAll(PDO::FETCH_COLUMN); }
function insert_id() { global $pdo; return (int) $pdo->lastInsertId(); }
function e($value) { return str_replace("'", "''", (string) $value); }
function escape_like($value) { return addcslashes((string) $value, '\\%_'); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has($table, $column = null) { return ($column === null) && ((int) db_value("SELECT COUNT(*) FROM sqlite_master WHERE name = '" . $table . "'") > 0); }
function pg_basename($path) { return basename($path); }
function pg_coll_field_kinds($page_id) { return array(); }
function pg_sanitize_rich_text($html, $profile = '') { return $html; }
function prepare_rich_text_editor_content_for_input($html) { return str_replace('src="/', 'src="{path}', $html); }
function pg_comment_replies_ready() { return false; }
function pg_comment_announce_ready() { return false; }
function pg_comment_refresh_record_info($page_id, $item_type, $item_id) {}
// The record pages of a form: the classic ones by their row, the designed
// ones by the component that names its page here.
function pg_reference_views($form_page_id, $for_everyone)
{
    $views = array();

    foreach (db_values("SELECT page_id FROM form_item_view_pages WHERE collection = 'a' AND custom_form_page_id = " . (int) $form_page_id) as $id) {
        $views[] = array('access' => 'public', 'viewable' => true, 'page_id' => (int) $id, 'filters' => array());
    }

    foreach (pg_test_components() as $cfg) {
        if ($cfg['custom_form_page_id'] === (int) $form_page_id) {
            $views[] = array('access' => 'public', 'viewable' => true, 'page_id' => $cfg['page'], 'filters' => array());
        }
    }

    return $views;
}
function pg_test_components()
{
    return array_map(function ($json) { return json_decode($json, true); }, db_values("SELECT system_region_config FROM shared_components"));
}
function pg_sw_page_widget($page_id, $type, $test = null)
{
    foreach (pg_test_components() as $cfg) {
        if (($cfg['page'] === (int) $page_id) && ($cfg['regionType'] === $type) && (($test === null) || $test($cfg))) {
            return array('id' => 1, 'cfg' => $cfg);
        }
    }

    return null;
}
function pg_sw_form_widget_form_page_id($cfg) { return (int) ($cfg['custom_form_page_id'] ?? 0); }
function pg_sw_filters_compare_viewer($filters) { return false; }
function pg_comment_record_state($page_id, $form_page_id, $form_id) { return 'pass'; }
function pg_record_revisions_forget($form_id) {}
function generate_form_reference_code() { return 'R'; }
function check_if_pretty_urls_are_enabled($page_id) { return false; }
function convert_bytes_to_string($bytes, $decimals = 0) { return $bytes . ' B'; }
function pg_format_number($amount, $decimals = 2) { return number_format((float) $amount, (int) $decimals, '.', ','); }
function pg_import_column_lengths($rows) { return array(); }

// The reader: the kept file is a JSON list of items.
function pg_import_wordpress_open($file) { return array('at' => 0, 'items' => json_decode((string) file_get_contents($file), true)); }
function pg_import_wordpress_next(&$cursor) { return $cursor['items'][$cursor['at']++] ?? null; }
function pg_import_wordpress_plan($item) { return array('title' => $item['title'], 'detail' => ''); }

// A module's own code with the insert id SQLite's; what it loads at its head
// is loaded before it here.
function pg_test_load($file, $changes = array())
{
    $code = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/' . $file));
    $code = preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR \. \'\/includes\/import\/(?:write_record|media)\.php\'\);$/m', '', $code);
    $code = str_replace('mysqli_insert_id(db::$con)', 'insert_id()', $code);

    foreach ($changes as $from => $to) {
        if (strpos($code, $from) === false) {
            throw new RuntimeException($from . ' is not in ' . $file);
        }

        $code = str_replace($from, $to, $code);
    }

    eval('?>' . $code);
}

pg_test_load('fn/importers.php', array(
    "return is_file(\$file) ? \$file : '';" => 'return ' . var_export(__FILE__, true) . ';',
    "if (is_file(\$file)) {\n        require_once(\$file);" => "if (is_file(\$file) && !function_exists('pg_import_write_' . \$kind)) {\n        require_once(\$file);",
));
// No address is asked: the addresses that would be are listed. One of
// good.test is brought in, and takes its time.
$asked = array();
pg_test_load('import/media.php', array(
    'function pg_import_media_download(' => 'function pg_test_whole_download(',
    'function pg_import_media_get(' => 'function pg_test_whole_get(',
    "require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');" => '',
));
function pg_import_media_download($import, $url, $options)
{
    global $asked;
    $asked[] = $url;

    if (strpos($url, 'https://good.test/') === 0) {
        usleep(50000);
        $name = basename($url);
        db("INSERT INTO files (name) VALUES ('" . $name . "')");

        return array('ok' => true, 'id' => insert_id(), 'name' => $name, 'reason' => '', 'again' => false);
    }

    return array('ok' => false, 'id' => 0, 'name' => '', 'reason' => 'asked', 'again' => false);
}
// The other site's answer to the whole download: a picture of 5 MB, cut at
// the cap it is asked with. PHP itself takes uploads of 2 MB.
function pg_import_media_get($url, $temp, $max)
{
    $size = 5 * 1048576;
    file_put_contents($temp, "\x89PNG\r\n\x1A\n" . str_repeat("\0", min($size, $max)));

    return array('ok' => $size <= $max, 'status' => 200, 'received' => min($size, $max), 'capped' => $size > $max, 'content_type' => 'image/png');
}
function pg_upload_limits() { return array('file_max' => 2 * 1048576); }
function pg_explorer_disk_has_room($bytes) { return $GLOBALS['room']; }
function pg_photo_location_memory($size) {}
function pg_ini_bytes($value) { return $GLOBALS['memory']; }
function pg_file_store_upload($path, $name, $size, $options) { return array('ok' => true, 'file' => array('id' => 1, 'name' => $name)); }
$GLOBALS['room'] = true;
$GLOBALS['memory'] = 0;
pg_test_load('import/write_record.php');
require_once(PG_FUNCTIONS_DIR . '/includes/import/item_page.php');
pg_test_load('import/write_comment.php');
pg_test_load('import/write_file.php');

// A page is written by the designer's save, which needs a whole site.
pg_test_load('import/write_page.php', array('function pg_import_write_page(' => 'function pg_test_whole_page('));
function pg_import_write_page($item, $import)
{
    db("INSERT INTO page (page_name) VALUES ('p')");

    return array('result' => 'made', 'id' => insert_id(), 'reason' => '');
}

$post = function ($id, $data = array(), $kind = 'record') {
    return array('kind' => $kind, 'source_key' => 'x:post:' . $id, 'title' => 'Post ' . $id, 'data' => $data + array('body' => 'Body'));
};
$comment = function ($id, $post_id, $message = 'Text', $post_kind = 'record') {
    return array('kind' => 'comment', 'source_key' => 'x:comment:' . $id, 'title' => '', 'data' => array('post' => 'x:post:' . $post_id, 'post_kind' => $post_kind, 'message' => $message, 'published' => true, 'name' => 'Ann'));
};
$file = function ($id, $url) {
    return array('kind' => 'file', 'source_key' => 'x:post:' . $id, 'title' => 'File', 'data' => array('url' => $url));
};

// The ids are this process's own, so that two runs never share a kept file.
$number = 700000000 + getmypid() * 100;

/**
 * The check of a new upload, then its run with the form chosen: of each what
 * is written, was imported before and is left out by kind, and the reasons.
 */
$both = function ($items, $form = 5, $mapping = array()) use (&$number) {
    $id = ++$number;
    db("INSERT INTO imports VALUES ($id, 'wordpress', 'x.xml', 'uploaded', '', '', '', '', 1, 1, 0, 0)");
    $source = pg_import_source_path($id, 'x.xml');
    register_shutdown_function(function () use ($id, $source) {
        @unlink($source);
        @unlink(pg_import_cursor_path($id));
        @unlink(pg_import_mark_path($id));
    });
    file_put_contents($source, json_encode($items));
    $dry = pg_import_dry_run($id, 20);
    pg_test_dry($id, pg_import_get($id)['report']['dry']);
    $answer = array('page_comments' => $dry['page_comments'] ?? null, 'check' => array(), 'run' => array(), 'check_reasons' => array(), 'run_reasons' => array());

    foreach ($dry['counts'] as $kind => $counts) {
        $answer['check'][$kind] = array($counts['made'], $counts['skipped'], $counts['failed']);
    }

    foreach ($dry['lines'] as $line) {
        if (!$line['seen'] && ($line['refusal'] !== '')) {
            $answer['check_reasons'][] = $line['refusal'];
        }
    }

    pg_import_start($id, $mapping + array('form' => $form, 'title' => 1));
    $run = pg_import_run($id, 20);

    foreach ($run['counts'] as $kind => $counts) {
        $answer['run'][$kind] = array($counts['made'], $counts['seen'], $counts['skipped'] - $counts['seen'] + $counts['failed']);
        $answer['failed'][$kind] = $counts['failed'];
    }

    foreach (pg_import_get($id)['report']['lines'] as $line) {
        if (($line['result'] !== 'made') && ($line['reason'] !== 'Imported already.' || ($line['kind'] === 'file'))) {
            $answer['run_reasons'][] = $line['reason'];
        }
    }

    return $answer;
};

// What the check of an import kept on its row, which the run writes over.
function pg_test_dry($id, $dry = null)
{
    static $kept = array();

    return ($dry === null) ? $kept[$id] : ($kept[$id] = $dry);
}

// The comments that stand on a page that is not there.
$no_page = function () {
    return (int) db_value("SELECT COUNT(*) FROM comments WHERE item_type = '' AND page_id NOT IN (SELECT page_id FROM page)");
};

$out = array();

try {
    db("INSERT INTO user VALUES (1, 0, 0)");
    db("INSERT INTO form_fields VALUES (1, 5, 'title', 'text box', 0, 0, 1)");

    // ---- No form has a page that shows its records ----
    db("INSERT INTO custom_form_pages VALUES (5), (6)");
    db("INSERT INTO page (page_id, page_name, comments) VALUES (52, 'post', 1)");
    db("INSERT INTO form_item_view_pages VALUES (50, 5, 'b'), (51, 99, 'a')");
    $out['no_item_page'] = $both(array($post(1), $comment(1, 1)));

    // ---- Every reason in one file ----
    db("INSERT INTO form_item_view_pages VALUES (52, 5, 'a')");
    $out['reasons'] = $both(array(
        $comment(10, 10),
        $post(10), $comment(11, 10), $comment(12, 10, '<p> </p>'),
        $post(11, array('wp_status' => 'private')), $comment(13, 11),
        $post(12, array('protected' => true)), $comment(14, 12),
        $comment(15, 99), $comment(16, 10, 'Text', 'file'),
        $post(13, array(), 'page'), $comment(17, 13, 'Text', 'page'),
        $file(14, '/uploads/a.jpg'),
    ));
    $out['no_design'] = pg_test_dry($number)['no_design'] ?? null;

    // ---- The pages left out by choice on a site without a design ----
    $out['no_design_out'] = $both(array($post(15, array(), 'page')), 5, array('page_folder' => PG_IMPORT_LEAVE_OUT));

    // ---- One post twice in the file, one without a key, and many alike ----
    $many = array();

    for ($i = 0; $i < 25; $i++) {
        $many[] = $comment(200 + $i, 999, '<b>' . $i . '</b>');
    }

    $number_before = $number;
    $out['twice'] = $both(array_merge(array($post(100), $post(100), array('source_key' => ' ', 'title' => 'No key') + $post(101)), $many));
    $dry = pg_test_dry($number_before + 1);
    $out['unplaced'] = pg_import_unplaced_rows($dry['unplaced']);
    $out['twice_note'] = $dry['lines'][1]['refusal'];

    // ---- A page in the file, once the site has a design ----
    db("INSERT INTO style VALUES (1, 'visual_designer')");
    $out['page'] = $both(array($post(20, array(), 'page'), $comment(20, 20, 'Text', 'page')));
    $out['with_design'] = pg_test_dry($number)['no_design'] ?? null;

    // ---- Later files: new comments on posts an earlier import made ----
    $out['earlier'] = $both(array($post(10), $comment(11, 10), $comment(30, 10), $post(20, array(), 'page'), $comment(31, 20, 'Text', 'page')));
    $out['earlier_alone'] = $both(array($comment(32, 10), $comment(33, 10, '')));
    db("UPDATE forms SET page_id = 6");
    $out['earlier_no_item_page'] = $both(array($comment(34, 10)));
    db("DELETE FROM forms");
    $out['earlier_deleted'] = $both(array($post(10), $comment(35, 10)));
    db("DELETE FROM page");
    $before = $no_page();
    $out['earlier_page_deleted'] = $both(array($post(20, array(), 'page'), $comment(36, 20, 'Text', 'page')));
    $out['earlier_page_deleted_alone'] = $both(array($comment(37, 20, 'Text', 'page')));
    $out['comments_on_no_page'] = $no_page() - $before;

    // ---- A form that is gone when the run starts ----
    $out['form_gone'] = $both(array($post(40), $comment(40, 40), $post(41, array('wp_status' => 'private'))), 999);

    // ---- A form without such a page, chosen after the check ----
    $out['form_chosen_later'] = $both(array($post(50), $comment(50, 50)), 6);

    // ---- The record page of that form made in the Studio ----
    db("DELETE FROM form_item_view_pages");
    db("INSERT INTO page (page_id, page_name, comments) VALUES (900, 'studio-post', 1)");
    db("INSERT INTO shared_components VALUES (1, '{\"regionType\":\"form_item_view\",\"custom_form_page_id\":7,\"page\":900}')");
    db("INSERT INTO custom_form_pages VALUES (7)");
    db("INSERT INTO form_fields VALUES (2, 7, 'title', 'text box', 0, 0, 1)");
    $out['designed'] = $both(array($post(70), $comment(70, 70)), 7, array('title' => 2));
    $out['designed_comment'] = db_item("SELECT comments.page_id, comments.item_type, forms.page_id AS form FROM comments JOIN forms ON forms.id = comments.item_id ORDER BY comments.id DESC LIMIT 1");
    $out['designed_later'] = $both(array($comment(71, 70)), 7, array('title' => 2));

    // ---- A file an earlier import fetched for a body, under its address ----
    db("INSERT INTO files VALUES (7, 'a.jpg')");
    db("INSERT INTO import_items VALUES (NULL, " . ($number) . ", 'file', 7, '" . pg_import_media_key(pg_import_media_normal('https://old.test/a.jpg')) . "')");
    $out['file_earlier'] = $both(array($file(60, 'http://old.test/a.jpg')));

    // ---- The pages, then the files, left out on the screen ----
    $items = array(
        $post(80, array(), 'page'), $comment(80, 80, 'Text', 'page'), $comment(81, 80, '', 'page'),
        $post(81, array('body' => '<img src="https://old.test/b.jpg"><img src="https://old.test/a.jpg">', 'picture' => 'x:post:82')), $comment(82, 81),
        $file(82, 'https://old.test/c.jpg'), $file(83, 'http://old.test/a.jpg'),
    );
    db("INSERT INTO form_fields VALUES (12, 5, 'body', 'text area', 1, 0, 2), (13, 5, 'picture', 'file upload', 0, 0, 3)");
    $pages = (int) db_value("SELECT COUNT(*) FROM page");
    $out['pages_out'] = $both(array_slice($items, 0, 3), 5, array('page_folder' => PG_IMPORT_LEAVE_OUT));
    $out['pages_out']['pages'] = (int) db_value("SELECT COUNT(*) FROM page") - $pages;
    $out['files_out'] = $both(array_slice($items, 3), 5, array('file_folder' => PG_IMPORT_LEAVE_OUT, 'body' => 12, 'picture' => 13));
    $out['files_out']['asked'] = $asked;
    $out['files_out']['body'] = (string) db_value("SELECT data FROM form_data WHERE form_field_id = 12 ORDER BY form_id DESC LIMIT 1");
    $out['files_out']['notes'] = (string) (pg_import_get($number)['report']['lines'][0]['reason'] ?? '');

    // ---- A post with more pictures than one step brings in ----
    $pictures = function ($addresses) {
        return implode('', array_map(function ($address) { return '<img src="' . $address . '">'; }, $addresses));
    };
    $run_steps = function ($addresses) use (&$number, &$asked, $post, $pictures) {
        $id = ++$number;
        $asked = array();
        db("INSERT INTO imports VALUES ($id, 'wordpress', 'x.xml', 'uploaded', '', '', '', '', 1, 1, 0, 0)");
        file_put_contents(pg_import_source_path($id, 'x.xml'), json_encode(array($post($id, array('body' => $pictures($addresses))), $post($id . 'b'))));
        register_shutdown_function(function () use ($id) {
            @unlink(pg_import_source_path($id, 'x.xml'));
            @unlink(pg_import_cursor_path($id));
            @unlink(pg_import_mark_path($id));
        });
        pg_import_start($id, array('form' => 5, 'title' => 1, 'body' => 12));
        $steps = 0;
        $records = (int) db_value("SELECT COUNT(*) FROM forms");

        do {
            $run = pg_import_run($id, 1);
            $steps++;
        } while (($run['status'] === 'running') && ($steps < 20));

        return array(
            'status' => $run['status'], 'steps' => $steps, 'position' => $run['position'], 'asked' => $asked,
            'records' => (int) db_value("SELECT COUNT(*) FROM forms") - $records,
            'body' => (string) db_value("SELECT data FROM form_data WHERE form_field_id = 12 ORDER BY form_id DESC LIMIT 1"),
            'lines' => array_column(pg_import_get($id)['report']['lines'], 'reason'),
        );
    };
    $good = array_map(function ($i) { return 'https://good.test/p' . $i . '.jpg'; }, range(1, 30));
    $out['many'] = $run_steps($good);
    $out['some_dead'] = $run_steps(array_merge(array('https://dead.test/1.jpg'), array_map(function ($i) { return 'https://good.test/q' . $i . '.jpg'; }, range(1, 30)), array('https://dead.test/2.jpg')));
    $out['all_dead'] = $run_steps(array_map(function ($i) { return 'https://dead.test/' . $i . '.jpg'; }, range(1, 30)));
    $asked = array();
    $product = pg_import_media_localize(array('id' => 1, 'mapping' => array()), array(1), $pictures(array_map(function ($i) { return 'https://dead.test/' . $i . '.jpg'; }, range(1, 30))));
    $out['product'] = array('asked' => count($asked), 'left' => count($product['notes']), 'last' => end($product['notes']));

    // ---- A picture larger than PHP takes as an upload ----
    $import = array('id' => $number, 'user_id' => 1, 'mapping' => array('file_folder' => 1));
    db("CREATE TABLE folder (folder_id INTEGER, folder_parent INTEGER)");
    $pdo->exec("ALTER TABLE files ADD COLUMN user");
    $download = function () use ($import) { return pg_test_whole_download($import, 'https://old.test/large.png', array()); };
    $out['large'] = $download();
    $room = false;
    $out['large_no_room'] = $download();
    $room = true;
    $memory = 1048576;
    $out['large_no_memory'] = $download();
} catch (\Throwable $error) {
    $out = array('error' => $error->getMessage() . ' ' . basename($error->getFile()) . ':' . $error->getLine());
}

echo json_encode($out);
