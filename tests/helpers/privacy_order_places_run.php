<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what an erasure and an export do with the places of other people's
 * orders (includes/fn/privacy_order_places.php) over an in-memory SQLite copy
 * of the order tables with the product's own functions, and prints it as
 * JSON. The functions that read or write are declared in a namespace, where
 * stand-ins take the place of the db() family; a process of its own, because
 * the test runner has the real ones.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgPrivacyPlaces;

if (PHP_SAPI !== 'cli') {
	exit;
}

$root = dirname(dirname(__DIR__)) . '/pinegrap';

class state
{
	public static $pdo;
	public static $files = array();
	public static $over = array();
	public static $forgot = array();
}

function db($sql) { return state::$pdo->exec($sql); }
function db_items($sql) { return state::$pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_values($sql) { return state::$pdo->query($sql)->fetchAll(\PDO::FETCH_COLUMN); }
function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_order_line_title_sql() { return 'order_items.product_title'; }
function pg_form_data_name_sql() { return 'form_data.name'; }
function _pg_privacy_erase_apply_files($where) { state::$files = array_merge(state::$files, db_values('SELECT id FROM files WHERE ' . $where)); }
function pg_privacy_erase_form_file_ids($where) { return db_values('SELECT file_id FROM form_data WHERE (file_id > 0) AND ' . $where); }

// Addresses by their plain text: the spellings are the database's own.
function _pg_privacy_export_in($column, array $values)
{
	return $values ? '(' . $column . " IN ('" . implode("', '", array_map(__NAMESPACE__ . '\\e', $values)) . "'))" : '';
}

// An event is over when the rows of the test say so.
function pg_check_in_ticket_for_dates(array $ticket) { return array((int) $ticket['recurrence_number']); }
function pg_event_ticket_row_is_series() { return false; }
function get_calendar_event($id) { return array('id' => $id); }
// The site's own copies of a record's texts: the test asks only which.
function pg_privacy_forget_copies(array $form_ids, $stay) { state::$forgot = array_merge(state::$forgot, $form_ids); }
function pg_event_ticket_event_over(array $event) { return in_array($event['id'], state::$over, true); }

function pg_schema_has($table, $column = null)
{
	foreach (state::$pdo->query("PRAGMA table_info('" . $table . "')")->fetchAll(\PDO::FETCH_ASSOC) as $row) {
		if (($column === null) || ($row['name'] === $column)) {
			return true;
		}
	}

	return false;
}

// The pure functions, as the product loads them.
define('PG_TEST_RUNNER', true);
require_once $root . '/functions.php';
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_order_places.php');

foreach (array(
	'includes/fn/privacy.php'              => array('_pg_privacy_erase_write', 'pg_privacy_erase_set'),
	'includes/fn/privacy_order_places.php' => array('pg_privacy_place_cells', 'pg_privacy_place_read', 'pg_privacy_place_coming', 'pg_privacy_places', 'pg_privacy_places_result', 'pg_privacy_place_write', 'pg_privacy_place_made', 'pg_privacy_place_write_copies'),
) as $file => $names) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));

	foreach ($names as $name) {
		if (preg_match('/^function ' . $name . '\(.*?^\}$/ms', $source, $match) !== 1) {
			exit('no function ' . $name);
		}

		eval('namespace ' . __NAMESPACE__ . '; ' . $match[0]);
	}
}

require_once __DIR__ . '/sqlite.php';
state::$pdo = \pg_test_sqlite(array('UNIX_TIMESTAMP' => function () { return 1798783888; }));

foreach (array(
	'orders'        => 'id, order_number, order_date, status, last_modified_timestamp',
	'order_items'   => 'id, order_id, product_id, product_name, product_title, quantity',
	'products'      => 'id, form_quantity_type',
	'form_fields'   => 'id, contact_field',
	'form_data'     => 'id, form_id, form_field_id, data, file_id, order_id, order_item_id, ship_to_id, quantity_number, name, type',
	'forms'         => 'id, made_by_order_item_id, address_name',
	'files'         => 'id, name',
	'event_tickets' => 'id, order_item_id, unit, calendar_event_id, recurrence_number, state',
	'subscriptions' => 'id, order_id, order_item_id, line_answers, updated_at',
	'audit_log'     => 'id, entity_type, entity_id, before_json, after_json',
) as $table => $columns) {
	$typed = array_map(function ($column) {
		$number = (preg_match('/^(id|unit|.*_id|.*_date|.*_number|quantity)$/', $column) && ($column !== 'order_number'));

		return $column . ($number ? ' INTEGER NOT NULL DEFAULT 0' : " TEXT NOT NULL DEFAULT ''");
	}, explode(', ', $columns));
	state::$pdo->exec('CREATE TABLE ' . $table . ' (' . implode(', ', $typed) . ')');
}

$in = json_decode((string) stream_get_contents(STDIN), true);
state::$over = $in['over'] ?? array();

foreach ($in['tables'] as $table => $lines) {
	foreach ($lines as $line) {
		state::$pdo->prepare('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($line)) . ') VALUES (' . rtrim(str_repeat('?, ', count($line)), ', ') . ')')->execute(array_values($line));
	}
}

$scope = $in['scope'] + array('emails' => array(), 'order_ids' => array(), 'cell_ids' => array());
$places = pg_privacy_places($scope, $in['ticked'] ?? array());
$kept = pg_privacy_places_kept(array(), $places);
$out = array(
	'places' => $places,
	'dry'    => pg_privacy_place_html($places, 'erase', 'privacy_erase_form'),
	'pack'   => pg_privacy_places_pack(array_intersect_key($places['rows'], array_flip($places['chosen']))),
);
pg_privacy_place_write($places['chosen'], 'Deleted customer');
$kept = pg_privacy_gift_kept_mark($kept, 'chosen', 'replaced');
$out['entry'] = pg_privacy_places_entry($kept);
$again = pg_privacy_places($scope, array());
$out['again'] = array_keys($again['rows']);
$out['done'] = pg_privacy_places_result($kept, $again);
$out['files'] = state::$files;
$out['forgot'] = state::$forgot;

foreach (array('form_data', 'forms', 'subscriptions', 'audit_log', 'orders', 'order_items', 'event_tickets') as $table) {
	foreach (db_items('SELECT * FROM ' . $table) as $row) {
		$out['now'][$table][(int) $row['id']] = $row;
	}
}

echo json_encode($out, JSON_UNESCAPED_UNICODE);
