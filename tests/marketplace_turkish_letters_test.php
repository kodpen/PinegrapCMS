<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a product's option, attribute or brand matched to a
 * marketplace's list when the two are written in different case with the
 * Turkish i letters: "KIRMIZI" is the list's "Kırmızı".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/matching.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/listings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/connectors/trendyol.php');

function marketplace_turkish_letters_test_definition($name, $values)
{
	$list = array();

	foreach ($values as $id => $value) {
		$list[] = array('id' => $id, 'value' => $value);
	}

	return array('attribute_id' => 47, 'name' => $name, 'is_variant' => 1, 'mandatory' => 1, 'values' => $list);
}

function test_marketplace_turkish_letters_value_in_capitals()
{
	$colour = marketplace_turkish_letters_test_definition('Renk', array(11 => 'Kırmızı', 12 => 'Sarı', 13 => 'Gri'));

	foreach (array('KIRMIZI' => '11', 'kırmızı' => '11', 'SARI' => '12', 'GRİ' => '13', 'gri' => '13', '12' => '12') as $typed => $id) {
		$value = mp_listing_value($colour, (string) $typed);
		pg_assert_same($id, $value['value_id'], $typed);
	}

	pg_assert_same('', mp_listing_value($colour, 'Mor')['value_id']);
	pg_assert_same('Mor', mp_listing_value($colour, 'Mor')['custom_value']);
}

function test_marketplace_turkish_letters_attribute_name_and_value_alone()
{
	$definition = marketplace_turkish_letters_test_definition('Işık Rengi', array(5 => 'Sarı Işık'));

	pg_assert_same('5', mp_listing_variant_value($definition, array(array('name' => 'IŞIK RENGİ', 'value' => 'SARI IŞIK')))['value_id'], 'by the attribute name');
	pg_assert_same('5', mp_listing_variant_value($definition, array(array('name' => 'Ampul', 'value' => 'SARI IŞIK')))['value_id'], 'by the value alone');
	pg_assert_same(null, mp_listing_variant_value($definition, array(array('name' => 'Ampul', 'value' => '5'))), 'a value that happens to be an id is no match by value');
}

function test_marketplace_turkish_letters_two_words_apart_only_by_the_letter()
{
	$definition = marketplace_turkish_letters_test_definition('Desen', array(1 => 'Kır', 2 => 'Kir'));

	pg_assert_same('1', mp_listing_value($definition, 'kır')['value_id']);
	pg_assert_same('2', mp_listing_value($definition, 'KIR')['value_id'], 'case alone decides first, as before');
	pg_assert_same('2', mp_listing_value($definition, 'KİR')['value_id'], 'İ is the capital of i on every PHP version');

	$definition = marketplace_turkish_letters_test_definition('Renk', array(1 => 'Kırmızı', 2 => 'Kırmizi'));
	pg_assert_same('', mp_listing_value($definition, 'KIRMIZI')['value_id'], 'two that fit are a guess');
}

function test_marketplace_turkish_letters_brand()
{
	$brands = array(array('id' => 7, 'name' => 'Işık'), array('id' => 8, 'name' => 'İpek'));

	pg_assert_same(7, mp_trendyol_brand_match($brands, 'IŞIK'));
	pg_assert_same(8, mp_trendyol_brand_match($brands, 'ipek'));
	pg_assert_same(0, mp_trendyol_brand_match(array(array('id' => 1, 'name' => 'Kıl'), array('id' => 2, 'name' => 'KİL')), 'kil.'), 'no near names');
}
