<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the domain of a booking's calendar UID
 * (includes/fn/booking_messages.php): a booking keeps the one it was made
 * under when the site's Hostname changes, so a moved or cancelled booking
 * still matches the entry in the customer's calendar.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The first record covers every booking there is; a new Hostname covers only
// the bookings made after it.
function test_booking_uid_host_kept_over_a_new_hostname()
{
	$text = pg_booking_uid_hosts_next('', 'Test.Example.com', 12);
	pg_assert_same('0 test.example.com', $text);
	pg_assert_same($text, pg_booking_uid_hosts_next($text, 'test.example.com', 20), 'the same address adds nothing');

	$text = pg_booking_uid_hosts_next($text, 'www.example.com', 20);
	pg_assert_same("0 test.example.com\n20 www.example.com", $text);
	pg_assert_same('test.example.com', pg_booking_uid_host_of($text, 12, 'x'));
	pg_assert_same('test.example.com', pg_booking_uid_host_of($text, 20, 'x'));
	pg_assert_same('www.example.com', pg_booking_uid_host_of($text, 21, 'x'));

	// And back: the earlier bookings stay as they were.
	$text = pg_booking_uid_hosts_next($text, 'test.example.com', 25);
	pg_assert_same('www.example.com', pg_booking_uid_host_of($text, 25, 'x'));
	pg_assert_same('test.example.com', pg_booking_uid_host_of($text, 26, 'x'));
}

// An address no booking was made under leaves no row behind.
function test_booking_uid_host_without_bookings()
{
	pg_assert_same('0 www.example.com', pg_booking_uid_hosts_next('0 test.example.com', 'www.example.com', 0));
	pg_assert_same("0 a.example.com\n5 c.example.com", pg_booking_uid_hosts_next("0 a.example.com\n5 b.example.com", 'c.example.com', 5));
}

// Without a Hostname the file says localhost: those bookings keep it once a
// Hostname is set, and a Hostname cleared later changes nothing.
function test_booking_uid_host_without_a_hostname()
{
	$text = pg_booking_uid_hosts_next('', '', 3);
	pg_assert_same('0 localhost', $text);

	$text = pg_booking_uid_hosts_next($text, 'www.example.com', 3);
	pg_assert_same('localhost', pg_booking_uid_host_of($text, 3, 'x'));
	pg_assert_same('www.example.com', pg_booking_uid_host_of($text, 4, 'x'));
	pg_assert_same($text, pg_booking_uid_hosts_next($text, '', 9));
}

// A text that cannot be read is no record.
function test_booking_uid_host_unreadable_text()
{
	pg_assert_same('www.example.com', pg_booking_uid_host_of('', 4, 'WWW.example.com'));
	pg_assert_same('www.example.com', pg_booking_uid_host_of("nothing\n-1 a.b", 4, 'www.example.com'));
	pg_assert_same('0 www.example.com', pg_booking_uid_hosts_next('nothing', 'www.example.com', 4));
}

// The whole way over a fake config_text, each step in a request of its own:
// the job's pass records the first Hostname, the Hostname changes, booking 12
// keeps its UID and booking 13 takes the new one.
function test_booking_uid_host_in_the_attachment()
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgbkuid');
	file_put_contents($file, <<<'PHP'
<?php
define('PG_FUNCTIONS_DIR', $argv[1]);
define('HOSTNAME_SETTING', $argv[2]);
$GLOBALS['stored'] = $argv[3];
$GLOBALS['last_id'] = (int) $argv[4];
$GLOBALS['lost'] = $argv[6];
function e($value) { return addslashes($value); }
function pg_schema_has($table) { return true; }
function pg_booking_ready() { return true; }
function pg_booking_policy() { return array('reminder_hours' => array()); }
function pg_config_text_save($name, $value) { return true; }
function db_value($sql) {
	return (strpos($sql, 'MAX(id)') !== false) ? $GLOBALS['last_id'] : $GLOBALS['stored'];
}
// Another request wrote first: this one's claim is lost.
function pg_config_text_claim($name, $expected, $value) {
	if ($GLOBALS['lost'] !== '') {
		$GLOBALS['stored'] = $GLOBALS['lost'];
		return false;
	}
	if ($expected !== $GLOBALS['stored']) {
		return false;
	}
	$GLOBALS['stored'] = $value;
	return true;
}
require PG_FUNCTIONS_DIR . '/includes/fn/booking_messages.php';
$host = '';
if ($argv[5] === 'job') {
	pg_booking_reminders_run(1793000000);
} else {
	$host = pg_booking_uid_host((int) $argv[5]);
}
echo json_encode(array($host, $GLOBALS['stored']));
PHP
	);

	$run = function ($hostname, $stored, $last_id, $what, $lost = '') use ($file) {
		$output = array();
		exec(implode(' ', array_map('escapeshellarg', array(PHP_BINARY, $file, PG_FUNCTIONS_DIR, $hostname, $stored, (string) $last_id, (string) $what, $lost))) . ' 2>&1', $output);

		return json_decode(implode("\n", $output), true) ?: implode("\n", $output);
	};

	$job = $run('test.example.com', '', 12, 'job');
	$old = $run('www.example.com', '0 test.example.com', 13, 12);
	$new = $run('www.example.com', "0 test.example.com\n12 www.example.com", 13, 13);
	$lost = $run('www.example.com', '0 test.example.com', 13, 13, "0 test.example.com\n12 www.example.com");
	unlink($file);

	pg_assert_same(array('', '0 test.example.com'), $job, 'the pass records the Hostname, reminders on or not');
	pg_assert_same(array('test.example.com', "0 test.example.com\n13 www.example.com"), $old);
	pg_assert_same('www.example.com', $new[0]);
	pg_assert_same('www.example.com', $lost[0], 'what the other request wrote counts');
}

// Both places that write the file ask for the booking's own domain.
function test_booking_uid_host_used_by_both_files()
{
	$messages = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/booking_messages.php');
	$manage = (string) file_get_contents(PG_FUNCTIONS_DIR . '/booking_manage.php');

	pg_assert_contains("'host'  => pg_booking_uid_host(\$id)", $messages);
	pg_assert_contains("'host'  => pg_booking_uid_host(\$bm_id)", $manage);
}
