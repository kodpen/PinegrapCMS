<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the colour of the words in a site page's message box (a refused
 * sign-in, a saved form): the starter themes paint every paragraph, heading
 * and link over a cover picture white, on the box's own pale ground too.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Both files are read: a page's style code links one or the other.
function test_site_message_box_words_take_the_box_colour()
{
	foreach (array('livesite.src.css', 'livesite.min.css') as $file) {
		$css = preg_replace('/\s+/', '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));

		foreach (array('error', 'warning', 'notice') as $kind) {
			$rule = 'div.software_' . $kind . '.alert:is(p,li,span,a,.alert-heading)';
			$at = strpos($css, $rule);
			pg_assert_true($at !== false, $file . ': ' . $kind);
			pg_assert_contains('{color:inherit', substr($css, (int) $at, 250), $file . ': ' . $kind . ' colour');
		}
	}
}
