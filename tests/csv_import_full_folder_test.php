<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a CSV import while the temporary folder is full: a file whose
 * copy (UTF-16, Windows-1254, lone CR line breaks) does not fit is refused
 * with the reason, never read as an empty or a cut-off one. The files are read
 * in a process that runs out of space (tests/helpers/full_disk.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/full_disk.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/supplier_feed_screen.php');

// Files of 2,000 long rows, over the 2 MB php://temp keeps in memory, by the copy
// each needs; 'utf8' needs none.
function csv_full_folder_test_files($folder)
{
	$rows = '';

	for ($i = 1; $i <= 2000; $i++) {
		$rows .= $i . ";Güral;" . str_repeat('ş', 1600) . "\n";
	}

	$text = "code;name;note\n" . $rows;
	$files = array(
		'utf8'    => $text,
		'win1254' => mb_convert_encoding($text, 'Windows-1254', 'UTF-8'),
		'utf16'   => "\xFF\xFE" . mb_convert_encoding($text, 'UTF-16LE', 'UTF-8'),
		'cr'      => str_replace("\n", "\r", $text),
	);
	$paths = array();

	foreach ($files as $name => $bytes) {
		$paths[$name] = $folder . '/' . $name . '.csv';
		file_put_contents($paths[$name], $bytes);
	}

	return $paths;
}

function test_csv_full_folder_copy_is_refused()
{
	$folder = pg_test_full_disk_folder();
	$paths = csv_full_folder_test_files($folder);

	$code = '$out = array();
		foreach (array_slice($argv, 1) as $path) {
			$error = "unset";
			$handle = pg_csv_open($path, $error);
			$rows = 0;
			while ($handle && (fgetcsv($handle, 0, ";", "\"", "\\\\") !== false)) { $rows++; }
			$out[basename($path, ".csv")] = array($handle ? $rows : false, $error);
		}
		echo json_encode($out);';

	$refused = array('utf8' => array(2001, ''), 'win1254' => array(false, 'write'), 'utf16' => array(false, 'write'), 'cr' => array(false, 'write'));
	$whole = array_fill_keys(array_keys($paths), array(2001, ''));

	// Nothing fits, less than the first 2 MB fits, a part past them fits.
	foreach (array(8, 1024, 3000) as $kilobytes) {
		$answer = pg_test_full_disk_run($code, array_values($paths), $kilobytes);

		if ($answer !== null) {
			pg_assert_same($refused, $answer, $kilobytes . ' KB of room');
		}
	}

	$answer = pg_test_full_disk_run($code, array_values($paths), 100000);

	if ($answer !== null) {
		pg_assert_same($whole, $answer, 'room enough');
	}

	pg_test_full_disk_clean($folder);
}

// The readers behind the tracking number import and the supplier feeds.
function test_csv_full_folder_readers_give_the_reason()
{
	$folder = pg_test_full_disk_folder();
	$paths = csv_full_folder_test_files($folder);

	$answer = pg_test_full_disk_run('require_once PG_FUNCTIONS_DIR . "/includes/fn/supplier_feed.php"; require_once PG_FUNCTIONS_DIR . "/includes/fn/shipping_import.php"; $error = ""; $read = pg_shipping_import_read_file($argv[1], 100, $error);
		echo json_encode(array($read, $error, pg_supplier_feed_read($argv[1], "csv", "", array(), 10)));', array($paths['win1254']));

	if ($answer !== null) {
		pg_assert_same(array(null, 'write', array('records' => array(), 'cursor' => null, 'error' => 'write')), $answer);
	}

	pg_test_full_disk_clean($folder);

	pg_assert_same('The server could not write a temporary file.', pg_supplier_feed_error_text('write'));
	pg_assert_same('The server could not write a temporary file.', pg_csv_open_message('write'));
	pg_assert_same('The file could not be read.', pg_csv_open_message('open'));

	$error = '';
	pg_assert_same(false, pg_csv_open($folder . '/missing.csv', $error));
	pg_assert_same('open', $error);
}

// A caller that reads on with a refused handle is stopped with the reason at
// the header line: fgetcsv() of false is a server error on PHP 8, and before
// it a null that a loop waiting for false never ends on.
function test_csv_full_folder_refused_handle_stops_the_import()
{
	// The call with a value answers the new one, so the old is read first.
	$was = pg_error_throws();
	pg_error_throws(true);
	$message = '';

	try {
		pg_csv_read_separator(false);
	} catch (RuntimeException $e) {
		$message = $e->getMessage();
	}

	pg_error_throws($was);
	pg_assert_same($was, pg_error_throws(), 'the setting is put back');
	pg_assert_true(strpos($message, 'The server could not write a temporary file.') === 0, $message);
}

// The Translations screen's import holds the posted text in memory: a UTF-8
// or UTF-16 file is read whole without the temporary folder, and a file that
// has to be copied there (Windows-1254) is refused with the reason when it
// does not fit. None is read in part, over 2 MB or under it.
function test_csv_full_folder_translations_are_whole_or_refused()
{
	$folder = pg_test_full_disk_folder();
	$paths = array();

	foreach (array('small' => 20, 'large' => 2000) as $size => $count) {
		$text = "hash;translation\n" . str_repeat('not-a-hash;' . str_repeat('ş', 1600) . "\n", $count);
		$files = array(
			'utf8'       => $text,
			'cr'         => str_replace("\n", "\r", $text),
			'utf16le'    => "\xFF\xFE" . mb_convert_encoding($text, 'UTF-16LE', 'UTF-8'),
			'utf16be'    => "\xFE\xFF" . mb_convert_encoding($text, 'UTF-16BE', 'UTF-8'),
			'win1254'    => mb_convert_encoding($text, 'Windows-1254', 'UTF-8'),
			'no_mark_le' => mb_convert_encoding($text, 'UTF-16LE', 'UTF-8'),
			'no_mark_be' => mb_convert_encoding($text, 'UTF-16BE', 'UTF-8'),
		);

		foreach ($files as $name => $bytes) {
			$paths[$size . '_' . $name] = $folder . '/' . $size . '_' . $name . '.csv';
			file_put_contents($paths[$size . '_' . $name], $bytes);
		}
	}

	// Each row has a bad hash, so the rows read are the rows rejected.
	$code = 'foreach (array("store", "engines", "context", "jobs") as $part) { require_once PG_FUNCTIONS_DIR . "/includes/translate/" . $part . ".php"; }
		$out = array();
		foreach (array_slice($argv, 1) as $path) {
			$summary = pg_tr_csv_import("tr", file_get_contents($path));
			$out[basename($path, ".csv")] = array($summary["rejected"], $summary["error"]);
		}
		echo json_encode($out);';

	$write = 'The server could not write a temporary file.';
	$columns = 'The file has no hash and translation columns. Import a file the Export CSV button wrote.';
	$expected = array();

	foreach (array('small' => 20, 'large' => 2000) as $size => $count) {
		foreach (array('utf8', 'cr', 'utf16le', 'utf16be', 'win1254') as $name) {
			$expected[$size . '_' . $name] = array($count, '');
		}

		// UTF-16 without its mark cannot be told from other bytes.
		$expected[$size . '_no_mark_le'] = array(0, $columns);
		$expected[$size . '_no_mark_be'] = array(0, $columns);
	}

	foreach (array(8, 1024, 3000, 100000) as $kilobytes) {
		$answer = pg_test_full_disk_run($code, array_values($paths), $kilobytes);

		if ($answer === null) {
			continue;
		}

		foreach ($expected as $name => $want) {
			$got = isset($answer[$name]) ? $answer[$name] : $answer;

			// A file that is not UTF-8 is copied, so past 2 MB it needs room.
			if (($kilobytes < 100000) && ($name === 'large_win1254')) {
				$want = array(0, $write);
			}

			pg_assert_same($want, $got, $name . ', ' . $kilobytes . ' KB of room');
		}
	}

	pg_test_full_disk_clean($folder);
}

// Each import screen looks at the handle before it reads on, so the refusal
// is said where the screen says its others.
function test_csv_full_folder_screens_check_the_handle()
{
	foreach (array('import_users.php', 'import_submitted_forms.php', 'import_email_campaign_profiles.php', 'import_contacts.php', 'import_products.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$open = strpos($source, 'pg_csv_open(');
		$check = strpos($source, 'if (!$handle)', (int) $open);
		$message = strpos($source, 'pg_csv_open_message($open_error)', (int) $open);
		$read = strpos($source, 'pg_csv_read_separator($handle)', (int) $open);

		pg_assert_true($open && $check && $message && ($check < $message) && ($message < $read), $file);
	}
}
