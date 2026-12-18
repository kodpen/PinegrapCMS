<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the visitor location layer: the codes includes/geo.php accepts,
 * the lines of the DB-IP list, the records includes/fn/geo.php builds from
 * them, and a lookup in a database built from a list made up for the test.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// includes/geo.php is loaded by the firewall, as on a request.
require_once(PG_FUNCTIONS_DIR . '/waf.php');

// Two letters, upper-cased; the codes that mean nowhere are no country.
function test_geo_normalize_code()
{
	pg_assert_same('TR', pg_geo_normalize_code(' tr '), 'case and space');
	pg_assert_same('', pg_geo_normalize_code('XX'), 'Cloudflare unknown');
	pg_assert_same('', pg_geo_normalize_code('ZZ'), 'reserved');
	pg_assert_same('', pg_geo_normalize_code('--'), 'database none');
	pg_assert_same('', pg_geo_normalize_code('TUR'), 'three letters');
}

// Private, loopback and reserved addresses have no country.
function test_geo_ip_is_public()
{
	pg_assert_true(pg_geo_ip_is_public('8.8.8.8'), 'public IPv4');
	pg_assert_true(pg_geo_ip_is_public('2a00:1450:4001::1'), 'public IPv6');
	pg_assert_false(pg_geo_ip_is_public('127.0.0.1'), 'loopback');
	pg_assert_false(pg_geo_ip_is_public('192.168.1.10'), 'private');
	pg_assert_false(pg_geo_ip_is_public('fd00::1'), 'unique local');
	pg_assert_false(pg_geo_ip_is_public('not an ip'), 'junk');
}

// This month's list and the one before it, across the turn of a year.
function test_geo_source_urls_cover_the_month_before()
{
	$urls = pg_geo_db_source_urls(gmmktime(12, 0, 0, 1, 2, 2027));

	pg_assert_same(array('2027-01', '2026-12'), array_keys($urls));
	pg_assert_same('https://download.db-ip.com/free/dbip-country-lite-2026-12.csv.gz', $urls['2026-12']);
}

// A line gives the family, the keys and the country; anything else is skipped.
function test_geo_parse_line()
{
	pg_assert_same(
		array('family' => 4, 'start' => "\x01\x00\x00\x00", 'end' => "\x01\x00\x00\xff", 'code' => 'AU'),
		pg_geo_db_parse_line("1.0.0.0,1.0.0.255,AU\n"), 'IPv4');

	pg_assert_same(
		array('family' => 6, 'start' => "\x20\x01\x02\x00\x00\x00\x00\x00", 'end' => "\x20\x01\x02\x00\xff\xff\xff\xff", 'code' => 'JP'),
		pg_geo_db_parse_line('"2001:200::","2001:200:ffff:ffff:ffff:ffff:ffff:ffff","JP"'), 'IPv6, quoted');

	pg_assert_same('--', pg_geo_db_parse_line('10.0.0.0,10.255.255.255,ZZ')['code'], 'no country');
	pg_assert_same(null, pg_geo_db_parse_line('ip_start,ip_end,country'), 'header line');
	pg_assert_same(null, pg_geo_db_parse_line('1.0.0.0,2001::,AU'), 'mixed families');
	pg_assert_same(null, pg_geo_db_parse_line(''), 'empty');
}

// Plus one as a big-endian number; the last key has none after it.
function test_geo_bin_increment()
{
	pg_assert_same("\x01\x00\x00\x01", pg_geo_bin_increment("\x01\x00\x00\x00"));
	pg_assert_same("\x01\x00\x01\x00", pg_geo_bin_increment("\x01\x00\x00\xff"));
	pg_assert_same(null, pg_geo_bin_increment("\xff\xff\xff\xff"));
}

