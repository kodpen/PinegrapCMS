<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks pg_file_open() for the files sent with messages, over an in-memory
 * SQLite copy of the tables it reads, and prints the answers as JSON after
 * @@RESULT@@. The modules are the real ones with their mysqli calls turned to
 * the copy. A process of its own, because it declares the database helpers.
 *
 *   php message_file_readers_run.php                 every account, asked for
 *                                                    another person's request
 *   php message_file_readers_run.php <id> [<code>]   the request's own person
 *                                                    (0 signed out), <code> a
 *                                                    record sent in the session
 *
 * Not a test file: tests/message_file_readers_test.php runs it.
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
ini_set('display_errors', '1');
date_default_timezone_set('Australia/Sydney');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');

class db { public static $con = true; }
class S { public static $pdo; public static $queries = 0; }

function run_query($con, $sql)
{
	S::$queries++;

	if (stripos(ltrim($sql), 'SET ') === 0) {
		return true;
	}

	// Which columns are there.
	if (preg_match("/information_schema.*TABLE_NAME = '(\w+)'.*COLUMN_NAME = '(\w+)'/s", $sql, $m)) {
		$sql = "SELECT 1 FROM pragma_table_info('" . $m[1] . "') WHERE name = '" . $m[2] . "'";
	}

	// No product form was sent with an order here.
	if (preg_match('/^SHOW COLUMNS FROM order/', $sql)) {
		return false;
	}

	// Where SQLite reads the same words another way.
	$sql = strtr($sql, array('AS BINARY)' => 'AS BLOB)', '"Complete"' => "'Complete'", 'ELSE ""' => "ELSE ''", " > 0), '') = '1'" => " > 0), '') = 1"));

	try {
		return S::$pdo->query($sql);
	} catch (PDOException $e) {
		// A table of a module this copy leaves out.
		if (preg_match('/no such table: (ws_|chat_|volunteer|order)/', $e->getMessage())) {
			return false;
		}

		throw new Exception($e->getMessage() . "\n" . $sql);
	}
}

function run_fetch($result) { $row = $result->fetch(PDO::FETCH_ASSOC); return $row ? $row : null; }
function run_num_rows($result) { return count($result->fetchAll()); }
function run_escape($con, $value) { return escape($value); }
function escape($value) { return str_replace("'", "''", (string) $value); }
function db_items($sql) { $result = run_query(true, $sql); return $result ? $result->fetchAll(PDO::FETCH_ASSOC) : array(); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }

foreach (array('/includes/authentication.php', '/includes/fn/file_open.php', '/includes/record_files.php') as $module) {
	eval('?>' . strtr(file_get_contents(PG_FUNCTIONS_DIR . $module), array(
		'mysqli_query(' => 'run_query(', 'mysqli_fetch_assoc(' => 'run_fetch(', 'mysqli_num_rows(' => 'run_num_rows(',
		'mysqli_real_escape_string(' => 'run_escape(',
		"class_exists('db', false)" => 'true',
		// Loaded here already.
		"require_once(PG_FUNCTIONS_DIR . '/includes/record_files.php');" => '',
		'dirname(__FILE__)' => var_export(PG_FUNCTIONS_DIR . '/includes', true))));
}

// From PHP 8.4 the driver has a class of its own; 8.5 deprecates the older
// name of createFunction().
$driver = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
S::$pdo = new $driver('sqlite::memory:');
S::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$function = method_exists(S::$pdo, 'createFunction') ? 'createFunction' : 'sqliteCreateFunction';
S::$pdo->$function('FIND_IN_SET', function ($needle, $list) { $at = array_search((string) $needle, explode(',', (string) $list), true); return ($at === false) ? 0 : $at + 1; });
S::$pdo->$function('CONCAT_WS', function () { $parts = func_get_args(); $glue = array_shift($parts); return implode($glue, array_filter($parts, function ($part) { return $part !== null; })); });

