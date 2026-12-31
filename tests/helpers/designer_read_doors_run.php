<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the Page Design Studio's own handlers (includes/panel/designer.php,
 * includes/panel/shared_component.php) for five people against a small site
 * held in arrays, and prints what each answered as JSON. A process of its
 * own (tests/designer_read_doors_test.php), as it names functions the
 * software names too.
 *
 * The site: page 1 is public, page 2 stands in a private folder, page 3 is
 * in the Recycle Bin. Component 10 is on both pages and holds 11; 20 is on
 * page 2 and holds 21; 30 is on no page; 40 is on no page, opened to the
 * people of the content level, and holds 41; 50 is drawn on page 1 by a
 * common region's tag; 99 does not exist.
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

$root = dirname(__DIR__, 2) . '/pinegrap';
$stub = sys_get_temp_dir() . '/pg_read_doors_' . getmypid();
mkdir($stub . '/includes/fn', 0700, true);
file_put_contents($stub . '/includes/designer_access.php', '<?php require_once ' . var_export($root . '/includes/designer_access.php', true) . ';');
foreach (array('includes/designer_collab.php', 'includes/fn/designer_library.php', 'includes/fn/record_edit.php', 'includes/fn/widgets_list_search.php') as $file) {
	file_put_contents($stub . '/' . $file, "<?php\n");
}
register_shutdown_function(function () use ($stub) {
	foreach (array('includes/designer_access.php', 'includes/designer_collab.php', 'includes/fn/designer_library.php', 'includes/fn/record_edit.php', 'includes/fn/widgets_list_search.php') as $file) {
		@unlink($stub . '/' . $file);
	}
	@rmdir($stub . '/includes/fn');
	@rmdir($stub . '/includes');
	@rmdir($stub);
});
define('PG_FUNCTIONS_DIR', $stub);
define('PG_COLLAB_BEAT', 20);
define('PG_PANEL_ACTIONS', true);

final class PgReadDoorsAnswer extends Exception
{
	public $answer = array();
}

final class PgReadDoors
{
	public static $user = array();
	public static $queries = 0;
	// The pages whose lock was asked for, and given up.
	public static $claimed = array();
	public static $released = array();
	// page => folder; folder 7 is the Recycle Bin and never listed.
	public static $pages = array(1 => 5, 2 => 6);
	public static $trees = array(1 => '{"sharedId":10}', 2 => '{"sharedId": "20"},{"sharedId":10}');
	public static $holds = array(10 => '{"sharedId":11}', 20 => '{"sharedId":21}', 40 => '{"sharedId":41}');
	public static $components = array(10, 11, 20, 21, 30, 40, 41, 50);
}

