<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the panel's frame (output_header(), the account menu and
 * output_menu()) loads one small file of the Workspace,
 * includes/workspace/frame.php, and not the whole module: a page that is not
 * the Workspace's includes no other file of includes/workspace/ than it and
 * the access file it asks, and every Workspace function the frame calls is
 * there once it is loaded. The load runs in a separate PHP process, since the
 * runner shares one process with tests that load the whole module, which
 * would hide a missing function.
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

// A function's source without its comments, so a function a comment names is
// not read as a call.
function panel_frame_workspace_test_code($name)
{
	$code = '';

	foreach (token_get_all('<?php ' . pg_test_function_source($name)) as $token) {
		if (is_array($token) && in_array($token[0], array(T_COMMENT, T_DOC_COMMENT), true)) {
			continue;
		}

		$code .= is_array($token) ? $token[1] : $token;
	}

	return $code;
}

// The Workspace functions the frame calls on a page that is not the
// Workspace's: every ws_ call of the three functions, but the list's data,
// which only a Workspace screen reads, after loading the module itself.
function panel_frame_workspace_test_calls()
{
	$calls = array();

	foreach (array('output_header', 'pg_account_menu', 'output_menu') as $name) {
		preg_match_all('/(?<![\w$>])(ws_[a-z0-9_]+)\s*\(/', panel_frame_workspace_test_code($name), $found);
		$calls = array_merge($calls, $found[1]);
	}

	return array_values(array_diff(array_unique($calls), array('ws_side_payload', 'ws_side_inline', 'ws_viewer')));
}

// Loads functions.php and then the frame file alone, as a panel page that is
// not the Workspace's does (with $also, those files of includes/workspace/
// after it), and answers which files of includes/workspace/ came with it and
// which of the functions exist; null when no PHP can be run.
function panel_frame_workspace_test_probe($functions, $constants, $also = array())
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgframe');

	if ($file === false) {
		return null;
	}

	$script = '<?php' . "\n"
		. 'error_reporting(E_ALL);' . "\n"
		. 'require_once(' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ');' . "\n"
		. '$before = get_included_files();' . "\n"
		. 'require_once(PG_FUNCTIONS_DIR . "/includes/workspace/frame.php");' . "\n"
		. 'foreach (' . var_export($also, true) . ' as $also) { require_once(PG_FUNCTIONS_DIR . "/includes/workspace/" . $also); }' . "\n"
		. '$files = array();' . "\n"
		. 'foreach (array_diff(get_included_files(), $before) as $path) { $path = str_replace("\\\\", "/", $path); if (strpos($path, "/includes/workspace/") !== false) { $files[] = basename($path); } }' . "\n"
		. 'sort($files);' . "\n"
		. '$found = array();' . "\n"
		. 'foreach (' . var_export($functions, true) . ' as $name) { $found[$name] = function_exists($name); }' . "\n"
		. '$defined = array();' . "\n"
		. 'foreach (' . var_export($constants, true) . ' as $name) { $defined[$name] = defined($name); }' . "\n"
		. 'echo json_encode(array("files" => $files, "found" => $found, "defined" => $defined));' . "\n";

	file_put_contents($file, $script);

	$out = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// The frame of a page that is not the Workspace's includes the frame file,
