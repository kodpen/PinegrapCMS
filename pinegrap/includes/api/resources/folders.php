<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Folders: the tree pages and files are filed in, and the access rule each
// part of the site is served under.
//
// A folder is what decides who may open a page - public, guest, registration,
// membership or private, written on the folder or inherited from the one
// above it. That makes the one change an application may never make on its
// own a widening one: a folder that turns public, or a folder moved out from
// under a private parent, serves everything in it to anyone the moment the
// row is written. Writes here therefore only ever keep a folder's access as
// it is or narrow it; opening a part of the site up is done on the folder
// screen, by a person who can see what is in it.
//
// The recycle bin and the drafts folder are folders too, but they belong to
// the screens that fill them: neither is listed as a place to file things,
// neither may be renamed, moved or removed from here, and nothing is created
// or moved into them through this endpoint. A folder inside the bin is
// answered by id with recycled true and left out of the listing.
//
// Removal is for an empty folder only, as on the folder screen: what is in a
// folder goes first, through its own endpoint, so nothing is ever deleted as
// a side effect of tidying the tree.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(dirname(__FILE__)) . '/list_order.php');

// Access types from the most open to the most closed. The order is what
// "widening" means below: a change may move a folder to the right, never to
// the left.
function api_folder_access_ranks() {

	return array(
		'public'       => 0,
		'guest'        => 1,
		'registration' => 2,
		'membership'   => 3,
		'private'      => 4
	);

}

// The whole tree in one query, keyed by id: parent, own access type. The
// effective access of a folder, the walk to the root and the cycle check all
// read this rather than querying once per step.
function api_folder_tree($refresh = false) {

	static $tree = null;

	if (($tree === null) || $refresh) {

		$tree = array();

		foreach (api_rows("SELECT folder_id, folder_parent, folder_access_control_type FROM folder") as $row) {

			$tree[(int)$row['folder_id']] = array(
				'parent' => (int)$row['folder_parent'],
				'access' => (string)$row['folder_access_control_type']
			);

		}

	}

	return $tree;

}

// The access a folder is served under: its own type, or the first one found
// on the way up. The root counts as public, as get_access_control_type()
// has it. $tree is api_folder_tree()'s shape; $overrides lets a write ask
// what the answer would be after it (folder_id => array('parent', 'access')).
// A folder in $bin_ids (the recycle bin and everything in it) is private
// whatever its own type, as pg_folder_access_resolve() serves it: a folder
// keeps its type in the bin so that it comes back with it. Pure, so the rule
// can be tested without a database.
function api_folder_access_walk($tree, $folder_id, $overrides = array(), $bin_ids = array()) {

	$current = (int)$folder_id;

	if (in_array($current, $bin_ids, true)) {

		return 'private';

	}

	$visited = array();

	while ($current > 0 && !isset($visited[$current])) {

		$visited[$current] = true;

		$node = isset($overrides[$current]) ? $overrides[$current] : (isset($tree[$current]) ? $tree[$current] : null);

		if ($node === null) {

			break;

		}

		if ($node['access'] !== '') {

			return $node['access'];

		}

		$current = (int)$node['parent'];

	}

	return 'public';

}

function api_folder_effective_access($folder_id, $overrides = array()) {

	return api_folder_access_walk(api_folder_tree(), $folder_id, $overrides, api_folder_bin_ids());

}

// Whether a change from one access type to another serves the folder to more
// people. A type this list does not know counts as the most closed before
// the change and the most open after it, so it is never taken for safe.
function api_folder_access_widens($before, $after) {

	$ranks = api_folder_access_ranks();

	$before = isset($ranks[$before]) ? $ranks[$before] : max($ranks);

	$after = isset($ranks[$after]) ? $ranks[$after] : 0;

	return $after < $before;

}

