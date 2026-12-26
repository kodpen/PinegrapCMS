<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the payment of a form's fee starts (pg_form_payment_mark_paid()),
 * against a small SQLite database; prints as JSON what was made, in order,
 * and the language it was made in. A process of its own, because the test
 * runner has the real db().
 * Usage: php form_campaign_payment_run.php <json: sql (changes to the record
 * and the order it starts with), steps (SQL run before each call)>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	echo json_encode(array('skipped' => true));
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

$pg_cp = json_decode((string) $argv[1], true) + array('sql' => '', 'steps' => array(''));
$pg_cp_db = new PDO('sqlite::memory:');
$pg_cp_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pg_cp_affected = 0;
$pg_cp_made = array();
$pg_cp_language = 'panel';

// Record 31 of form 4 owes order 70, sent by contact 9.
$pg_cp_db->exec("CREATE TABLE forms (id INTEGER, page_id INTEGER, contact_id INTEGER, user_id INTEGER, reference_code TEXT, order_id INTEGER, paid_at INTEGER);
	CREATE TABLE orders (id INTEGER, order_number TEXT, status TEXT, total INTEGER, paid_at INTEGER, legal_acceptance TEXT);
	INSERT INTO forms VALUES (31, 4, 9, 0, 'AB12', 70, 0);
	INSERT INTO orders VALUES (70, '1009', 'complete', 5000, 0, 'de');" . $pg_cp['sql']);

class db { public static $con = null; }

// SQLite updates one table at a time.
function db_q($sql, $params = array())
{
	global $pg_cp_db, $pg_cp_affected;

	if (preg_match('/^UPDATE forms INNER JOIN orders ON (.+?) SET forms\.(\w+ = \?) WHERE (.+)$/s', $sql, $parts)) {
		$sql = 'UPDATE forms SET ' . $parts[2] . ' WHERE EXISTS (SELECT 1 FROM orders WHERE (' . $parts[1] . ') AND ' . $parts[3] . ')';
	}

	$query = $pg_cp_db->prepare($sql);
	$query->execute($params);
	$pg_cp_affected = $query->rowCount();

	return $query;
}

function cp_affected() { global $pg_cp_affected; return $pg_cp_affected; }
function db_item($sql) { $row = db_q($sql)->fetch(PDO::FETCH_ASSOC); return $row ? $row : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }
function output_error($message) { exit($message); }
function e($value) { return str_replace("'", "''", (string) $value); }
function pg_schema_has($table, $column = '') { return true; }
function pg_order_gift_card_short_ready() { return false; }
function pg_order_gift_card_short_none_sql($table, $known) { return ''; }
function cp_made($what) { global $pg_cp_made; $pg_cp_made[] = $what; }

// The neighbours, each telling that it was called.
function pg_form_gives_paid(array $row) { cp_made('gives'); return (int) $row['contact_id']; }
function pg_announce($event, $payload = array(), $options = array()) { cp_made($event); }
function pg_cf_form_mails_send_for_record(array $row, array $own = array()) { cp_made('mails'); }
function pg_form_account_tell_paid(array $row) { cp_made('account'); }
function pg_auto_campaign_renderer_language() { }
function pg_page_cache_mark_dirty() { }

function pg_order_mail_lang(array $order, callable $build)
{
	global $pg_cp_language;

	$before = $pg_cp_language;
	$pg_cp_language = (string) $order['legal_acceptance'];
	$build();
	$pg_cp_language = $before;
}

function create_auto_email_campaigns($properties)
{
	global $pg_cp_language;

	ksort($properties);
	cp_made('campaign ' . $pg_cp_language . ' ' . json_encode($properties));
}

// The product's own functions; its count of changed rows reads this database.
function cp_load($file, $names)
{
	$source = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file));

	foreach ($names as $name) {
		preg_match('/^function ' . $name . '\(.*?^}/ms', $source, $found);
		eval(preg_replace(array('/require_once\([^;]+;/', '/mysqli_affected_rows\(db::\$con\)/'), array('', 'cp_affected()'), $found[0]));
	}
}

cp_load('ecommerce.php', array('pg_order_payment_settled_sql'));
cp_load('form_payments.php', array('pg_form_payment_ready', 'pg_form_payment_mark_paid_query', 'pg_form_payment_mark_paid', 'pg_form_paid_event_payload', 'pg_form_payment_campaigns'));

foreach ($pg_cp['steps'] as $pg_cp_step) {
	if ($pg_cp_step !== '') {
		$pg_cp_db->exec($pg_cp_step);
	}

	pg_form_payment_mark_paid(70);
}

echo json_encode(array('made' => $pg_cp_made));
