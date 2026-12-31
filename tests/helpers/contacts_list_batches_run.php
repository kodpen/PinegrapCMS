<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads the Contacts list of a small site batch by batch on an in-memory
 * SQLite database, in a PHP of its own so its stubs meet no other test's
 * functions: once as the screen's source reads it, once with every join in
 * the FROM and one read a batch. The case comes as JSON in the first
 * argument; prints one JSON object for tests/contacts_list_batches_test.php.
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

$case = json_decode((string) $argv[1], true);

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
require_once(__DIR__ . '/contact_since_none.php');
define('AFFILIATE_PROGRAM', false);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$queries = array();

$pdo->exec('CREATE TABLE contacts (id INTEGER PRIMARY KEY, first_name TEXT, last_name TEXT, company TEXT, email_address TEXT, business_phone TEXT, home_phone TEXT, mobile_phone TEXT, opt_in INTEGER, user INTEGER, timestamp INTEGER, image TEXT, file_id INTEGER, business_country TEXT)');
$pdo->exec('CREATE TABLE user (user_id INTEGER PRIMARY KEY, user_username TEXT, user_role INTEGER, user_contact INTEGER)');
$pdo->exec('CREATE TABLE contacts_contact_groups_xref (contact_id INTEGER, contact_group_id INTEGER)');
$pdo->exec('CREATE TABLE contact_scores (contact_id INTEGER PRIMARY KEY, interest INTEGER)');
$pdo->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, contact_id INTEGER, status TEXT)');

// 23 contacts: equal names and times, NULL names, every fifth in no group,
// some twice in one group, some of a group nobody lists, contact 4 with two
// users and with two orders.
for ($id = 1; $id <= 23; $id++) {
    $pdo->prepare('INSERT INTO contacts VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL)')->execute(array($id, 'Name ' . ($id % 4),
        ($id % 7) ? 'Last ' . ($id % 3) : null, ($id % 2) ? 'Firm' : '', 'p' . $id . '@example.test', '', '', '', $id % 2, ($id % 6) ? null : 1, 1700000000 + ($id % 5), '', 0));

    if ($id % 5) {
        $pdo->exec('INSERT INTO contacts_contact_groups_xref VALUES (' . $id . ', ' . (1 + $id % 3) . '), (' . $id . ', ' . (($id % 4) ? 1 : 9) . ')');
    }
}

$pdo->exec("INSERT INTO user VALUES (1, 'editor', 0, NULL), (2, 'member', 3, 4), (3, 'member', 3, 4), (4, 'zed', 3, 8)");
$pdo->exec("INSERT INTO contact_scores VALUES (3, 50), (4, 90), (9, 50)");
$pdo->exec("INSERT INTO orders VALUES (1, 4, 'complete'), (2, 4, 'exported'), (3, 7, 'complete'), (4, 9, 'incomplete')");

class db
{
    public static $con = null;
}

