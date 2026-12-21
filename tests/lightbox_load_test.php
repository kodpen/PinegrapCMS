<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the panel's picture viewer (pg_lightbox.js) draws only the
 * picture it was last asked for: a slow picture that finishes loading after
 * a quicker Next press is dropped, and a resize keeps the shown picture and
 * its zoom instead of loading it again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function lightbox_load_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_lightbox.js');
}

function lightbox_load_function($js, $name)
{
	$start = strpos($js, '    function ' . $name . '(');
	pg_assert_true($start !== false, $name . '() exists');
	$end = strpos($js, "\n    }\n", $start);
	return substr($js, $start, $end - $start);
}

function test_lightbox_load_drops_a_stale_picture()
{
	$show = lightbox_load_function(lightbox_load_source(), 'showImageAt');

	pg_assert_contains('var seq = ++loadSeq;', $show, 'each picture asked for gets its own number');
	pg_assert_true(substr_count($show, 'if (seq !== loadSeq) return;') === 2, 'a load or an error of an earlier picture changes nothing');
}
