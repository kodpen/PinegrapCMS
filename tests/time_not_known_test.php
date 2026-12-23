<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A record without a date (NULL, 0 or '0000-00-00', as rows written by older
 * versions hold it) shows a dash where its date would stand, never
 * 1 January 1970.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// What both functions answer for each value, from a fresh PHP: they read
// constants a test run cannot define twice. null when PHP cannot be started.
function time_not_known_run()
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgnotime');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('SOFTWARE_LANGUAGE', 'en');
define('DATE_FORMAT', 'day_month');
define('TIME_FORMAT', 'twenty_four_hours');
date_default_timezone_set('Europe/Istanbul');
require $pg_dir . '/functions.php';

$out = array();

foreach (array('null' => null, 'empty' => '', 'zero' => 0, 'text_zero' => '0', 'false' => false, 'zero_date' => strtotime('0000-00-00'), 'old' => 86400, 'before_1970' => -86400) as $name => $timestamp) {
	foreach (array('date', 'date_and_time') as $type) {
		foreach (array('html', 'plain_text') as $format) {
			$ask = array('timestamp' => $timestamp, 'type' => $type, 'format' => $format);
			$out[$name][] = get_absolute_time($ask);
			$out[$name][] = get_relative_time($ask);
		}
	}
}

echo json_encode($out);
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	return (($code === 0) && is_array($result)) ? $result : array('error' => implode("\n", $lines));
}

function test_time_not_known_shows_a_dash()
{
	$result = time_not_known_run();

	if ($result === null) {
		pg_assert_true(true, 'PHP cannot be started again');
		return;
	}

	pg_assert_false(isset($result['error']), (string) ($result['error'] ?? ''));

	foreach (array('null', 'empty', 'zero', 'text_zero', 'false', 'zero_date') as $name) {
		pg_assert_same(array('—'), array_values(array_unique($result[$name])), $name);
	}

	// A real moment close to 1970, or before it, is still a date.
	foreach (array('old' => '1970', 'before_1970' => '1969') as $name => $year) {
		foreach ($result[$name] as $text) {
			pg_assert_contains($year, $text);
		}
	}
}
