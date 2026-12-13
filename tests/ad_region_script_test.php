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

function test_an_address_fragment_opens_the_region_on_its_ad_only_when_it_names_one()
{
	// Any other fragment (#contact, #/route) is the page's own: the region
	// opens on its first ad. Before, a slide region stopped with a
	// TypeError and a fade region showed no ad at all.
	$node = function_exists('exec') ? 0 : 1;
	$version = array();

	if ($node === 0) {
		@exec('node --version 2>&1', $version, $node);
	}

	foreach (ad_region_script_test_sources() as $script => $source) {
		$start = ad_region_script_test_function($source, 'software_initialize_dynamic_ad_region');

		pg_assert_true($start !== '', $script . ': software_initialize_dynamic_ad_region is found');
		pg_assert_true(strpos($start, 'window.location.hash.substr') === false, $script . ': the fragment is not used as an ad id unchecked');

		$pick = ad_region_script_test_function($source, 'software_ad_region_hash_ad');
		pg_assert_true($pick !== '', $script . ': software_ad_region_hash_ad is found');

		if (($pick === '') || ($node !== 0)) {
			continue;
		}

		$file = @tempnam(sys_get_temp_dir(), 'pgadregion');

		if ($file === false) {
			continue;
		}

		$code = $pick . "\n"
			. 'var hrefs = ["#software_ad_4", "#software_ad_12"];' . "\n"
			. 'console.log(JSON.stringify([' . "\n"
			. '  software_ad_region_hash_ad("#software_ad_12", hrefs),' . "\n"
			. '  software_ad_region_hash_ad("#software_ad_1", hrefs),' . "\n"
			. '  software_ad_region_hash_ad("#contact", hrefs),' . "\n"
			. '  software_ad_region_hash_ad("#/shop/a.b", hrefs),' . "\n"
			. '  software_ad_region_hash_ad("", hrefs),' . "\n"
			. '  software_ad_region_hash_ad(undefined, [])' . "\n"
			. ']));';

		file_put_contents($file, $code);
		$out = array();
		$status = 1;
		@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
		@unlink($file);

		pg_assert_same(0, $status, $script . ': the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
		pg_assert_same(array('software_ad_12', '', '', '', '', ''), json_decode(implode("\n", $out), true), $script . ': only a fragment naming one of the region\'s ads is taken');
	}
}