// the access file and the menu count's file (notice_places.php), nothing
// else of the module, and finds every function it calls there.
function test_panel_frame_workspace_loads_one_small_file()
{
	$calls = panel_frame_workspace_test_calls();

	foreach (array('ws_ready', 'ws_rights', 'ws_notes_quick_markup', 'ws_person_status_menu_row', 'ws_notice_count', 'ws_side_screen', 'ws_side_markup', 'ws_notes_ready', 'ws_notes_menu_pinned', 'ws_mail_menu_pinned') as $name) {
		pg_assert_true(in_array($name, $calls, true), 'the frame calls ' . $name);
	}

	// The module's constants the frame file reads: each must be defined with
	// it alone, not only by the file a function came from.
	preg_match_all('/\\b(WS_[A-Z0-9_]+)\\b/', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php'), $constants);
	$constants = array_values(array_unique($constants[1]));
	pg_assert_true(in_array('WS_NOTE_MAX', $constants, true), 'the quick note reads WS_NOTE_MAX');

	$probe = panel_frame_workspace_test_probe($calls, $constants, array('notice_places.php'));

	if ($probe === null) {
		pg_assert_true(true, 'no PHP binary to run the probe');
		return;
	}

	pg_assert_false(isset($probe['error']), 'the frame file loads without an error: ' . (isset($probe['error']) ? $probe['error'] : ''));
	pg_assert_same(array('access.php', 'frame.php', 'notice_places.php'), $probe['files'] ?? null, 'no other file of includes/workspace/');

	foreach ($calls as $name) {
		pg_assert_true(!empty($probe['found'][$name]), $name . ' is there with the frame file and the count\'s file');
	}

	foreach ($constants as $name) {
		pg_assert_true(!empty($probe['defined'][$name]), $name . ' is defined with the frame file alone');
	}
}

// The header and the menu load the frame file; the whole module only where
// the list's data is drawn, on a Workspace screen, which has loaded it.
function test_panel_frame_workspace_requires_the_frame_file()
{
	$frame = "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');";
	$module = "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');";

	$header = panel_frame_workspace_test_code('output_header');
	pg_assert_contains($frame, $header, 'the header loads the frame file');
	pg_assert_false(strpos($header, 'bootstrap.php') !== false, 'the header does not load the module');

	$menu = panel_frame_workspace_test_code('output_menu');
	pg_assert_contains($frame, $menu, 'the menu loads the frame file');
	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notice_places.php');", $menu, 'and the file of its Workspace count');
	pg_assert_same(1, substr_count($menu, $module), 'the module once in the menu');
	pg_assert_contains("if (\$ws_side_screen !== '') {\n                " . $module, $menu, 'and only for the list\'s data on a Workspace screen');

	pg_assert_false(strpos(panel_frame_workspace_test_code('pg_account_menu'), 'includes/workspace/') !== false, 'the account menu loads nothing itself');
}

// A caller that loads the module, or one file a moved function came from,
// still finds the function.
function test_panel_frame_workspace_every_old_home_loads_it()
{
	$line = "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');";

	foreach (array('bootstrap.php', 'notify.php', 'nav.php', 'notes.php', 'people.php', 'person_status_screen.php', 'mail_menu.php') as $file) {
		pg_assert_contains($line, (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file), $file . ' loads the frame file');
	}

	$frame = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');
	preg_match_all('#includes/workspace/(\w+)\.php#', $frame, $loads);
	pg_assert_same(array('access'), array_values(array_unique($loads[1])), 'the frame file loads only the access file');
}

// A file's code without its comments: the whole file, or one function of it
// (from its name to its closing brace), read from the file so the function
// need not be loaded.
function panel_frame_workspace_test_file_code($file, $function = '')
{
	$code = '';

	foreach (token_get_all((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file)) as $token) {
		if (is_array($token) && in_array($token[0], array(T_COMMENT, T_DOC_COMMENT), true)) {
			continue;
		}

		$code .= is_array($token) ? $token[1] : $token;
	}

	if ($function === '') {
		return $code;
	}

	$start = strpos($code, 'function ' . $function . '(');

	if ($start === false) {
		return '';
	}

	$open = strpos($code, '{', $start);
	$depth = 0;

	for ($i = $open, $n = strlen($code); $i < $n; $i++) {
		if ($code[$i] === '{') {
			$depth++;
		} elseif (($code[$i] === '}') && (--$depth === 0)) {
			return substr($code, $start, $i - $start + 1);
		}
	}

	return substr($code, $start);
}

// Every function the module defines: name => true.
function panel_frame_workspace_test_module_functions()
{
	static $names = null;

	if ($names === null) {
		$names = array();

		foreach ((array) glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php') as $file) {
			preg_match_all('/^\s*function\s+(ws_[a-z0-9_]+)\s*\(/m', (string) pg_test_read_source($file), $found);
			$names += array_fill_keys($found[1], true);
		}
	}

	return $names;
}

// The ws_ functions a piece of code calls or names as a callback string, in
// the order they first appear, each with its offset.
function panel_frame_workspace_test_ws_names($code)
{
	preg_match_all('/(?<![\w$>:])(ws_[a-z0-9_]+)\s*\(|[\'"](ws_[a-z0-9_]+)[\'"]/', $code, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
	$names = array();

	foreach ($found as $match) {
		$quoted = isset($match[2]) && ($match[2][1] >= 0);
		$name = $quoted ? $match[2][0] : $match[1][0];

		// A name is a call or a callback only when it names a function of
		// the module: 'ws_notes' and "INSERT INTO ws_mail_reads (" are tables.
		if (!isset(panel_frame_workspace_test_module_functions()[$name])) {
			continue;
		}

		if (!isset($names[$name])) {
			$names[$name] = $quoted ? $match[2][1] : $match[1][1];
		}
	}

	return $names;
}

// What the frame file, its access file and the three gates ask for, and the
// three callers that load the module after a gate: name => code.
function panel_frame_workspace_test_gates()
{
	return array(
		'pg_settings_workspace_settings_allowed' => panel_frame_workspace_test_file_code('includes/settings/registry.php', 'pg_settings_workspace_settings_allowed'),
		'pg_settings_mail_settings_allowed'      => panel_frame_workspace_test_file_code('includes/settings/registry.php', 'pg_settings_mail_settings_allowed'),
		'pg_messages_mail_visible'               => panel_frame_workspace_test_file_code('includes/fn/messages_area.php', 'pg_messages_mail_visible'),
		'pg_messages_mail_unread'                => panel_frame_workspace_test_file_code('includes/fn/messages_area.php', 'pg_messages_mail_unread'),
		'the Incoming e-mail card\'s gate'       => panel_frame_workspace_test_mail_gate(),
	);
}

// The mail case of the dashboard's card gate, up to the next case or the end.
function panel_frame_workspace_test_mail_gate()
{
	$gate = panel_frame_workspace_test_file_code('includes/dashboard/v2/cards.php', 'pg_dashboard_v2_gate');
	$case = strpos($gate, "case 'mail':");

	return ($case === false) ? '' : substr($gate, $case);
}

function panel_frame_workspace_test_callers()
{
	return array(
		'the Incoming e-mail card' => panel_frame_workspace_test_file_code('includes/dashboard/v2/cards/mail.php', 'pg_dashboard_v2_card_mail'),
		'Site Settings › E-mail'   => panel_frame_workspace_test_file_code('includes/settings/email.php'),
	);
}

// Which of these names exist, and which constants are defined, with
// functions.php and the frame file alone; run once.
function panel_frame_workspace_test_probe_all()
{
	static $probe = false;

	if ($probe !== false) {
		return $probe;
	}

	$names = array();
	$constants = array();

	foreach (array('includes/workspace/frame.php', 'includes/workspace/access.php') as $file) {
		$code = panel_frame_workspace_test_file_code($file);
		$names = array_merge($names, array_keys(panel_frame_workspace_test_ws_names($code)));
		preg_match_all('/\b(WS_[A-Z0-9_]+)\b/', $code, $found);
		$constants = array_merge($constants, $found[1]);
	}

	foreach (array_merge(panel_frame_workspace_test_gates(), panel_frame_workspace_test_callers()) as $code) {
		$names = array_merge($names, array_keys(panel_frame_workspace_test_ws_names($code)));
	}

	$probe = panel_frame_workspace_test_probe(array_values(array_unique($names)), array_values(array_unique($constants)));

	return $probe;
}

// Every ws_ function the frame file and its access file call or name, and
// every WS_ constant they read, is there with the frame file alone: a guard
// on a function left in the module would answer no.
function test_panel_frame_workspace_what_the_frame_calls_is_there()
{
	$probe = panel_frame_workspace_test_probe_all();

	if ($probe === null) {
		pg_assert_true(true, 'no PHP binary to run the probe');
		return;
	}

	pg_assert_false(isset($probe['error']), 'the frame file loads without an error: ' . (isset($probe['error']) ? $probe['error'] : ''));

	foreach (array('includes/workspace/frame.php', 'includes/workspace/access.php') as $file) {
		foreach (array_keys(panel_frame_workspace_test_ws_names(panel_frame_workspace_test_file_code($file))) as $name) {
			// access.php loads this one's file where it asks it.
			if ($name === 'ws_model_test_passed') {
				pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test.php');", pg_test_function_source('ws_talk_model_rows'), 'the test\'s file is loaded where it is asked');
				continue;
			}

			// So does this one's, for the reader of an answer alone.
			if ($name === 'ws_answer_tells_of') {
				pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_readers.php');", pg_test_function_source('ws_can_see_task'), 'the answer\'s file is loaded where it is asked');
				continue;
			}

			pg_assert_true(!empty($probe['found'][$name]), basename($file) . ' asks for ' . $name . ', there with the frame file alone');
		}
	}

	foreach ((array) ($probe['defined'] ?? array()) as $name => $defined) {
		pg_assert_true($defined, $name . ' is defined with the frame file alone');
	}
}

