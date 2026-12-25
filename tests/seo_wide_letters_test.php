<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The length of a title and of a description: a wide letter (Unicode East
 * Asian Width W or F) takes the place of two. The score (PHP) and the live
 * counter (script) hold one list and give one number.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/seo.php');

function seo_wide_letters_test_samples()
{
	return array(
		array('Plain title', 11),
		array('Çığ öşü', 7),
		array('東京', 4),
		array('東京 tea', 8),
		array('한국어', 6),
		array('ภาษาไทย', 7),
		// Full-width and half-width forms of one letter.
		array('ＡB', 3),
		array('ｱｲｳ', 3),
		array('アイウ', 6),
		// A combining mark counts once, as before; the kana voice mark is wide.
		array("e\u{0301}", 2),
		array("か\u{3099}", 4),
		array('😀', 2),
		// Two code points with a joiner between them.
		array("👩\u{200D}💻", 5),
		// Of neutral width in Unicode.
		array('❤', 1),
		array('', 0),
		array("\u{20000}", 2),
	);
}

function test_seo_wide_letters_count_twice()
{
	foreach (seo_wide_letters_test_samples() as $sample) {
		pg_assert_same($sample[1], pg_seo_text_length($sample[0]), json_encode($sample[0]));
	}
}

function test_seo_wide_letters_script_holds_the_same_list()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');

	pg_assert_same(1, preg_match('/var PG_SEO_WIDE =\s*((?:\'[0-9A-F \-]+\'[\s+]*)+);/', $source, $found), 'the script has a list');
	pg_assert_same(pg_seo_wide_letters(), preg_replace('/\'[\s+]*\'|\'/', '', trim($found[1] ?? '')));
}

function test_seo_wide_letters_script_counts_the_same()
{
	if (!function_exists('exec')) {
		return;
	}

	exec('node --version 2>&1', $lines, $code);

	if ($code !== 0) {
		return;
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$from = (int) strpos($source, 'var PG_SEO_WIDE');
	$body = substr($source, $from, (int) strpos($source, 'function initSeoCounters(', $from) - $from);
	$texts = array_column(seo_wide_letters_test_samples(), 0);

	// The first and last letter of every range, and their neighbours.
	foreach (explode(' ', pg_seo_wide_letters()) as $range) {
		$ends = array_map('hexdec', explode('-', $range));

		foreach (array($ends[0] - 1, $ends[0], end($ends), end($ends) + 1) as $code_point) {
			if ($code_point <= 0x10FFFF) {
				$texts[] = mb_convert_encoding(pack('N', $code_point), 'UTF-8', 'UTF-32BE');
			}
		}
	}

	$file = tempnam(sys_get_temp_dir(), 'pgseo');
	file_put_contents($file, $body . "\nconsole.log(JSON.stringify(" . json_encode($texts) . '.map(pgSeoMeasuredLength)));');
	exec('node ' . escapeshellarg($file) . ' 2>&1', $answer);
	unlink($file);

	pg_assert_same(array_map('pg_seo_text_length', array_map(function ($text) {
		return trim($text);
	}, $texts)), json_decode(implode('', $answer), true));
}

function test_seo_wide_letters_in_the_score()
{
	$checks = function ($title) {
		$analysis = pg_seo_evaluate_meta(pg_seo_normalize_entity('page', array('page_id' => 1, 'page_title' => $title, 'page_meta_description' => $title)), array('site_title' => ''));

		return array_column($analysis['analysis']['checks'] ?? $analysis['analysis'], null, 'c');
	};
	$wide = $checks(str_repeat('東', 27));
	$latin = $checks(str_repeat('a', 54));

	pg_assert_same(array('len' => 54, 'wide' => 1), $wide['title_length']['d'] ?? null);
	pg_assert_same('ok', $wide['title_length']['s'] ?? null, '27 wide letters fill the space of 54');
	pg_assert_same(array('len' => 54), $latin['title_length']['d'] ?? null);
	pg_assert_same(54, $wide['desc_length']['d']['len'] ?? null);
}

function test_seo_wide_letters_are_explained()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$line = 'A wide letter (Chinese, Japanese, Korean) counts as two, and so do most emoji.';

	pg_assert_contains("pgLang('" . $line . "')", $source, 'under the counter');
	pg_assert_contains("'" . $line . "' => lang(", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/output.php'), 'in the panel\'s language');
	pg_assert_same(lang($line), pg_seo_wide_letters_line());
}
