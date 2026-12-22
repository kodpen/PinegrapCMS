<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the place a picture without a width and height keeps before its
 * file arrives (pg_img_place_html() and its helpers, includes/fn/image.php):
 * which <img> tags of a finished page carry their file's size, how the size
 * is written, and what is left as it is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _test_img_place_size_of($src)
{
	return ($src === '/p.jpg') ? array(1200, 800) : null;
}

// The page around the markup, its head block taken out again.
function _test_img_place($body)
{
	$html = pg_img_place_html('<html><head></head><body>' . $body . '</body></html>', '_test_img_place_size_of');
	$html = str_replace(pg_img_place_head(), '', $html);

	return substr($html, strlen('<html><head></head><body>'), -strlen('</body></html>'));
}

function test_img_place_writes_the_files_size_into_the_style()
{
	$vars = '--pg-ratio:1200/800;--pg-size:1200px 800px';

	pg_assert_same('<img style="' . $vars . '" src="/p.jpg" alt="A">', _test_img_place('<img src="/p.jpg" alt="A">'), 'no style of its own');
	pg_assert_same('<img style="' . $vars . '" src="/p.jpg" />', _test_img_place('<img src="/p.jpg" />'), 'self-closing');
	pg_assert_same('<img src="/p.jpg" style="' . $vars . ';width:50%">', _test_img_place('<img src="/p.jpg" style="width:50%">'), 'before its own style, which stays');
	pg_assert_same("<img style='" . $vars . ";color:red' src='/p.jpg'>", _test_img_place("<img style='color:red' src='/p.jpg'>"), 'single quotes');
	pg_assert_same('<img style="' . $vars . '" src="/p.jpg" alt="a style=\'red\' width=5">', _test_img_place('<img src="/p.jpg" alt="a style=\'red\' width=5">'), 'words inside a value are no attributes');
	pg_assert_same('<img style="' . $vars . '" data-width="5" src="/p.jpg">', _test_img_place('<img data-width="5" src="/p.jpg">'), 'data-width is not width');
}

// The browser takes the size sizes names as the picture's own width when
// the candidates have a w descriptor.
function test_img_place_size_of_a_picture_with_a_srcset()
{
	$srcset = ' srcset="/p.jpg?w=480 480w, /p.jpg 1200w"';

	pg_assert_same(
		'<img style="--pg-ratio:1200/800;--pg-size:min(100vw,1200px) calc(min(100vw,1200px)*800/1200)" src="/p.jpg"' . $srcset . ' sizes="(max-width: 1200px) 100vw, 1200px">',
		_test_img_place('<img src="/p.jpg"' . $srcset . ' sizes="(max-width: 1200px) 100vw, 1200px">'), 'the window, at most the file');
	pg_assert_same(
		'<img style="--pg-ratio:1200/800;--pg-size:300px calc(300px*800/1200)" src="/p.jpg"' . $srcset . ' sizes="300px">',
		_test_img_place('<img src="/p.jpg"' . $srcset . ' sizes="300px">'), 'pixels');
	pg_assert_same(
		'<img style="--pg-ratio:1200/800" src="/p.jpg"' . $srcset . ' sizes="(min-width: 768px) 50vw, 90vw">',
		_test_img_place('<img src="/p.jpg"' . $srcset . ' sizes="(min-width: 768px) 50vw, 90vw">'), 'any other list: the ratio only');
}

