<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The site's dynamic ad region script (software_initialize_dynamic_ad_region()
 * and software_fade_ads() in frontend.src.js and the hand-patched
 * frontend.min.js): which ad an address's fragment opens on, and no read of
 * jQuery's browser sniffing, which the site's jQuery 3 no longer has. The
 * fragment rule runs in Node; skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A top-level function of the script, `function name(…) {…}`, read up to
// its closing brace (strings stepped over). '' when it is not found.
function ad_region_script_test_function($source, $name)
{
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$open = strpos($source, '{', $start);
	$depth = 0;
	$length = strlen($source);

	for ($i = $open; $i < $length; $i++) {
		$char = $source[$i];

		if (($char === '"') || ($char === "'")) {
			for ($i++; ($i < $length) && ($source[$i] !== $char); $i++) {
				if ($source[$i] === '\\') {
					$i++;
				}
			}
		} elseif ($char === '{') {
			$depth++;
		} elseif ($char === '}') {
			$depth--;

			if ($depth === 0) {
				return substr($source, $start, $i + 1 - $start);
			}
		}
	}

	return '';
}

function ad_region_script_test_sources()
{
	$sources = array();

	foreach (array('frontend.src.js', 'frontend.min.js') as $script) {
		$sources[$script] = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $script);
	}

	return $sources;
}

function test_the_fade_of_an_ad_region_reads_no_browser_sniffing()
{
	// jQuery 3 has no $.browser: reading $.browser.msie threw in the fade's
	// callback, so the ad faded in never came on top and a click on it went
	// to the transparent ad stacked last.
	foreach (ad_region_script_test_sources() as $script => $source) {
		$fade = ad_region_script_test_function($source, 'software_fade_ads');

		pg_assert_true($fade !== '', $script . ': software_fade_ads is found');
		pg_assert_true(strpos($fade, '.browser') === false, $script . ': the fade reads no $.browser');
	}
}
