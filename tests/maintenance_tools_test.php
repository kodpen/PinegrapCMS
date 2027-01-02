<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The maintenance tools as one list (includes/fn/maintenance_tools.php): the
 * old System Status widget's column and Site Settings' Tools row read it; who
 * may press each tool; the row's lines and its closed line; the two draws
 * never share an id.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_tools.php');

function maintenance_tools_test_check($key, $state, $extra = array())
{
	return $extra + array(
		'key'     => $key,
		'job'     => true,
		'state'   => $state,
		'icon'    => 'bi-circle',
		'color'   => 'fg-primary',
		'title'   => $key,
		'value'   => $state,
		'message' => $key . ' hint',
	);
}

function maintenance_tools_test_facts($overrides = array())
{
	return $overrides + array(
		'checks'         => array(
			maintenance_tools_test_check('Last Backup', 'ok', array('href' => 'backups.php')),
			maintenance_tools_test_check('Software Update', 'warn', array('href' => 'software_update.php')),
			maintenance_tools_test_check('Web Server Rules', 'fail', array('detail' => array(array('label' => 'Rule A', 'state' => 'fail', 'when' => '')))),
			maintenance_tools_test_check('Write Permissions', 'warn'),
			array('key' => 'SSL', 'job' => false, 'state' => 'ok'),
		),
		'server_rules'   => array('todo' => 2, 'valid' => true),
		'ca_bundle'      => array('exists' => true, 'stamp' => 1700000000, 'mode' => '', 'reason' => '', 'configured' => '', 'count' => 140, 'source' => 'https://curl.se/ca/cacert.pem'),
		'ca_bundle_date' => '14.11.2023',
		'storage'        => array('database' => 1048576, 'files' => null, 'images' => 0, 'backups' => 2048, 'total' => 1050624),
		'image_formats'  => array('WebP'),
		'software_dir'   => 'pinegrap',
		'clean_up_href'  => '/pinegrap/settings_maintenance_scan.php#pgset-tools',
	);
}

function maintenance_tools_test_keys($lines)
{
	$keys = array();

	foreach ($lines as $line) {
		$keys[] = $line['key'];
	}

	return $keys;
}

function maintenance_tools_test_line($lines, $key)
{
	foreach ($lines as $line) {
		if ($line['key'] === $key) {
			return $line;
		}
	}

	return null;
}

function test_maintenance_tools_list_order()
{
	$lines = pg_maintenance_tools_list(maintenance_tools_test_facts(), 0);

	// A failing check, the warnings, the tools, the healthy checks, storage,
	// then the device's notifications.
	pg_assert_same(
		array('Web Server Rules', 'Software Update', 'Write Permissions', 'database_deep_check', 'purge_cache', 'ca_bundle_update', 'clean_up', 'Last Backup', 'storage', 'push'),
		maintenance_tools_test_keys($lines),
		'the widget\'s order'
	);
}

function test_maintenance_tools_who_may()
{
	$admin = pg_maintenance_tools_list(maintenance_tools_test_facts(), 0);
	$manager = pg_maintenance_tools_list(maintenance_tools_test_facts(), 2);

	foreach (array('Web Server Rules', 'Write Permissions', 'ca_bundle_update') as $key) {
		pg_assert_same('job', maintenance_tools_test_line($admin, $key)['action']['kind'], $key . ': an administrator\'s button');
		pg_assert_same(null, maintenance_tools_test_line($manager, $key)['action'], $key . ': none for a manager');
	}

	foreach (array('database_deep_check', 'purge_cache') as $key) {
		pg_assert_same($key, maintenance_tools_test_line($manager, $key)['action']['action'], $key . ': a manager\'s too');
	}

	pg_assert_same('list', maintenance_tools_test_line($manager, 'clean_up')['action']['kind'], 'Clean Up opens its list in place');

	// The Backup Manager is the administrator's: a manager reads the line.
	pg_assert_same('backups.php', maintenance_tools_test_line($admin, 'Last Backup')['action']['href'], 'Last Backup: an administrator\'s link');
	pg_assert_same(null, maintenance_tools_test_line($manager, 'Last Backup')['action'], 'Last Backup: no link for a manager');

	// No rules to write: no Fix, whoever looks.
	$done = pg_maintenance_tools_list(maintenance_tools_test_facts(array('server_rules' => array('todo' => 0, 'valid' => true))), 0);
	pg_assert_same(null, maintenance_tools_test_line($done, 'Web Server Rules')['action'], 'nothing to write');
}

