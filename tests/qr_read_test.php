<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The QR code reader (assets/js/pg_qr_read.js): what pg_qr_matrix() draws and
 * what other makers draw is read back from pictures as a camera sees them,
 * and a picture never gives a wrong text. The pictures are drawn and read in
 * Node (tests/helpers/qr_read_run.js). Where Node cannot run those tests
 * pass without a check, as every test that needs Node does, and only the
 * source check runs; CI has Node.
 *
 * tests/fixtures/qr_read/other_makers.json holds codes drawn by another
 * generator (segno 1.6.6), a bit a module, row after row: modes, masks and
 * character sets pg_qr_matrix() does not use.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/qr.php');
require_once(PG_FUNCTIONS_DIR . '/includes/qrcode/qrcode.php');

// A code of exactly this version, full of text, by the product's generator.
function qr_read_test_code($version, $level)
{
	$levels = array(
		'L' => QR_ERROR_CORRECT_LEVEL_L,
		'M' => QR_ERROR_CORRECT_LEVEL_M,
		'Q' => QR_ERROR_CORRECT_LEVEL_Q,
		'H' => QR_ERROR_CORRECT_LEVEL_H);
	$length = ($version < 10) ? -2 : -3;

	foreach (QRRSBlock::getRSBlocks($version, $levels[$level]) as $block) {
		$length += $block->getDataCount();
	}

	$text = '';

	for ($i = 0; $i < $length; $i++) {
		$text .= chr(33 + ((($i * 37) + ($length * 5)) % 90));
	}

	// Longer than what pg_qr_matrix() takes: drawn by its generator directly.
	$rows = ($length > pg_qr_max_length()) ? qr_read_test_rows($text, $version, $levels[$level], QR_MODE_8BIT_BYTE) : pg_qr_matrix($text, $level);

	return array('text' => $text, 'version' => $version, 'level' => $level, 'rows' => $rows);
}

// The generator's own code of a version and a mode, whatever the length.
function qr_read_test_rows($text, $version, $correction, $mode)
{
	$qr = new QRCode();
	$qr->setTypeNumber($version);
	$qr->setErrorCorrectLevel($correction);
	$qr->addData($text, $mode);
	$qr->make();
	$rows = array();

	for ($y = 0; $y < $qr->getModuleCount(); $y++) {
		for ($x = 0; $x < $qr->getModuleCount(); $x++) {
			$rows[$y][$x] = $qr->isDark($y, $x) ? 1 : 0;
		}
	}

	return $rows;
}

function qr_read_test_codes($versions, $levels = array('L', 'M', 'Q', 'H'))
{
	$codes = array();

	foreach ($versions as $version) {
		foreach ($levels as $level) {
			$codes[] = qr_read_test_code($version, $level);
		}
	}

	return $codes;
}

// Runs one part of the helper on these codes and checks that nothing was
// wrong. Null when Node cannot run.
function qr_read_test_run($part, $codes)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);
	$file = ($status === 0) ? @tempnam(sys_get_temp_dir(), 'pgqrread') : false;

	if ($file === false) {
		return null;
	}

	file_put_contents($file, json_encode($codes));

	$out = array();
	@exec('node ' . escapeshellarg(__DIR__ . '/helpers/qr_read_run.js') . ' ' . escapeshellarg($part)
		. ' ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	$result = ($status === 0) ? json_decode(implode("\n", $out), true) : null;

	if (!is_array($result)) {
		pg_assert_same('', implode("\n", $out), $part . ' ran');

		return array('faults' => array(), 'pictures' => 0, 'read' => 0);
	}

	pg_assert_same(array(), $result['faults'], $part);

	return $result;
}

function test_qr_read_every_version_and_level()
{
	$result = qr_read_test_run('every', qr_read_test_codes(range(1, 13)));

	if ($result !== null) {
		pg_assert_same(104, $result['read'], 'thirteen versions, four levels, upright and turned');
	}
}

// A volunteer poster's address with a long place name in Cyrillic or Arabic
// letters needs version 14 and up: the page never answered to it.
function test_qr_read_every_larger_version()
{
	foreach (array(range(14, 22), range(23, 31), range(32, 40)) as $versions) {
		$codes = array();

		foreach ($versions as $version) {
			$codes[] = qr_read_test_code($version, 'LMQH'[$version % 4]);
			$codes[] = qr_read_test_code($version, 'LMQH'[($version + 2) % 4]);
		}

		$result = qr_read_test_run('large', $codes);

		if ($result !== null) {
			pg_assert_same(18, $result['read'], 'nine versions, two levels, one upright and one turned');
		}
	}
}

// Digits and capitals have a longer count of their own from version 27 up.
function test_qr_read_digits_and_capitals_in_every_size()
{
	$codes = array();

	foreach (array(3, 16, 26, 27, 34) as $version) {
		$codes[] = array('text' => str_repeat('0123456789', 7), 'version' => $version, 'level' => 'M', 'rows' => qr_read_test_rows(str_repeat('0123456789', 7), $version, QR_ERROR_CORRECT_LEVEL_M, QR_MODE_NUMBER));
		$codes[] = array('text' => 'AZ09 $%*+-./:B', 'version' => $version, 'level' => 'H', 'rows' => qr_read_test_rows('AZ09 $%*+-./:B', $version, QR_ERROR_CORRECT_LEVEL_H, QR_MODE_ALPHA_NUM));
	}

	$result = qr_read_test_run('large', $codes);

	if ($result !== null) {
		pg_assert_same(10, $result['read'], 'five versions, two kinds of text');
	}
}

