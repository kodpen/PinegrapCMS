<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The File Manager's delete window and the typed word: a move of plain files
 * to the Recycle Bin is confirmed by the button alone; a folder, a page, a
 * short link, a product or a product group in the selection, and a delete
 * that skips the bin, still ask for the word; emptying the bin never does.
 * The decision, needsWord(), is run under node; the three places that read
 * it are pinned by their source.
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

// One function of the screen's script, up to the next one at the same indent.
function explorer_bin_word_function($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');
	$start = strpos($source, "\n    function " . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\n    function ", $start + 1);

	return ($end === false) ? substr($source, $start) : substr($source, $start, $end - $start);
}

// The box, the button and the answer's check all read needsWord().
function test_explorer_bin_word_read_in_three_places()
{
	$open = explorer_bin_word_function('openDeleteSelectionModal');
	$run = explorer_bin_word_function('runSelectionDelete');

	pg_assert_contains('var askWord = needsWord(selected, mode);', $open, 'the box is drawn by the decision');
	pg_assert_contains('if (askWord) {', $open, 'the box');
	pg_assert_contains('confirmButton.disabled = askWord;', $open, 'the button is enabled at once without the box');
	pg_assert_contains('(wordInput || confirmButton).focus();', $open, 'the button takes the focus without the box');
	pg_assert_contains('needsWord(plan.items, plan.mode)', $run, 'the answer is checked by the decision');
	pg_assert_true(strpos($open, "mode !== 'purge'") === false, 'no second rule beside the decision');
}

// The decision by mode and by kind, alone and mixed.
function test_explorer_bin_word_decision()
{
	$decision = explorer_bin_word_function('needsWord');

	pg_assert_true($decision !== '', 'needsWord() is found');

	if (!function_exists('exec')) {
		return;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$cases = array(
		'one file to the bin'          => array(array(array('kind' => 'file')), 'bin', false),
		'files to the bin'             => array(array(array('kind' => 'file'), array('kind' => 'file')), 'bin', false),
		'a folder to the bin'          => array(array(array('kind' => 'folder')), 'bin', true),
		'a file and a folder'          => array(array(array('kind' => 'file'), array('kind' => 'folder')), 'bin', true),
		'a page to the bin'            => array(array(array('kind' => 'page')), 'bin', true),
		'a file and a page'            => array(array(array('kind' => 'file'), array('kind' => 'page')), 'bin', true),
		'a short link to the bin'      => array(array(array('kind' => 'file', 'short_link' => 7)), 'bin', true),
		'a file and a short link'      => array(array(array('kind' => 'file'), array('kind' => 'file', 'short_link' => 7)), 'bin', true),
		'a product to the bin'         => array(array(array('kind' => 'product')), 'bin', true),
		'a product group to the bin'   => array(array(array('kind' => 'group')), 'bin', true),
		'files deleted for good'       => array(array(array('kind' => 'file'), array('kind' => 'file')), 'hard', true),
		'files emptied from the bin'   => array(array(array('kind' => 'file'), array('kind' => 'folder')), 'purge', false),
		'nothing to the bin'           => array(array(), 'bin', true),
	);

	$script = $decision . "\n"
		. 'var cases = ' . json_encode(array_values($cases)) . ';'
		. 'process.stdout.write(JSON.stringify(cases.map(function (c) { return needsWord(c[0], c[1]); })));';

	$file = tempnam(sys_get_temp_dir(), 'pgword') . '.js';
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $out));

	$result = json_decode(implode("\n", $out), true);
	$i = 0;

	foreach ($cases as $label => $case) {
		pg_assert_same($case[2], $result[$i], $label);
		$i++;
	}
}
