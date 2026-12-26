<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the Fediverse inbox, the blocks, the delivery queue, the personal data
 * export and the erasure on an in-memory SQLite copy of their tables, whose address columns compare as
 * includes/install/baseline.sql says. A process of its own, because the test
 * runner has the real db_q(). Prints one JSON object that
 * tests/activitypub_exact_test.php reads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL & ~E_DEPRECATED);
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

// PHP 8.4 has a class of its own for SQLite, and 8.5 deprecates the methods
// PDO had for it.
$own_class = class_exists('Pdo\\Sqlite');
$driver = $own_class ? 'Pdo\\Sqlite' : 'PDO';
$add_collation = $own_class ? 'createCollation' : 'sqliteCreateCollation';
$pdo = new $driver('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// The tables' own collation: a letter's case and accent do not count.
$pdo->$add_collation('FOLDED', function ($a, $b) {
	$fold = function ($text) {
		return strtr(mb_strtolower($text, 'UTF-8'), array('é' => 'e', 'ş' => 's', 'ü' => 'u'));
	};

	return strcmp($fold($a), $fold($b));
});

$baseline = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
$address = function ($table, $column) use ($baseline) {
	preg_match('/CREATE TABLE `' . $table . '` \(.*?\n\s*`' . $column . '` ([^\n]+)\n/s', $baseline, $match);

	return $column . " TEXT COLLATE " . ((strpos($match[1], 'COLLATE utf8mb4_bin') !== false) ? 'BINARY' : 'FOLDED') . " NOT NULL DEFAULT ''";
};

foreach (array(
	'ap_followers (id INTEGER PRIMARY KEY, ' . $address('ap_followers', 'actor_id') . ', inbox, shared_inbox, name, avatar, followed_at, UNIQUE (actor_id))',
	'ap_reactions (id INTEGER PRIMARY KEY, kind, ' . $address('ap_reactions', 'actor_id') . ', object_id, activity_id, reaction_key, created_at, UNIQUE (reaction_key))',
	'ap_blocks (id INTEGER PRIMARY KEY, kind, ' . $address('ap_blocks', 'value') . ', created_at, UNIQUE (kind, value))',
	'ap_outbox (id INTEGER PRIMARY KEY, activity_id, ' . $address('ap_outbox', 'inbox') . ', body, attempts, next_at, state, created_at)',
	"comments (id INTEGER PRIMARY KEY, page_id, item_type, item_id, message, published DEFAULT '1', created_user_id DEFAULT 0, " . $address('comments', 'remote_actor') . ', ' . $address('comments', 'remote_id') . ')',
	'page (page_id INTEGER PRIMARY KEY)',
) as $table) {
	$pdo->exec('CREATE TABLE ' . $table);
}

$pdo->exec('INSERT INTO page VALUES (1)');

class db { public static $con = true; }
class test_rows { public static $affected = 0; }

function db_q($sql, $params = array())
{
	global $pdo;

	$sql = str_replace('INSERT IGNORE', 'INSERT OR IGNORE', $sql);
	$sql = str_replace('ON DUPLICATE KEY UPDATE', 'ON CONFLICT DO UPDATE SET', $sql);
	$sql = preg_replace('/VALUES\((\w+)\)/', 'excluded.$1', $sql);
	$query = $pdo->prepare($sql);
	$query->execute(array_values($params));
	test_rows::$affected = $query->rowCount();

	return ($query->columnCount() > 0) ? new ArrayIterator($query->fetchAll(PDO::FETCH_ASSOC)) : true;
}
function test_fetch($result) { $row = $result->current(); $result->next(); return $row ? $row : null; }
function test_count($result) { return count($result); }
function test_affected() { return test_rows::$affected; }
function pg_ap_remote_actor($actor) { return array('inbox' => $actor . '/inbox', 'shared_inbox' => '', 'name' => 'x', 'avatar' => ''); }
function pg_page_cache_mark_dirty() {}
function pg_schema_has($table, $column = null) { return $table === 'comments'; }
function pg_comment_likes_forget_ids($ids) {}
function pg_notification_delete_for_record($column, $ids) {}
function pg_comments_settings($page) { return array('enabled' => true, 'require_login' => false, 'allow_new' => true, 'auto_publish' => true); }
function pg_comments_allow_new($page_id, $item_type, $item_id, $allow) { return $allow; }
function pg_comment_own_save($edit, $text) { return db_q('UPDATE comments SET message = ? WHERE id = ?', array($text, $edit['comment']['id'])); }
function db_values($sql) { return array_map('current', iterator_to_array(db_q($sql))); }
function e($value) { return str_replace("'", "''", (string) $value); }

foreach (array('activitypub.php', 'activitypub_outbox.php', 'activitypub_inbox.php', 'activitypub_moderation.php', 'activitypub_comments.php') as $file) {
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file);
	$source = preg_replace('/^\s*require_once\([^\n]*(?:activitypub|notification_records)[^\n]*$/m', '', $source);
	$source = str_replace(array('mysqli_fetch_assoc(', 'mysqli_num_rows(', 'mysqli_affected_rows(db::$con)', 'function pg_ap_remote_actor('), array('test_fetch(', 'test_count(', 'test_affected()', 'function test_unused_remote_actor('), $source);
	eval('?>' . $source);
}

// The export's condition and the erasure's own way for these comments.
foreach (array('privacy_export.php' => array('pg_privacy_normalize_actor', '_pg_privacy_export_in', '_pg_privacy_export_ids'), 'privacy.php' => array('pg_privacy_fediverse_lists', 'pg_privacy_fediverse_ids', '_pg_privacy_erase_apply_remote_comments')) as $file => $names) {
	$source = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file));

	foreach ($names as $name) {
		preg_match('/^function ' . $name . '\(.*?^}/ms', $source, $found);
		eval(preg_replace('/^\s*require_once\([^\n]*activitypub[^\n]*$/m', '', $found[0]));
	}
}

require __DIR__ . '/activitypub_exact_scenario.php';