$public = array('folder_parent' => 0, 'folder_access_control_type' => 'public');
$tables = array(
	'config' => array(array('recycle_folder_id' => 0, 'date_format' => 'day_month')),
	// 1 the pages', 2 the forms', 3 for members who signed in, 4 the staff's.
	'folder' => array(array('folder_id' => 1) + $public, array('folder_id' => 2) + $public,
		array('folder_id' => 3, 'folder_access_control_type' => 'registration') + $public, array('folder_id' => 4, 'folder_access_control_type' => 'private') + $public),
	'aclfolder' => array(array('aclfolder_user' => 15, 'aclfolder_folder' => 1, 'aclfolder_rights' => 2, 'expiration_date' => null),
		array('aclfolder_user' => 16, 'aclfolder_folder' => 2, 'aclfolder_rights' => 2, 'expiration_date' => null)),
	'user' => array(), 'contacts' => array(array('id' => 90, 'first_name' => 'Ada', 'last_name' => 'Lind', 'nickname' => '', 'member_id' => '', 'expiration_date' => null)),
	'files' => array(), 'comments' => array(), 'page' => array(), 'style' => array(array('style_id' => 1, 'style_tree_json' => '')),
	'shared_components' => array(), 'form_item_view_pages' => array(), 'submitted_form_info' => array(),
	// Record 500 is what the messages are about, 501 is not complete, 502
	// is what the reference field names; 999 is gone.
	'forms' => array(), 'form_old_address' => array(array('id' => 1, 'form_id' => 502, 'page_id' => 101, 'address_name' => 'boiler-old')),
	'form_fields' => array(
		array('id' => 40, 'page_id' => 100, 'name' => 'email', 'label' => 'E-mail', 'type' => 'email address', 'multiple' => 0, 'office_use_only' => 0, 'contact_field' => 'email_address', 'collection_kind' => '', 'reference_page_id' => 0),
		array('id' => 41, 'page_id' => 100, 'name' => 'status', 'label' => 'Status', 'type' => 'pick list', 'multiple' => 0, 'office_use_only' => 0, 'contact_field' => '', 'collection_kind' => '', 'reference_page_id' => 0),
		array('id' => 42, 'page_id' => 100, 'name' => 'service', 'label' => 'Service', 'type' => 'text box', 'multiple' => 0, 'office_use_only' => 0, 'contact_field' => '', 'collection_kind' => 'reference', 'reference_page_id' => 101),
		array('id' => 43, 'page_id' => 100, 'name' => 'day', 'label' => 'Day', 'type' => 'date', 'multiple' => 0, 'office_use_only' => 0, 'contact_field' => '', 'collection_kind' => '', 'reference_page_id' => 0)),
	'form_data' => array(
		array('id' => 1, 'form_id' => 500, 'form_field_id' => 40, 'data' => 'proven@example.com', 'file_id' => 0),
		array('id' => 2, 'form_id' => 500, 'form_field_id' => 41, 'data' => 'Open', 'file_id' => 0),
		array('id' => 3, 'form_id' => 500, 'form_field_id' => 42, 'data' => 'BOILER0001', 'file_id' => 0),
		array('id' => 4, 'form_id' => 500, 'form_field_id' => 43, 'data' => '2026-12-05', 'file_id' => 0)),
	'watchers' => array(array('user_id' => 14, 'email_address' => '', 'page_id' => 201, 'item_id' => 500, 'item_type' => 'submitted_form'),
		array('user_id' => 14, 'email_address' => '', 'page_id' => 220, 'item_id' => 500, 'item_type' => 'submitted_form')),
);

$people = array(2 => 'manager', 10 => 'sender', 11 => 'stranger', 12 => 'proven', 13 => 'unproven', 14 => 'watcher', 15 => 'page_editor', 16 => 'form_editor_folder', 17 => 'form_editor');

foreach ($people as $id => $name) {
	$tables['user'][] = array('user_id' => $id, 'user_username' => $name, 'user_role' => ($id === 2) ? 2 : 3, 'user_contact' => 0, 'user_home' => 0,
		'user_email' => in_array($id, array(12, 13), true) ? 'proven@example.com' : $name . '@example.com',
		'user_email_verified_at' => ($id === 13) ? 0 : 1, 'timezone' => '', 'manage_ecommerce_reports' => 0,
		'user_manage_ecommerce' => 'no', 'user_manage_forms' => 'no', 'user_manage_contacts' => 'no', 'user_manage_calendars' => 'no', 'user_manage_emails' => 'no');
}

foreach (array(500 => array(100, 'SENT000500', 1), 501 => array(100, 'SENT000501', 0), 502 => array(101, 'BOILER0001', 1)) as $id => $form) {
	$tables['forms'][] = array('id' => $id, 'page_id' => $form[0], 'reference_code' => $form[1], 'complete' => $form[2], 'address_name' => ($id === 502) ? 'boiler' : '',
		'user_id' => 10, 'form_editor_user_id' => 17, 'last_modified_user_id' => 0, 'contact_id' => 90, 'submitted_timestamp' => 1764900000, 'last_modified_timestamp' => 0,
		'tracking_code' => '', 'affiliate_code' => '', 'http_referer' => '');
}

