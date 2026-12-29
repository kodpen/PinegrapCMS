<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Helper of tests/list_table_first_batch_test.php: which queries
 * pg_list_table_page() asks and what it answers, for a list read from one
 * FROM and for one read as branches, over 12 made-up rows in SQLite. A word,
 * the batch and the rows to read on are given in $argv[1]. Prints JSON.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgListFirstBatch;

if (PHP_SAPI !== 'cli') {
    exit;
}

$case = json_decode((string) $argv[1], true);
define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
$root = PG_FUNCTIONS_DIR . '/includes/fn/';

$pdo = new \PDO('sqlite::memory:');
$pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE thing (id INTEGER PRIMARY KEY, name TEXT, made INTEGER)');
$pdo->exec('CREATE TABLE part (thing_id INTEGER)');

for ($id = 1; $id <= 12; $id++) {
    $pdo->exec("INSERT INTO thing VALUES ($id, 'Row $id " . (($id % 4) ? 'plain' : 'rare') . "', $id)");
    // Each thing has two parts: the list's join repeats it.
    $pdo->exec("INSERT INTO part VALUES ($id), ($id)");
}

$asked = array();

function db_q($sql, $params = array())
{
    $GLOBALS['asked'][] = $sql;

    if (($GLOBALS['case']['fail'] ?? 0) === count($GLOBALS['asked'])) {
        return false;
    }

    // SQLite takes no brackets round a branch, only a table in them.
    $query = $GLOBALS['pdo']->prepare(strtr($sql, array(
        '(SELECT * FROM (' => 'SELECT * FROM (SELECT * FROM (',
        '(SELECT COUNT(*) AS' => 'SELECT * FROM (SELECT COUNT(*) AS',
    )));
    $query->execute(array_values($params));

    return $query;
}

function mysqli_fetch_row($result) { return $result->fetch(\PDO::FETCH_NUM); }
function mysqli_fetch_assoc($result) { return $result->fetch(\PDO::FETCH_ASSOC); }
function lang($text) { return is_array($text) ? 'en' : $text; }

foreach (array('pasted_address.php', 'list_paging.php', 'list_table.php') as $file) {
    eval('namespace PgListFirstBatch;' . substr(file_get_contents($root . $file), 5));
}

$spec = array(
    'list' => 'things',
    'columns' => array('name' => array('heading' => 'Name', 'sort' => 'name')),
    'from' => 'thing JOIN part ON part.thing_id = thing.id',
    'where' => '1 = 1',
    'id' => 'thing.id',
    'group' => true,
    'select' => 'thing.id AS id, thing.name AS name',
    'created' => !empty($case['created']) ? 'thing.made' : '',
    'rows' => function ($records) {
        return array_map(function ($record) {
            return array('id' => (string) $record['id'], 'cells' => array());
        }, $records);
    },
);

if (!empty($case['branches'])) {
    $spec = array(
        'branches' => array(
            array('sql' => 'SELECT id, name FROM thing WHERE id <= 6', 'params' => array()),
            array('sql' => 'SELECT id, name FROM thing WHERE id > 6', 'params' => array()),
        ),
        'id' => 'id',
        'group' => false,
        'select' => 'id, name',
        'created' => '',
    ) + $spec;
    unset($spec['from']);
}

$source = pg_list_table_source($spec);

if (!empty($case['word'])) {
    $source['where'] = "name LIKE '%" . $case['word'] . "%'";
}

$source['all'] = !empty($case['all']);
$before = time();
$page = pg_list_table_page($source, array(), null, $case['batch']);
$first = count($asked);

if (!empty($case['next'])) {
    $page = pg_list_table_page($source, array(), $page['next'], $case['batch']);
}

echo json_encode(array(
    'queries' => count($asked) - (!empty($case['next']) ? $first : 0),
    'counts' => count(preg_grep('/COUNT\(/', $asked)),
    'page' => ($page === false) ? false : array(
        'ids' => array_column($page['rows'], 'id'),
        'more' => $page['next'] !== null,
        'total' => $page['total'],
        'newest' => $page['newest'] ?? null,
        'counted' => isset($page['counted']) && ($page['counted'] >= $before) && ($page['counted'] <= time()),
    ),
));
