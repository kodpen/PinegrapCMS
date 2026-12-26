<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that no ready text of the software promises a number of return
 * days: the texts of the designer's ready blocks (every block family file
 * and the core script) and of the Artifact Canvas's ready designs. They are
 * copied into a page or a picture as plain text and cannot follow the
 * shop's own return period.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php');

// Whether a text speaks of giving goods back.
function ready_texts_return_days_test_gives_back($text)
{
	return (bool) preg_match('/\b(returns?|returned|returning|exchanges?|exchanged|swap|refunds?|refunded|money[ -]back|withdraw|(send|sent|bring|give|ship)\b[^.?!]*\bback|chang(e|ed|ing) (it|them|your mind|their mind))\b/i', $text);
}

// Whether a text names a length of time, in figures or in words.
function ready_texts_return_days_test_names_days($text)
{
	$number = '\d+|an?|one|two|three|four|five|six|seven|eight|nine|ten|twelve|fourteen|fifteen|twenty|thirty|forty|sixty|ninety|hundred';

	return (bool) preg_match('/\b(' . $number . ')[ -]((full|whole|working|business|calendar)[ -])?(days?|weeks?|months?|nights?|fortnight)\b/i', $text);
}

// The _sdT() texts of one script, unescaped.
function ready_texts_return_days_test_script_texts($file)
{
	preg_match_all("/_sdT\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", (string) pg_test_read_source($file), $found);

	return array_values(array_unique(array_map('stripslashes', $found[1])));
}

function ready_texts_return_days_test_promises(array $texts)
{
	return array_values(array_filter($texts, function ($text) {
		return ready_texts_return_days_test_gives_back($text) && ready_texts_return_days_test_names_days($text);
	}));
}

// The ready texts, by where they stand.
function ready_texts_return_days_test_sources()
{
	$sources = array();
	foreach (glob(PG_FUNCTIONS_DIR . '/assets/js/style_designer_blocks_*.js') as $file) {
		if (substr($file, -7) !== '.min.js') {
			$sources[basename($file)] = ready_texts_return_days_test_script_texts($file);
		}
	}
	$sources['ready designs'] = pg_tr_hold_language('en', function () {
		return array_values(pg_image_editor_strings_starts());
	});

	return $sources;
}

// The reader sees each wording it is there for, and leaves other days alone.
function test_ready_texts_return_days_reader_knows_a_promise()
{
	$promises = array(
		'Returns within 30 days', '30 days to return', '30 days for them to change it', 'Send it back within two weeks.',
		'Fourteen days to change your mind.', 'A 100-night trial with your money back.', 'Free exchanges for a month',
	);
	pg_assert_same($promises, ready_texts_return_days_test_promises($promises));
	pg_assert_same(array(), ready_texts_return_days_test_promises(array(
		'Easy returns', '14 days unlimited, no credit card needed.', '3 weeks', 'eBooks return by themselves',
		'An average delivery time of 22 days.',
	)));
}

function test_ready_blocks_and_designs_promise_no_number_of_return_days()
{
	$sources = ready_texts_return_days_test_sources();
	pg_assert_true(count($sources) > 40, 'the block family files are read');
	foreach ($sources as $name => $texts) {
		pg_assert_true(count($texts) > 5, $name . ' has texts');
		pg_assert_same(array(), ready_texts_return_days_test_promises($texts), $name);
	}
}

// The core script's own blocks and samples. Two texts there are no ready
// text: what staff wrote to one buyer, drawn only on the canvas, and the
// checkout's order terms, which have a test of their own.
function test_core_designer_texts_promise_no_number_of_return_days()
{
	$texts = ready_texts_return_days_test_script_texts(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(count($texts) > 1000, 'the core script is read');
	pg_assert_same(array(), array_values(array_diff(ready_texts_return_days_test_promises($texts), array(
		'Please send it back within 14 days.',
		'Digital products cannot be returned once downloaded. For physical products you have the right to withdraw within 14 days of delivery.',
	))));
}

// A translation brings no number of its own.
function test_ready_return_texts_name_no_number_in_any_language()
{
	$texts = array();
	foreach (ready_texts_return_days_test_sources() as $list) {
		$texts = array_merge($texts, array_filter($list, 'ready_texts_return_days_test_gives_back'));
	}
	$texts = array_values(array_unique($texts));
	pg_assert_true(in_array('Easy returns', $texts, true), 'the return texts are found');
	foreach (array('tr', 'de', 'es', 'fr') as $language) {
		pg_tr_hold_language($language, function () use ($texts, $language) {
			foreach ($texts as $text) {
				$shown = lang($text);
				pg_assert_true($shown !== $text, $language . ' has: ' . $text);
				pg_assert_false((bool) preg_match('/\d/', $shown), $language . ': ' . $shown);
			}
		});
	}
}
