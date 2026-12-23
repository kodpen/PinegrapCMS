<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The site chat's text follows the browser's text size: every font size of
 * the #pg-chat-site style block in chat.php is max(px, rem) with the two
 * equal at a 16 px root, the boxes that hold text likewise, and the message
 * box grows up to its own max-height in chat_site.*.js.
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

// The style block of the site chat.
function chat_site_text_size_block()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/chat.php');
	$start = strpos($source, '<div id="pg-chat-site"');
	$end = ($start === false) ? false : strpos($source, '</style>', $start);

	return ($end === false) ? '' : substr($source, $start, $end - $start);
}

// The declarations of the first rule of a class in the block.
function chat_site_text_size_rule($selector)
{
	preg_match('/#pg-chat-site \.' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/', chat_site_text_size_block(), $match);

	return isset($match[1]) ? $match[1] : '';
}

function test_chat_site_font_sizes_follow_the_browser()
{
	preg_match_all('/font-size:\s*([^;!]+?)\s*!important/', chat_site_text_size_block(), $matches);
	pg_assert_true(count($matches[1]) > 20, 'the font sizes are found');

	foreach ($matches[1] as $size) {
		$both = preg_match('/^max\(([\d.]+)px, ([\d.]+)rem\)$/', $size, $part);
		pg_assert_same(1, $both, $size . ' is max(px, rem)');

		if ($both) {
			pg_assert_same((float) $part[1], (float) $part[2] * 16, $size . ' is one size at a 16 px root');
		}
	}
}

function test_chat_site_boxes_grow_with_their_text()
{
	$window = chat_site_text_size_rule('pinegrap-chat-window');
	pg_assert_contains(' width: max(340px, 21.25rem)', $window);
	pg_assert_contains(' height: max(480px, 30rem)', $window);
	pg_assert_contains('max-width: calc(100vw - 32px)', $window);
	pg_assert_contains('max-height: calc(100vh - 110px)', $window);

	pg_assert_contains('max-height: max(96px, 6rem)', chat_site_text_size_rule('pinegrap-chat-composer textarea'));
	pg_assert_contains(' height: max(18px, 1.125rem)', chat_site_text_size_rule('pinegrap-chat-badge'));
	pg_assert_contains(' height: max(22px, 1.375rem)', chat_site_text_size_rule('pinegrap-chat-file-ext'));
	pg_assert_contains(' height: max(34px, 2.125rem)', chat_site_text_size_rule('pinegrap-chat-ava-letter'));
}

function test_chat_site_message_box_grows_to_its_own_ceiling()
{
	foreach (array('src' => array('autoGrow', 'textarea', 'setStyle'), 'min' => array('xe', 'V', 'ce')) as $kind => $names) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/chat_site.' . $kind . '.js');
		preg_match('/function ' . $names[0] . '\(\)\s*\{.*?(?=function )/s', $source, $match);
		$function = isset($match[0]) ? $match[0] : '';

		pg_assert_contains('parseFloat(window.getComputedStyle(' . $names[1] . ').maxHeight)', $function, $kind);
		pg_assert_true(preg_match('/min\(\w+,\s*96\)/', $function) !== 1, $kind . ': the ceiling is not a literal 96 px');
	}
}
