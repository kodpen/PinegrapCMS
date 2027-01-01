<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an erasure does with the content imports
 * (includes/fn/privacy_imports.php): the source keys, the uploaded files and
 * the same file imported again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_imports.php');

function privacy_imports_test_run()
{
	static $out = null;

	if ($out === null) {
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/import_sms_consent_run.php') . ' TR erased 2>&1', $lines);
		$out = json_decode(implode("\n", $lines), true);
		pg_assert_true(is_array($out) && isset($out['wix']), 'the run answers: ' . substr(implode("\n", $lines), 0, 800));
	}

	return $out;
}

function test_privacy_import_erased_key()
{
	$key = pg_import_erased_key('wix:email:ada@x.test', 'secret');

	pg_assert_same(1, preg_match('/^erased:[0-9a-f]{64}$/', $key), 'a prefix and a hash');
	pg_assert_same($key, pg_import_erased_key(' Wix:email:ADA@x.test ', 'secret'), 'case does not count, as in the database');
	pg_assert_true($key !== pg_import_erased_key('wix:email:ada@x.test', 'other'), 'it is keyed with the secret');
	pg_assert_same('', pg_import_erased_key('wix:email:ada@x.test', ''), 'none without a secret');
	pg_assert_same('', pg_import_erased_key('', 'secret'), 'none for no key');
}

// The same file after an erasure: the person's row is skipped, the others
// are as they were, and nothing of the import names the person.
function test_privacy_import_same_file_again()
{
	$out = privacy_imports_test_run();

	foreach (array('shopify', 'squarespace', 'wix') as $shop) {
		$seen = $out[$shop];
		pg_assert_true(in_array('ayse@example.com', $seen['first'], true) && in_array('john@example.com', $seen['first'], true), $shop . ': the first import makes both');
		$left = array_values(array_diff($seen['first'], array('ayse@example.com')));
		pg_assert_same($left, $seen['second']['people'], $shop . ': the second brings nobody back');
		pg_assert_same(array(0, 0), array(intval($seen['others']), intval($seen['swept'])), $shop . ': the hash stands on the import\'s own row and goes with its sweep');
		pg_assert_same($seen['first'], $seen['third'], $shop . ': after it the person is new to the site');
		pg_assert_false(strpos(json_encode($seen['second']['report']) . json_encode($seen['checked']), 'erased:') !== false, $shop . ': no report keeps the hash');
		pg_assert_same(0, intval($seen['second']['counts']['contact']['made']), $shop . ': nothing made');
		pg_assert_same(0, intval($seen['second']['consents']), $shop . ': no consent is written');

		$reasons = array_count_values(array_column($seen['second']['report']['lines'], 'reason'));
		pg_assert_same(1, intval($reasons["Not imported: the personal data of this row's person was erased on this site."] ?? 0), $shop . ': the report says why, once');

		foreach (array('the check' => $seen['checked'], 'the report' => $seen['second']['report'], 'the keys' => $seen['keys']) as $what => $kept) {
			$text = mb_strtolower(json_encode($kept, JSON_UNESCAPED_UNICODE), 'UTF-8');
			pg_assert_false(strpos($text, 'ayse@') !== false, $shop . ': ' . $what . ' has no address');
			pg_assert_false(strpos($text, 'ayşe') !== false, $shop . ': ' . $what . ' has no name');
		}

		pg_assert_same(count($seen['first']), count($seen['keys']), $shop . ': the import\'s own rows stay');
	}
}

