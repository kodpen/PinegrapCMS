<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel's own words that send a reader somewhere: an error, a
 * help text or a mail names a menu, a settings card, a switch or a button as
 * it stands on the screen today, in English and in Turkish, and a page a
 * customer reads tells nothing meant for the shop.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/helpers/language_map.php';

/**
 * The files of the product whose code (comment lines left out) holds one of
 * $phrases, as "file: phrase".
 *
 * @param array $phrases
 * @return array
 */
function panel_place_names_test_holders($phrases)
{
	static $sources = null;

	if ($sources === null) {
		$sources = array();
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

		foreach ($iterator as $file) {
			$path = str_replace('\\', '/', $file->getPathname());

			if (!preg_match('~\.php$|\.src\.js$~', $path) || preg_match('~/(data|local|migrations|vendor|lib|phpmailer)/~', $path)) {
				continue;
			}

			$sources[substr($path, strlen(PG_FUNCTIONS_DIR) + 1)] = (string) preg_replace('~^\s*(?:\*|//|/\*).*$~m', '', (string) file_get_contents($path));
		}
	}

	$found = array();

	foreach ($sources as $path => $source) {
		foreach ($phrases as $phrase) {
			if (strpos($source, $phrase) !== false) {
				$found[] = $path . ': ' . $phrase;
			}
		}
	}

	return $found;
}

/**
 * Checks each text: a file of the product draws it, and its Turkish holds
 * the words the Turkish screen shows.
 *
 * @param array $cases array(file, English text, Turkish words)
 * @return void
 */
function panel_place_names_test_texts($cases)
{
	$map = pg_test_language_map('tr');

	foreach ($cases as $case) {
		list($path, $english, $turkish) = $case;

		pg_assert_contains("'" . str_replace("'", "\\'", $english) . "'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path), $path);
		pg_assert_contains($turkish, isset($map[$english]) ? (string) $map[$english] : '', 'the Turkish of: ' . $english);
	}
}

// The order terms window of a page without one of its own is read by the
// buyer: it holds the terms and no note to the shop about where to change
// them.
function test_panel_place_names_terms_window_speaks_to_the_buyer()
{
	$html = _eo_render_terms_modal_html();

	pg_assert_contains(h(lang('5. Contact')), $html, 'the terms are drawn');
	pg_assert_contains('data-pg-eo-terms-accept="1"', $html, 'with the button that accepts them');
	pg_assert_false(strpos($html, 'alert-info') !== false, 'no note stands under them');
	pg_assert_false(strpos($html, 'customized by the operator') !== false, 'nor one that speaks to the shop');
}

// The e-document provider and its address are set on the E-Invoice card of
// the accounting settings.
function test_panel_place_names_e_document_card()
{
	panel_place_names_test_texts(array(
		array('erp_taxpayer_lookup.php', 'No e-document provider is selected on the E-Invoice card of the accounting settings.', 'Muhasebe ayarlarının E-Fatura kartında'),
		array('includes/erp/edoc/service.php', 'No e-document provider is selected on the E-Invoice card of the accounting settings.', 'Muhasebe ayarlarının E-Fatura kartında'),
		array('includes/erp/order_flow.php', 'No e-document provider is selected on the E-Invoice card of the accounting settings; the invoice stays a PDF.', 'Muhasebe ayarlarının E-Fatura kartında'),
		array('includes/erp/edoc/isbasi.php', 'There is no İşbaşı API at this address (HTTP {var:1}). Check the API address on the E-Invoice card of the accounting settings — the panel address you sign in to is a different one.', 'Muhasebe ayarlarının E-Fatura kartındaki'),
	));

	pg_assert_same(array(), panel_place_names_test_holders(array('card of the commerce settings', 'e-Document card')));
}
