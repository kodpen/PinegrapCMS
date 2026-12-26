<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the window an application of Application Access opens in
 * (includes/api/app_drawer_view.php, includes/api/app_window.php,
 * assets/js/api_app_window.js): its head, tabs and foot, every way that
 * opens it and every link another screen has to the list, that a Save
 * without a change writes nothing and leaves no line in the Site Log, which
 * post drops which tab's change, and that a one-time value reaches no
 * address, storage or history.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!function_exists('lang')) {
	function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
}

if (!function_exists('h')) {
	function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_app_reach.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_window.php');

function api_app_window_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_api_app_window_markup()
{
	$view = api_app_window_test_source('includes/api/app_drawer_view.php');

	pg_assert_contains('<dialog class="dialog md-down:dialog-fullscreen" id="api_window" aria-labelledby="d_title"', $view, 'a dialog named by the application, a full sheet on a phone');
	pg_assert_contains('--bs-dialog-width:980px', $view, '980 px wide');
	pg_assert_contains('id="d_tile"', $view, 'the kind\'s tile');
	pg_assert_contains('id="d_sub"', $view, 'the kind\'s line');
	pg_assert_contains('id="d_state"', $view, 'the state pill');
	pg_assert_contains('data-bs-dismiss="dialog" aria-label="', $view, 'the close button has a name');
	pg_assert_true(strpos($view, 'drawer-') === false || !preg_match('/class="[^"]*\bdrawer-(end|header|body|footer|title)/', $view), 'no part of a drawer is left');

	$tabs = substr($view, strpos($view, 'role="tablist"'), 4200);
	$order = array('data-bs-target="#d_general"', 'data-bs-target="#d_perms"', 'data-bs-target="#d_hooks"', 'data-bs-target="#d_connect"', "\$parts['agent_tab']", 'data-bs-target="#d_devices"', 'data-bs-target="#d_log"');
	$last = 0;

	foreach ($order as $part) {
		$at = strpos($tabs, $part);
		pg_assert_true(($at !== false) && ($at > $last), $part . ' stands in the order of the tabs');
		$last = (int) $at;
	}

	pg_assert_same(6, substr_count($tabs, 'role="tab"'), 'six tabs beside the AI agent\'s');
	pg_assert_same(6, substr_count($tabs, 'class="pg-seg-item'), 'each an item of the segmented row');
	pg_assert_contains("aria-selected=\"true\">' . lang('General') . ", $view, 'the first tab reads General');

	// The tab holds technical events, not calendar ones: a language with two
	// words for them has its own wording, any other keeps the common one.
	$events = "(lang(array('string' => 'Events (technical)', 'if_known' => true)) ?? lang('Events'))";
	pg_assert_contains("aria-controls=\"d_hooks\" aria-selected=\"false\">' . " . $events . " . api_app_tab_mark('d_hooks')", $view, 'the Events tab has the technical word');

	$look = api_app_window_test_source('includes/fn/look_examples.php');
	pg_assert_same(2, substr_count($look, '$tab(' . $events . ', false)'), 'the form drawer and the form window on Design examples too');
}

function test_api_app_window_foot()
{
	$view = api_app_window_test_source('includes/api/app_drawer_view.php');
	$foot = substr($view, strpos($view, '<div class="dialog-footer'));
	$foot = substr($foot, 0, strpos($foot, '</div>'));

	pg_assert_contains('id="d_foot_count"', $foot, 'how many permissions, on the left');
	pg_assert_true(strpos($foot, 'id="d_cancel"') < strpos($foot, 'id="d_save"'), 'Cancel, then Save');
	pg_assert_same(1, substr_count($foot, 'pg-button-fill'), 'one filled button');
	pg_assert_contains('id="d_close" hidden', $foot, 'Close stands alone where there is nothing to save');
	pg_assert_same(0, substr_count($foot, '<a '), 'no link leads out of the foot');
}

// Every call of openApp(), by where it stands: a new door is added here with
// the tab it opens on.
function test_api_app_window_doors()
{
	$screen = api_app_window_test_source('api_settings.php');

	pg_assert_same(4, preg_match_all('/\bopenApp\(/', $screen), 'the function and its three calls');
	pg_assert_contains('openApp(row.dataset.app);', $screen, 'a row of the list, on General');
	pg_assert_contains('.then(function () { root.pgApiOpenApp(card.existing); });', api_app_window_test_source('assets/js/api_app_new.js'), 'New application\'s card of an app the site already has');
	pg_assert_contains('openApp(DRAWER_TYPED.app_id, {tab: DRAWER_TYPED.tab', $screen, 'a refused Save, on the tab of the fault');
	pg_assert_contains('openApp(HOOKS_BACK.app_id, HOOKS_BACK);', $screen, 'the Events tab after a subscription');
	pg_assert_contains('window.pgApiOpenApp = openApp;', $screen, 'the AI agent tab after its save, and New application');

	$agent = api_app_window_test_source('includes/api/app_agent_view.php');
	pg_assert_contains('window.pgApiOpenApp(BACK, {tab: "#d_agent"', $agent);

	pg_assert_contains('pgUI.dialog.show(appWindow)', $screen);
	pg_assert_true(strpos($screen, 'api_drawer"') === false && strpos($screen, '#api_drawer') === false, 'nothing opens the drawer any more');
}

// The other screens lead to the list, never to one application: an address
// that names an application is a new door and has to open the window.
function test_api_app_window_links_from_other_screens()
{
	$root = realpath(PG_FUNCTIONS_DIR);
	$seen = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		$path = str_replace('\\', '/', substr((string) $file, strlen($root) + 1));

		if (!preg_match('/\.(php|js)$/', $path) || preg_match('#(\.min\.js$|^(data|files|vendor|cache)/|^includes/local/|/vendor/|^includes/legacy)#', $path)) {
			continue;
		}

		if (preg_match_all('/api_settings\.php([?#][^\'"\s<>)\\\\]*)/', (string) file_get_contents((string) $file), $found)) {
			foreach ($found[1] as $tail) { $seen[$path . ' ' . $tail] = true; }
		}
	}

	$seen = array_keys($seen);
	sort($seen);

	pg_assert_same(array('includes/fn/ops_alerts.php #events', 'includes/fn/settings_home_lines.php #api_cors', 'includes/fn/system_status.php #events'), $seen,
		'the links with something after the file name');
}

