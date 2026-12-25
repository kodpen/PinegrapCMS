<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the public text of the design templates' sample products
 * (the 'catalog' of includes/design_templates/*.php, made by
 * _pg_tpl_catalog()): a visitor reads it, so no line of it tells the
 * site's owner to change or remove the product.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/template_threads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/launch_journey_site.php');

// Words only the owner is told: that the product is a sample, and where it
// is changed or removed.
function _test_sample_product_owner_words($text)
{
	return preg_match('/\bsamples? (product|gift)|\bof the template\b|\bin the (catalog|panel)\b|\bSite Settings\b|\b(change|replace) (its|the) (name|price|picture)|\bremove (it|this)\b/i', (string) $text) === 1;
}

// The texts of a template's catalog a visitor reads: place => text.
function _test_sample_product_texts($catalog)
{
	$texts = array();
	foreach (isset($catalog['details']) ? $catalog['details'] : array() as $i => $line) {
		$texts['details ' . $i] = $line;
	}
	$items = isset($catalog['fees']) ? $catalog['fees'] : array();
	foreach (isset($catalog['groups']) ? $catalog['groups'] : array() as $key => $group) {
		$items['group ' . $key] = $group;
		foreach (isset($group['products']) ? $group['products'] : array() as $product) {
			$items[$product['sku']] = $product;
		}
	}
	foreach ($items as $name => $item) {
		foreach (array('title', 'description', 'keywords') as $field) {
			if (isset($item[$field])) {
				$texts[$name . ' ' . $field] = $item[$field];
			}
		}
		if (isset($item['gift_card'])) {
			$texts[$name . ' gift card subject'] = isset($item['gift_card']['subject']) ? $item['gift_card']['subject'] : '';
			$texts[$name . ' gift card body'] = isset($item['gift_card']['body']) ? $item['gift_card']['body'] : '';
		}
	}
	return $texts;
}

function test_design_template_sample_product_owner_words_are_known()
{
	pg_assert_true(_test_sample_product_owner_words('A sample product of the template: change its name and price in the catalog, or remove it.'));
	pg_assert_true(_test_sample_product_owner_words('A sample gift of the template: change its name and suggested amount in the catalog, or remove it.'));
	pg_assert_false(_test_sample_product_owner_words('Returns within 14 days of delivery.'));
}

function test_design_template_sample_products_speak_to_the_visitor()
{
	// The Store and the Boutique still end their Details with the line: their
	// files wait for another change to them (issue #19456).
	$left = array('pinegrap-store', 'pinegrap-boutique');
	$catalogs = 0;
	$found = array();
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$id = basename($file, '.php');
		$tpl = _tpl_threads_tpl($id);
		if (empty($tpl['catalog']) || in_array($id, $left, true)) {
			continue;
		}
		$catalogs++;
		foreach (_test_sample_product_texts($tpl['catalog']) as $place => $text) {
			if (_test_sample_product_owner_words($text)) {
				$found[] = $id . ', ' . $place . ': ' . $text;
			}
		}
		if (!empty($tpl['catalog']['groups'])) {
			// The go-live check finds the opened template by this folder.
			pg_assert_same($id, pg_launch_journey_sample_template(isset($tpl['catalog']['folder']) ? $tpl['catalog']['folder'] : ''), $id . ': the folder of its pictures');
			pg_assert_true(!empty($tpl['catalog']['details']), $id . ': the Details tab still says something to the visitor');
		}
	}
	pg_assert_true($catalogs >= 33, 'the templates with a catalog are read');
	pg_assert_same(array(), $found);
}