$filter = function ($field, $operator, $value, $dynamic = '') {
	return array('filters' => array(array('field' => $field, 'operator' => $operator, 'value' => $value, 'dynamic_value' => $dynamic, 'dynamic_value_attribute' => '')));
};
// page id => name, its record view's config (null: none), folder, more
// columns of the comment or the page.
$pages = array(
	201 => array('own', array('access_control' => 'submitter_only')),
	202 => array('everybody', array('access_control' => 'public')),
	203 => array('signed_in', array('access_control' => 'logged_in')),
	204 => array('no_record_view', null),
	205 => array('other_form', array('access_control' => 'public', 'custom_form_page_id' => 101)),
	206 => array('gone', array('access_control' => 'public'), 1, array('item_id' => 999)),
	207 => array('draft_public', array('access_control' => 'public'), 1, array('item_id' => 501)),
	208 => array('draft_own', array('access_control' => 'submitter_only'), 1, array('item_id' => 501)),
	209 => array('not_published', array('access_control' => 'public'), 1, array('published' => 0)),
	210 => array('comments_off', array('access_control' => 'public'), 1, array('comments' => 0)),
	211 => array('registration', array('access_control' => 'submitter_only'), 3),
	212 => array('unknown_setting', array('access_control' => 'members')),
	220 => array('classic_own', null, 1, array('page_type' => 'form item view')),
	221 => array('classic_everybody', null, 1, array('page_type' => 'form item view', 'security' => 0)),
	222 => array('classic_draft', null, 1, array('page_type' => 'form item view', 'security' => 0, 'item_id' => 501)),
	223 => array('classic_draft_members', null, 1, array('page_type' => 'form item view', 'security' => 0, 'item_id' => 501, 'members_edit' => 1)),
	230 => array('post', null, 1, array('item_type' => '', 'item_id' => 0)),
	231 => array('review', null, 1, array('item_type' => 'product', 'item_id' => 7)),
	240 => array('filter_passes', $filter('status', 'is equal to', 'Open')),
	241 => array('filter_fails', $filter('status', 'is equal to', 'Published')),
	242 => array('filter_own_fails', array('access_control' => 'submitter_only') + $filter('status', 'is equal to', 'Published')),
	243 => array('filter_viewer', $filter('submitter', 'is equal to', '', 'viewer')),
	244 => array('filter_viewer_mail', $filter('email', 'is equal to', '', 'viewers email address')),
	245 => array('filter_viewer_not', $filter('submitter', 'is not equal to', '', 'viewer')),
	246 => array('filter_standard', $filter('complete', 'is equal to', 'Complete')),
	247 => array('filter_author', $filter('submitter_name', 'is equal to', 'Ada Lind')),
	248 => array('filter_reference', $filter('service', 'is equal to', 'boiler')),
	249 => array('filter_reference_old', $filter('service', 'is equal to', 'boiler-old')),
	250 => array('filter_reference_other', $filter('service', 'is equal to', 'roofing')),
	251 => array('filter_site_date', $filter('day', 'is equal to', '5.12.2026')),
	252 => array('filter_address', $filter('status', 'is equal to', '', 'url parameter')),
	253 => array('filter_no_field', $filter('colour', 'is equal to', 'Red')),
);
$page = array('page_style' => 1, 'page_type' => '', 'comments' => 1, 'page_name' => '');
$tables['page'][] = array('page_id' => 100, 'page_folder' => 2, 'page_tree_json' => '') + $page;
$tables['page'][] = array('page_id' => 101, 'page_folder' => 2, 'page_tree_json' => '') + $page;

