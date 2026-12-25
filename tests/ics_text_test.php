<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the calendar file's text (includes/fn/ics_text.php): the escape
 * and the fold every .ics writer calls. A valid text is written as recorded
 * here, byte for byte, by the site event's, the booking's and the
 * Workspace's file; control characters and broken UTF-8 leave all three.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calendar_feed.php');

// The three files around one text: the site event, the booking, the Workspace.
function ics_text_test_files($name, $place, $about)
{
	return array(
		'site event' => pg_calendar_event_ics(array(
			'id'                  => '7',
			'created_timestamp'   => '1767225600',
			'all_day'             => '1',
			'start_date_and_time' => '2026-11-09 00:00:00',
			'end_date_and_time'   => '2026-11-09 23:59:00',
			'location'            => $place,
			'name'                => $name,
			'short_description'   => $about,
		), 'example.com', 'Etkinlikler', '', array(), 1791892800),
		'booking' => pg_booking_ics(array(
			'id'           => 42,
			'start_at'     => 1793343600,
			'end_at'       => 1793346300,
			'status'       => 'confirmed',
			'created_at'   => 1793000000,
			'updated_at'   => 1793000000,
			'service_name' => $name,
			'staff_name'   => $about,
		), array(
			'host'       => 'example.com',
			'store'      => 'Kuaför',
			'place'      => $place,
			'manage_url' => 'https://example.com/booking_manage.php?b=42&t=' . str_repeat('b', 64),
		), 1793000100),
		'workspace' => ws_ics_calendar(array(array(
			'uid'         => 'ws-task-7',
			'summary'     => $name,
			'description' => $about,
			'location'    => $place,
			'url'         => 'https://example.com/workspace_tasks.php?task=7',
			'all_day'     => true,
			'start'       => '2026-10-13',
			'end'         => '2026-10-13',
			'categories'  => array('Görev'),
			'status'      => 'CONFIRMED',
			'transparent' => true,
			'stamp'       => 1791892800,
		)), array('host' => 'example.com', 'name' => 'Ayşe', 'timezone' => 'Europe/Istanbul')),
	);
}

// The lines of a file that carry the text, still folded.
function ics_text_test_property($file, $property)
{
	return preg_match('/\r\n(' . $property . ':.*?)\r\n(?! )/s', $file, $match) ? $match[1] : '';
}

// Commas, semicolons, backslashes, the three line breaks, a tab, Turkish
// letters, an emoji and lines longer than 75 bytes: what each file held
// before the writers shared one pair.
function test_ics_text_valid_text_is_written_as_before()
{
	$files = ics_text_test_files(
		'Çay, kahve; söyleşi 🎉',
		"Şişli Cd. 5, Kat 2\r\nİstanbul",
		"Günün ilk yarısında ığüşöç, öğleden sonra ĞÜŞİÖÇ; dosya C:\\etkinlik\n\nİkinci satır\tsekmeli\rÜçüncü satır: ığdır, muğla, şırnak, çankırı, gümüşhane"
	);

	$summary = 'SUMMARY:Çay\\, kahve\\; söyleşi 🎉';
	$location = 'LOCATION:Şişli Cd. 5\\, Kat 2\\nİstanbul';
	$description = "DESCRIPTION:Günün ilk yarısında ığüşöç\\, öğleden sonra ĞÜŞİ\r\n ÖÇ\\; dosya C:\\\\etkinlik\\n\\nİkinci satır\tsekmeli\\nÜçüncü satır: ı\r\n ğdır\\, muğla\\, şırnak\\, çankırı\\, gümüşhane";

	pg_assert_same($summary, ics_text_test_property($files['site event'], 'SUMMARY'));
	pg_assert_same($summary, ics_text_test_property($files['workspace'], 'SUMMARY'));
	pg_assert_same($summary . ' - Kuaför', ics_text_test_property($files['booking'], 'SUMMARY'));

	foreach ($files as $which => $file) {
		pg_assert_same($location, ics_text_test_property($file, 'LOCATION'), $which . ': place');
	}

	pg_assert_same($description, ics_text_test_property($files['site event'], 'DESCRIPTION'));
	pg_assert_same($description, ics_text_test_property($files['workspace'], 'DESCRIPTION'));

	// The whole files, their other lines included.
	pg_assert_same('70fe3c3d1865a939c6523cc0401ce7192679f793', sha1($files['site event']), 'site event: ' . $files['site event']);
	pg_assert_same('21ca9d90bfda9d29b16335c77d3e4120157063b3', sha1($files['booking']), 'booking: ' . $files['booking']);
	pg_assert_same('a33b9f89d9a4b2caf29884676242c109aab2a46c', sha1($files['workspace']), 'workspace: ' . $files['workspace']);
}

