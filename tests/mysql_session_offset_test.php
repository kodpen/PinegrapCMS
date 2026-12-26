<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The offset the MySQL session is given (includes/fn/site_time_sql.php): the
 * zone's own where the server takes it, the nearest one where it does not,
 * one sender for the whole code, and the SQL helpers counting from the offset
 * the session really has.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Gives a session the offset $zone has at $now on a server that takes offsets
// in [$least, $most], runs $then in it and gives everything back as it was.
// Returns array(the statements sent, the answer, $then's answer).
function mysql_session_offset_test_run($zone, $now, $least, $most, $then = null)
{
	$kept_zone = date_default_timezone_get();
	$taken = &pg_site_session_offset_taken();
	$kept_taken = $taken;
	$sent = array();

	try {
		date_default_timezone_set($zone);

		$answer = pg_site_session_zone_set(function ($statement) use (&$sent, $least, $most) {
			$sent[] = $statement;

			if (!preg_match("/^SET time_zone='([+-])(\d\d):(\d\d)'$/", $statement, $m)) {
				return false;
			}

			$offset = (($m[1] === '-') ? -1 : 1) * ($m[2] * 3600 + $m[3] * 60);

			return ($offset >= $least) && ($offset <= $most);
		}, $now);

		return array($sent, $answer, ($then === null) ? pg_site_session_offset() : $then());
	} finally {
		$taken = $kept_taken;
		date_default_timezone_set($kept_zone);
	}
}

// MariaDB and MySQL 5.7 take -12:59 to +13:00, MySQL 8.0.19 -13:59 to +14:00.
function test_mysql_session_offset_every_zone_through_a_year()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_country.php');

	$past = array();

	// An old name (US/Alaska) as this PHP knows it: a time zone database
	// without the legacy links has only the current one.
	$zones = array_unique(array_map('pg_timezone_canonical', array_keys(pg_install_timezone_places('en'))));

	foreach ($zones as $zone) {
		$object = new DateTimeZone($zone);

		for ($month = 1; $month <= 12; $month++) {
			$now = gmmktime(12, 0, 0, $month, 15, 2026);
			$own = $object->getOffset(new DateTime('@' . $now));
			$text = (new DateTime('@' . $now))->setTimezone($object)->format('P');

			list($sent, $answer, $has) = mysql_session_offset_test_run($zone, $now, -46740, 46800);

			// Compared first: an assertion for each of 7,000 moments is slow.
			if (($sent[0] !== "SET time_zone='" . $text . "'") || ($answer !== true)) {
				pg_assert_same(array("SET time_zone='" . $text . "'", true), array($sent[0], $answer), $zone . ' month ' . $month);
			}

			if ((count($sent) !== 1) || ($has !== $own)) {
				$past[$zone][] = array($month, count($sent), $own - $has);
			}

			list($sent, $answer, $has) = mysql_session_offset_test_run($zone, $now, -50340, 50400);

			if ((count($sent) !== 1) || ($answer !== true) || ($has !== $own)) {
				pg_assert_true(false, $zone . ' has its own offset on MySQL 8.0.19');
			}
		}
	}

	pg_assert_true(isset($past['Pacific/Kiritimati'], $past['Pacific/Chatham']), 'both zones are among those a site can have');
	pg_assert_same(array(), array_values(array_diff(array_keys($past), array('Etc/GMT-14', 'NZ-CHAT', 'Pacific/Chatham', 'Pacific/Kiritimati'))), 'no other zone goes past what every server takes');
	pg_assert_same(12, count($past['Pacific/Kiritimati']), 'Kiritimati all year');
	pg_assert_same(array(1, 2, 3, 10, 11, 12), array_column($past['Pacific/Chatham'], 0), 'Chatham in its summer');

	foreach ($past as $zone => $months) {
		foreach ($months as $month) {
			pg_assert_same(array(2, (strpos($zone, 'Chat') || ($zone === 'NZ-CHAT')) ? 2700 : 3600), array($month[1], $month[2]), $zone . ': one more statement, the nearest offset');
		}
	}
}

function test_mysql_session_offset_refused_and_nearest()
{
	$now = strtotime('2026-07-01 00:00:00 UTC');

	pg_assert_same(array(46800, 46800, 46740, -46740, -46740, 0), array_map('pg_site_session_offset_nearest', array(50400, 46800, 46740, -50340, -46740, 0)));
	pg_assert_same(array('+13:45', '-03:30', '+00:00', '-12:59'), array_map('pg_site_session_offset_text', array(49500, -12600, 0, -46740)));

	// A server that takes nothing: asked once, no error, and the site's own
	// offset stands in for the one that is not known.
	pg_assert_same(array(array("SET time_zone='+03:00'"), false, 10800), mysql_session_offset_test_run('Europe/Istanbul', $now, 1, 0), 'refused');
	pg_assert_same(array(array("SET time_zone='+14:00'", "SET time_zone='+13:00'"), false, 50400), mysql_session_offset_test_run('Pacific/Kiritimati', $now, 1, 0), 'both refused');
}

