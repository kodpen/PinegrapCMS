<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The search box of the contact groups card on Add Contact and Edit Contact
 * (assets/js/pg_contact_groups.js): a group's name is put in the cell in
 * lower case by PHP (mb_strtolower, which turns İ into i + U+0307), and the
 * typed words must meet it with Turkish letters folded on both sides.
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

/**
 * Runs window.pgContactGroupMatches() in Node for each pair of a group name
 * (as the cell carries it) and typed words, with the panel's pgFoldTR loaded
 * from backend.src.js. Null when Node cannot run.
 *
 * @param array $pairs array(array(name, typed), ...)
 * @return array|null one bool a pair
 */
function contact_groups_search_test_node($pairs)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$backend = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	pg_assert_true((bool) preg_match('/window\.pgFoldTR = function[\s\S]*?\n\};/', $backend, $fold), 'backend.src.js defines window.pgFoldTR');

	$script = "var window = {}; var document = { readyState: 'loading', addEventListener: function () {} };\n"
		. $fold[0] . "\n"
		. pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_contact_groups.js') . "\n"
		. 'var pairs = ' . json_encode($pairs, JSON_UNESCAPED_UNICODE) . ";\n"
		. 'console.log(JSON.stringify(pairs.map(function (p) { return window.pgContactGroupMatches(p[0], p[1]); })));';

	$file = @tempnam(sys_get_temp_dir(), 'pgcg');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_contact_groups_search_folds_turkish_letters()
{
	// The cell's name as contact_form.php writes it.
	$cell = function ($name) {
		return mb_strtolower($name, 'UTF-8');
	};

	$result = contact_groups_search_test_node(array(
		array($cell('İstanbul Bayileri'), 'ist'),
		array($cell('İstanbul Bayileri'), 'İst'),
		array($cell('Işıklar Mahallesi'), 'ışık'),
		array($cell('Işıklar Mahallesi'), 'isik'),
		array($cell('Şube Çalışanları'), 'sube cal'),
		array($cell('Mailing List'), 'LIST'),
		array($cell('Mailing List'), '  '),
		array($cell('Mailing List'), 'topic'),
	));

	if ($result === null) {
		return;
	}

	pg_assert_same(array(true, true, true, true, true, true, true, false), $result, 'Turkish letters meet on both sides; blank words show every group; other words do not match');
}
