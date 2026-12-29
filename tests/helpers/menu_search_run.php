<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Draws the real main menu (output_menu()) for a viewer and asks the search
 * box for its list (pg_panel_search_actions()), then prints both as JSON:
 * menu (the markup), workspace (the places of the Workspace list, which a
 * script draws into its panel) and actions.
 *
 * Not a test file: tests/panel_search_menu_names_test.php runs it as a
 * process of its own, one for each viewer and language, given as JSON. The
 * product's files are read as they are but for their mysqli_ calls, which go
 * to the stand-in database below: every table and column is there, a count of
 * rows is the viewer's `count`, a table the viewer `holds` a right in has one
 * row, and no other row exists.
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
ini_set('display_errors', 'stderr');

$viewer = (array) json_decode((string) $argv[1], true);

// Reads a product file with its mysqli_ calls renamed.
class MenuSearchRunFile
{
	public $context;
	private $code;
	private $at = 0;

	public function stream_open($path, $mode, $options, &$opened)
	{
		stream_wrapper_restore('file');
		$this->code = @file_get_contents($path);
		menu_search_run_wrap();

		if ($this->code === false) {
			return false;
		}

		if (substr($path, -4) === '.php') {
			$this->code = preg_replace('/(?<![\w$>:])mysqli_(query|num_rows|num_fields|fetch_row|fetch_assoc|fetch_array|error|errno|real_escape_string|insert_id|affected_rows|free_result)\(/', 'menu_search_run_$1(', $this->code);
			$this->code = str_replace('function pg_schema_has(', 'function menu_search_run_schema_has(', $this->code);
		}

		return true;
	}

	// The word index of a language, kept by an earlier run, is read by place.
	public function stream_seek($offset, $whence)
	{
		$this->at = $offset + (($whence === SEEK_CUR) ? $this->at : (($whence === SEEK_END) ? strlen($this->code) : 0));

		return true;
	}

	public function stream_tell()
	{
		return $this->at;
	}

	public function stream_read($count)
	{
		$part = (string) substr($this->code, $this->at, $count);
		$this->at += strlen($part);

		return $part;
	}

	public function stream_eof()
	{
		return $this->at >= strlen($this->code);
	}

	public function stream_stat()
	{
		return array('size' => strlen($this->code), 'mode' => 0100644);
	}

	public function stream_set_option($option, $first, $second)
	{
		return false;
	}

	public function stream_close()
	{
	}

	public function url_stat($path, $flags)
	{
		stream_wrapper_restore('file');
		$stat = @stat($path);
		menu_search_run_wrap();

		return $stat;
	}

	private $names = array();

	public function dir_opendir($path, $options)
	{
		stream_wrapper_restore('file');
		$this->names = (array) @scandir($path);
		menu_search_run_wrap();

		return true;
	}

	public function dir_readdir()
	{
		$name = current($this->names);
		next($this->names);

		return $name;
	}

	public function dir_closedir()
	{
		return true;
	}
}

// The connection of the product (db_connect() declares the class).
class db
{
	public static $con = true;
}

// Every step of the schema is in place.
function pg_schema_has($table, $column = null)
{
	return true;
}

function menu_search_run_wrap()
{
	stream_wrapper_unregister('file');
	stream_wrapper_register('file', 'MenuSearchRunFile');
}

// The rows of one answer of the stand-in database.
function menu_search_run_query($connection, $query)
{
	$rows = array();

	if (preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE|SET|CREATE|DROP|ALTER)\b/i', $query)) {
		return true;
	}

	$held = preg_match('/\bFROM\s+`?(\w+)/i', $query, $table) && in_array($table[1], $GLOBALS['viewer']['holds'], true);

	if (preg_match('/^\s*SELECT\s+(COUNT\(|1\b|EXISTS)/i', $query)) {
		preg_match_all('/\bAS\s+`?(\w+)/i', $query, $names);
		$count = $held ? 1 : $GLOBALS['viewer']['count'];
		$rows = array($names[1] ? array_fill_keys($names[1], $count) : array($count));
	} elseif ($held && preg_match('/^\s*SELECT\s+(?:\w+\.)?(\w+)/i', $query, $column)) {
		$rows = array(array($column[1] => 1));
	}

	return new ArrayObject(array('rows' => $rows, 'at' => 0));
}