function db_items($sql)
{
	PgReadDoors::$queries++;
	$rows = array();
	if (strpos($sql, 'SELECT page.page_id, page.page_folder') !== false) {
		foreach (PgReadDoors::$pages as $id => $folder) $rows[] = array('page_id' => $id, 'page_folder' => $folder);
	} elseif (strpos($sql, 'WHERE page.page_id IN (') !== false) {
		preg_match('/IN \(([\d,]+)\)/', $sql, $m);
		foreach (explode(',', $m[1]) as $id) $rows[] = array('page_id' => (int) $id, 'tree_json' => PgReadDoors::$trees[(int) $id]);
	} elseif (strpos($sql, 'custom_form_pages.form_name') !== false || strpos($sql, " view'") !== false) {
		foreach (array(1, 2, 3) as $id) $rows[] = array('page_id' => $id, 'page_name' => 'page' . $id, 'page_title' => '', 'page_folder' => 5, 'form_name' => 'f');
	} elseif (strpos($sql, 'WHERE system_region_config LIKE') !== false) {
		// 11 is bound to the form of page 6, 21 to that of page 7.
		$rows = array(array('id' => 11, 'system_region_config' => '{"custom_form_page_id":6}'), array('id' => 21, 'system_region_config' => '{"custom_form_page_id":7}'));
	} elseif (preg_match("/FROM form_fields\s+WHERE page_id = '(\d+)'/", $sql, $m)) {
		$plain = array('information' => 'secret note', 'default_value' => 'secret default', 'rules' => '{"secret":1}', 'rss_field' => '', 'collection_kind' => '', 'reference_page_id' => 0, 'office_use_only' => 0, 'wysiwyg' => 0);
		// Fields without a page are stored under page 0.
		if (in_array((int) $m[1], array(0, 1, 6, 7), true) && strpos($sql, '1 = 0') === false) {
			$rows = array(
				array('id' => 1, 'name' => 'title', 'label' => 'Title', 'type' => 'text box', 'rss_field' => 'title') + $plain,
				array('id' => 2, 'name' => 'staff', 'label' => 'Staff', 'type' => 'text box', 'office_use_only' => 1) + $plain,
				array('id' => 3, 'name' => 'tracker', 'label' => 'Tracker', 'type' => 'text box') + $plain,
				array('id' => 4, 'name' => 'size', 'label' => 'Size', 'type' => 'pick list') + $plain,
				array('id' => 5, 'name' => 'who', 'label' => 'Who', 'type' => 'pick list', 'collection_kind' => 'reference', 'reference_page_id' => 8) + $plain,
				array('id' => 6, 'name' => 'intro', 'label' => '', 'type' => 'information', 'information' => 'Hello') + $plain,
			);
		}
	} elseif (strpos($sql, 'FROM form_field_options') !== false) {
		$rows = array(array('form_field_id' => 4, 'label' => 'Small', 'value' => 's'), array('form_field_id' => 5, 'label' => 'A record', 'value' => 'R1'));
	} elseif (strpos($sql, 'WHERE tree_json LIKE') !== false) {
		foreach (PgReadDoors::$holds as $id => $json) $rows[] = array('id' => $id, 'tree_json' => $json);
	} elseif (strpos($sql, 'WHERE content_editable = 1') !== false) {
		$rows[] = array('id' => 40, 'is_widget' => 0);
	} elseif (preg_match('/FROM shared_components\s+WHERE id IN \(([\d,]+)\)/', $sql, $m)) {
		foreach (explode(',', $m[1]) as $id) {
			if (in_array((int) $id, PgReadDoors::$components, true)) $rows[] = array('id' => $id, 'name' => 'c' . $id, 'tree_json' => '{}');
		}
	} elseif (strpos($sql, 'FROM shared_components') !== false) {
		foreach (PgReadDoors::$components as $id) $rows[] = array('id' => $id, 'name' => 'c' . $id);
	}
	return $rows;
}

function db_values($sql)
{
	PgReadDoors::$queries++;
	if (strpos($sql, 'users_shared_components_xref') !== false) return array(40);
	if (strpos($sql, 'common\\_region') !== false) return array(50);
	return array();
}

function db_value($sql)
{
	PgReadDoors::$queries++;
	if (preg_match("/page_name FROM page WHERE page_id = '(\d+)'/", $sql, $m)) return isset(PgReadDoors::$pages[(int) $m[1]]) ? 'page' . $m[1] : null;
	if (preg_match("/^SELECT page_folder FROM page WHERE page_id = '(\d+)'/", $sql, $m)) return isset(PgReadDoors::$pages[(int) $m[1]]) ? PgReadDoors::$pages[(int) $m[1]] : 0;
	if (preg_match("/page_style FROM page\s+WHERE page_id = '(\d+)'/", $sql, $m)) return isset(PgReadDoors::$pages[(int) $m[1]]) ? 9 : 0;
	if (preg_match("/shared_components WHERE id = '(\d+)'/", $sql, $m)) return '{"kind":' . (int) $m[1] . '}';
	return 0;
}