foreach ($pages as $id => $made) {
	$folder = $made[2] ?? 1;
	$more = $made[3] ?? array();
	$tree = '';

	if ($made[1] !== null) {
		// A list stands before it, and a record view that comes after it
		// does not count.
		$tree = json_encode(array('type' => 'root', 'children' => array(array('type' => 'div', 'children' => array(
			array('type' => 'shared_ref', 'props' => array('sharedId' => 1)), array('type' => 'shared_ref', 'props' => array('sharedId' => $id)),
			array('type' => 'shared_ref', 'props' => array('sharedId' => 2)))))));
		$tables['shared_components'][] = array('id' => $id, 'system_region_config' => json_encode($made[1] + array('regionType' => 'form_item_view', 'custom_form_page_id' => 100)));
	}

	$tables['page'][] = array('page_id' => $id, 'page_folder' => $folder, 'page_tree_json' => $tree,
		'comments' => $more['comments'] ?? 1, 'page_type' => $more['page_type'] ?? '') + $page;
	$tables['files'][] = array('id' => $id, 'name' => $made[0] . '.jpg', 'folder' => $folder, 'attachment' => 1, 'erp_doc_type' => '');
	$tables['comments'][] = array('id' => $id, 'page_id' => $id, 'item_id' => $more['item_id'] ?? 500, 'item_type' => $more['item_type'] ?? 'submitted_form',
		'published' => $more['published'] ?? 1, 'file_id' => $id, 'name' => '', 'message' => 'Hello', 'created_timestamp' => 1764900000);

	if (($more['page_type'] ?? '') === 'form item view') {
		$tables['form_item_view_pages'][] = array('page_id' => $id, 'custom_form_page_id' => 100, 'submitter_security' => $more['security'] ?? 1,
			'submitted_form_editable_by_registered_user' => $more['members_edit'] ?? 0, 'collection' => 'a');
	}
}

$tables['shared_components'][] = array('id' => 1, 'system_region_config' => json_encode(array('regionType' => 'form_list_view', 'custom_form_page_id' => 100)));
$tables['shared_components'][] = array('id' => 2, 'system_region_config' => json_encode(array('regionType' => 'form_item_view', 'custom_form_page_id' => 100, 'access_control' => 'public')));
$tables['file_translation'][] = array('file_id' => 0, 'picture_file_id' => 0);
$tables['submitted_form_info'][] = array('submitted_form_id' => 0, 'page_id' => 0, 'number_of_views' => 0, 'number_of_comments' => 0, 'newest_comment_id' => 0);

foreach ($tables as $table => $rows) {
	S::$pdo->exec('CREATE TABLE ' . $table . ' (' . implode(', ', array_map(function ($column) {
		return $column . (preg_match('/(^|_)(id|user|folder|parent|rights|timestamp|role|at|complete|published|comments|security|attachment|style)$/', $column) ? ' INT' : ' TEXT COLLATE NOCASE');
	}, array_keys($rows[0]))) . ')');

	foreach ($rows as $row) {
		S::$pdo->prepare('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . rtrim(str_repeat('?, ', count($row)), ', ') . ')')->execute(array_values($row));
	}
}

$files = db_items("SELECT id, name, folder AS folder_id, attachment FROM files");
$out = array('open' => array(), 'queries' => array());
$ask = function ($who, $person) use (&$out, $files) {
	foreach ($files as $file) {
		$before = S::$queries;
		$answer = pg_file_open($file, $person);
		$out['queries'][$who][substr($file['name'], 0, -4)] = S::$queries - $before;

		if ($answer['open']) {
			$out['open'][$who][] = substr($file['name'], 0, -4);
		}
	}

	$before = S::$queries;
	$many = pg_files_open($files, $person);
	$out['queries_together'] = S::$queries - $before;
	$out['together'][$who] = array_values(array_map(function ($file) { return substr($file['name'], 0, -4); }, array_filter($files, function ($file) use ($many) { return $many[(int) $file['id']]['open']; })));
};

if (isset($argv[1])) {
	$_SESSION = array();
	$id = (int) $argv[1];

	if (isset($argv[2])) {
		$_SESSION['software']['submitted_form_reference_codes'] = array($argv[2]);
	}

	define('USER_LOGGED_IN', $id > 0);
	define('USER_ID', ($id > 0) ? $id : '');
	define('USER_ROLE', 3);
	$ask('session', null);
} else {
	// The request is the sender's own, in whose browser the record was sent:
	// none of it counts for the person asked for.
	$_SESSION = array('software' => array('submitted_form_reference_codes' => array('SENT000500')), 'sessionusername' => 'sender');
	define('USER_LOGGED_IN', true);
	define('USER_ID', 10);
	define('USER_ROLE', 3);

	foreach ($people + array(0 => 'nobody') as $id => $name) {
		$ask($name, array('id' => $id));
	}
}

echo '@@RESULT@@' . json_encode($out);