function menu_search_run_num_rows($result)
{
	return count($result['rows']);
}

function menu_search_run_num_fields($result)
{
	return isset($result['rows'][0]) ? count($result['rows'][0]) : 0;
}

function menu_search_run_fetch_assoc($result)
{
	return $result['rows'][$result['at']++] ?? null;
}

function menu_search_run_fetch_array($result, $mode = null)
{
	return menu_search_run_fetch_assoc($result);
}

function menu_search_run_fetch_row($result)
{
	$row = menu_search_run_fetch_assoc($result);

	return is_array($row) ? array_values($row) : null;
}

function menu_search_run_error($connection)
{
	return '';
}

function menu_search_run_errno($connection)
{
	return 0;
}

function menu_search_run_real_escape_string($connection, $text)
{
	return addslashes($text);
}

function menu_search_run_insert_id($connection)
{
	return 0;
}

function menu_search_run_affected_rows($connection)
{
	return 0;
}

function menu_search_run_free_result($result)
{
}

$_SERVER = array_merge($_SERVER, array('SCRIPT_NAME' => '/pinegrap/api.php', 'REQUEST_URI' => '/pinegrap/api.php', 'REQUEST_METHOD' => 'POST', 'HTTP_HOST' => 'example.test', 'REMOTE_ADDR' => '192.0.2.1'));
$_SESSION = array('software' => array('token' => 'token'));

$user = $viewer['user'];
$staff = $user['role'] < 3;

foreach (array(
	'PATH' => '/', 'OUTPUT_PATH' => '/', 'SOFTWARE_DIRECTORY' => 'pinegrap', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap',
	'SOFTWARE_LANGUAGE' => $viewer['language'], 'PG_PANEL_ACTIONS' => true, 'PG_VENDOR_API_URL' => 'no address',
	'USER_LOGGED_IN' => true, 'USER_ID' => $user['id'], 'USER_ROLE' => $user['role'], 'USER_USERNAME' => 'reader',
	'USER_MANAGE_ECOMMERCE' => $staff || ($user['manage_ecommerce'] === 'yes'),
	'USER_MANAGE_ECOMMERCE_REPORTS' => $staff || $user['manage_ecommerce_reports'],
	'USER_MANAGE_ERP' => $staff || $user['manage_erp'], 'USER_MANAGE_ERP_CASH' => $staff || $user['manage_erp_cash'],
	'USER_MANAGE_ERP_SETTINGS' => $staff || $user['manage_erp_settings'], 'USER_ERP_READONLY' => false,
	'USER_MANAGE_WORKSPACE' => $staff || $user['manage_workspace'], 'USER_MANAGE_WORKSPACE_SETTINGS' => $staff,
	'USER_MANAGE_WORKSPACE_ASSIGN' => $staff, 'USER_MANAGE_WORKSPACE_BOARD' => $staff,
	'USER_MANAGE_FORMS' => $staff || $user['manage_forms'],
) + $viewer['constants'] as $name => $value) {
	define($name, $value);
}

menu_search_run_wrap();
require dirname(dirname(__DIR__)) . '/pinegrap/functions.php';

$menu = output_menu();

require_once PG_FUNCTIONS_DIR . '/includes/panel/search.php';
require_once PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php';

$places = array();

if (ws_enabled() && (strpos($menu, 'data-ws-side') !== false)) {
	foreach (ws_nav_groups(ws_viewer($user)) as $items) {
		$places = array_merge($places, $items);
	}
}

// The handler signs its viewer in by itself, not through the global.
unset($GLOBALS['user']);

echo json_encode(array(
	'menu' => $menu,
	'workspace' => $places,
	'actions' => pg_panel_search_actions($viewer['user'], pg_panel_search_viewer_gates($viewer['user'])),
));