// An import that waits, or was stopped between two parts, leaves the
// person out, says so once and names nobody, not in a line written before.
function test_privacy_import_waiting_and_paused()
{
	foreach (array_intersect_key(privacy_imports_test_run(), array('shopify' => 1, 'squarespace' => 1, 'wix' => 1)) as $shop => $seen) {
		pg_assert_same($seen['names'], $seen['marked'], $shop . ': the two that go on are marked, the finished one is not');
		pg_assert_same('Ayşe Demir', $seen['named'], $shop . ': the line named the person before');
		pg_assert_same(array('john@example.com'), $seen['paused']['people'], $shop . ': the stopped one makes the other alone');
		pg_assert_same('Deleted customer', $seen['paused']['report']['lines'][0]['title'], $shop . ': the line written before names nobody');
		pg_assert_same(array('john@example.com'), $seen['waiting']['people'], $shop . ': the waiting one makes the other alone');
		pg_assert_same(1, intval($seen['waiting']['report']['counted']['erased']), $shop . ': one row');
		pg_assert_same(0, intval($seen['waiting']['consents']), $shop . ': no answer of theirs is written');
		pg_assert_same(1, preg_match('/^[0-9a-f]{64}\n$/D', $seen['waiting']['mark']), $shop . ': the mark is one digest');
		pg_assert_false($seen['mark_after_discard'], $shop . ': it goes with the upload');

		$text = mb_strtolower(json_encode(array($seen['paused'], $seen['waiting'], $seen['waiting_check']), JSON_UNESCAPED_UNICODE), 'UTF-8');
		pg_assert_false((strpos($text, 'ayse@') !== false) || (strpos($text, 'ayşe') !== false), $shop . ': neither the check nor a report has the name or the address');
	}
}

function test_privacy_import_files()
{
	foreach (array_intersect_key(privacy_imports_test_run(), array('shopify' => 1, 'squarespace' => 1, 'wix' => 1)) as $shop => $seen) {
		pg_assert_same(array('items' => 1, 'files' => array('one'), 'waits' => array('waits'), 'runs' => array('runs')), $seen['scope'], $shop . ': the finished import\'s file goes, a longer address is somebody else\'s');
		pg_assert_same(array(1, true), array(intval($seen['counted']), $seen['before']), $shop . ': counting deletes nothing');
		pg_assert_same(array('one' => false, 'place' => false, 'other' => true, 'waits' => true, 'runs' => true), $seen['files'], $shop . ': only a finished import loses its files');
		pg_assert_same(0, intval($seen['again_scope']), $shop . ': a second erasure finds no key left');
	}
}

function test_privacy_import_rows_by_line_account_and_address()
{
	$out = privacy_imports_test_run();
	$keys = array();

	foreach ($out['rows'] as $row) {
		$keys[intval($row['id'])] = strncmp($row['source_key'], 'erased:', 7) === 0;
	}

	pg_assert_same(array(1 => true, 2 => true, 3 => true, 4 => false), $keys, 'by the contact, by the account and by the address; nobody else\'s');
	pg_assert_true($out['author'], 'an author is known again');
}

// Past the 30 days an author's row was kept for the account alone, so the
// erasure takes it whole; a younger import keeps the hash until then.
function test_privacy_import_old_author_row_goes_with_the_erasure()
{
	$out = privacy_imports_test_run();

	pg_assert_same(array(2 => 'erased:', 3 => 'erased:', 4 => 'http://'), $out['old_author'], 'the old row of the erased author alone is gone');
}

// An address that lies across two pieces of the file is found, a longer one
// that begins with it is not.
function test_privacy_import_file_is_read_in_pieces()
{
	$pattern = '/(?<![A-Za-z0-9._%+-])(?:ada@x\.test)(?![A-Za-z0-9-]|\.[A-Za-z0-9])/i';
	$holds = function ($text, $piece) use ($pattern) {
		$file = fopen('php://temp', 'w+b');
		fwrite($file, $text);
		rewind($file);
		$found = pg_privacy_import_file_holds($file, $pattern, $piece);
		fclose($file);

		return $found;
	};

	foreach (array(3, 7, 10, 11, 64) as $piece) {
		pg_assert_true($holds('name,ADA@x.test,1', $piece), 'in pieces of ' . $piece);
		pg_assert_true($holds('name,ada@x.test', $piece), 'at the end, in pieces of ' . $piece);
		pg_assert_false($holds('ada@x.test.tr,bada@x.test,ada@x.testing', $piece), 'longer ones, in pieces of ' . $piece);
	}

	pg_assert_true($holds(implode("\0", str_split(',ada@x.test,')) . "\0", 1024), 'two bytes a character');
	pg_assert_false($holds('', 1024), 'an empty file');
	pg_assert_true($holds(str_repeat('x,', 3000) . 'ada@x.test' . str_repeat(',y', 3000), 512), 'far into the file');
}
