<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the step of tools/setup_sandbox.sh that reads the installer's
 * CSRF token: a page without one, and a page that cannot be fetched, end the
 * script with the sentence that says so. The lines are the script's own, run
 * under its own shell options with a made-up curl.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The step with a curl that runs $curl: array(exit code, what was printed).
function setup_sandbox_token_test_run($curl)
{
	$script = str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__) . '/tools/setup_sandbox.sh'));

	pg_assert_same(1, preg_match('/^set -\w.*$/m', $script, $options), 'the shell options');
	pg_assert_same(1, preg_match('/^TOKEN=.*?^fi$/ms', $script, $step), 'the step');

	$file = tempnam(sys_get_temp_dir(), 'pgtoken');
	file_put_contents($file, $options[0] . "\nBASE_URL=http://sandbox.test\nCOOKIES=/dev/null\ncurl() { " . $curl . "; }\n" . $step[0] . "\necho \"token \$TOKEN\"\n");
	exec('bash ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	unlink($file);

	return array($code, implode("\n", $lines));
}

function setup_sandbox_token_test_skipped()
{
	// On Windows "bash" may be the Linux subsystem, which cannot open the file.
	return DIRECTORY_SEPARATOR === '\\';
}

function test_setup_sandbox_reads_the_token()
{
	if (setup_sandbox_token_test_skipped()) {
		return;
	}

	pg_assert_same(array(0, 'token abc123'), setup_sandbox_token_test_run('printf \'<input type="hidden" name="token" value="abc123">\n<input name="token" value="second">\n\''));
}

function test_setup_sandbox_says_that_there_is_no_token()
{
	if (setup_sandbox_token_test_skipped()) {
		return;
	}

	foreach (array('a page without a token' => 'echo "<html></html>"', 'an empty answer' => 'true', 'a page that cannot be fetched' => 'return 22') as $case => $curl) {
		list($code, $said) = setup_sandbox_token_test_run($curl);
		pg_assert_same(2, $code, $case . ': its own exit code');
		pg_assert_contains("Could not read the installer's CSRF token", $said, $case);
		pg_assert_contains('finish the wizard by hand', $said, $case);
	}
}