// Neighbours of one country merge, holes and the ends are no country, overlaps and disorder are handled.
function test_geo_records_merge_and_fill_gaps()
{
	$range = function ($start, $end, $code) {
		return array('family' => 4, 'start' => inet_pton($start), 'end' => inet_pton($end), 'code' => $code);
	};

	$state = array();
	$out = array();

	foreach (array(
		$range('1.0.0.0', '1.0.0.255', 'AU'),
		$range('1.0.1.0', '1.0.1.255', 'AU'),      // merges with the one before
		$range('1.0.1.10', '1.0.1.20', 'CN'),      // inside: dropped
		$range('1.0.4.0', '1.0.4.255', 'CN'),      // a hole before it
		$range('1.0.4.128', '1.0.5.255', 'JP'),    // overlaps: starts after CN
	) as $item) {
		$out = array_merge($out, pg_geo_db_records($state, $item));
	}

	$out = array_merge($out, pg_geo_db_records($state, null));

	$expected = array(
		inet_pton('0.0.0.0') . '--',
		inet_pton('1.0.0.0') . 'AU',
		inet_pton('1.0.2.0') . '--',
		inet_pton('1.0.4.0') . 'CN',
		inet_pton('1.0.5.0') . 'JP',
		inet_pton('1.0.6.0') . '--',
	);

	pg_assert_same(array_map('bin2hex', $expected), array_map('bin2hex', $out));
	pg_assert_same(array(), $state, 'state cleared at the end');

	$state = array();
	pg_geo_db_records($state, $range('2.0.0.0', '2.0.0.255', 'FR'));
	pg_assert_same(false, pg_geo_db_records($state, $range('1.0.0.0', '1.0.0.255', 'AU')), 'out of order');
}

// A built database answers each address with its range, and a hole or the end with nothing.
function test_geo_build_and_search()
{
	$dir = sys_get_temp_dir() . '/pg_geo_test_' . bin2hex(random_bytes(4));
	mkdir($dir);

	$lines = array("ip_start,ip_end,country");

	// 1200 /24s from 1.0.0.0, alternating countries, the 500th left out.
	for ($i = 0; $i < 1200; $i++) {
		if ($i === 500) {
			continue;
		}

		$start = 0x01000000 + ($i * 256);
		$lines[] = long2ip($start) . ',' . long2ip($start + 255) . ',' . (($i % 2) ? 'JP' : 'AU');
	}

	// 1200 /32s from 2001::, alternating countries.
	for ($i = 0; $i < 1200; $i++) {
		$lines[] = sprintf('2001:%x::,2001:%x:ffff:ffff:ffff:ffff:ffff:ffff,%s', $i, $i, ($i % 2) ? 'FR' : 'DE');
	}

	$source = $dir . '/list.csv';
	file_put_contents($source, implode("\n", $lines) . "\n");

	$built = pg_geo_db_build($source, $dir, '2026-10');

	pg_assert_true($built['ok'], 'built: ' . $built['reason']);

	if ($built['ok']) {
		$meta = json_decode(file_get_contents($dir . '/meta.json'), true);

		pg_assert_same('2026-10', $meta['version'], 'version');
		pg_assert_same(1202, $meta['rows4'], 'IPv4 records: 1199 ranges, the hole, the edges');
		pg_assert_same(1202, $meta['rows6'], 'IPv6 records: 1200 ranges, the edges');

		$file4 = $dir . '/' . $meta['file4'];
		$file6 = $dir . '/' . $meta['file6'];

		pg_assert_same('AU', pg_geo_db_search($file4, inet_pton('1.0.0.0')), 'first address');
		pg_assert_same('JP', pg_geo_db_search($file4, inet_pton('1.0.1.200')), 'inside a range');
		pg_assert_same('--', pg_geo_db_search($file4, inet_pton('1.1.244.7')), 'the hole');
		pg_assert_same('JP', pg_geo_db_search($file4, inet_pton('1.1.245.0')), 'after the hole');
		pg_assert_same('--', pg_geo_db_search($file4, inet_pton('0.255.255.255')), 'before the first range');
		pg_assert_same('--', pg_geo_db_search($file4, inet_pton('200.0.0.1')), 'after the last range');

		pg_assert_same('DE', pg_geo_db_search($file6, substr(inet_pton('2001:0:1234::1'), 0, 8)), 'IPv6');
		pg_assert_same('FR', pg_geo_db_search($file6, substr(inet_pton('2001:4af::'), 0, 8)), 'IPv6, last range');
		pg_assert_same('--', pg_geo_db_search($file6, substr(inet_pton('2a00::1'), 0, 8)), 'IPv6, after');

		pg_assert_same('', pg_geo_db_search($file6, inet_pton('1.0.0.0')), 'key of the wrong length');
	}

	pg_assert_false(pg_geo_db_build($dir . '/missing.csv', $dir, '2026-10')['ok'], 'no list');

	file_put_contents($source, "1.0.0.0,1.0.0.255,AU\n");
	pg_assert_false(pg_geo_db_build($source, $dir, '2026-11')['ok'], 'a list cut short');

	$left = glob($dir . '/*');
	pg_assert_same(4, count($left), 'a failed build leaves the database it had: ' . implode(', ', array_map('basename', $left)));

	foreach ($left as $file) {
		unlink($file);
	}

	rmdir($dir);
}