function e($s) { return $s; }
function lang($s) { return is_array($s) ? $s['string'] : $s; }
function respond($answer)
{
	$out = new PgReadDoorsAnswer();
	$out->answer = $answer;
	throw $out;
}
function validate_token() {}
function validate_user() { return PgReadDoors::$user; }
function check_edit_access($folder) { return PgReadDoors::$user['role'] < 3 || in_array((int) $folder, PgReadDoors::$user['folders'], true); }
function get_access_control_type($folder) { return ((int) $folder === 5) ? 'public' : 'private'; }
function pg_page_is_draft($folder) { return false; }
function pg_page_draft_judged_folders() { return array(); }
function pg_schema_has($table, $column = '') { return true; }
function pg_page_visual_design_sql() { return '1'; }
function pg_designer_not_binned_sql($column = '') { return ''; }
function pg_page_tree_sql_expr() { return 'tree'; }
function pg_shared_component_region_usage_read($sids, $trees, $fetch) { return in_array(50, $sids, true) ? array(50 => array(array('page_id' => 1))) : array(); }
function pg_shared_component_usage($ids = null)
{
	$at = function ($page) { return array('page_id' => $page, 'page_name' => 'page' . $page, 'style_id' => 9, 'style_name' => 's', 'binned' => $page === 3); };
	return array(10 => array($at(1), $at(2), $at(3)), 11 => array($at(1)), 20 => array($at(2)), 21 => array($at(2)), 30 => array(), 40 => array(), 41 => array(), 50 => array($at(1)));
}
function pg_designer_load_pages($style) { return array(array('page_id' => 1, 'tree_json' => ''), array('page_id' => 2, 'tree_json' => '')); }
function pg_page_base_hash($json) { return 'h'; }
function pg_page_base_with_settings($hash, $page) { return 'h'; }
function pg_page_base_is_stale($page, $hash, $json) { return true; }
function pg_page_tree_json($page) { return ''; }
function pg_collab_ready() { return true; }
function pg_collab_release_page($key, $page) { PgReadDoors::$released[] = $page; }
function pg_collab_beat($key, $style, $page, $user) {}
function pg_collab_claim_page($key, $page, $style, $user, $take = false) { PgReadDoors::$claimed[] = $page; return array('held' => false, 'holder' => array('user_id' => 4, 'acquired_at' => 1)); }
function pg_collab_user_brief($id) { return array('name' => 'Holder', 'avatar' => ''); }
function pg_collab_peers($key, $style, $open = null) { return $open === null ? 'every page' : array_keys($open); }
function pg_collab_note_stamps($style) { return array('1' => 5, '2' => 6); }
function pg_proto_comments_ready() { return false; }
function pg_designer_preview_request_widget($widget, $full) { return is_array($widget) ? $widget : array(); }
function pg_designer_preview_override_rows($widgets) { $out = array(); foreach ($widgets as $w) if (!empty($w['id'])) $out[$w['id']] = array('cfg' => null); return $out; }
function pg_designer_preview_input($page, $settings, $access) { return array('page_id' => ($page > 0 && $access !== 'hidden') ? $page : 0, 'comment_settings' => array()); }
function pg_designer_preview_batch($batch) { foreach ($batch as $i => $one) $batch[$i] += array('comment_settings' => null); return $batch; }
function pg_designer_preview_widgets($page, $widgets, $settings = array(), $as = null, $user = null, &$setups = null) { return array('page' => $page, 'drawn' => array_column($widgets, 'id')); }
function pg_designer_widget_ghosts($page, $widget, $limit = 10) { return array('page' => $page, 'drawn' => isset($widget['id']) ? $widget['id'] : 0); }
function pg_preview_as_record_search($cfg, $page, $q, $user) { return array($cfg, $page); }
function pg_rec_edit_open($user, $cfg, $page, $record) { return array($cfg, $page); }
function pg_sw_form_widget_form_page_id($cfg) { return $cfg['custom_form_page_id']; }
function _pg_cf_page_direct_forms($page) { return $page === 1 ? array(array('id' => 10)) : array(); }
function pg_cf_field_drawn_hidden($page, $field) { return $field['name'] === 'tracker'; }
function pg_sw_list_search_choices($names, $paid) { return $names; }
function pg_form_payment_ready() { return false; }
function pg_coll_ready() { return false; }
function pg_coll_switch_allowed($role, $folder_edit, $is_form) { return $is_form && $role <= 3 && $folder_edit; }
function pg_form_page_sql($table) { return '1'; }
function pg_folder_edit_access($folder, $user, $role) { return true; }
function pg_sw_widget_pages($kind, $test = null) { return array(array('page_id' => 2, 'page_name' => 'page2', 'page_title' => '')); }
function pg_recycle_bin_folder_ids() { return array(); }
function pg_page_clicks_may_view($user) { return true; }
function pg_page_clicks_ready() { return true; }
function pg_page_clicks_designer_window($now) { throw new PgReadDoorsAnswer('read'); }

require $root . '/includes/panel/designer.php';
require $root . '/includes/panel/shared_component.php';

$people = array(
	'administrator' => array('id' => 1, 'role' => 0, 'folders' => array()),
	'designer'      => array('id' => 2, 'role' => 1, 'folders' => array()),
	'manager'       => array('id' => 3, 'role' => 2, 'folders' => array()),
	'both'          => array('id' => 4, 'role' => 3, 'folders' => array(5, 6)),
	'one'           => array('id' => 5, 'role' => 3, 'folders' => array(5)),
	'neither'       => array('id' => 6, 'role' => 3, 'folders' => array()),
);