function test_img_place_leaves_the_rest_as_written()
{
	foreach (array(
		'<img src="/p.jpg" width="600">' => 'a width',
		'<img src="/p.jpg" height="40">' => 'a height',
		'<img src="/p.jpg" style="aspect-ratio:1/1">' => 'its own ratio',
		'<img src="/logo.svg">' => 'a picture of unknown size',
		'<img src="^^__image_url^^">' => 'a token',
		'<img src="https://example.com/p.jpg">' => 'an address elsewhere',
		'<img alt="no address">' => 'no src',
		'<img src="/p.jpg" alt="a " b">' => 'a tag cut short by a quote',
		'<img src="/p.jpg" style=color:red>' => 'an unquoted style',
		'<img src="/p.jpg" srcset="/p.jpg?w=480 480w, /p.jpg 1200w" sizes="auto, 100vw">' => 'sizes auto',
		'<img src="/p.jpg" srcset="/other.jpg 480w">' => 'a srcset of another file',
		'<picture><source srcset="/tall.jpg"><img src="/p.jpg"></picture>' => 'a picture element with its own sources',
		'<script>var a = "<img src=\'/p.jpg\'>";</script>' => 'script text',
		'<textarea><img src="/p.jpg"></textarea><!-- <img src="/p.jpg"> -->' => 'textarea, comment',
	) as $html => $label) {
		pg_assert_same($html, _test_img_place($html), $label);
	}

	pg_assert_contains('--pg-ratio:1200/800', _test_img_place('<picture data-pg-picture><source srcset="/p.jpg?f=webp"><img src="/p.jpg"></picture>'), 'the picture element written here');
}

function test_img_place_head_block()
{
	$size_of = '_test_img_place_size_of';
	$head = pg_img_place_head();

	pg_assert_same(
		'<html><head><meta charset="utf-8">' . $head . '<link rel="stylesheet" href="/a.css"></head><body><img style="--pg-ratio:1200/800;--pg-size:1200px 800px" src="/p.jpg"></body></html>',
		pg_img_place_html('<html><head><meta charset="utf-8"><link rel="stylesheet" href="/a.css"></head><body><img src="/p.jpg"></body></html>', $size_of),
		'after the charset, before the first stylesheet: the layer declared first is the weakest');

	$none = '<html><head></head><body><img src="/logo.svg"></body></html>';
	pg_assert_same($none, pg_img_place_html($none, $size_of), 'no picture to keep a place for: nothing added');

	$part = '<p><img src="/p.jpg"></p>';
	pg_assert_same($part, pg_img_place_html($part, $size_of), 'no head: not a page');

	// The site's own rules outrank it: a layer, and no specificity.
	pg_assert_contains('@layer pg-place{:where(', $head);
	pg_assert_contains('aspect-ratio:auto var(--pg-ratio)', $head);
	pg_assert_false(strpos($head, '!important'), 'nothing of it is important');
}

function test_img_place_twice_is_once()
{
	$page = '<html><head></head><body><img src="/p.jpg"></body></html>';
	$once = pg_img_place_html($page, '_test_img_place_size_of');

	pg_assert_same($once, pg_img_place_html($once, '_test_img_place_size_of'));
}

// Without a database no file is known.
function test_img_place_size_needs_a_known_file()
{
	pg_assert_same(null, pg_img_place_size('/p.jpg'));
	pg_assert_same(null, pg_img_place_size('/p.jpg?w=480'), 'a derivative is not the file');
	pg_assert_same(null, pg_img_place_size('/logo.svg'));
}

// An e-mail and the page editor, which saves the markup it shows, take none.
function test_img_place_only_on_a_page_shown_to_a_visitor()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/get_page_content.php');

	pg_assert_contains("if (!\$email && (\$mode != 'edit') && function_exists('pg_img_place_html')) {", $source);
	pg_assert_same(1, substr_count($source, 'pg_img_place_html($content)'));
}

// Nothing of it stays in an e-mail made from a drawn page's markup.
function test_img_place_stripped_for_email()
{
	pg_assert_same('<img src="/p.jpg" style="width:50%">', pg_img_strip_responsive('<img src="/p.jpg" style="--pg-ratio:3/2;--pg-size:1200px 800px;width:50%">'), 'its own style stays');
	pg_assert_same('<img src="/p.jpg">', pg_img_strip_responsive('<img style="--pg-ratio:3/2" src="/p.jpg">'), 'an emptied style goes');
}
