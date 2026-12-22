<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the runner of the showcase seed (tools/showcase/seed.php): it
 * goes through every section when it is started with relative paths, and a
 * section that fails ends the run with a message and a non-zero exit code.
 * The runner is copied beside stand-in sections and a stand-in init.php, so
 * no database is needed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * Runs a copy of the runner in a folder of its own.
 *
 * @param string $script   the script as the command line names it; {root} is the folder
 * @param string $pinegrap the value of --pinegrap, the same way; '' leaves it out
 * @param array  $bodies   section => PHP body in place of "return true;"
 * @param string $state    body of sc_state_set() in place of the working one
 * @return array array('code' => int, 'out' => string, 'err' => string)
 */
function _showcase_seed_run($script, $pinegrap, array $bodies = array(), $state = '')
{
	$root = sys_get_temp_dir() . '/pg_showcase_seed_' . getmypid() . '_' . mt_rand();
	$tools = $root . '/tools/showcase';
	$site = $root . '/pinegrap';

	mkdir($tools, 0700, true);
	mkdir($site . '/includes/workspace', 0700, true);
	mkdir($site . '/data', 0700, true);
	$root = realpath($root);
	copy(dirname(__DIR__) . '/tools/showcase/seed.php', $tools . '/seed.php');

	file_put_contents($site . '/init.php', '<?php define("PG_FUNCTIONS_DIR", __DIR__); define("DB_DATABASE", "none");'
		. ' function db_value($sql) { return "localhost"; }');
	file_put_contents($site . '/includes/workspace/bootstrap.php', '<?php');

	if ($state === '') {
		$state = '$all = is_file("data/state.json") ? json_decode(file_get_contents("data/state.json"), true) : array();'
			. ' $all[$key] = $value; file_put_contents("data/state.json", json_encode($all));';
	}

	$helpers = '<?php function sc_say($text) { print $text . "\n"; }'
		. ' function sc_state_get($key) { $all = is_file("data/state.json") ? json_decode(file_get_contents("data/state.json"), true) : array();'
		. ' return isset($all[$key]) ? $all[$key] : null; }'
		. ' function sc_state_set($key, $value) { ' . $state . ' }';

	foreach (array('settings', 'team', 'catalogue', 'orders', 'visitors', 'site', 'workspace', 'worktools', 'erp', 'fresh') as $name) {
		$helpers .= ' function sc_section_' . $name . '() { ' . (isset($bodies[$name]) ? $bodies[$name] : 'return true;') . ' }';
	}

	file_put_contents($tools . '/helpers.php', $helpers);

	foreach (array('data', 'shop', 'traffic', 'workspace', 'worktools', 'erp') as $file) {
		file_put_contents($tools . '/' . $file . '.php', '<?php');
	}

	$command = escapeshellarg(PHP_BINARY) . ' -d display_errors=0 -d log_errors=0 ' . escapeshellarg(str_replace('{root}', $root, $script));

	if ($pinegrap !== '') {
		$command .= ' ' . escapeshellarg('--pinegrap=' . str_replace('{root}', $root, $pinegrap));
	}

	exec('cd ' . escapeshellarg($root) . ' && ' . $command . ' > out.txt 2> err.txt', $lines, $code);

	$result = array('code' => $code, 'out' => (string) file_get_contents($root . '/out.txt'), 'err' => (string) file_get_contents($root . '/err.txt'));

	foreach (array_merge(glob($tools . '/*'), glob($site . '/data/*'), array($site . '/includes/workspace/bootstrap.php', $site . '/init.php', $root . '/out.txt', $root . '/err.txt')) as $file) {
		unlink($file);
	}

	foreach (array($tools, $root . '/tools', $site . '/data', $site . '/includes/workspace', $site . '/includes', $site, $root) as $folder) {
		rmdir($folder);
	}

	return $result;
}

function test_showcase_seed_runs_to_the_end_from_any_path()
{
	$starts = array(
		array('tools/showcase/seed.php', ''),
		array('tools/showcase/seed.php', 'pinegrap'),
		array('./tools/showcase/seed.php', './pinegrap/'),
		array('tools/showcase/seed.php', '{root}/pinegrap'),
		array('{root}/tools/showcase/seed.php', 'pinegrap'),
		array('{root}/tools/showcase/seed.php', '{root}/pinegrap'),
	);

	foreach ($starts as $start) {
		$run = _showcase_seed_run($start[0], $start[1]);
		$label = implode(' ', $start) . "\n" . $run['out'] . $run['err'];

		pg_assert_same(0, $run['code'], $label);
		pg_assert_same('', $run['err'], $label);
		pg_assert_same(1, substr_count($run['out'], '[settings] Panel language'), $label);
		pg_assert_same(1, substr_count($run['out'], '[fresh] The last hours'), $label);
		pg_assert_same(1, substr_count($run['out'], 'Done.'), $label);
	}
}

// Whatever way a section ends early, the run says which one it was, exits
// non-zero and starts no later section.
function test_showcase_seed_failed_section_ends_the_run_loudly()
{
	$ends = array(
		'answers false' => 'return false;',
		'exits with 0'  => 'exit;',
		'exits with 1'  => 'exit(1);',
		'fatal error'   => 'sc_no_such_function();',
	);

	foreach ($ends as $label => $body) {
		foreach (array('settings', 'team') as $section) {
			$run = _showcase_seed_run('tools/showcase/seed.php', 'pinegrap', array($section => $body));
			$text = $section . ' ' . $label . "\n" . $run['out'] . $run['err'];

			pg_assert_true($run['code'] !== 0, $text);
			pg_assert_true(strpos($run['err'], '[' . $section . '] stopped') !== false, $text);
			pg_assert_true(strpos($run['out'], '[catalogue]') === false, $text);
			pg_assert_true(strpos($run['out'], 'Done.') === false, $text);
		}
	}

	$run = _showcase_seed_run('tools/showcase/seed.php', 'pinegrap', array('team' => 'sc_no_such_function();'));
	pg_assert_true(strpos($run['err'], 'sc_no_such_function') !== false, $run['err']);
}

// Without its mark the settings section would run, and start the runner
// again, for ever.
function test_showcase_seed_unwritable_state_stops_the_run()
{
	$run = _showcase_seed_run('tools/showcase/seed.php', 'pinegrap', array(), 'if (getenv("SC_TEST_AGAIN")) { exit(9); } putenv("SC_TEST_AGAIN=1");');

	pg_assert_same(1, $run['code'], $run['out'] . $run['err']);
	pg_assert_true(strpos($run['err'], '[settings] stopped') !== false, $run['err']);
	pg_assert_same(1, substr_count($run['out'], '[settings] Panel language'), $run['out']);
}