// RFC 5545 allows no control character but the tab, and a broken UTF-8
// sequence is no text at all; no writer lets one through.
function test_ics_text_every_writer_cleans_the_text()
{
	$files = ics_text_test_files("Open\x07 day\x00", "Hall\x0B A\x7F", "Tour\x1B and\ttea ok\xC3 end");

	foreach ($files as $which => $file) {
		pg_assert_same(0, preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $file), $which . ': no control character');
		pg_assert_true(mb_check_encoding($file, 'UTF-8'), $which . ': whole UTF-8');
		pg_assert_contains('SUMMARY:Open day', $file, $which . ': the rest of the name stands');
		pg_assert_contains("\r\nLOCATION:Hall A\r\n", $file, $which . ': the rest of the place stands');
		pg_assert_contains("Tour and\ttea ok", $file, $which . ': the tab stands');
	}
}

// The escape: the four signs, one break for the three line ends.
function test_ics_text_escapes()
{
	pg_assert_same('a\\\\b\\;c\\,d\\ne', pg_ics_text("a\\b;c,d\ne"));
	pg_assert_same('one\\ntwo\\nthree', pg_ics_text("one\r\ntwo\rthree"));
	pg_assert_same('Şükrü: "ödeme"', pg_ics_text('Şükrü: "ödeme"'));
	pg_assert_same('', pg_ics_text(null));
}

// The fold: at 75 bytes, a continuation's space counted, no letter cut,
// wherever a two-byte letter or a four-byte sign falls on the edge.
function test_ics_text_fold()
{
	pg_assert_same(str_repeat('a', 75), pg_ics_fold(str_repeat('a', 75)), '75 bytes stay one line');
	pg_assert_same(str_repeat('a', 75) . "\r\n a", pg_ics_fold(str_repeat('a', 76)));
	pg_assert_same(str_repeat('a', 75) . "\r\n " . str_repeat('a', 74) . "\r\n a", pg_ics_fold(str_repeat('a', 150)));
	pg_assert_same(str_repeat('a', 74) . "\r\n ğ", pg_ics_fold(str_repeat('a', 74) . 'ğ'));

	for ($before = 0; $before < 80; $before++) {
		$line = str_repeat('a', $before) . str_repeat('ğ🎉', 40);
		$folded = pg_ics_fold($line);

		pg_assert_same($line, str_replace("\r\n ", '', $folded), 'unfolds to the line');

		foreach (explode("\r\n", $folded) as $part) {
			pg_assert_true((strlen($part) <= 75) && mb_check_encoding($part, 'UTF-8'), 'whole letters within 75 bytes');
		}
	}

	// A line that is not UTF-8 is still folded, and ends.
	pg_assert_same("SUMMARY:" . str_repeat("\x80", 100), str_replace("\r\n ", '', pg_ics_fold("SUMMARY:" . str_repeat("\x80", 100))));
}

// One pair in the product: no writer carries its own.
function test_ics_text_is_the_only_pair()
{
	foreach (array('includes/fn/calendar.php', 'includes/fn/booking_messages.php', 'includes/workspace/calendar_feed.php') as $path) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);

		pg_assert_true(strpos($source, "/includes/fn/ics_text.php'") !== false, $path . ' loads the pair');
		pg_assert_true(strpos($source, "array_map('pg_ics_fold', \$lines)") !== false, $path . ' folds with it');
		pg_assert_same(0, preg_match('/function \w*ics_(text|escape|fold)\(/', $source), $path . ' has none of its own');
	}
}