// The clock time FROM_UNIXTIME() gives under $session for a helper's SQL.
function mysql_session_offset_test_clock($sql, $timestamp, $session)
{
	pg_assert_same(1, preg_match('/^FROM_UNIXTIME\((.*)\)$/s', $sql, $m), $sql);
	$shift = 0;

	if (preg_match_all('/WHEN t < (\d+) THEN (?:t \+ (\d+)|CAST\(t AS SIGNED\) - (\d+)|t)(?= )/', $m[1], $whens, PREG_SET_ORDER)) {
		foreach ($whens as $when) {
			if ($timestamp < (int) $when[1]) {
				$shift = (int) ($when[2] ?? 0) - (int) ($when[3] ?? 0);

				return gmdate('Y-m-d H:i', $timestamp + $shift + $session);
			}
		}

		$m[1] = preg_replace('/^.* ELSE (.*) END$/s', '$1', $m[1]);
	}

	if (preg_match('/^t \+ (\d+)$/', $m[1], $one)) {
		$shift = (int) $one[1];
	} elseif (preg_match('/^CAST\(t AS SIGNED\) - (\d+)$/', $m[1], $one)) {
		$shift = -(int) $one[1];
	} else {
		pg_assert_same('t', $m[1], 'plain');
	}

	return gmdate('Y-m-d H:i', $timestamp + $shift + $session);
}

function test_mysql_session_offset_sql_helpers_count_from_what_the_session_has()
{
	$summer = strtotime('2026-01-15 00:00:00 UTC');
	$moments = array(strtotime('2025-07-01 10:20:00 UTC'), strtotime('2026-01-14 10:20:00 UTC'), strtotime('2026-01-14 09:50:00 UTC'));

	foreach (array('Pacific/Kiritimati' => 46800, 'Pacific/Chatham' => 46800, 'Pacific/Auckland' => 46800, 'Europe/Istanbul' => 10800) as $zone => $has) {
		list(, , $answer) = mysql_session_offset_test_run($zone, $summer, -46740, 46800, function () {
			return array(pg_site_session_offset(), pg_site_datetime_sql('t'), pg_site_unixtime_sql('d', strtotime('2026-01-01 UTC'), strtotime('2026-01-31 UTC')));
		});

		pg_assert_same($has, $answer[0], $zone);

		foreach ($moments as $moment) {
			$own = (new DateTime('@' . $moment))->setTimezone(new DateTimeZone($zone))->format('Y-m-d H:i');
			pg_assert_same($own, mysql_session_offset_test_clock($answer[1], $moment, $has), $zone . ' ' . $own);
		}

		$back = array('Pacific/Kiritimati' => 'CAST(UNIX_TIMESTAMP(d) AS SIGNED) - 3600', 'Pacific/Chatham' => 'CAST(UNIX_TIMESTAMP(d) AS SIGNED) - 2700');
		pg_assert_same($back[$zone] ?? 'UNIX_TIMESTAMP(d)', $answer[2], $zone . ': the way back');
	}

	list(, , $plain) = mysql_session_offset_test_run('Europe/Istanbul', $summer, -46740, 46800, function () {
		return pg_site_time_sql('t', '%Y', strtotime('2026-01-01 UTC'), strtotime('2026-01-31 UTC'));
	});
	pg_assert_same("FROM_UNIXTIME(t, '%Y')", $plain, 'a site whose offset is taken keeps the plain column');

	// A reader's own zone: the session still has the site's offset.
	list(, , $reader) = mysql_session_offset_test_run('Europe/Istanbul', $summer, -46740, 46800, function () {
		return pg_site_time_sql('t', '%Y', strtotime('2026-01-01 UTC'), strtotime('2026-01-31 UTC'), 'Asia/Tokyo');
	});
	pg_assert_same("FROM_UNIXTIME(t + 21600, '%Y')", $reader, "a reader's zone is counted from the site's");
}

// Every file of the product's own code, the dump writer aside: it writes the
// statement into the dump's text.
function test_mysql_session_offset_has_one_sender()
{
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS),
		function ($file) {
			return !$file->isDir() ? ($file->getExtension() === 'php') : !in_array($file->getFilename(), array('vendor', 'node_modules', 'local', 'data', 'assets'), true);
		}
	));

	foreach ($files as $file) {
		$source = (string) file_get_contents($file->getPathname());

		if ((stripos($source, 'time_zone') !== false) && preg_match('/\bSET\s+(?:SESSION\s+|@@(?:session\.)?)?time_zone\s*=/i', $source)) {
			$found[] = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));
		}
	}

	sort($found);
	pg_assert_same(array('includes/fn/site_time_sql.php', 'mysqldump.php'), $found, 'pg_site_session_zone_set() is the only sender');

	foreach (array('init.php', 'includes/db_guard.php', 'includes/fn/seo.php', 'includes/record_files.php', 'import_design.php') as $file) {
		pg_assert_contains('pg_site_session_zone_set();', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
