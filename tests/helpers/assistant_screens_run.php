<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs ws_talk_screens_of() for rows of the user table given as JSON and
 * prints, for each, the panel screens the talk offers and the ones the
 * Ctrl+K list offers the same person signed in, with any PHP warning.
 *
 * Not a test file: tests/assistant_screen_links_test.php runs it as a
 * process of its own, because the functions that read the database are
 * replaced here by ones that answer from the given rows.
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
ini_set('display_errors', '0');

$GLOBALS['assistant_screens_run_warnings'] = array();

set_error_handler(function ($severity, $message) {
	$GLOBALS['assistant_screens_run_warnings'][] = $message;

	return true;
});

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');

foreach (array('ECOMMERCE', 'CALENDARS', 'FORMS', 'ADS', 'ECOMMERCE_SHIPPING', 'DYNAMIC_REGIONS') as $module) {
	define($module, true);
}

$GLOBALS['assistant_screens_run_rows'] = array();

foreach ((array) json_decode((string) $argv[1], true) as $row) {
	$GLOBALS['assistant_screens_run_rows'][(int) $row['user_id']] = $row;
}

function lang($text)
{
	return is_array($text) ? (string) $text['string'] : (string) $text;
}

function pg_user_enabled_sql()
{
	return ' AND user_disabled_at = 0';
}

// SELECT * FROM user of one enabled account.
function db_item($query)
{
	if (!preg_match("/^SELECT \* FROM user WHERE user_id = '(\d+)' AND user_disabled_at = 0/", trim($query), $match)) {
		throw new Exception('Unexpected query: ' . $query);
	}

	$row = $GLOBALS['assistant_screens_run_rows'][(int) $match[1]] ?? null;

	return (is_array($row) && empty($row['user_disabled_at'])) ? $row : null;
}

// The row of includes/authentication.php: its own names, the stored values.
function pg_load_user_row($user_id)
{
	$row = $GLOBALS['assistant_screens_run_rows'][(int) $user_id] ?? null;

	return !is_array($row) ? null : array(
		'id'                       => $row['user_id'],
		'role'                     => $row['user_role'] ?? null,
		'manage_ecommerce'         => $row['user_manage_ecommerce'],
		'manage_ecommerce_reports' => $row['manage_ecommerce_reports'],
		'manage_forms'             => $row['user_manage_forms'],
		'manage_contacts'          => $row['user_manage_contacts'],
	);
}

// Nobody is asked again here (workspace/access.php).
function ws_person_key($user_id)
{
	return (int) $user_id . '.0';
}

// Everybody holds an edit folder, a contact group and a calendar; no ad region.
function no_acl_check($user_id)
{
	return ($user_id > 0);
}

function validate_contacts_access($user, $only_return = false)
{
	return ($user['role'] < 3) || ($user['manage_contacts'] == true);
}

function validate_calendars_access($user, $only_return = false)
{
	return ($user['role'] < 3) || ($user['manage_calendars'] == true);
}

function get_items_user_can_edit($item_type, $user_id)
{
	return array();
}

function pg_not_found_log_ready()
{
	return true;
}

// Every table is there and the Courses switch on; the rest of the menu's own
// checks answer by the role.
function pg_schema_has($table)
{
	return true;
}

function pg_course_ready()
{
	return true;
}

function pg_course_switch_on()
{
	return true;
}

function pg_pick_waves_ready()
{
	return true;
}

function pg_volunteer_ready()
{
	return true;
}

function pg_volunteer_coordinator($user_id)
{
	return false;
}

function pg_flows_user_may($user)
{
	return ($user['role'] < 3);
}

function pg_data_user_may($user)
{
	return ($user['role'] < 3);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/shop_switch.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_screens.php');

$out = array();

foreach ($GLOBALS['assistant_screens_run_rows'] as $id => $row) {
	$GLOBALS['assistant_screens_run_warnings'] = array();
	$offered = array_keys(ws_talk_screens_of(array('id' => $id, 'member' => true))['panel']);
	$warnings = $GLOBALS['assistant_screens_run_warnings'];
	$signed_in = null;

	if (isset($row['user_role']) && empty($row['user_disabled_at'])) {
		// The array validate_user() gives: the ENUM rights and the integer
		// ones as booleans.
		$signed_in = array_keys(ws_talk_screens_from_panel(pg_panel_search_screens(), pg_panel_search_viewer_gates(array(
			'id'                       => $row['user_id'],
			'role'                     => $row['user_role'],
			'create_pages'             => (bool) $row['user_create_pages'],
			'manage_visitors'          => ($row['user_manage_visitors'] == 'yes'),
			'manage_forms'             => ($row['user_manage_forms'] == 'yes'),
			'manage_emails'            => ($row['user_manage_emails'] == 'yes'),
			'manage_ecommerce'         => ($row['user_manage_ecommerce'] == 'yes'),
			'manage_ecommerce_reports' => (bool) $row['manage_ecommerce_reports'],
			'manage_contacts'          => ($row['user_manage_contacts'] == 'yes'),
			'manage_calendars'         => ($row['user_manage_calendars'] == 'yes'),
		))));
	}

	$out[] = array('offered' => $offered, 'signed_in' => $signed_in, 'warnings' => $warnings);
}

echo '@@RESULT@@' . json_encode($out);