// The refresh lock: taken, held by another request, or not creatable because
// the folder cannot be written - which is not "busy".
function test_geo_refresh_lock()
{
	$dir = sys_get_temp_dir() . '/pg_geo_lock_' . bin2hex(random_bytes(4));
	mkdir($dir);

	$first = pg_geo_db_refresh_lock($dir);
	pg_assert_same('ok', $first['status'], 'lock taken');

	$second = pg_geo_db_refresh_lock($dir);
	pg_assert_same('busy', $second['status'], 'lock held by another request');

	flock($first['handle'], LOCK_UN);
	fclose($first['handle']);
	unlink($dir . '/refresh.lock');

	// A lock file that cannot be opened (a directory in its place stands in
	// for a folder the web server cannot write, also when the tests run as root).
	mkdir($dir . '/refresh.lock');

	$blocked = pg_geo_db_refresh_lock($dir);
	pg_assert_same('failed', $blocked['status'], 'unwritable folder');
	pg_assert_same(null, $blocked['handle'], 'no handle');

	rmdir($dir . '/refresh.lock');
	rmdir($dir);
}

// A city header is stored as valid UTF-8 without control characters, at most
// 50 characters long.
function test_geo_clean_city()
{
	pg_assert_same('İstanbul', pg_geo_clean_city("  İstanbul \t"), 'trimmed');
	pg_assert_same('New York', pg_geo_clean_city("New\x01  York"), 'controls and spaces folded');
	pg_assert_same('', pg_geo_clean_city("Istanb\xfful"), 'invalid UTF-8');
	pg_assert_same('', pg_geo_clean_city(''), 'empty');
	pg_assert_same(str_repeat('ş', 50), pg_geo_clean_city(str_repeat('ş', 60)), 'cut to 50 characters');
}

// No city without a trusted edge in front of the request.
function test_geo_city_needs_trusted_edge()
{
	pg_assert_same('', pg_geo_city(), 'no edge, no city');
}