function test_maintenance_tools_row_lines()
{
	$admin = pg_maintenance_tools_row_lines(pg_maintenance_tools_list(maintenance_tools_test_facts(), 0));
	pg_assert_same(
		array('Web Server Rules', 'Write Permissions', 'database_deep_check', 'purge_cache', 'ca_bundle_update', 'clean_up', 'storage', 'push'),
		maintenance_tools_test_keys($admin),
		'the tools, and a check while its way out is a tool'
	);

	$manager = pg_maintenance_tools_row_lines(pg_maintenance_tools_list(maintenance_tools_test_facts(), 2));
	pg_assert_same(
		array('database_deep_check', 'purge_cache', 'ca_bundle_update', 'clean_up', 'storage', 'push'),
		maintenance_tools_test_keys($manager),
		'no Fix line for one who may not fix'
	);

	pg_assert_same(
		array('Database', 'Image derivatives (WebP)', 'Backups'),
		array_map(function ($row) {
			return $row['label'];
		}, maintenance_tools_test_line($manager, 'storage')['detail']),
		'a figure that could not be read is left out'
	);
}

function test_maintenance_tools_fold_line()
{
	$admin = pg_maintenance_tools_row_lines(pg_maintenance_tools_list(maintenance_tools_test_facts(), 0));
	$fold = pg_maintenance_fold_tools($admin);
	pg_assert_same('Web Server Rules, Write Permissions', $fold['line'], 'names what asks for attention');
	pg_assert_true($fold['attention'], 'asks for attention');

	$manager = pg_maintenance_tools_row_lines(pg_maintenance_tools_list(maintenance_tools_test_facts(), 2));
	$quiet = pg_maintenance_fold_tools($manager);
	pg_assert_same('Nothing to do', $quiet['line'], 'nothing to do');
	pg_assert_false($quiet['attention'], 'no attention');

	$missing = pg_maintenance_tools_list(maintenance_tools_test_facts(array('ca_bundle' => array('exists' => false, 'stamp' => 0, 'mode' => '', 'reason' => '', 'configured' => '', 'count' => 0, 'source' => ''))), 2);
	pg_assert_same('CA certificate bundle', pg_maintenance_fold_tools(pg_maintenance_tools_row_lines($missing))['line'], 'a missing bundle asks too');
}

function test_maintenance_tools_ids_never_shared()
{
	$lines = pg_maintenance_tools_list(maintenance_tools_test_facts(), 0);
	$widget = pg_maintenance_tools_widget_html($lines);
	$row = pg_maintenance_tools_row_html(pg_maintenance_tools_row_lines($lines));

	// The widget keeps the ids its script and the redraw read.
	foreach (array('purge_cache', 'purge_cache_state', 'purge_cache_result', 'database_deep_check_state', 'ca_bundle_update_state', 'server_config_repair', 'write_permissions_repair', 'push_widget_row', 'push_widget_note') as $id) {
		pg_assert_contains('id="' . $id . '"', $widget, 'the widget keeps ' . $id);
	}

	preg_match_all('/\bid="([^"]+)"/', $widget, $widget_ids);
	preg_match_all('/\bid="([^"]+)"/', $row, $row_ids);

	pg_assert_same(array(), array_values(array_intersect($widget_ids[1], $row_ids[1])), 'no id drawn twice when the dialog opens over the old dashboard');

	foreach (array('database_deep_check', 'purge_cache', 'ca_bundle_update', 'server_config_repair', 'write_permissions_repair') as $action) {
		pg_assert_contains('id="pgset_tool_' . $action . '" data-pg-tool="' . $action . '"', $row, 'the row runs ' . $action);
		pg_assert_contains('id="pgset_tool_' . $action . '_state"', $row, $action . ': its state');
		pg_assert_contains('id="pgset_tool_' . $action . '_result"', $row, $action . ': its answer');
	}

	pg_assert_same(false, strpos($row, '<form'), 'no form inside the pane\'s form');
	pg_assert_same(false, strpos($row, 'type="submit"'), 'nothing posts with the pane\'s Save');
}

