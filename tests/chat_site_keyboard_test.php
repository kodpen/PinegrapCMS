<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source checks for the site chat bubble (chat_site.src.js and its
 * hand-kept chat_site.min.js) without a mouse: a picture opens as a link,
 * a list row opens with Enter or Space, the puzzle piece moves with the
 * arrow keys.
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

function chat_site_keyboard_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

// The text between two marks of a script, '' when either is missing.
function chat_site_keyboard_part($file, $from, $to)
{
	$source = chat_site_keyboard_source($file);
	$start = strpos($source, $from);
	$end = $start === false ? false : strpos($source, $to, $start + strlen($from));

	return $end === false ? '' : substr($source, $start, $end - $start);
}

function test_chat_site_picture_is_a_link()
{
	$image = chat_site_keyboard_part('chat_site.src.js', "if (attachment.kind === 'image') {", "if (attachment.kind === 'audio') {");
	pg_assert_contains("document.createElement('a')", $image, 'the picture sits in a link');
	pg_assert_contains('imageLink.href = attachment.url;', $image, 'to its address');
	pg_assert_contains("imageLink.target = '_blank';", $image, 'opened beside the page');
	pg_assert_contains("imageLink.rel = 'noopener';", $image, 'without a hold on the page');
	pg_assert_contains("image.alt = attachment.name || '';", $image, 'the picture\'s name names the link');
	pg_assert_contains('return imageLink;', $image, 'and the link is what is drawn');

	$min = chat_site_keyboard_part('chat_site.min.js', 'if("image"===e.kind){', 'if("audio"===e.kind)');
	pg_assert_contains('.href=e.url', $min, 'chat_site.min.js links to the address');
	pg_assert_contains('.target="_blank"', $min, 'chat_site.min.js opens it beside the page');
	pg_assert_contains('.rel="noopener"', $min, 'chat_site.min.js holds no opener');
}

function test_chat_site_opens_no_window_by_script()
{
	foreach (array('chat_site.src.js', 'chat_site.min.js') as $file) {
		pg_assert_true(strpos(chat_site_keyboard_source($file), 'window.open(') === false, $file . ' leaves opening to links');
	}
}

function test_chat_site_list_rows_open_from_the_keyboard()
{
	$row = chat_site_keyboard_part('chat_site.src.js', 'function listItem(', 'function renderUsers(');
	pg_assert_contains("item.setAttribute('role', 'button');", $row, 'a row is a button');
	pg_assert_contains("item.setAttribute('tabindex', '0');", $row, 'in the tab order');
	pg_assert_contains("event.key === 'Enter' || event.key === ' '", $row, 'opened by Enter and Space');
	pg_assert_contains('focusRow(key);', chat_site_keyboard_part('chat_site.src.js', 'function renderList(', 'function applyBootstrap('), 'a refresh keeps the focused row');

	$min = chat_site_keyboard_part('chat_site.min.js', 'function at(', 'function it(');
	pg_assert_contains('setAttribute("role","button")', $min, 'chat_site.min.js: a row is a button');
	pg_assert_contains('setAttribute("tabindex","0")', $min, 'chat_site.min.js: in the tab order');
	pg_assert_contains('"Enter"!==e.key&&" "!==e.key', $min, 'chat_site.min.js: opened by Enter and Space');
}

function test_chat_site_puzzle_piece_moves_with_the_arrow_keys()
{
	$keys = chat_site_keyboard_part('chat_site.src.js', "piece.addEventListener('keydown'", '// ── Poll');
	foreach (array('ArrowLeft', 'ArrowRight', 'Home', 'End', 'Enter') as $key) {
		pg_assert_contains("'" . $key . "'", $keys, $key . ' is answered');
	}
	pg_assert_contains('!event.repeat', $keys, 'the Enter still held from the send checks nothing');

	$source = chat_site_keyboard_source('chat_site.src.js');
	pg_assert_contains("piece.setAttribute('role', 'slider');", $source, 'the piece is a slider');
	pg_assert_contains("piece.setAttribute('aria-label', STR.captcha_hint", $source, 'named by the hint above it');

	$min = chat_site_keyboard_source('chat_site.min.js');
	pg_assert_contains('O.setAttribute("role","slider")', $min, 'chat_site.min.js: the piece is a slider');
	pg_assert_contains('O.addEventListener("keydown"', $min, 'chat_site.min.js: it answers keys');
}
