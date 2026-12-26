<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The installer on a site whose database cannot be reached: it says what
 * happened and what to do, says nowhere that data/config.php (which holds
 * the encryption key) is to be emptied to go on, prints no connection
 * detail, answers 503 on the web and fails on the command line
 * (includes/fn/install_database_fault.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_first_day.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_database_fault.php');
require_once(PG_FUNCTIONS_DIR . '/includes/install/frame.php');
require_once(PG_FUNCTIONS_DIR . '/includes/install/states.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function install_database_fault_test_kinds()
{
	return array('server', 'busy', 'login', 'database', 'access', 'other');
}

/**
 * The installer started from the command line with a database that nothing
 * listens for: port 1 of this machine.
 *
 * @param string $command install or automated_upgrade
 * @return array|null exit status and output; null when PHP cannot be started
 */
function install_database_fault_test_run($command)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || !function_exists('mysqli_connect')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgfault');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "<?php define('DB_HOST', '127.0.0.1:1'); define('DB_USERNAME', 'fault_user'); define('DB_PASSWORD', 'fault_password'); define('DB_DATABASE', 'fault_database');");

	$lines = array();
	$status = 0;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d auto_prepend_file=' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR . '/install/index.php') . ' ' . $command, $lines, $status);
	@unlink($file);

	return array($status, trim(implode("\n", $lines)));
}

function test_install_database_fault_command_line_fails_with_its_own_line()
{
	foreach (array('automated_upgrade', 'install') as $command) {
		$run = install_database_fault_test_run($command);

		if ($run === null) {
			return;
		}

		pg_assert_same(1, $run[0], $command . ' ends with a failing exit status');
		pg_assert_same('error: ' . pg_install_database_fault_line('server'), $run[1], $command . ' prints one line and nothing else');
	}
}

function test_install_database_fault_kind_of_the_connections_error()
{
	$kinds = array(2002 => 'server', 2003 => 'server', 1040 => 'busy', 1203 => 'busy', 1045 => 'login', 1049 => 'database', 1044 => 'access', 2054 => 'other', 0 => 'other');

	foreach ($kinds as $errno => $kind) {
		pg_assert_same($kind, pg_install_database_fault_kind($errno), 'error ' . $errno);
	}
}

function test_install_database_fault_page_says_what_happened_before_the_file()
{
	$seen = array();

	foreach (install_database_fault_test_kinds() as $kind) {
		$words = pg_install_database_fault_words($kind);
		$page = pg_install_ui_database_fault($words, 'index.php?local=tr');

		$happened = strpos($page, h($words['happened']));
		$todo = strpos($page, h($words['todo']));
		$keep = strpos($page, h($words['keep']));

		pg_assert_true(($happened !== false) && ($happened < $todo) && ($todo < $keep), $kind . ': what happened, what to do, then the file');
		pg_assert_contains('Do not empty data/config.php', $page, $kind . ': the file stays');
		pg_assert_contains('a copy of it is kept', $page, $kind . ': emptied only after a copy');
		pg_assert_contains('id="pg_install_database_fault"', $page, 'one state of the installer\'s frame');
		pg_assert_same(1, substr_count($page, 'pg-button pg-button-fill'), 'one primary button');
		pg_assert_contains('href="index.php?local=tr"', $page, 'the language asked for stays');

		$seen[] = $words['happened'];
	}

	pg_assert_same(count($seen), count(array_unique($seen)), 'each fault has its own sentence');
}

// "Try again later" is said only where waiting can help.
function test_install_database_fault_wrong_details_are_not_waited_for()
{
	foreach (array('login', 'database', 'access') as $kind) {
		$words = pg_install_database_fault_words($kind);

		pg_assert_false(strpos($words['todo'], 'in a few minutes') !== false, $kind);
		pg_assert_false(strpos(pg_install_database_fault_line($kind), 'in a few minutes') !== false, $kind . ', the line');
		pg_assert_contains('Check the connection details in the data/config.php file', $words['todo'], $kind);
	}

	pg_assert_contains('in a few minutes', pg_install_database_fault_line('server'));
}

function test_install_database_fault_answer_in_the_form_the_request_reads()
{
	$upgrade = array('automated_upgrade' => 'true');
	$frame = array('submit' => 'Install', 'progress_id' => '0123456789abcdef');

	pg_assert_same('text', pg_install_database_fault_answer('cli', $upgrade, array()), 'the command line');
	pg_assert_same('cron', pg_install_database_fault_answer('fpm-fcgi', $upgrade + array('secret' => 'x'), array()), 'a cron with its key');
	pg_assert_same('page', pg_install_database_fault_answer('fpm-fcgi', $upgrade, array()), 'an administrator sent by the updater');
	pg_assert_same('page', pg_install_database_fault_answer('fpm-fcgi', array(), array()), 'a visit');
	pg_assert_same('page', pg_install_database_fault_answer('fpm-fcgi', array(), array('install_unlock' => '1')), 'the lock\'s form');
	pg_assert_same('frame', pg_install_database_fault_answer('fpm-fcgi', $frame, $frame), 'the installation\'s form in the hidden frame');
	pg_assert_same('page', pg_install_database_fault_answer('fpm-fcgi', array(), array('submit' => array('x'), 'progress_id' => array('x'))), 'an array');

	foreach (array('test_database', 'upgrade_step', 'backup_database') as $action) {
		pg_assert_same('json', pg_install_database_fault_answer('fpm-fcgi', array(), array('install_action' => $action)), $action);
	}

	pg_assert_same('json', pg_install_database_fault_answer('fpm-fcgi', array(), array('install_action' => 'update_rollback', 'update_rollback_call' => '1')), 'a roll-back\'s call');
}

function test_install_database_fault_the_installer_answers_503()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_false(strpos($source, 'please remove all content from the config.php file') !== false, 'the old advice is gone');
	pg_assert_same(1, preg_match('/mysqli_connect\(DB_HOST, DB_USERNAME, DB_PASSWORD, DB_DATABASE\)\)\)\) \{\n\n\toutput_install_database_fault\(mysqli_connect_errno\(\)\);/', $source), 'the first connection that fails ends there');

	$start = (int) strpos($source, 'function output_install_database_fault(');
	$function = substr($source, $start, (int) strpos($source, "\n}\n", $start) - $start);

	pg_assert_contains('set_response_code(503);', $function);
	pg_assert_contains("header('Retry-After: 30');", $function);
	pg_assert_false(preg_match('/mysqli_connect_error\(|DB_(?:HOST|USERNAME|PASSWORD|DATABASE)/', $function) === 1, 'no connection detail, nor the server\'s own message');
}

function test_install_database_fault_words_in_every_language()
{
	foreach (array('tr', 'de', 'es', 'fr') as $language) {
		$map = pg_lang_map($language);

		foreach (install_database_fault_test_kinds() as $kind) {
			foreach (pg_install_database_fault_words($kind) as $sentence) {
				pg_assert_true(isset($map[$sentence]) && ($map[$sentence] !== $sentence), $language . ': ' . $sentence);
			}
		}
	}
}
