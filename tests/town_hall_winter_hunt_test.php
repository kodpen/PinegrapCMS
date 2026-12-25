<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a small town hall in Spain meets between the parts of the software:
 * the figures of a panel in Spanish.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');

/**
 * The Spanish panel writes 1.234,56, as the site's own table of languages
 * does; a store in a country that writes a decimal point keeps the point.
 */
function test_town_hall_spanish_figures_follow_the_store_country()
{
	$pack = json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/es/0.json'), true);
	$known = file_get_contents(PG_FUNCTIONS_DIR . '/includes/translate/store.php');

	pg_assert_same('1.234,56', $pack['1,234.56']);
	pg_assert_contains("'es'    => array('Spanish', 'Español', 'es_ES', '" . $pack['1,234.56'] . "'", $known, 'one format in both places');

	foreach (array('ES', 'AR', 'CL', 'CO', 'UY', '') as $country) {
		pg_assert_same('1.234,56', pg_number_sample_for_country('es', '1.234,56', $country), 'comma: ' . $country);
	}

	foreach (array('MX', 'GT', 'HN', 'SV', 'NI', 'PA', 'DO', 'PE', 'PR', 'US') as $country) {
		pg_assert_same('1,234.56', pg_number_sample_for_country('es', '1.234,56', $country), 'point: ' . $country);
	}

	// Every other language keeps its own sample wherever the store is.
	pg_assert_same('1.234,56', pg_number_sample_for_country('de', '1.234,56', 'MX'));
	pg_assert_same('1,234.56', pg_number_sample_for_country('en', '1,234.56', 'ES'));
	pg_assert_same('1.234,56', pg_number_sample_for_country('tr', '1.234,56', 'US'));
}