$ask = function ($sub, $body, $handler = 'pg_panel_designer') {
	PgReadDoors::$queries = 0;
	try {
		$handler(array('sub_action' => $sub) + $body, '');
	} catch (PgReadDoorsAnswer $out) {
		return $out->getMessage() !== '' ? $out->getMessage() : $out->answer;
	}
	return 'no answer';
};

$out = array();
foreach ($people as $name => $user) {
	PgReadDoors::$user = $user;
	$got = array();
	$pick = function ($answer, $key) { return is_array($answer) && isset($answer[$key]) ? $answer[$key] : null; };

	$all = $ask('prefetch', array('ids' => array(10, 11, 20, 21, 30, 40, 41, 50, 99)), 'pg_panel_shared_component');
	$got['prefetch'] = array_map('intval', array_column($pick($all, 'items'), 'id'));
	$got['queries'] = PgReadDoors::$queries;
	$got['list'] = array_map('intval', array_column($pick($ask('list', array(), 'pg_panel_shared_component'), 'items'), 'id'));
	foreach ($pick($ask('usage_all', array(), 'pg_panel_shared_component'), 'usage') as $sid => $places) $got['usage'][$sid] = array_column($places, 'page_id');
	$got['list_custom_forms'] = array_column($pick($ask('list_custom_forms', array(), 'pg_panel_shared_component'), 'forms'), 'page_id');
	foreach (array('list_form_item_view_pages', 'list_calendar_event_pages') as $chooser) {
		$got[$chooser] = array_column($pick($ask($chooser, array(), 'pg_panel_shared_component'), 'pages'), 'page_id');
	}
	foreach (array('list_calendars', 'list_product_groups') as $chooser) {
		$got[$chooser] = $pick($ask($chooser, array(), 'pg_panel_shared_component'), 'status');
	}
	foreach (array(1, 6, 7, 97) as $form) $got['form_fields'][$form] = $ask('list_form_fields', array('page_id' => $form), 'pg_panel_shared_component');
	$got['get'] = $pick($ask('get', array('id' => 10), 'pg_panel_shared_component'), 'status');

	foreach (array(1, 2, 3, 98) as $page) {
		$got['page_load'][$page] = $pick($ask('page_load', array('page_id' => $page)), 'status');
		$clicks = $ask('page_clicks', array('page_id' => $page));
		$got['page_clicks'][$page] = is_string($clicks) ? $clicks : $clicks['message'];
		$records = $ask('page_clicks_records', array('page_id' => $page));
		$got['page_clicks_records'][$page] = is_string($records) ? $records : $records['message'];
		PgReadDoors::$claimed = PgReadDoors::$released = array();
		$beat = $ask('presence', array('page_id' => $page, 'style_id' => 9, 'session_key' => 'k', 'base_hash' => 'x'));
		$got['presence'][$page] = array($beat['may_edit'], $beat['holder'] ? $beat['holder']['name'] : '');
		$got['locks'][$page] = array('claimed' => PgReadDoors::$claimed, 'released' => PgReadDoors::$released);
		$got['peers'] = $beat['peers'];
		$got['notes'] = array_keys($beat['notes']);
		$got['ghost_page'][$page] = $pick($ask('widget_ghosts', array('page_id' => $page, 'widget' => array('id' => 10))), 'rows')['page'];
		$got['preview_page'][$page] = $pick($ask('preview_widgets', array('page_id' => $page, 'widgets' => array())), 'html')['page'];
	}
	foreach (array(10, 20, 21, 30, 40, 99) as $id) {
		$one = array('page_id' => 1, 'widget' => array('id' => $id));
		$got['widget_ghosts'][$id] = $ask('widget_ghosts', $one);
		$got['preview_widgets'][$id] = $ask('preview_widgets', array('page_id' => 1, 'widgets' => array(array('id' => $id))));
		$got['preview_widgets_batch'][$id] = $ask('preview_widgets_batch', array('batch' => array(array('page_id' => 1, 'widgets' => array(array('id' => $id))))));
		$got['preview_records'][$id] = $ask('preview_records', $one);
		$got['preview_record_open'][$id] = $ask('preview_record_open', $one);
	}
	$out[$name] = $got;
}

echo json_encode($out);