// The Settings button's two gates, the Communication row's mail check and
// unread count, and the Incoming e-mail card's gate load the frame file, not
// the module, and find what they call there.
function test_panel_frame_workspace_gates_load_the_frame_file()
{
	$frame = "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');";
	$probe = panel_frame_workspace_test_probe_all();

	foreach (panel_frame_workspace_test_gates() as $name => $code) {
		pg_assert_true($code !== '', $name . ' is found');
		pg_assert_contains($frame, $code, $name . ' loads the frame file');
		pg_assert_false(strpos($code, 'bootstrap.php') !== false, $name . ' does not load the module');

		if (is_array($probe) && !isset($probe['error'])) {
			foreach (array_keys(panel_frame_workspace_test_ws_names($code)) as $call) {
				pg_assert_true(!empty($probe['found'][$call]), $name . ' calls ' . $call . ', there with the frame file alone');
			}
		}
	}
}

// A caller that got the module from a gate loads it itself before the first
// function the frame file does not hold.
function test_panel_frame_workspace_callers_load_the_module()
{
	$module = "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');";
	$probe = panel_frame_workspace_test_probe_all();

	if (!is_array($probe) || isset($probe['error'])) {
		pg_assert_true(true, 'no probe to tell the frame file\'s functions');
		return;
	}

	foreach (panel_frame_workspace_test_callers() as $name => $code) {
		pg_assert_true($code !== '', $name . ' is found');

		$first = null;

		foreach (panel_frame_workspace_test_ws_names($code) as $call => $offset) {
			if (empty($probe['found'][$call])) {
				$first = array($call, $offset);
				break;
			}
		}

		pg_assert_true($first !== null, $name . ' calls a function of the module');

		if ($first === null) {
			continue;
		}

		$at = strpos($code, $module);
		pg_assert_true(($at !== false) && ($at < $first[1]), $name . ' loads the module before ' . $first[0]);
	}
}

// A caller that loads one file a moved function came from still finds it.
function test_panel_frame_workspace_mail_homes_load_it()
{
	$line = "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');";

	foreach (array('mail_list.php', 'mail_route.php', 'mail_settings.php', 'refs.php', 'threads.php', 'mail_reads.php', 'mail_remind.php', 'mail_drafts.php', 'mail_status.php', 'mail_send.php', 'commands.php') as $file) {
		pg_assert_contains($line, (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file), $file . ' loads the frame file');
	}
}