// Which edge's location headers a peer may set. A trusted proxy that only
// adds X-Forwarded-For passes the visitor's own CF-IPCountry through, so it
// speaks for no edge; a Cloudflare edge sets Cloudflare's headers alone.
function test_geo_edge_sources()
{
	$raw = '192.0.2.0/24,198.51.100.7 cf-connecting-ip,203.0.113.9 x-forwarded-for,203.0.113.10 true-client-ip';

	// An entry saved before the header choice existed keeps both.
	pg_assert_same(array('cloudflare', 'cloudfront'), pg_geo_edge_sources($raw, '192.0.2.44'));

	// A Cloudflare Tunnel's cloudflared, listed with CF-Connecting-IP.
	pg_assert_same(array('cloudflare'), pg_geo_edge_sources($raw, '198.51.100.7'));

	// A load balancer or a vendor that sets another header: no edge.
	pg_assert_same(array(), pg_geo_edge_sources($raw, '203.0.113.9'), 'x-forwarded-for proxy');
	pg_assert_same(array(), pg_geo_edge_sources($raw, '203.0.113.10'), 'true-client-ip proxy');

	// A peer that is not listed, or no address at all.
	pg_assert_same(array(), pg_geo_edge_sources($raw, '198.51.100.8'));
	pg_assert_same(array(), pg_geo_edge_sources($raw, ''));

	// A Cloudflare edge sets its own headers, never CloudFront's.
	pg_assert_same(array('cloudflare'), pg_geo_edge_sources('', '173.245.48.1'));
	pg_assert_same(array('cloudflare'), pg_geo_edge_sources('', '2400:cb00::1'));
}

// Every feature that reads the visitor's country asks for the database: the
// language redirect by location, the firewall's country restriction while
// the firewall runs, and an enabled market, which prices a visitor by the
// country they are in.
function test_geo_db_needed_by()
{
	pg_assert_false(pg_geo_db_needed_by(false, 'both', 'off', 'off', false), 'nothing reads it');
	pg_assert_true(pg_geo_db_needed_by(true, 'country', 'off', 'off', false), 'language redirect by location');
	pg_assert_false(pg_geo_db_needed_by(true, 'language', 'off', 'off', false), 'language redirect by browser language');
	pg_assert_true(pg_geo_db_needed_by(false, 'both', 'monitor', 'block', false), 'country restriction');
	pg_assert_false(pg_geo_db_needed_by(false, 'both', 'off', 'allow', false), 'country restriction, firewall off');
	pg_assert_true(pg_geo_db_needed_by(false, 'both', 'off', 'off', true), 'an enabled market');
}

// A design that shows an element by the visitor's country asks for the
// database too, but the page trees are read only once the settings ask for
// nothing, the copy is not this month's and no fetch was tried in twelve
// hours, so the general job does not scan pages on every tick.
function test_geo_db_due_by()
{
	$asked = 0;
	$uses = function () use (&$asked) { $asked++; return true; };
	$unused = function () use (&$asked) { $asked++; return false; };

	pg_assert_true(pg_geo_db_due_by(true, false, false, $unused), 'a setting reads it');
	pg_assert_same(0, $asked, 'a setting decides alone');

	pg_assert_true(pg_geo_db_due_by(false, false, false, $uses), 'a design reads the country');
	pg_assert_same(1, $asked, 'the trees read once');
	pg_assert_false(pg_geo_db_due_by(false, false, false, $unused), 'nothing reads it');
	pg_assert_same(2, $asked, 'the trees read again');

	$asked = 0;
	pg_assert_false(pg_geo_db_due_by(true, true, false, $uses), "this month's copy");
	pg_assert_false(pg_geo_db_due_by(false, true, false, $uses), "this month's copy, a design");
	pg_assert_false(pg_geo_db_due_by(true, false, true, $uses), 'tried in twelve hours');
	pg_assert_false(pg_geo_db_due_by(false, false, true, $uses), 'tried in twelve hours, a design');
	pg_assert_same(0, $asked, 'no tree read while nothing would be fetched');
}

// A download that failed is a warning at the top of the pane, never the
// green "saved" toast that carries the notices.
function test_geo_db_refresh_message()
{
	$failed = pg_geo_db_refresh_message(array('status' => 'failed', 'version' => '', 'reason' => 'HTTP 503'));
	pg_assert_same('warning', $failed['kind'], 'failed');
	pg_assert_contains('HTTP 503', $failed['text'], 'the reason');

	pg_assert_same('notice', pg_geo_db_refresh_message(array('status' => 'updated', 'version' => '2026-12', 'reason' => ''))['kind'], 'updated');
	pg_assert_same('notice', pg_geo_db_refresh_message(array('status' => 'fresh', 'version' => '2026-12', 'reason' => ''))['kind'], 'fresh');
	pg_assert_same('notice', pg_geo_db_refresh_message(array('status' => 'busy', 'version' => '', 'reason' => ''))['kind'], 'busy');
	pg_assert_contains('&lt;b&gt;', pg_geo_db_refresh_message(array('status' => 'failed', 'version' => '', 'reason' => '<b>'))['text'], 'the reason escaped');
}