function db_q($sql, array $params = array())
{
    global $pdo, $queries;

    $queries[] = $sql;

    // SQLite has no <=>; its IS NULL is true for a real NULL only, as <=> is.
    $query = $pdo->prepare(str_replace(' <=> NULL', ' IS NULL', $sql));

    // SQLite never finds a number equal to its text, MySQL does.
    foreach (array_values($params) as $at => $value) {
        $query->bindValue($at + 1, is_numeric($value) ? (int) $value : $value, is_numeric($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }

    $query->execute();

    return $query;
}

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_list_state($screen, $columns, $default) { return array('sorts' => $GLOBALS['case']['sort'] ? array($GLOBALS['case']['sort']) : array($default)); }
function pg_date_input_iso($value) { return (string) $value; }
function pg_list_order_by($levels, $sql) { return 'contacts.id'; }
// The marks of a name are not SQLite's to compare: a name is a plain column here.
function pg_name_search_column($expr, $in = '') { return ($in === '') ? $expr : array('expr' => $expr, 'in' => $in); }
function pg_name_search_columns($exprs) { return array_map('pg_name_search_column', $exprs); }
function pg_list_search_terms($search, $phones = false) { return ($search === '') ? array() : explode(' ', $search); }
function pg_list_search_where($terms, $columns, $labels = array())
{
    $parts = array();
    $params = array();

    foreach ($terms as $term) {
        $parts[] = '(' . implode(' OR ', array_map(function ($column) { return is_array($column) ? $column['in'] . ' AND ' . $column['expr'] . ' LIKE ?)' : $column . ' LIKE ?'; }, $columns)) . ')';
        $params = array_merge($params, array_fill(0, count($columns), '%' . $term . '%'));
    }

    return array('sql' => implode(' AND ', $parts), 'params' => $params);
}

// The driver reads its results from SQLite.
eval('?>' . str_replace(array('mysqli_fetch_assoc($result)', 'mysqli_fetch_row($result)'), array('$result->fetch(PDO::FETCH_ASSOC)', '$result->fetch(PDO::FETCH_NUM)'),
    file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php')));
// pg_contact_list_filter() asks for the driver by its file; it is here already.
eval('?>' . str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');", '', file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/contact_list.php')));

$_SESSION['software']['view_contacts'] = $case['state'] + array('start_month' => 1, 'start_day' => 1, 'start_year' => 2020, 'stop_month' => 1, 'stop_day' => 1, 'stop_year' => 2030, 'contact_group' => '[All]', 'advanced_filters' => false);
$groups = array_map(function ($id) { return array('id' => (string) $id, 'name' => 'G' . $id); }, $case['groups']);
$list = pg_contact_list_filter(array('role' => $case['role'], 'id' => 1), $case['filter'], $groups, !empty($case['whole']));

// The read of everything looks the users up by its joins.
$joined_search = array('contacts.first_name', 'contacts.last_name', 'contacts.company', 'contacts.email_address', 'last_modified_user.user_username', 'contact_user.user_username');

$spec = array(
    'list' => 'view_contacts',
    'columns' => array_intersect_key(pg_contact_list_columns_for_test(), array_flip(array('first_name', 'last_name', 'user', 'score', 'last_modified'))),
    'from' => $list['tables'],
    'index_sort' => 'last_modified',
    'joins' => $list['joins'] + array('contact_scores' => 'LEFT JOIN contact_scores ON contact_scores.contact_id = contacts.id'),
    'where' => $list['condition'],
    'params' => $list['params'],
    'id' => 'contacts.id',
    'id_order' => 'asc',
    'select' => pg_contact_list_select($case['filter'], true),
    'group' => true,
    'search' => array('columns' => $joined_search, 'labels' => array()),
    'levels' => $list['sort_levels'],
    'rows' => function ($records) {
        return array_map(function ($record) { ksort($record); return array('id' => $record['id'], 'cells' => array(), 'record' => $record); }, $records);
    },
);

function pg_contact_list_columns_for_test()
{
    return array(
        'first_name' => array('heading' => 'First Name', 'sort' => 'contacts.first_name'),
        'last_name' => array('heading' => 'Last Name', 'sort' => 'contacts.last_name'),
        'user' => array('heading' => 'User', 'sort' => 'contact_user.user_username'),
        'score' => array('heading' => 'Score', 'sort' => 'contact_scores.interest'),
        'last_modified' => array('heading' => 'Last Modified', 'sort' => 'contacts.timestamp'),
    );
}

// Every batch from the first to the last, and the queries of the first two.
function contacts_list_batches_walk(array $source, $search)
{
    global $queries;

    $walk = array('batches' => array(), 'queries' => array());
    $cursor = null;

    do {
        $queries = array();
        $page = pg_list_table_page($source, pg_list_table_search_terms($source, $search), $cursor, 5);
        $walk['queries'][] = $queries;
        unset($page['counted']);
        $walk['batches'][] = $page;
        $cursor = $page['next'];
    } while (($cursor !== null) && (count($walk['batches']) < 20));

    return $walk;
}

$whole = $spec;

if (empty($case['joined_search'])) {
    // The phones' digits are not SQLite's to compare.
    $spec['search']['columns'] = array_values(array_filter(pg_contact_list_search_columns($case['filter'], false, $groups), function ($column) {
        return !is_array($column) || isset($column['in']);
    }));
}

$whole['from'] = $list['tables'] . ' ' . implode(' ', $spec['joins']);
unset($whole['joins']);

echo json_encode(array(
    'screen' => contacts_list_batches_walk(pg_list_table_source($spec), $case['search']),
    'whole' => contacts_list_batches_walk(pg_list_table_source($whole), $case['search']),
));
