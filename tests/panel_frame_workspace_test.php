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
// not the Workspace's does, and answers which files of includes/workspace/
// came with it and which of the functions exist; null when no PHP can be run.
function panel_frame_workspace_test_probe($functions, $constants)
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

// The frame of a page that is not the Workspace's includes the frame file and
// the access file, nothing else of the module, and finds every function it
// calls there.
function test_panel_frame_workspace_loads_one_small_file()
{
	$calls = panel_frame_workspace_test_calls();

	foreach (array('ws_ready', 'ws_rights', 'ws_notes_quick_markup', 'ws_person_status_menu_row', 'ws_inbox_unread_count', 'ws_side_screen', 'ws_side_markup', 'ws_notes_ready', 'ws_notes_menu_pinned', 'ws_mail_menu_pinned') as $name) {
		pg_assert_true(in_array($name, $calls, true), 'the frame calls ' . $name);
	}

	// The module's constants the frame file reads: each must be defined with
	// it alone, not only by the file a function came from.
	preg_match_all('/\\b(WS_[A-Z0-9_]+)\\b/', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php'), $constants);
	$constants = array_values(array_unique($constants[1]));
	pg_assert_true(in_array('WS_NOTE_MAX', $constants, true), 'the quick note reads WS_NOTE_MAX');

	$probe = panel_frame_workspace_test_probe($calls, $constants);

	if ($probe === null) {
		pg_assert_true(true, 'no PHP binary to run the probe');
		return;
	}

	pg_assert_false(isset($probe['error']), 'the frame file loads without an error: ' . (isset($probe['error']) ? $probe['error'] : ''));
	pg_assert_same(array('access.php', 'frame.php'), $probe['files'] ?? null, 'no other file of includes/workspace/');

	foreach ($calls as $name) {
		pg_assert_true(!empty($probe['found'][$name]), $name . ' is there with the frame file alone');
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
		pg_assert_contains($line, (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file), $file . ' loads the frame file');
	}

	$frame = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');
	preg_match_all('#includes/workspace/(\w+)\.php#', $frame, $loads);
	pg_assert_same(array('access'), array_values(array_unique($loads[1])), 'the frame file loads only the access file');
}