function test_maintenance_tools_widget_reads_the_list()
{
	$widget = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_2.php');
	$pane = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/maintenance_scan.php');

	pg_assert_contains('pg_maintenance_tools_widget_html(', $widget, 'the widget draws the list');
	$tools = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_tools.php');
	pg_assert_contains('pg_maintenance_tools_row_part(', $pane, 'the row is drawn by its part');
	pg_assert_contains('pg_maintenance_tools_row_lines(pg_maintenance_tools_list(', $tools, 'which reads the same list');
	pg_assert_same(false, strpos($widget, 'id="purge_cache"'), 'no tool drawn by hand in the widget');
}

// The new dashboard's chip of a check whose way out is a tool carries its
// Fix, for the person the endpoint answers, under ids of its own.
function test_maintenance_tools_fixes_for_the_dashboard_chips()
{
	$lines = pg_maintenance_tools_list(maintenance_tools_test_facts(), 0);
	$fixes = pg_maintenance_tools_fixes($lines);

	pg_assert_same(array('Web Server Rules', 'Write Permissions'), array_keys($fixes), 'only the checks a tool repairs');

	foreach (array('Web Server Rules' => 'server_config_repair', 'Write Permissions' => 'write_permissions_repair') as $key => $action) {
		pg_assert_contains('id="pg_dash_tool_' . $action . '" data-pg-tool="' . $action . '"', $fixes[$key], $key . ' runs ' . $action);
		pg_assert_contains('id="pg_dash_tool_' . $action . '_state"', $fixes[$key], $key . ': its state');
		pg_assert_contains('id="pg_dash_tool_' . $action . '_result"', $fixes[$key], $key . ': its answer');
		pg_assert_contains('id="pg_dash_tool_' . $action . '_message"', $fixes[$key], $key . ': its message');
		pg_assert_contains('data-confirm-content="', $fixes[$key], $key . ' asks first, as the widget does');
		pg_assert_contains('>Fix</span>', $fixes[$key], $key . ' reads Fix');
	}

	// Nobody but an administrator gets one, as server_config_repair and
	// write_permissions_repair answer.
	foreach (array(1, 2) as $role) {
		pg_assert_same(array(), pg_maintenance_tools_fixes(pg_maintenance_tools_list(maintenance_tools_test_facts(), $role)), 'role ' . $role);
	}

	// No id the widget or the Site Settings row draws.
	$widget = pg_maintenance_tools_widget_html($lines);
	$row = pg_maintenance_tools_row_html(pg_maintenance_tools_row_lines($lines));
	preg_match_all('/\bid="([^"]+)"/', implode('', $fixes), $fix_ids);
	preg_match_all('/\bid="([^"]+)"/', $widget . $row, $other_ids);

	pg_assert_same(array(), array_values(array_intersect($fix_ids[1], $other_ids[1])), 'no id shared with the widget or the row');
}