// A file shorter than its header's count (a build cut off by a full disk)
// answers nothing rather than the last record it could read, which would
// place every address past the cut in that record's country.
function test_geo_search_refuses_a_cut_file()
{
	$dir = sys_get_temp_dir() . '/pg_geo_cut_' . bin2hex(random_bytes(4));
	mkdir($dir);

	$records = inet_pton('0.0.0.0') . '--' . inet_pton('1.0.0.0') . 'AU' . inet_pton('2.0.0.0') . 'FR' . inet_pton('3.0.0.0') . 'DE';
	$header = PG_GEO_MAGIC . '4' . chr(4) . pack('N', 4) . "\0\0\0\0";

	$whole = $dir . '/whole.dat';
	file_put_contents($whole, $header . $records);
	pg_assert_same('DE', pg_geo_db_search($whole, inet_pton('3.1.0.0')), 'the whole file');
	pg_assert_true(pg_geo_db_file_complete($whole), 'the whole file is complete');

	// The count says four records, two were written.
	$cut = $dir . '/cut.dat';
	file_put_contents($cut, $header . substr($records, 0, 12));
	pg_assert_same('', pg_geo_db_search($cut, inet_pton('3.1.0.0')), 'past the cut');
	pg_assert_same('', pg_geo_db_search($cut, inet_pton('1.1.0.0')), 'before the cut');
	pg_assert_false(pg_geo_db_file_complete($cut), 'the cut file is not complete');
	pg_assert_false(pg_geo_db_file_complete($dir . '/missing.dat'), 'no file');

	foreach (glob($dir . '/*') as $file) {
		unlink($file);
	}

	rmdir($dir);
}

// A refresh stopped mid-way (a host's time limit, a killed job) leaves its
// download and its half-built pair in data/geo; nothing removed them, so a
// host that cuts every attempt filled the disk by megabytes twice a day. The
// next refresh, holding the lock, sweeps what the current meta.json does not
// name.
function test_geo_db_sweep_removes_leftovers_of_a_stopped_refresh()
{
	$dir = sys_get_temp_dir() . '/pg_geo_sweep_' . bin2hex(random_bytes(4));
	mkdir($dir);

	$keep = array('country-20261201000000-aaaaaa-4.dat', 'country-20261201000000-aaaaaa-6.dat', 'meta.json', 'attempt.txt', 'refresh.lock');
	$gone = array('download-0123456789ab.csv.gz', 'country-20261202000000-bbbbbb-4.dat', 'country-20261202000000-bbbbbb-6.dat', 'meta-20261202000000-bbbbbb.json');

	foreach (array_merge($keep, $gone) as $name) {
		file_put_contents($dir . '/' . $name, 'x');
	}

	pg_geo_db_sweep($dir, array('file4' => $keep[0], 'file6' => $keep[1]));

	$left = array_map('basename', glob($dir . '/*'));
	sort($left);
	$expected = $keep;
	sort($expected);
	pg_assert_same($expected, $left, 'only the current pair and the bookkeeping stay');

	// With no database yet every pair is a leftover.
	file_put_contents($dir . '/' . $gone[1], 'x');
	pg_geo_db_sweep($dir, null);
	pg_assert_false(is_file($dir . '/' . $gone[1]), 'a pair with no meta.json');

	foreach (glob($dir . '/*') as $file) {
		unlink($file);
	}

	rmdir($dir);
}