function api_app_window_test_groups()
{
	return array(
		'orders'   => array('read' => 'orders:read', 'write' => 'orders:write'),
		'contacts' => array('read' => 'contacts:read', 'write' => 'contacts:write'),
		'send'     => array('read' => '', 'write' => 'mail:send')
	);
}

function test_api_app_save_without_a_change()
{
	$row = array(
		'name' => 'Lagerbestand', 'description' => "Hält den Bestand\r\n", 'status' => 'disabled',
		'scopes' => '["orders:read","orders:write","gone:read"]',
		'ip_allowlist' => "10.0.0.0/8,  192.168.1.4\n", 'expires_at' => (string) strtotime('2027-03-31 09:15:00'),
		'rate_limit_per_min' => '60'
	);
	$posted = array(
		'name' => 'Lagerbestand', 'description' => 'Hält den Bestand', 'status' => 'disabled',
		'scopes' => array('orders:write'), 'ip_allowlist' => '10.0.0.0/8,192.168.1.4',
		'expires' => strtotime('2027-03-31 23:59:59'), 'rate' => 60
	);
	$groups = api_app_window_test_groups();

	pg_assert_same(array(), api_app_save_changes($row, $posted, $groups), 'what the window shows is what is stored');
	pg_assert_same(array(), api_app_save_changes($row, array_merge($posted, array('rate' => null)), $groups), 'no rate given keeps the stored one');

	$changes = array(
		'name'               => array('name' => 'Lager'),
		'description'        => array('description' => ''),
		'status'             => array('status' => 'active'),
		'ip_allowlist'       => array('ip_allowlist' => '10.0.0.0/8'),
		'expires_at'         => array('expires' => 0),
		'rate_limit_per_min' => array('rate' => 61),
		'scopes'             => array('scopes' => array('orders:read'))
	);

	foreach ($changes as $field => $over) {
		pg_assert_same(array($field), api_app_save_changes($row, array_merge($posted, $over), $groups), $field . ' alone changed');
	}

	pg_assert_same(array('scopes'), api_app_save_changes(array_merge($row, array('scopes' => '')), $posted, $groups), 'nothing stored, one given');
	pg_assert_same(array('expires_at'), api_app_save_changes(array_merge($row, array('expires_at' => '0')), $posted, $groups), 'a first end date');
}