// The guide for connecting by sign-in warns while the web root's file hides
// dot files and has no rule that lets /.well-known/ through, and only then.
function test_maintenance_tools_sign_in_refused_by_the_rules_file()
{
	$scan = array('exists' => true, 'readable' => true, 'valid' => true, 'present' => array('data', 'hidden'), 'missing' => array(array('key' => 'well-known')));

	pg_assert_true(pg_maintenance_tools_sign_in_refused($scan), 'the rule is missing');
	pg_assert_same(false, pg_maintenance_tools_sign_in_refused(array('present' => array('hidden', 'well-known'), 'missing' => array()) + $scan), 'the rules are complete');
	pg_assert_same(false, pg_maintenance_tools_sign_in_refused(array('missing' => array(array('key' => 'charset'))) + $scan), 'another rule is missing');
	pg_assert_same(false, pg_maintenance_tools_sign_in_refused(array('present' => array('data')) + $scan), 'nothing hides dot files');

	foreach (array('exists', 'readable', 'valid') as $field) {
		pg_assert_same(false, pg_maintenance_tools_sign_in_refused(array($field => false) + $scan), 'not ' . $field);
	}
}

// An administrator gets the dashboard's Fix, anyone else the way to one; the
// guide draws it only when the screen says so.
function test_maintenance_tools_sign_in_notice_in_the_guide()
{
	if (!defined('PG_API_PANEL')) {
		define('PG_API_PANEL', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/api/app_guides.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/api/app_drawer_view.php');

	$guide = array('intro' => '', 'acts' => 'person', 'steps' => array(), 'clients' => array(), 'notes' => array());

	pg_assert_same(false, strpos(api_app_guide_body_html($guide, 'dg'), 'server_config_repair'), 'rules complete: no notice');

	$drawn = api_app_guide_body_html($guide + array('rules_role' => 0), 'dg');
	pg_assert_contains('(403)', $drawn, 'the notice stands');
	pg_assert_contains('id="dg_tool_server_config_repair" data-pg-tool="server_config_repair"', $drawn, 'with the dashboard\'s Fix');
	pg_assert_contains('every missing rule', $drawn, 'which says what it writes');

	foreach (array(1, 2) as $role) {
		$drawn = api_app_guide_body_html($guide + array('rules_role' => $role), 'dg');
		pg_assert_contains('Only an administrator can add it', $drawn, 'role ' . $role . ' reads who can');
		pg_assert_same(false, strpos($drawn, 'data-pg-tool'), 'role ' . $role . ' gets no button');
	}
}

// The Tools row's "Notifications on this device" line is drawn hidden and
// shown by the push script's paint, which looks for .pg-push-row once, when
// the page loads. The Site Settings pane arrives later, so the dialog asks
// for a fresh paint once a pane carrying that line is in; without it the line
// stayed hidden until the tab was left and came back to.
function test_maintenance_tools_push_line_painted_in_the_dialog()
{
	$row = pg_maintenance_tools_row_html(pg_maintenance_tools_row_lines(pg_maintenance_tools_list(maintenance_tools_test_facts(), 0)));
	pg_assert_contains('class="d-none pg-push-row"', $row, 'the row draws the line hidden');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$at = strpos($js, "\$pane.html(response.html || '');");
	pg_assert_true($at !== false, 'the dialog paints its pane');

	$after = substr($js, $at, 4000);
	pg_assert_contains("\$pane.find('.pg-push-row').length", $after, 'a pane with the notification line is noticed');
	pg_assert_contains('pg_push_refresh();', $after, 'and painted');
}

// Write Permissions draws grey ('info') when its scan ran out of time before
// reaching every folder: nothing it reached refuses. Fix is for a folder or a
// file that refuses (red or amber), so a grey check offers none, neither in
// the Tools row nor on the dashboard's chip.
function test_maintenance_tools_no_permissions_fix_when_nothing_refuses()
{
	foreach (array('info', 'ok') as $state) {
		$facts = maintenance_tools_test_facts();
		$facts['checks'][3] = maintenance_tools_test_check('Write Permissions', $state);
		$lines = pg_maintenance_tools_list($facts, 0);

		pg_assert_same(null, maintenance_tools_test_line($lines, 'Write Permissions')['action'], $state . ': no Fix');
		pg_assert_same(false, in_array('Write Permissions', maintenance_tools_test_keys(pg_maintenance_tools_row_lines($lines)), true), $state . ': no line in the Tools row');
		pg_assert_same(false, isset(pg_maintenance_tools_fixes($lines)['Write Permissions']), $state . ': no Fix on the chip');
	}

	foreach (array('warn', 'fail') as $state) {
		$facts = maintenance_tools_test_facts();
		$facts['checks'][3] = maintenance_tools_test_check('Write Permissions', $state);

		pg_assert_same('write_permissions_repair', maintenance_tools_test_line(pg_maintenance_tools_list($facts, 0), 'Write Permissions')['action']['action'], $state . ': Fix offered');
	}
}

function test_maintenance_tools_table_scan_confirm_says_writes_wait()
{
	$none = maintenance_tools_test_line(pg_maintenance_tools_list(maintenance_tools_test_facts(array('myisam_tables' => 0)), 2), 'database_deep_check');
	pg_assert_same('', $none['action']['confirm'], 'all InnoDB: the scan runs without a confirm');

	$unknown = maintenance_tools_test_line(pg_maintenance_tools_list(maintenance_tools_test_facts(), 2), 'database_deep_check');
	pg_assert_same('', $unknown['action']['confirm'], 'no count: no confirm');

	$myisam = maintenance_tools_test_line(pg_maintenance_tools_list(maintenance_tools_test_facts(array('myisam_tables' => 3)), 2), 'database_deep_check');
	pg_assert_contains('wait', $myisam['action']['confirm'], 'a MyISAM or Aria table: the confirm says writes wait');
	pg_assert_same('database_deep_check', $myisam['action']['action'], 'the scan still reads every table');
}

// The status checks rebuild in the request that finds their ten-minute cache
// stale (file hashes, the write permission walk, the CA store probe: 12 s on
// a sandbox). The dialog's pane, and the search index that draws every pane,
// read the cache alone and leave the Tools row to a request of its own; the
// page path, which has no script, still reads the checks.
function test_maintenance_tools_row_after_the_pane_when_uncached()
{
	$pane = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/maintenance_scan.php');

	pg_assert_contains("\$mscan_status = !empty(\$pg_settings_in_dialog) ? pg_system_status_cache_read() : null;", $pane, 'the dialog reads the cache only');
	pg_assert_contains('pg_maintenance_tools_row_later_html()', $pane, 'a waiting row without it');
	pg_assert_contains('data-pg-later aria-busy="true"', $pane, 'marked for the script');
	pg_assert_true(strpos($pane, 'get_system_status_checks(') === false, 'the pane never builds the checks itself');

	$later = pg_maintenance_tools_row_later_html();
	pg_assert_contains('data-pg-tools-failed=', $later, 'the failed words ride along');
	pg_assert_contains('data-pg-tools-retry=', $later, 'and the retry label');
	pg_assert_false(pg_maintenance_tools_row_later_face()['attention'], 'a waiting row asks for no attention');

	require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
	$actions = pg_panel_actions();
	pg_assert_true(isset($actions['maintenance_tools_row']), 'the action is listed');
	pg_assert_same('pg_panel_maintenance_tools_row', $actions['maintenance_tools_row']['handler'], 'its handler');
	pg_assert_false($actions['maintenance_tools_row']['write'], 'a read');

	$handler = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/security.php');
	$at = strpos($handler, 'function pg_panel_maintenance_tools_row(');
	pg_assert_true($at !== false, 'the handler exists');
	$body = substr($handler, $at, 1200);
	pg_assert_true(strpos($body, 'session_write_close()') < strpos($body, 'get_system_status_checks()'), 'the session is closed before the checks');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	pg_assert_contains("scope.querySelector('#pg_mscan_tools[data-pg-later]')", $js, 'the injected pane asks for its row');
	pg_assert_contains("action: 'maintenance_tools_row'", $js, 'through the action');
}
