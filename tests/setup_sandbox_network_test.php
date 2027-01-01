<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the steps of tools/setup_sandbox.sh that give the site a network
 * of its own and try whether it is closed: an entry a restart left without its
 * network is made again, and a site that reaches an outside server is stopped.
 * The lines are the script's own, run under its own shell options with made-up
 * commands.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The step whose first line says $title, after the lines $before:
// array(exit code, what was printed). Null where bash cannot open the file.
function setup_sandbox_network_test_run($title, $before)
{
	// On Windows "bash" may be the Linux subsystem, which cannot open the file.
	if (DIRECTORY_SEPARATOR === '\\') {
		return null;
	}

	$script = str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__) . '/tools/setup_sandbox.sh'));

	pg_assert_same(1, preg_match('/^set -\w.*$/m', $script, $options), 'the shell options');
	pg_assert_same(1, preg_match('/^if \[ -z "\$\{PINEGRAP_SANDBOX_OPEN:-\}" \]; then\n\tsay "' . $title . '".*?^fi$/ms', $script, $step), 'the step');

	$file = tempnam(sys_get_temp_dir(), 'pgnetwork');
	file_put_contents($file, $options[0] . "\nSUDO=\nNETWORK=\nPORT=8000\nROOT=/none\nsay() { :; }\nsocat() { :; }\n" . $before . "\n" . $step[0] . "\necho \"went on, network [\$NETWORK]\"\n");
	exec('bash ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	unlink($file);

	return array($code, implode("\n", $lines));
}

// Networks as $state says: none, live, dead (a name without its network), or
// refused (the machine makes none). What is made and removed is printed.
function setup_sandbox_network_test_ip($state)
{
	return 'STATE=' . $state . '
inside() { :; }
ip() {
	case "$1 $2" in
		"netns list") if [ "$STATE" = live ] || [ "$STATE" = dead ]; then echo "pinegrap-8000"; fi ;;
		"netns add") if [ "$STATE" != none ]; then return 1; fi; STATE=live; echo "added $3" >&3 ;;
		"netns delete") if [ "$STATE" = refused ]; then return 1; fi; STATE=none; echo "removed $3" >&3 ;;
		"netns exec") [ "$STATE" = live ] ;;
	esac
}
exec 3>&1';
}

function test_setup_sandbox_makes_a_dead_network_again()
{
	$gives_none = 'This machine gives no network of its own; only data/config.php closes the roads out.';

	foreach (array(
		'none' => array("added pinegrap-8000\nwent on, network [pinegrap-8000]", 'the first run makes it'),
		'live' => array('went on, network [pinegrap-8000]', 'a second run keeps it'),
		'dead' => array("removed pinegrap-8000\nadded pinegrap-8000\nwent on, network [pinegrap-8000]", 'a dead one is made again'),
		'refused' => array($gives_none . "\nwent on, network []", 'a machine that makes none goes on to the check'),
	) as $state => $expected) {
		$ran = setup_sandbox_network_test_run('Giving the site a network of its own', setup_sandbox_network_test_ip($state));

		if ($ran === null) {
			return;
		}

		pg_assert_same(array(0, $expected[0]), $ran, $expected[1]);
	}
}

function test_setup_sandbox_stops_a_site_that_is_not_closed()
{
	$before = "sleep 60 >/dev/null 2>&1 &\nSERVER_PID=\$!\ninside() { \"\$@\"; }\ntrap 'if kill -0 \$SERVER_PID 2>/dev/null; then echo \"server runs\"; kill \$SERVER_PID; else echo \"server stopped\"; fi' EXIT\n";

	$ran = setup_sandbox_network_test_run('Closing the roads out', $before . 'php() { if [ "$2" = --check ]; then echo "NOT CLOSED: a PHP stream reached an outside server"; return 1; fi; }');

	if ($ran === null) {
		return;
	}

	pg_assert_same(1, $ran[0], 'ends with an error');
	pg_assert_contains('NOT CLOSED', $ran[1]);
	pg_assert_contains('Its server was stopped', $ran[1]);
	pg_assert_contains('server stopped', $ran[1]);
	pg_assert_true(strpos($ran[1], 'went on') === false, 'nothing is said to be ready');

	$ran = setup_sandbox_network_test_run('Closing the roads out', $before . 'php() { :; }');
	pg_assert_same(array(0, "went on, network []\nserver runs"), $ran, 'a closed site goes on');
}
