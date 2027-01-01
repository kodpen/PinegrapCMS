<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks includes/fn/privacy_still_running.php what still runs, over an
 * in-memory SQLite copy of the tables it reads, and prints the answers as
 * JSON. Its functions are declared in a namespace, where stand-ins take the
 * place of the db() family and of what other modules answer; a process of
 * its own, because the test runner has the real ones.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgStillRunning;

if (PHP_SAPI !== 'cli') {
	exit;
}

class state
{
	public static $pdo;
	public static $in = array();
}

function db_items($sql) { return state::$pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : array(); }
function db_values($sql) { return state::$pdo->query($sql)->fetchAll(\PDO::FETCH_COLUMN); }
function db_value($sql) { return state::$pdo->query($sql)->fetchColumn(); }
function e($value) { return str_replace("'", "''", (string) $value); }

function pg_schema_has($table, $column = null)
{
	foreach (state::$pdo->query("PRAGMA table_info('" . $table . "')")->fetchAll(\PDO::FETCH_ASSOC) as $row) {
		if (($column === null) || ($row['name'] === $column)) {
			return true;
		}
	}

	return false;
}

// What other modules answer.
function _pg_privacy_export_in($column, array $values) { return $values ? $column . " IN ('" . implode("', '", array_map('strval', $values)) . "')" : ''; }
function pg_order_item_active_sql() { return ' AND (order_items.saved_for_later = 0)'; }
function pg_order_proof_line_given_back_sql($line) { return '(' . $line . '.given_back = 1)'; }
function pg_order_item_preorder_ready() { return true; }
function pg_preorder_access_ready() { return true; }
function pg_preorder_line_waits_sql($today) { return "(IFNULL(products.preorder_date, '') > '" . $today . "')"; }
function pg_preorder_line_moved_sql($day) { return "(IFNULL(products.preorder_date, '') >= '" . $day . "')"; }
function pg_privacy_coming_orders(array $scope, $now) { return array_intersect($scope['order_ids'], state::$in['waiting_orders'] ?? array()); }
function pg_orders_units_to_send(array $ids, $now) { return state::$in['units'] ?? array(); }
function pg_returns_ready() { return true; }
function pg_return_period_keep_ready() { return true; }
function pg_return_period() { return array('days' => state::$in['return_days'] ?? 14); }
function pg_return_delivery_state($order_id, $ship_to_id, $today) { return array('window' => array('open' => in_array($ship_to_id, state::$in['returnable'] ?? array()))); }
function pg_event_ticket_row_is_series(array $row) { return isset(state::$in['series'][$row['calendar_event_id']]); }
function pg_event_ticket_series($event_id) { return array('dates' => state::$in['series'][$event_id]); }
function get_calendar_event($event_id, $number) { return isset(state::$in['events'][$event_id][$number]) ? array('end_date_and_time' => state::$in['events'][$event_id][$number]) : false; }

define('PG_TEST_RUNNER', true);
define(__NAMESPACE__ . '\\ECOMMERCE_REWARD_PROGRAM', true);
require_once dirname(dirname(__DIR__)) . '/pinegrap/functions.php';

$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy_still_running.php'));
preg_match_all('/^function \w+\(.*?^\}$/ms', $source, $functions);
eval('namespace ' . __NAMESPACE__ . '; ' . implode("\n", $functions[0]));

state::$in = (array) json_decode((string) stream_get_contents(STDIN), true);
state::$pdo = new \PDO('sqlite::memory:');
state::$pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

// SQLite's own words for two functions of MySQL.
require_once __DIR__ . '/sqlite.php';
pg_test_sqlite_function(state::$pdo, 'GREATEST', function () { return max(func_get_args()); });

foreach (array(
	'orders'            => 'id, status, type, order_date, return_period_days',
	'ship_tos'          => 'id, order_id',
	'order_items'       => 'id, order_id, ship_to_id, product_id, calendar_event_id, recurrence_number, saved_for_later, given_back, preorder_date, access_from',
	'products'          => 'id, preorder_date',
	'event_tickets'     => 'id, order_item_id, state',
	'order_item_proofs' => 'id, order_id, updated_at',
	'user'              => 'user_id, user_reward_points, user_disabled_at',
	'aclfolder'         => 'aclfolder_user, aclfolder_rights, expiration_date',
	'commissions'       => 'id, affiliate_code, status, amount, recurring_commission_profile_id',
	'cart_quotes'       => 'id, contact_id, status, valid_until',
	'ws_approvals'      => 'id, outcome',
	'ws_approval_guests' => 'id, approval_id, email, decision, expires_at',
	'stock_notify'      => 'id, email_address, user_id, calendar_event_id, recurrence_number, sent_at',
	'application_programs' => 'id, status',
	'application_reviewers' => 'id, program_id, user_id, email, revoked_at',
	'application_reviews' => 'id, reviewer_id, status',
	'recurring_commission_profiles' => 'id, affiliate_code, enabled, number_of_commissions',
) as $table => $columns) {
	$text = array('status', 'type', 'preorder_date', 'access_from', 'state', 'expiration_date', 'affiliate_code', 'outcome', 'email', 'email_address', 'decision');
	state::$pdo->exec('CREATE TABLE ' . $table . ' (' . implode(', ', array_map(function ($column) use ($text) {
		return $column . (in_array($column, $text, true) ? " TEXT DEFAULT " . (in_array($column, array('preorder_date', 'access_from'), true) ? 'NULL' : "''") : ' INTEGER DEFAULT 0');
	}, explode(', ', $columns))) . ')');
}

foreach (state::$in['tables'] as $table => $rows) {
	foreach ($rows as $row) {
		state::$pdo->prepare('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . rtrim(str_repeat('?, ', count($row)), ', ') . ')')->execute(array_values($row));
	}
}

$out = array();

foreach (state::$in['ask'] as $name => $call) {
	$out[$name] = call_user_func_array(__NAMESPACE__ . '\\' . $call[0], $call[1]);
}

echo json_encode($out);
