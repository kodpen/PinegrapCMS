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
function pg_orders_units_to_send(array $ids, $now, array $more = array())
{
	$units = state::$in['units'] ?? array();

	foreach ($more as $order_id => $lines) {
		foreach ($lines as $line_id => $count) {
			$units[$order_id][$line_id]['to_send'] = max(0, ($units[$order_id][$line_id]['to_send'] ?? 0) - $count);
		}
	}

	return $units;
}
function pg_returns_ready() { return true; }
function pg_return_period_keep_ready() { return true; }
function pg_return_period() { return array('days' => state::$in['return_days'] ?? 14); }
function pg_return_delivery_state($order_id, $ship_to_id, $today) { return array('window' => array('open' => in_array($ship_to_id, state::$in['returnable'] ?? array()))); }
function pg_event_ticket_row_is_series(array $row) { return isset(state::$in['series'][$row['calendar_event_id']]); }
function pg_event_ticket_series($event_id) { return array('dates' => state::$in['series'][$event_id]); }
function get_calendar_event($event_id, $number) { return isset(state::$in['events'][$event_id][$number]) ? array('end_date_and_time' => state::$in['events'][$event_id][$number]) : false; }
function pg_record_rich_text_profile($form_id) { return in_array($form_id, state::$in['team'] ?? array()) ? 'staff' : 'visitor'; }
function pg_sw_widget_pages($type, $test) { return ($type !== 'form_list_view') ? array() : array_filter(state::$in['widgets'] ?? array(), function ($page) use ($test) { return $test($page['cfg']); }); }
function pg_sw_form_widget_form_page_id($cfg) { return (int) $cfg['form']; }
function pg_privacy_record_pages($form_page_id) { return state::$in['views'][$form_page_id] ?? array(); }
function pg_comment_thread_page($page_id) { return state::$in['threads'][$page_id] ?? null; }
function pg_sw_record_filter_state($form, $filters, $form_id, $page_id, $complete) { return in_array($form_id, state::$in['off'] ?? array()) ? 'rows' : 'pass'; }
function pg_comment_record_view_state($page_id, $form_id) { return pg_sw_record_filter_state(0, array(), $form_id, 0, true); }
function pg_consent_log_ready() { return true; }
function pg_consent_log_rows(array $person) { return db_items("SELECT * FROM consent_log WHERE contact_id = " . (int) $person['contact_id']); }
function pg_iys_email_refused($email) { return in_array($email, state::$in['iys'] ?? array(), true); }
function pg_mail_address_blocked($email) { return in_array($email, state::$in['blocked'] ?? array(), true); }
function pg_sms_contact_countries($row) { return array('TR'); }
function pg_sms_number($phone, $country) { return $phone; }
function pg_sms_marketing_contacts_pick($rows, $number) { return array_column($rows, 'iys', 'id'); }
function pg_contact_orders_to_invoice(array $ids, $and) { return db_values("SELECT id FROM orders WHERE (erp_invoice_id = 0) AND " . $and); }
function pg_subscription_first_orders_running(array $ids) { return count(array_intersect($ids, state::$in['subscribed'] ?? array())); }
function pg_page_is_draft($folder) { return $folder === 8; }
function pg_folder_binned($folder) { return $folder === 9; }
function get_access_control_type($folder) { return ($folder === 7) ? 'private' : 'public'; }

define('PG_TEST_RUNNER', true);
define(__NAMESPACE__ . '\\ECOMMERCE_REWARD_PROGRAM', true);
require_once dirname(dirname(__DIR__)) . '/pinegrap/functions.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/privacy_retention.php';

$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy_still_running.php'));
preg_match_all('/^function \w+\(.*?^\}$/ms', $source, $functions);
eval('namespace ' . __NAMESPACE__ . '; ' . implode("\n", $functions[0]));

state::$in = (array) json_decode((string) stream_get_contents(STDIN), true);
state::$pdo = new \PDO('sqlite::memory:');
state::$pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

// SQLite's own words for two functions of MySQL.
require_once __DIR__ . '/sqlite.php';
pg_test_sqlite_function(state::$pdo, 'UNIX_TIMESTAMP', function ($day) { return ($day === null) ? null : strtotime($day); });
pg_test_sqlite_function(state::$pdo, 'GREATEST', function () { return max(func_get_args()); });

foreach (array(
	'orders'            => 'id, status, type, order_date, return_period_days, contact_id, refund_status, erp_invoice_id, cancelled_at',
	'order_returns'     => 'id, order_id, status',
	'order_withdrawals' => 'id, order_id, status',
	'gift_cards'        => 'id, order_id, balance, expiration_date',
	'shipping_tracking_numbers' => 'id, order_id, shipped_at, delivered_at',
	'marketplace_order_map' => 'id, account_id, order_id, lines_json',
	'marketplace_accounts' => 'id, provider',
	'contacts'          => 'id, email_address, mobile_phone, home_country, business_country, opt_in, iys_sms_status, timestamp',
	'contact_groups'    => 'id, email_subscription',
	'contacts_contact_groups_xref' => 'contact_id, contact_group_id',
	'opt_in'            => 'contact_id, contact_group_id, opt_in',
	'consent_log'       => 'id, created_at, contact_id, channel, purpose, status, source',
	'form_list_view_filters' => 'page_id, form_field_id, standard_field, operator, value, dynamic_value, dynamic_value_attribute',
	'form_fields'       => 'id, name',
	'ship_tos'          => 'id, order_id, ship_date, delivery_date',
	'order_items'       => 'id, order_id, show_shipped_quantity, shipped_quantity, ship_to_id, product_id, calendar_event_id, recurrence_number, saved_for_later, given_back, preorder_date, access_from',
	'products'          => 'id, preorder_date',
	'event_tickets'     => 'id, order_item_id, state',
	'order_item_proofs' => 'id, order_id, updated_at',
	'user'              => 'user_id, user_reward_points, user_disabled_at, user_contact, user_online_timestamp',
	'aclfolder'         => 'aclfolder_user, aclfolder_rights, expiration_date',
	'commissions'       => 'id, affiliate_code, status, amount, recurring_commission_profile_id',
	'cart_quotes'       => 'id, contact_id, status, valid_until',
	'ws_approvals'      => 'id, outcome',
	'ws_approval_guests' => 'id, approval_id, email, decision, expires_at',
	'stock_notify'      => 'id, email_address, user_id, calendar_event_id, recurrence_number, sent_at',
	'forms'             => 'id, page_id, last_modified_timestamp, submitted_timestamp, contact_id',
	'comments'          => 'id, item_id, item_type, created_timestamp',
	'page'              => 'page_id, page_folder',
	'form_list_view_pages' => 'page_id, custom_form_page_id, collection, viewer_filter',
	'application_entries'  => 'id, program_id, form_id, decision, updated_at',
	'application_programs' => 'id, status, closes_at',
	'application_reviewers' => 'id, program_id, user_id, email, revoked_at',
	'application_reviews' => 'id, reviewer_id, entry_id, status, assigned_at, submitted_at',
	'recurring_commission_profiles' => 'id, affiliate_code, enabled, number_of_commissions',
) as $table => $columns) {
	$text = array('status', 'type', 'preorder_date', 'access_from', 'state', 'expiration_date', 'affiliate_code', 'outcome', 'email', 'email_address', 'item_type', 'collection', 'refund_status', 'lines_json', 'provider', 'mobile_phone', 'home_country', 'business_country', 'iys_sms_status', 'channel', 'purpose', 'source', 'standard_field', 'operator', 'value', 'dynamic_value', 'dynamic_value_attribute', 'name', 'ship_date', 'delivery_date');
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
