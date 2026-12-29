<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The sample prices of the design templates are written in the site's base
 * currency, not in the one a translation happened to name: the figure of
 * each currency stands in the template's data and
 * includes/fn/design_template_prices.php writes it.
 *
 * Run: php tools/test.php design_template_site_prices
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The templates whose price lists were translated texts once.
function _test_site_prices_templates()
{
	return array('clinic', 'salon', 'cafe', 'law', 'realestate', 'portfolio', 'appstudio');
}

// A price inside a lang() text follows the language: a Turkish site selling
// in dollars read lira, a euro site in German read dollars. The salon's
// shop.php is left out: what stands there is the editor's sample of a value
// its widget draws.
function test_design_template_site_prices_stand_in_no_translated_text()
{
	$root = PG_FUNCTIONS_DIR . '/includes/design_templates/';
	$found = array();

	$files = array();
	foreach (_test_site_prices_templates() as $name) {
		$files = array_merge($files, array($root . 'pinegrap-' . $name . '.php'), glob($root . 'pinegrap-' . $name . '/*.php'));
	}

	foreach ($files as $file) {
		if (substr($file, -24) === 'pinegrap-salon/shop.php') {
			continue;
		}

		foreach (token_get_all((string) file_get_contents($file)) as $token) {
			if (is_array($token) && ($token[0] === T_CONSTANT_ENCAPSED_STRING) && preg_match('/[$€£₺]\s?\d/u', $token[1])) {
				$found[] = basename(dirname($file)) . '/' . basename($file) . ':' . $token[2] . ' ' . $token[1];
			}
		}
	}

	pg_assert_same(array(), $found);
}