// The aclfolder rows of the user role (3), keyed by folder and user. Roles
// above it read every private folder whatever their rows say, so their rows
// never decide whether a move opens a folder to more people.
function api_folder_acl() {

	$acl = array();

	foreach (api_rows("SELECT aclfolder.aclfolder_folder, aclfolder.aclfolder_user, aclfolder.aclfolder_rights, aclfolder.expiration_date
		FROM aclfolder
		INNER JOIN user ON user.user_id = aclfolder.aclfolder_user
		WHERE user.user_role >= 3") as $row) {

		$acl[(int)$row['aclfolder_folder']][(int)$row['aclfolder_user']] = array(
			'rights'  => (int)$row['aclfolder_rights'],
			'expires' => (string)$row['expiration_date']
		);

	}

	return $acl;

}

// Who may read a private folder, as pg_folder_private_access() decides it for
// the user role: any valid row on the folder or on a folder above it lets a
// user in - edit rights, or a view row that has not ended. An ended view row
// counts as no row, so it never closes what a folder above opens. The answer
// is user id => last day of access, the latest of the user's valid rows
// ('9999-12-31' for no end), users without access left out. $tree, $overrides
// as in api_folder_access_walk(); $acl is api_folder_acl()'s shape; $today is
// 'Y-m-d'. Pure.
function api_folder_readers_walk($tree, $acl, $folder_id, $today, $overrides = array()) {

	$readers = array();

	$current = (int)$folder_id;

	$visited = array();

	while ($current > 0 && !isset($visited[$current])) {

		$visited[$current] = true;

		if (isset($acl[$current])) {

			foreach ($acl[$current] as $user_id => $row) {

				if ($row['rights'] === 2) {

					$until = '9999-12-31';

				} elseif ($row['rights'] === 1) {

					$until = (($row['expires'] === '') || ($row['expires'] === '0000-00-00')) ? '9999-12-31' : $row['expires'];

				} else {

					continue;

				}

				if (($until >= $today) && (!isset($readers[$user_id]) || ($until > $readers[$user_id]))) {

					$readers[$user_id] = $until;

				}

			}

		}

		$node = isset($overrides[$current]) ? $overrides[$current] : (isset($tree[$current]) ? $tree[$current] : null);

		if ($node === null) {

			break;

		}

		$current = (int)$node['parent'];

	}

	ksort($readers);

	return $readers;

}

// Whether a private folder's readers after a change include someone who
// could not read it before, or someone for longer than before. Pure.
function api_folder_readers_widen($before, $after) {

	foreach ($after as $user_id => $until) {

		if (!isset($before[$user_id]) || ($until > $before[$user_id])) {

			return true;

		}

	}

	return false;

}

// Who may edit a folder, as pg_folder_edit_access() decides it for the user
// role: edit rights on the folder or on any folder above it. The answer is
// user id => '9999-12-31', the shape of api_folder_readers_walk(). Pure.
function api_folder_editors_walk($tree, $acl, $folder_id, $overrides = array()) {

	$editors = array();

	$current = (int)$folder_id;

	$visited = array();

	while ($current > 0 && !isset($visited[$current])) {

		$visited[$current] = true;

		if (isset($acl[$current])) {

			foreach ($acl[$current] as $user_id => $row) {

				if ($row['rights'] === 2) {

					$editors[$user_id] = '9999-12-31';

				}

			}

		}

		$node = isset($overrides[$current]) ? $overrides[$current] : (isset($tree[$current]) ? $tree[$current] : null);

		if ($node === null) {

			break;

		}

		$current = (int)$node['parent'];

	}

	ksort($editors);

	return $editors;

}

// The user-role accounts that may open a folder, as check_view_access()
// decides it: a private folder its reader list, a membership folder the
// members whose membership runs and the folder's editors. null for the types
// any visitor or account can reach (public, guest, registration), which have
// no list; those are compared by api_folder_access_widens(). $members is user
// id => last day of membership ('9999-12-31' for no end). Pure.
function api_folder_viewers_walk($tree, $acl, $members, $folder_id, $today, $overrides = array()) {

	$type = api_folder_access_walk($tree, $folder_id, $overrides);

	if ($type === 'private') {

		return api_folder_readers_walk($tree, $acl, $folder_id, $today, $overrides);

	}

	if ($type !== 'membership') {

		return null;

	}

	$viewers = array();

	foreach ($members as $user_id => $until) {

		if ($until >= $today) {

			$viewers[(int)$user_id] = $until;

		}

	}

	foreach (api_folder_editors_walk($tree, $acl, $folder_id, $overrides) as $user_id => $until) {

		$viewers[$user_id] = $until;

	}

	ksort($viewers);

	return $viewers;

}

// Whether a change of who may open a folder lets in an account that could
// not open it before, or for longer. A list turned open widens; an open type
// turned into a list narrows; two open types are left to the type rank. A
// membership folder turned private is not narrowed by type alone: someone
// with a view row on a folder above it, a course buyer for one, reads it
// without being a member. Pure.
function api_folder_viewers_widen($before, $after) {

	if ($after === null) {

		return ($before !== null);

	}

	if ($before === null) {

		return false;

	}

	return api_folder_readers_widen($before, $after);

}

// The user-role accounts whose membership runs: user id => last day.
function api_folder_members() {

	$members = array();

	foreach (api_rows("SELECT user.user_id, contacts.expiration_date
		FROM user
		INNER JOIN contacts ON contacts.id = user.user_contact
		WHERE user.user_role >= 3 AND contacts.member_id != ''") as $row) {

		$until = (string)$row['expiration_date'];

		$members[(int)$row['user_id']] = (($until === '') || ($until === '0000-00-00')) ? '9999-12-31' : $until;

	}

	return $members;

}

// api_folder_viewers_walk() over the site's tree and rows. The access rows
// and the members are read once per request, the members only when a
// membership folder is asked about.
function api_folder_viewers($folder_id, $overrides = array()) {

	static $acl = null;

	static $members = null;

	$tree = api_folder_tree();

	if ($acl === null) {

		$acl = api_folder_acl();

	}

	if (($members === null) && (api_folder_access_walk($tree, $folder_id, $overrides) === 'membership')) {

		$members = api_folder_members();

	}

	return api_folder_viewers_walk($tree, $acl, ($members === null) ? array() : $members, $folder_id, date('Y-m-d'), $overrides);

}

// Whether $candidate is $folder_id itself or anywhere below it. Pure, like
// the walk above.
function api_folder_within($tree, $candidate, $folder_id) {

	$current = (int)$candidate;

	$visited = array();

	while ($current > 0 && !isset($visited[$current])) {

		if ($current === (int)$folder_id) {

			return true;

		}

		$visited[$current] = true;

		$current = isset($tree[$current]) ? (int)$tree[$current]['parent'] : 0;

	}

	return false;

}

// The folders that belong to other screens: the bin with everything in it,
// and the drafts folder.
function api_folder_bin_ids() {

	return function_exists('pg_recycle_bin_folder_ids') ? array_map('intval', pg_recycle_bin_folder_ids()) : array();

}

function api_folder_drafts_id() {

	return function_exists('pg_page_draft_folder_id') ? (int)pg_page_draft_folder_id(false) : 0;

}

function api_folder_root_id() {

	return (int)api_value("SELECT folder_id FROM folder WHERE folder_parent = '0' ORDER BY folder_id LIMIT 1");

}

function api_folder_select() {

	return "SELECT folder.folder_id, folder.folder_name, folder.folder_parent, folder.folder_level,
			folder.folder_order, folder.folder_access_control_type, folder.folder_archived,
			folder.folder_timestamp
		FROM folder";

}

// How many folders, pages and files sit directly in each of the given
// folders: three grouped queries for a whole page of the listing.
function api_folder_counts($ids, $person) {

	$counts = array();

	$ids = array_values(array_unique(array_map('intval', $ids)));

	foreach ($ids as $id) {

		$counts[$id] = array('folders' => 0, 'pages' => 0, 'files' => 0);

	}

	if (empty($ids)) {

		return $counts;

	}

	$in = implode(',', $ids);

	$queries = array(
		'folders' => "SELECT folder_parent AS id, COUNT(*) AS n FROM folder WHERE folder_parent IN (" . $in . ")" . api_folders_hidden_sql('folder_id', $person) . " GROUP BY folder_parent",
		'pages'   => "SELECT page_folder AS id, COUNT(*) AS n FROM page WHERE page_folder IN (" . $in . ") GROUP BY page_folder",
		'files'   => "SELECT folder AS id, COUNT(*) AS n FROM files WHERE folder IN (" . $in . ") GROUP BY folder"
	);

	foreach ($queries as $kind => $sql) {

		foreach (api_rows($sql) as $row) {

			$counts[(int)$row['id']][$kind] = (int)$row['n'];

		}

	}

	return $counts;

}

// How many drafts are published back into a folder: a page taken off the
// site waits in the drafts folder, and page_drafts keeps the folder it
// returns to. With that folder deleted a person has to choose another before
// the draft can be published (pg_page_draft_publish_folder()).
function api_folder_drafts_returning($folder_id) {

	$drafts = api_folder_drafts_id();

	if ($drafts <= 0) {

		return 0;

	}

	return (int)api_value("SELECT COUNT(*) FROM page_drafts
		INNER JOIN page ON page.page_id = page_drafts.page_id
		WHERE page_drafts.folder_id = '" . (int)$folder_id . "' AND page.page_folder = '" . $drafts . "'");

}

// Whether a folder may be deleted as empty: no folder, page or file in it,
// and no draft to be published back into it. Pure.
function api_folder_is_empty($count, $drafts_returning) {

	return (($count['folders'] + $count['pages'] + $count['files']) === 0) && ((int)$drafts_returning === 0);

}

function api_folder_present($row, $counts, $person) {

	$id = (int)$row['folder_id'];

	$system = null;

	if ($id === api_folder_drafts_id()) {

		$system = 'drafts';

	} elseif (function_exists('pg_recycle_bin_folder_id') && ($id === (int)pg_recycle_bin_folder_id())) {

		$system = 'recycle_bin';

	}

	$own = (string)$row['folder_access_control_type'];

	$count = isset($counts[$id]) ? $counts[$id] : array('folders' => 0, 'pages' => 0, 'files' => 0);

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_hidden.php');

	// A shown folder in a hidden one does not name it.
	$parent = pg_folder_hidden($row['folder_parent'], $person) ? 0 : (int)$row['folder_parent'];

	return array(
		'id'               => $id,
		'name'             => (string)$row['folder_name'],
		'parent_id'        => ($parent > 0) ? $parent : null,
		'level'            => (int)$row['folder_level'],
		'order'            => (int)$row['folder_order'],
		'access'           => api_folder_effective_access($id),
		'access_inherited' => ($own === ''),
		'archived'         => ((int)$row['folder_archived'] === 1),
		'system'           => $system,
		'recycled'         => in_array($id, api_folder_bin_ids(), true),
		'folders'          => (int)$count['folders'],
		'pages'            => (int)$count['pages'],
		'files'            => (int)$count['files'],
		'updated_at'       => api_time($row['folder_timestamp']),
		'updated_at_unix'  => (int)$row['folder_timestamp']
	);

}

// What api_folder_present() returns, declared for the OpenAPI document.
function api_folder_schema() {

	return array(
		'id'               => 'integer',
		'name'             => 'string',
		'parent_id'        => 'integer?',
		'level'            => 'integer',
		'order'            => 'integer',
		'access'           => 'string',
		'access_inherited' => 'boolean',
		'archived'         => 'boolean',
		'system'           => 'string?',
		'recycled'         => 'boolean',
		'folders'          => 'integer',
		'pages'            => 'integer',
		'files'            => 'integer',
		'updated_at'       => 'datetime?',
		'updated_at_unix'  => 'integer'
	);

}

// The owner of the calling application, held to the place its call's answer
// is written in (ws_api_placed()).
function api_folders_caller() {

	$owner = (array)(api_current_app()['owner'] ?? array());

	if (!defined('WORKSPACE_ENABLED') || (WORKSPACE_ENABLED != true)) {

		return $owner;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_caller.php');

	return ws_api_placed($owner);

}

// The person the folder rule is asked for: whom a read is made for, with the
// place its answer is read in, where it has one, as the Workspace's reader.
function api_folders_person($owner) {

	$place = array_intersect_key((array)$owner, array('answers_in' => true, 'both' => true));

	if (empty($place)) {

		return array('id' => (int)($owner['id'] ?? 0));

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');

	return $place + ws_viewer($owner);

}

// The folders the File Manager keeps from this person (api_folders_person()).
function api_folders_hidden_sql($column, $person) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_hidden.php');

	return pg_folders_hidden_sql($column, $person);

}

function api_folder_load_or_fail($id, $person) {

	$row = api_row(api_folder_select() . " WHERE folder.folder_id = '" . (int)$id . "'" . api_folders_hidden_sql('folder.folder_id', $person) . " LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Folder'));

	}

	return $row;

}

function api_folder_answer($id, $status_code = 200) {

	api_folder_tree(true);

	$person = api_folders_person(api_folders_caller());

	$row = api_folder_load_or_fail($id, $person);

	api_ok(api_folder_present($row, api_folder_counts(array((int)$row['folder_id']), $person), $person), $status_code);

}

function api_folders_list($params) {

	api_folders_list_for(api_folders_caller(), $params);

}

// The listing for a person: the owner of the calling application, or the one
// an assistant reads for.
function api_folders_list_for($owner, $params) {

	$person = api_folders_person($owner);

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_hidden.php');

	$where = array();

	// What a hidden folder holds is not told by asking for it.
	if (isset($params['parent_id']) && pg_folder_hidden($params['parent_id'], $person)) {

		$where[] = '1 = 0';

	}

	if (isset($params['parent_id'])) {

		$where[] = "folder.folder_parent = '" . (int)$params['parent_id'] . "'";

	}

	if (isset($params['q']) && $params['q'] !== '') {

		$where[] = "folder.folder_name LIKE '%" . escape(escape_like($params['q'])) . "%'";

	}

	if (isset($params['archived'])) {

		$where[] = "folder.folder_archived = '" . ($params['archived'] ? '1' : '0') . "'";

	}

	// Whatever is in the recycle bin is deleted as far as the site goes.
	$bin = api_folder_bin_ids();

	if (!empty($bin)) {

		$where[] = "folder.folder_id NOT IN (" . implode(',', $bin) . ")";

	}

	$hidden = api_folders_hidden_sql('folder.folder_id', $person);

	if ($hidden !== '') {

		$where[] = substr($hidden, strlen(' AND '));

	}

	$cursor_clause = '';

	// sort=newest walks the id the other way (list_order.php).
	$descending = api_list_descending($params);

	$cursor = api_list_cursor($params, $descending);

	if ($cursor !== null) {

		$cursor_clause = api_list_keyset_sql('', 'folder.folder_id', $cursor, $descending);

	}

	$paged_where = $where;

	if ($cursor_clause !== '') {

		$paged_where[] = $cursor_clause;

	}

	$limit = isset($params['limit']) ? (int)$params['limit'] : 50;

	$rows = api_rows(api_folder_select()
		. (empty($paged_where) ? '' : ' WHERE ' . implode(' AND ', $paged_where)) . "
		ORDER BY " . api_list_order_sql('', 'folder.folder_id', $descending) . "
		LIMIT " . ($limit + 1));

	$has_more = (count($rows) > $limit);

	if ($has_more) {

		array_pop($rows);

	}

	$next_cursor = null;

	if ($has_more && !empty($rows)) {

		$last = $rows[count($rows) - 1];

		$next_cursor = api_list_cursor_encode(0, $last['folder_id'], $descending);

	}

	$total = null;

	if (!empty($params['include_count'])) {

		$total = (int)api_value("SELECT COUNT(*) FROM folder"
			. (empty($where) ? '' : ' WHERE ' . implode(' AND ', $where)));

	}

	$ids = array();

	foreach ($rows as $row) {

		$ids[] = (int)$row['folder_id'];

	}

	$counts = api_folder_counts($ids, $person);

	$out = array();

	foreach ($rows as $row) {

		$out[] = api_folder_present($row, $counts, $person);

	}

	api_ok_list($out, $limit, $next_cursor, $total);

}

function api_folders_get($params) {

	api_folders_get_for(api_folders_caller(), $params);

}

// One folder for a person, as in api_folders_list_for().
function api_folders_get_for($owner, $params) {

	$person = api_folders_person($owner);

	$row = api_folder_load_or_fail($params['id'], $person);

	api_ok(api_folder_present($row, api_folder_counts(array((int)$row['folder_id']), $person), $person));

}

// A folder something may be filed in from here: it exists, it is not the
// bin or inside it, it is not the drafts folder, and the owner may edit it.
function api_folder_destination_or_fail($folder_id, $field) {

	$app = api_current_app();

	$folder_id = (int)$folder_id;

	$tree = api_folder_tree();

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_hidden.php');

	if (!isset($tree[$folder_id]) || pg_folder_hidden($folder_id, api_folders_person(api_folders_caller()))) {

		api_fail_validation(lang('There is no folder with that id.'), $field);

	}

	if (in_array($folder_id, api_folder_bin_ids(), true)) {

		api_fail_validation(lang('A folder in the Recycle Bin cannot be used here.'), $field);

	}

	if (($folder_id === api_folder_drafts_id()) && ($folder_id > 0)) {

		api_fail_validation(lang('The drafts folder is filled by the Page Design Studio and cannot be used here.'), $field);

	}

	if (!pg_folder_edit_access($folder_id, $app['owner']['id'], $app['owner']['role'])) {

		api_fail(403, 'forbidden', lang('The account that owns this application cannot edit this folder.'));

	}

	return $folder_id;

}

// The folder's access type as the column stores it: '' inherits.
function api_folder_access_in($value) {

	return ($value === 'inherit') ? '' : (string)$value;

}

function api_folders_create($params) {

	$app = api_current_app();

	$name = trim((string)$params['name']);

	if ($name === '') {

		api_fail_validation(lang('The folder must have a name.'), 'name');

	}

	$parent_id = isset($params['parent_id']) ? (int)$params['parent_id'] : api_folder_root_id();

	api_folder_destination_or_fail($parent_id, 'parent_id');

	// A folder has no sibling of its name, compared by the column's
	// collation, the one query the File Manager's Rename and Move ask.
	if (api_value(pg_folder_name_in_use_sql($parent_id, $name)) !== null) {

		api_fail_validation(lang('That name is already in use. Please choose a different name.'), 'name');

	}

	$access = isset($params['access']) ? api_folder_access_in($params['access']) : '';

	$level = (int)api_value("SELECT folder_level FROM folder WHERE folder_id = '" . $parent_id . "'") + 1;

	api_dry_run_stop('created', 'folder', array(
		'name'      => $name,
		'parent_id' => $parent_id,
		'access'    => ($access !== '') ? $access : api_folder_effective_access($parent_id)
	));

	// Styles are left to inherit (0), which is what a person who may not pick
	// one gets on the folder screen: a design belongs to the pages, and the
	// folder default only matters to the older page styles.
	api_exec("INSERT INTO folder (
			folder_name,
			folder_parent,
			folder_level,
			folder_order,
			folder_access_control_type,
			folder_archived,
			folder_style,
			mobile_style_id,
			folder_timestamp,
			folder_user)
		VALUES (
			'" . escape($name) . "',
			'" . $parent_id . "',
			'" . $level . "',
			'" . (isset($params['order']) ? (int)$params['order'] : 0) . "',
			'" . escape($access) . "',
			'" . (!empty($params['archived']) ? 1 : 0) . "',
			'0',
			'0',
			UNIX_TIMESTAMP(),
			'" . (int)$app['owner']['id'] . "')");

	$id = (int)api_insert_id();

	pg_audit_record('create', 'folder', $id);

	log_activity(lang(array(
		'string' => 'Folder ({var:1}) was created through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($name, $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	pg_tr_owner_auto_saved('gallery_album', $id, (int)$app['owner']['id']);

	api_folder_answer($id, 201);

}

// Levels below a moved folder, put right in one pass over the tree rather
// than a query per folder per level.
function api_folder_relevel($folder_id, $level) {

	$children = array();

	foreach (api_folder_tree(true) as $id => $node) {

		$children[(int)$node['parent']][] = (int)$id;

	}

	$stack = array(array((int)$folder_id, (int)$level));

	$visited = array();

	while (!empty($stack)) {

		list($id, $at) = array_pop($stack);

		if (isset($visited[$id])) {

			continue;

		}

		$visited[$id] = true;

		if (empty($children[$id])) {

			continue;

		}

		$ids = array_map('intval', $children[$id]);

		api_exec("UPDATE folder SET folder_level = '" . ($at + 1) . "' WHERE folder_id IN (" . implode(',', $ids) . ")");

		foreach ($ids as $child) {

			$stack[] = array($child, $at + 1);

		}

	}

}

function api_folders_update($params) {

	$app = api_current_app();

	$id = (int)$params['id'];

	$person = api_folders_person(api_folders_caller());

	$row = api_folder_load_or_fail($id, $person);

	$parent = (int)$row['folder_parent'];

	$system = ($id === api_folder_drafts_id()) || in_array($id, api_folder_bin_ids(), true);

	if ($system) {

		api_fail(409, 'system_folder_protected', lang('The Recycle Bin and the drafts folder are kept by their own screens and are not changed through the API.'));

	}

	if (!pg_folder_edit_access($id, $app['owner']['id'], $app['owner']['role'])) {

		api_fail(403, 'forbidden', lang('The account that owns this application cannot edit this folder.'));

	}

	$set = array();

	if (array_key_exists('name', $params)) {

		$name = trim((string)$params['name']);

		if ($name === '') {

			api_fail_validation(lang('The folder must have a name.'), 'name');

		}

		$set[] = "folder_name = '" . escape($name) . "'";

	}

	if (array_key_exists('order', $params)) {

		$set[] = "folder_order = '" . (int)$params['order'] . "'";

	}

	if (array_key_exists('archived', $params)) {

		$set[] = "folder_archived = '" . ($params['archived'] ? 1 : 0) . "'";

	}

	$new_parent = $parent;

	if (array_key_exists('parent_id', $params) && ((int)$params['parent_id'] !== $parent)) {

		if ($parent === 0) {

			api_fail_validation(lang('The top folder cannot be moved.'), 'parent_id');

		}

		$new_parent = api_folder_destination_or_fail($params['parent_id'], 'parent_id');

		// A folder moved into itself or below itself would leave the branch
		// hanging from nothing; the folder screen refuses the same.
		if (api_folder_within(api_folder_tree(), $new_parent, $id)) {

			api_fail_validation(lang('A folder cannot be moved into itself or into a folder inside it.'), 'parent_id');

		}

		// Its pages would go into the Workspace's folder with it.
		if (pg_folder_brings_pages($id, $new_parent)) {

			api_fail_validation(pg_page_workspace_text(), 'parent_id');

		}

	}

	// Renamed, moved or both, the folder may not end up beside a sibling of
	// its name, compared by the column's collation as the File Manager's
	// Rename and Move compare. Its own row is left out, so a rename may
	// change only the name's case.
	$new_name = array_key_exists('name', $params) ? trim((string)$params['name']) : (string)$row['folder_name'];

	if (
		(($new_parent !== $parent) || array_key_exists('name', $params))
		&& (api_value(pg_folder_name_in_use_sql($new_parent, $new_name, $id)) !== null)
	) {

		api_fail_validation(lang('That name is already in use. Please choose a different name.'), array_key_exists('name', $params) ? 'name' : 'parent_id');

	}

	$tree = api_folder_tree();

	$own = (string)$tree[$id]['access'];

	$new_own = array_key_exists('access', $params) ? api_folder_access_in($params['access']) : $own;

	if (($new_parent !== $parent) || ($new_own !== $own)) {

		// Asked of the tree as it would be after the write. Only this folder
		// needs asking: what is below it either has its own type, which the
		// change does not touch, or inherits this folder's.
		$before = api_folder_effective_access($id);

		$after = api_folder_effective_access($id, array($id => array('parent' => $new_parent, 'access' => $new_own)));

		if (api_folder_access_widens($before, $after)) {

			api_fail(409, 'access_widening_refused', lang(array(
				'string' => 'This change would serve the folder as {var:1} instead of {var:2}, which opens what is in it to more people. Change it on the folder screen.',
				'vars'   => array(get_access_control_type_name($after), get_access_control_type_name($before))
			)), array_key_exists('access', $params) ? 'access' : 'parent_id');

		}

		// The change also decides which accounts open the private and
		// membership folders of the branch: reader lists and edit rights are
		// inherited from above, and a membership folder turned private is
		// opened by view rows instead of by membership. Each folder of the
		// branch must keep or narrow the accounts that open it.
		$change = array($id => array('parent' => $new_parent, 'access' => $new_own));

		foreach (array_keys($tree) as $branch_id) {

			if (!api_folder_within($tree, $branch_id, $id)) {

				continue;

			}

			if (api_folder_viewers_widen(api_folder_viewers($branch_id), api_folder_viewers($branch_id, $change))) {

				api_fail(409, 'access_widening_refused', lang('This change would let people open folders in this branch who cannot open them now. Change it on the folder screen.'), ($new_parent !== $parent) ? 'parent_id' : 'access');

			}

		}

		if ($new_own !== $own) {

			$set[] = "folder_access_control_type = '" . escape($new_own) . "'";

		}

	}

	$level = (int)$row['folder_level'];

	// As in the file manager: files of a deleted note or conversation are told
	// by where their folder lies.
	if (($new_parent !== $parent) && pg_folder_left_refused($id, array('id' => (int)$app['owner']['id']))) {

		api_fail(403, 'forbidden', pg_folder_left_message($row['folder_name']));

	}

	if (($new_own !== $own) && pg_folders_right_refused_ids(array($id), array('id' => (int)$app['owner']['id']))) {

		api_fail(403, 'forbidden', pg_folder_right_refused_message($row['folder_name']));

	}

	if ($new_parent !== $parent) {

		$level = (int)api_value("SELECT folder_level FROM folder WHERE folder_id = '" . $new_parent . "'") + 1;

		$set[] = "folder_parent = '" . $new_parent . "'";

		$set[] = "folder_level = '" . $level . "'";

	}

	if (empty($set) && !array_key_exists('parent_id', $params) && !array_key_exists('access', $params)) {

		api_fail_validation(lang('No writable field was sent.'));

	}

	api_dry_run_stop('updated', 'folder', array('id' => $id, 'fields' => count($set)));

	// The place and the access the folder already has, sent back: nothing to
	// write, and the answer is the folder, not a refusal.
	if (empty($set)) {

		api_folder_answer($id);

		return;

	}

	pg_cloudflare_note_files(array(), array($id));

	$audit_before = pg_audit_fetch('folder', $id);

	api_exec("UPDATE folder SET " . implode(', ', $set) . ",
			folder_timestamp = UNIX_TIMESTAMP(),
			folder_user = '" . (int)$app['owner']['id'] . "'
		WHERE folder_id = '" . $id . "'
		LIMIT 1");

	if ($new_parent !== $parent) {

		api_folder_relevel($id, $level);

	}

	pg_audit_record('update', 'folder', $id, $audit_before);

	log_activity(lang(array(
		'string' => 'Folder ({var:1}) was changed through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($row['folder_name'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	if (isset($params['name'])) {

		pg_tr_owner_auto_saved('gallery_album', $id, (int)$app['owner']['id']);

	}

	api_folder_answer($id);

}

function api_folders_delete($params) {

	$app = api_current_app();

	$id = (int)$params['id'];

	$person = api_folders_person(api_folders_caller());

	$row = api_folder_load_or_fail($id, $person);

	if ((int)$row['folder_parent'] === 0) {

		api_fail(409, 'system_folder_protected', lang('The top folder cannot be deleted.'));

	}

	if (($id === api_folder_drafts_id()) || in_array($id, api_folder_bin_ids(), true)) {

		api_fail(409, 'system_folder_protected', lang('The Recycle Bin and the drafts folder are kept by their own screens and are not changed through the API.'));

	}

	if (!pg_folder_edit_access($id, $app['owner']['id'], $app['owner']['role'])) {

		api_fail(403, 'forbidden', lang('The account that owns this application cannot edit this folder.'));

	}

	// The Workspace's own folders, and a folder that holds one, stay.
	if (!function_exists('pg_recycle_workspace_refusal')) {

		require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

	}

	$workspace_refusal = pg_recycle_workspace_refusal($id, array('id' => (int)$app['owner']['id']));

	if ($workspace_refusal !== '') {

		api_fail(409, 'system_folder_protected', $workspace_refusal);

	}

	$counts = api_folder_counts(array($id), $person);

	if (($counts[$id]['folders'] + $counts[$id]['pages'] + $counts[$id]['files']) > 0) {

		api_fail(409, 'folder_not_empty', lang('Please delete all folders, pages, and files in this folder before deleting this folder.'));

	}

	if (!api_folder_is_empty($counts[$id], api_folder_drafts_returning($id))) {

		api_fail(409, 'folder_not_empty', lang('A draft page is published back into this folder. Publish or delete the draft before deleting this folder.'));

	}

	api_dry_run_stop('deleted', 'folder', array('id' => $id, 'name' => $row['folder_name']));

	// The folder screen's delete: the access list rows go with the folder.
	api_exec("DELETE FROM aclfolder WHERE aclfolder_folder = '" . $id . "'");

	$audit_before = pg_audit_fetch('folder', $id);

	api_exec("DELETE FROM folder WHERE folder_id = '" . $id . "' LIMIT 1");

	pg_audit_record('delete', 'folder', $id, $audit_before);

	log_activity(lang(array(
		'string' => 'Folder ({var:1}) was deleted through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($row['folder_name'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	api_ok(array('id' => $id, 'deleted' => true));

}
