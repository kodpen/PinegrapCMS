<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs pg_user_update() of includes/fn/user_write.php and prints, as JSON,
 * the UPDATE it sends and whether the account's sessions ended. The
 * product's functions are read from their files and declared in a namespace,
 * where stand-ins take the place of the database. A process of its own,
 * because the test runner has the real ones.
 * Usage: php user_update_names_run.php <json: stored, username, email>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgUserUpdateNames;

if (PHP_SAPI !== 'cli') {
	exit;
}

$root = dirname(dirname(__DIR__)) . '/pinegrap';

class state
{
	public static $stored;
	public static $update = '';
	public static $ended = false;
}

class db
{
	public static $con = null;
}

$input = json_decode((string) $argv[1], true);
state::$stored = $input['stored'];

foreach (array('PASSWORD_HINT', 'FORMS', 'CALENDARS', 'ECOMMERCE', 'ECOMMERCE_OFFLINE_PAYMENT') as $module) {
	define($module, false);
}

function db_q($sql, $values) { return true; }
function mysqli_fetch_assoc($result) { return state::$stored; }
function mysqli_query($connection, $sql) { state::$update = (string) preg_replace('/\s+/', ' ', $sql); return true; }
function escape($value) { return str_replace("'", "''", (string) $value); }
function pg_schema_has($table, $column) { return true; }
function pg_user_is_last_admin($user_id) { return false; }
function pg_user_form_module_columns($modules) { return array(); }
function pg_user_write_site_page_types() { return array(); }
function pg_user_permission_ws_available() { return false; }
function pg_user_permission_assistants_sql($part, $fields) { return ''; }
function pg_user_has_disabled_at() { return false; }
function pg_credit_points_staff_sql($points, $original) { return ''; }
function pg_audit_fetch($table, $id) { return array(); }
function pg_audit_record($action, $table, $id, $before) {}
function pg_email_account_proven($user_id) { return false; }
function pg_user_ws_in_team($user_id) { return false; }
function pg_email_move_bookings($user_id, $old, $new) {}
function pg_account_address_end_sessions($user_id) { state::$ended = true; }
function pg_support_request_address_lines($user_id, $old_address, $was_proven) {}
function pg_support_requests_follow_account($user_id) {}

$wanted = array(
	'includes/authentication.php' => array('pg_email_idn_ready', 'pg_email_domain_ascii', 'pg_email_one_spelling'),
	'includes/fn/pasted_address.php' => array('pg_email_address_exact_sql'),
	'includes/fn/email_address_moved.php' => array('pg_email_given'),
	'includes/fn/auth.php' => array('pg_user_reset_link_clear_sql', 'pg_user_email_verified_at_column'),
	'includes/fn/account_address_changed.php' => array('pg_account_address_changed'),
	'includes/fn/user_write.php' => array('pg_user_update'),
);

foreach ($wanted as $file => $names) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents($root . '/' . $file));

	foreach ($names as $name) {
		if (preg_match('/^function ' . $name . '\(.*?^\}$/ms', $source, $match)) {
			eval('namespace PgUserUpdateNames; ' . preg_replace('/^\s*require_once\(.*$/m', '', $match[0]));
		}
	}
}

pg_user_update(7, array('username' => $input['username'], 'email' => $input['email'], 'role' => 3), array('id' => 1, 'role' => 0), false);

echo json_encode(array('update' => state::$update, 'ended' => state::$ended));