// The update, the audit record and the Site Log line all stand behind the
// one comparison.
function test_api_app_save_writes_behind_the_comparison()
{
	$screen = api_app_window_test_source('api_settings.php');
	$branch = substr($screen, strpos($screen, "\$action === 'update' && \$app_id > 0"));
	$branch = substr($branch, 0, strpos($branch, "\$action === 'agent_setup'"));

	$ask = strpos($branch, 'if (!$changes) {');
	pg_assert_true($ask !== false, 'an unchanged Save is told apart');

	foreach (array('UPDATE api_apps SET', 'api_app_mail_send_write(', "pg_audit_record('update'", 'log_activity(') as $write) {
		pg_assert_same(1, substr_count($branch, $write), $write . ' once');
		pg_assert_true(strpos($branch, $write) > $ask, $write . ' only after a change');
	}
}

function api_app_window_test_js($code)
{
	$file = realpath(PG_FUNCTIONS_DIR . '/assets/js/api_app_window.js');

	if (($file === false) || !trim((string) shell_exec('command -v node 2>/dev/null'))) { return null; }

	return json_decode((string) shell_exec('node -e ' . escapeshellarg('var r=require(' . json_encode($file) . ');console.log(JSON.stringify(' . $code . '))')), true);
}

function test_api_app_window_rules()
{
	$changed = api_app_window_test_js('[r.changedTabs({d_general:"name=a",d_perms:"x"},{d_general:"name=b",d_perms:"x"}),r.changedTabs({d_general:"name=a"},{d_general:"name=a"})]');

	if ($changed === null) { return; }

	pg_assert_same(array(array('d_general'), array()), $changed, 'a tab counts as changed while it differs from what was stored');

	pg_assert_same(array(
		array(), array('d_hooks'), array('d_general'), array(), array('d_perms'), array('d_general', 'd_agent'), array(), array()
	), api_app_window_test_js('[r.dropped("update",["d_general","d_perms"]),r.dropped("update",["d_general","d_hooks"]),r.dropped("agent_setup",["d_general","d_agent"]),'
		. 'r.dropped("webhook_create",["d_hooks"]),r.dropped("rotate",["d_perms"]),r.dropped("device_revoke",["d_general","d_agent"]),r.dropped("delete",["d_general"]),r.dropped("rotate",[])]'),
		'what each post would drop');

	pg_assert_same(array(false, false, true, true, true), api_app_window_test_js('[r.closesAlone("d_general",false),r.closesAlone("d_hooks",false),r.closesAlone("d_connect",false),r.closesAlone("d_agent",false),r.closesAlone("d_general",true)]'),
		'Close alone where Save has nothing to save');
}

function test_api_app_window_keeps_nothing()
{
	$script = api_app_window_test_source('assets/js/api_app_window.js') . api_app_window_test_source('assets/js/api_app_new.js') . api_app_window_test_source('api_settings.php')
		. api_app_window_test_source('includes/api/app_agent_view.php');

	foreach (array('localStorage', 'sessionStorage', 'pushState', 'replaceState', 'location.hash =') as $store) {
		pg_assert_same(0, substr_count($script, $store), 'a one-time value cannot reach ' . $store);
	}
}
