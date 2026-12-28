<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The short notes a shop prints beside its prices, in the cart and at the
 * checkout stand in every shipped language pack: a new site in German,
 * Spanish or French shows them on its first page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_shop_words_stand_in_every_pack()
{
	$words = array('Tax included', 'Estimated, final at checkout', 'Maximum for one customer', 'No right of withdrawal',
		'Last day of the right of withdrawal: {var:1} (estimated; the period runs from delivery).');

	foreach (array_keys(pg_software_language_catalog()) as $language) {
		if ($language === 'en') {
			continue;
		}

		$pack = array();

		foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/' . $language . '/*.json') as $file) {
			$pack += (array) json_decode((string) file_get_contents($file), true);
		}

		foreach ($words as $word) {
			pg_assert_true(!empty($pack[$word]) && ($pack[$word] !== $word), $language . ': ' . $word);
		}
	}
}