function test_qr_read_what_a_hand_and_a_room_do()
{
	$result = qr_read_test_run('hard', array(
		qr_read_test_code(1, 'M'),
		qr_read_test_code(2, 'L'),
		qr_read_test_code(4, 'Q'),
		qr_read_test_code(7, 'M'),
		qr_read_test_code(10, 'H')));

	if ($result !== null) {
		pg_assert_same(60, $result['read'], 'five codes, twelve ways');
	}
}

function test_qr_read_spoiled_corner()
{
	$result = qr_read_test_run('spoiled', qr_read_test_codes(array(1, 3, 6, 10), array('H')));

	if ($result !== null) {
		pg_assert_same(8, $result['read'], 'four codes, two ways');
	}
}

// The codes of tests/fixtures/qr_read/other_makers.json with their rows.
function qr_read_test_other_makers()
{
	$codes = json_decode((string) file_get_contents(__DIR__ . '/fixtures/qr_read/other_makers.json'), true);
	foreach ($codes as &$code) {
		$bits = '';

		foreach (str_split((string) hex2bin($code['bits'])) as $byte) {
			$bits .= sprintf('%08b', ord($byte));
		}

		$code['rows'] = array();

		foreach (str_split(substr($bits, 0, $code['size'] * $code['size']), $code['size']) as $row) {
			$code['rows'][] = array_map('intval', str_split($row));
		}
	}

	unset($code);

	return $codes;
}

function test_qr_read_codes_of_other_makers()
{
	$codes = qr_read_test_other_makers();
	$known = count(array_filter(array_column($codes, 'text'), 'is_string'));
	$result = qr_read_test_run('makers', $codes);

	if ($result !== null) {
		pg_assert_same(24, $known, 'codes with a text');
		pg_assert_same($known, $result['read'], 'read');
	}
}

// The code left out was found first, and the one beside it was not looked for.
function test_qr_read_a_code_beside_one_left_out()
{
	$codes = array(qr_read_test_code(1, 'M'));

	foreach (qr_read_test_other_makers() as $code) {
		if ($code['text'] === null) {
			$codes[] = $code;
		}
	}

	$result = qr_read_test_run('beside', $codes);

	if ($result !== null) {
		pg_assert_same(12, $result['read'], 'six codes left out, on either side');
	}
}

function test_qr_read_our_texts_in_many_scripts()
{
	$codes = array();

	foreach (array(
		'https://example.com/t/8F3K-22?lang=pt-BR&n=3',
		"Größe, Übergröße, Maß",
		"Çağrı, İğdır, Şişli: ₺1.250,50",
		'تذكرة الدخول رقم ٧',
		'入場券は七番です',
		"Билет № 7 🎟️",
		'0') as $text) {
		foreach (array('L', 'M', 'Q', 'H') as $level) {
			$rows = pg_qr_matrix($text, $level);
			$codes[] = array('text' => $text, 'version' => (count($rows) - 17) / 4, 'level' => $level, 'rows' => $rows);
		}
	}

	$result = qr_read_test_run('makers', $codes);

	if ($result !== null) {
		pg_assert_same(28, $result['read'], 'seven texts, four levels');
	}
}

function test_qr_read_camera_frames()
{
	$result = qr_read_test_run('frames', array(qr_read_test_code(3, 'M'), qr_read_test_code(10, 'M')));

	if ($result === null) {
		return;
	}

	pg_assert_same(4, $result['read'], 'two codes, two frame sizes');

	// Some thirty milliseconds here; the wide bound only stops a reader that
	// has become slow by its own work, whatever the machine is doing.
	foreach ($result['ms'] as $frame => $ms) {
		pg_assert_true($ms < 2000, $frame . ': ' . $ms . ' ms');
	}
}

function test_qr_read_damaged_never_wrong()
{
	$result = qr_read_test_run('damaged', qr_read_test_codes(array(1, 2, 3, 4)));

	if ($result !== null) {
		pg_assert_same(1200, $result['pictures']);
		pg_assert_true($result['read'] > 100, 'some are still read: ' . $result['read']);
		pg_assert_true($result['read'] < 900, 'and many are not: ' . $result['read']);
	}
}

function test_qr_read_nothing_in_a_picture_without_a_code()
{
	$result = qr_read_test_run('empty', array());

	if ($result !== null) {
		pg_assert_same(400, $result['pictures']);
	}
}

function test_qr_read_contract()
{
	$result = qr_read_test_run('contract', array(qr_read_test_code(2, 'M')));

	if ($result !== null) {
		pg_assert_same(array('text', 'version', 'level', 'mask', 'mirrored', 'inverted', 'corners'), $result['keys']);
	}
}

// Runs without Node too: the reader touches no page, camera or network.
function test_qr_read_is_pure()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_qr_read.js');
	$code = (string) preg_replace('~/\*[\s\S]*?\*/|^[ ]*//.*$~m', '', $source);

	pg_assert_contains('root.PgQrRead = api', $code);
	pg_assert_same(0, preg_match('~\b(document|navigator|fetch|XMLHttpRequest|localStorage|setTimeout|Worker|import|require)\b~', $code));
}
