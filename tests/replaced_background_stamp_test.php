<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A picture replaced under its name shows at once wherever a page draws it:
 * pg_version_assets() (includes/fn/asset_version.php) also stamps a CSS background
 * (a style attribute, a <style> block), a video's poster and an address with
 * a #fragment, beside src, href and srcset.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// pg_asset_path() looks in the files folder first.
if (!defined('FILE_DIRECTORY_PATH')) {
	define('FILE_DIRECTORY_PATH', PG_FUNCTIONS_DIR . '/data/files');
}

// A picture of the software itself: its address and the stamp of its file.
function replaced_background_stamp_picture()
{
	$found = glob(PG_FUNCTIONS_DIR . '/assets/images/*.png');

	return array('/' . basename(PG_FUNCTIONS_DIR) . '/assets/images/' . basename($found[0]), 'v=' . filemtime($found[0]));
}

function test_replaced_background_in_a_style_attribute()
{
	list($url, $v) = replaced_background_stamp_picture();

	foreach (array(
		'<div style="background-image: url(' . $url . ')">' => '<div style="background-image: url(' . $url . '?' . $v . ')">',
		'<div style="background:url(&quot;' . $url . '&quot;) center">' => '<div style="background:url(&quot;' . $url . '?' . $v . '&quot;) center">',
		'<div style="background:url(&#039;' . $url . '&#039;)">' => '<div style="background:url(&#039;' . $url . '?' . $v . '&#039;)">',
		'<div style="background:url( \'' . $url . '\' )">' => '<div style="background:url( \'' . $url . '?' . $v . '\' )">',
		"<div style='background:url(\"" . $url . "\")'>" => "<div style='background:url(\"" . $url . '?' . $v . "\")'>",
		'<div style="background:url(' . $url . '?v=1000000000)">' => '<div style="background:url(' . $url . '?' . $v . ')">',
		'<div style="background:url(' . $url . '?w=960&amp;f=webp)">' => '<div style="background:url(' . $url . '?w=960&amp;f=webp&amp;' . $v . ')">',
		'<div style="background:url(' . $url . '),url(' . $url . ')">' => '<div style="background:url(' . $url . '?' . $v . '),url(' . $url . '?' . $v . ')">',
	) as $stored => $expected) {
		pg_assert_same($expected, pg_version_assets($stored), $stored);
	}
}

function test_replaced_background_in_a_style_block()
{
	list($url, $v) = replaced_background_stamp_picture();

	pg_assert_same(
		'<style media="all">.a>.b{background:url("' . $url . '?' . $v . '")}.c{background:url(' . $url . '?w=960&' . $v . ')}</style>',
		pg_version_assets('<style media="all">.a>.b{background:url("' . $url . '")}.c{background:url(' . $url . '?w=960)}</style>'),
		'a style block, its ampersand as CSS writes it');
}

function test_replaced_background_other_addresses_stay()
{
	list($url) = replaced_background_stamp_picture();

	foreach (array(
		'<div style="background:url(https://images.example.org/a.png)">',
		'<div style="background:url(/no-such-file.png)">',
		'<div style="background:url(data:image/png;base64,AAAA)">',
		'<div style="background:url(' . $url . '?v=2)">',
		'<style>.a{fill:url(#gradient)}</style>',
		'<p>url(' . $url . ')</p>',
		'<script>var css = "url(' . $url . ')";</script>',
	) as $stored) {
		pg_assert_same($stored, pg_version_assets($stored), $stored);
	}
}

function test_replaced_poster_is_stamped()
{
	list($url, $v) = replaced_background_stamp_picture();

	foreach (array(
		'<video poster="' . $url . '">' => '<video poster="' . $url . '?' . $v . '">',
		'<video poster="' . $url . '?v=1000000000">' => '<video poster="' . $url . '?' . $v . '">',
		'<video poster="' . $url . '?w=1440&amp;f=webp">' => '<video poster="' . $url . '?w=1440&amp;f=webp&amp;' . $v . '">',
		'<video poster="' . $url . '?w=1440&amp;f=webp&amp;v=1000000000">' => '<video poster="' . $url . '?w=1440&amp;f=webp&amp;' . $v . '">',
		'<video poster="https://images.example.org/a.png">' => '<video poster="https://images.example.org/a.png">',
	) as $stored => $expected) {
		pg_assert_same($expected, pg_version_assets($stored), $stored);
	}
}

function test_replaced_video_frame_poster_follows_the_video()
{
	$version = function ($url) {
		return ($url === '/tour film.mp4') ? 1766390400 : false;
	};

	pg_assert_same('/tour film.mp4?w=1440&amp;f=webp&amp;v=1766390400',
		pg_version_address('/tour film.mp4?w=1440&amp;f=webp&amp;v=1000000000', $version), 'the frame of a replaced video');
	pg_assert_same('/page?w=1', pg_version_address('/page?w=1', $version), 'a page is no file');
}

function test_replaced_file_with_a_fragment()
{
	list($url, $v) = replaced_background_stamp_picture();

	foreach (array(
		'<use href="' . $url . '#icon">' => '<use href="' . $url . '?' . $v . '#icon">',
		'<video src="' . $url . '?v=1000000000#t=0.1">' => '<video src="' . $url . '?' . $v . '#t=0.1">',
		'<a href="/some-page#a.png">' => '<a href="/some-page#a.png">',
	) as $stored => $expected) {
		pg_assert_same($expected, pg_version_assets($stored), $stored);
	}
}
