<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site pages load jQuery and jQuery UI from code.jquery.com pinned by
 * Subresource Integrity, at a jQuery UI release past the XSS fix of 1.13.2
 * (CVE-2022-31160); the local copy is the same release.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_site_jquery_cdn_pinned()
{
	$root = dirname(__DIR__) . '/pinegrap';
	$source = (string) file_get_contents($root . '/get_page_content.php');

	pg_assert_false(strpos($source, 'ui/1.13.0/') !== false, 'jQuery UI 1.13.0 is gone');
	pg_assert_false(strpos($source, 'jquery-3.6.0') !== false, 'jQuery 3.6.0 is gone');

	preg_match_all('~(?:src|href)="https://code\.jquery\.com/[^"]+"([^>]*)>~', $source, $tags);
	pg_assert_same(3, count($tags[0]), 'three files from code.jquery.com');

	foreach ($tags[1] as $attributes) {
		pg_assert_true(preg_match('~integrity="sha384-[A-Za-z0-9+/=]{64}" crossorigin="anonymous"~', $attributes) === 1, 'pinned: ' . $attributes);
	}

	pg_assert_contains('jQuery UI - v1.13.3', (string) file_get_contents($root . '/assets/lib/Jquery/ui/jquery-ui.min.js'), 'the local copy');
}
