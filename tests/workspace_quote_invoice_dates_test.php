<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Short dates in digits follow the site's date order and clock: the times
 * beside Workspace messages (ws_time_label()), an agent's limit reset, a
 * poll's and an approval's closing time, the head of a message forwarded
 * into a note, the cart quote list and the ERP invoice's e-Document history.
 * A site with the day first and the 24-hour clock reads 24.12.2026 16:00,
 * one with the month first and the 12-hour clock 12/24/2026 4:00 PM.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Draws the labels in a fresh PHP (DATE_FORMAT and TIME_FORMAT are constants
// a test run cannot define twice); null when PHP cannot be started again.
function workspace_quote_invoice_dates_run($date_format, $time_format)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgwsdates');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('SOFTWARE_LANGUAGE', 'en');
date_default_timezone_set('Europe/Istanbul');
require $pg_dir . '/functions.php';
require $pg_dir . '/includes/workspace/bootstrap.php';

$today = mktime(16, 5, 0);
$yesterday = mktime(9, 30, 0, (int) date('n'), (int) date('j') - 1);
// A day of this year that is neither today nor yesterday, with a day number
// above 12 so the order shows.
$month = ((int) date('n') === 3) ? 5 : 3;
$this_year = mktime(16, 5, 0, $month, 24);
$reset = ws_agent_card_windows(array(array('name' => 'weekly', 'percent' => 10, 'resets_at' => mktime(16, 0, 0, 12, 24, 2026))));

echo json_encode(array(
	'today'     => ws_time_label($today),
	'yesterday' => ws_time_label($yesterday),
	'this_year' => ws_time_label($this_year),
	'month'     => sprintf('%02d', $month),
	'older'     => ws_time_label(mktime(16, 5, 0, 12, 24, 2019)),
	'none'      => ws_time_label(0),
	'resets'    => $reset[0]['resets'],
	'day'       => ws_day_label('2026-12-24'),
	'day_year'  => ws_day_label('2026-12-24', true),
	'talk'      => ws_talk_day_label(mktime(9, 0, 0, 12, 24, 2026), mktime(9, 0, 0, 2, 1, 2027)),
	'invited'   => ws_mail_invitation_day('2026-12-24', '2027'),
	'invited_now' => ws_mail_invitation_day('2026-12-24', '2026'),
));
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. "define('DATE_FORMAT', " . var_export($date_format, true) . ");\n"
		. "define('TIME_FORMAT', " . var_export($time_format, true) . ");\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	return (($code === 0) && is_array($result)) ? $result : array('error' => implode("\n", $lines));
}

function test_workspace_quote_invoice_dates_labels_month_first_twelve_hours()
{
	$result = workspace_quote_invoice_dates_run('month_day', 'twelve_hours');

	if ($result === null) {
		pg_assert_true(true, 'PHP cannot be started again');
		return;
	}

	pg_assert_false(isset($result['error']), $result['error'] ?? '');

	if (isset($result['error'])) {
		return;
	}

	pg_assert_same('4:05 PM', $result['today']);
	pg_assert_same('Yesterday 9:30 AM', $result['yesterday']);
	pg_assert_same($result['month'] . '/24 4:05 PM', $result['this_year']);
	pg_assert_same('12/24/2019', $result['older']);
	pg_assert_same('', $result['none']);
	pg_assert_same('resets 12/24 4:00 PM', $result['resets']);
	pg_assert_same('Thu 12/24', $result['day']);
	pg_assert_same('Thu 12/24/2026', $result['day_year']);
	pg_assert_same('Thu 12/24/2026', $result['talk'], 'a talk line of another year');
	pg_assert_same('Thu 12/24/2026', $result['invited'], 'an invitation of another year');
	pg_assert_same('Thu 12/24', $result['invited_now']);
}

function test_workspace_quote_invoice_dates_labels_day_first_twenty_four_hours()
{
	$result = workspace_quote_invoice_dates_run('day_month', 'twenty_four_hours');

	if ($result === null) {
		pg_assert_true(true, 'PHP cannot be started again');
		return;
	}

	pg_assert_false(isset($result['error']), $result['error'] ?? '');

	if (isset($result['error'])) {
		return;
	}

	pg_assert_same('16:05', $result['today']);
	pg_assert_same('Yesterday 09:30', $result['yesterday']);
	pg_assert_same('24.' . $result['month'] . ' 16:05', $result['this_year']);
	pg_assert_same('24.12.2019', $result['older']);
	pg_assert_same('resets 24.12 16:00', $result['resets']);
	pg_assert_same('Thu 24.12', $result['day']);
	pg_assert_same('Thu 24.12.2026', $result['day_year']);
	pg_assert_same('Thu 24.12.2026', $result['talk']);
	pg_assert_same('Thu 24.12.2026', $result['invited']);
	pg_assert_same('Thu 24.12', $result['invited_now']);
}

function test_workspace_quote_invoice_dates_short_time_text()
{
	$time = mktime(16, 5, 9, 12, 24, 2026);
	$expected = array(
		'date'             => array('24.12.2026', '12/24/2026'),
		'date_and_time'    => array('24.12.2026 16:05', '12/24/2026 4:05 PM'),
		'date_and_seconds' => array('24.12.2026 16:05:09', '12/24/2026 4:05:09 PM'),
		'day'              => array('24.12', '12/24'),
		'day_and_time'     => array('24.12 16:05', '12/24 4:05 PM'),
		'time'             => array('16:05', '4:05 PM'),
	);

	foreach ($expected as $parts => $texts) {
		pg_assert_same($texts[0], pg_short_time_text($time, $parts, 'day_month', 'twenty_four_hours'), $parts);
		pg_assert_same($texts[1], pg_short_time_text($time, $parts, 'month_day', 'twelve_hours'), $parts);
	}

	// The two settings are read apart from each other.
	pg_assert_same('12/24/2026 16:05', pg_short_time_text($time, 'date_and_time', 'month_day', 'twenty_four_hours'));
	pg_assert_same('24.12.2026 4:05 PM', pg_short_time_text($time, 'date_and_time', 'day_month', 'twelve_hours'));
}

// Lines that need the database or a whole screen to be drawn: no fixed
// day.month pattern is left in their files.
function test_workspace_quote_invoice_dates_no_fixed_pattern()
{
	$files = array(
		'includes/workspace/interact.php'        => 1,
		'includes/workspace/agent_card.php'      => 1,
		'includes/workspace/forward.php'         => 1,
		'includes/workspace/approval_guests.php' => 4,
		'view_cart_quotes.php'                   => 2,
		'edit_erp_invoice.php'                   => 2,
	);

	foreach ($files as $file => $calls) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same(0, preg_match_all("/date\\('d\\.m/", $source), $file . ' prints a fixed d.m date');
		pg_assert_same($calls, substr_count($source, 'pg_short_time_text('), $file);
	}

	// The year is the label's own part, never added behind it.
	pg_assert_contains("h(ws_day_label(\$item[0], true))", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/workdays.php'));

	// Values a form or a script reads stay as they are.
	$interact = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/interact.php');
	pg_assert_contains("'closes_date' => ((int) \$poll['closes_at'] > 0) ? date('Y-m-d',", $interact);
	pg_assert_contains("'closes_time' => ((int) \$poll['closes_at'] > 0) ? date('H:i',", $interact);
}
