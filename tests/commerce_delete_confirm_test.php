<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Delete confirmations on Edit State, Edit Country, Edit Shipping
 * Method, Edit Zone and Edit Product Attribute name the records the delete removes or
 * unlinks, with their counts, and keep the plain sentence when nothing
 * goes with the record.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/language_map.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/state_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/country_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/shipping_method_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/zone_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_attribute_form.php');

/**
 * The English keys of a list of lang() arguments.
 *
 * @param array $sentences
 * @return array
 */
function commerce_delete_confirm_keys($sentences)
{
	$keys = array();

	foreach ($sentences as $sentence) {
		$keys[] = $sentence['string'];
	}

	return $keys;
}

function test_commerce_delete_confirm_state()
{
	pg_assert_same(
		array('WARNING: This {var:1} will be permanently deleted.'),
		commerce_delete_confirm_keys(pg_state_form_delete_confirm(0)),
		'no address keeps the plain sentence');

	$one = pg_state_form_delete_confirm(1);
	pg_assert_same(array('WARNING: This state and its {var:1} verified shipping address{suffix:1} will be permanently deleted.'), commerce_delete_confirm_keys($one), 'addresses are named');
	pg_assert_same(array(1), $one[0]['vars'], 'the count');
	pg_assert_same(array(''), $one[0]['suffix'], 'one address reads singular');

	$many = pg_state_form_delete_confirm(12);
	pg_assert_same(array('es'), $many[0]['suffix'], 'addresses take -es');

	$zoned = pg_state_form_delete_confirm(0, 1, 1, 1, 1);
	pg_assert_same(
		array(
			'WARNING: This {var:1} will be permanently deleted.',
			'It will also be removed from {var:1} shipping zone{suffix:1} and {var:2} tax zone{suffix:2}.',
			'{var:1} shipping zone{suffix:1} will have no country left and will match no address, and {var:2} tax zone{suffix:2} will have no country left and will charge no tax.',
		),
		commerce_delete_confirm_keys($zoned),
		'the zones it leaves and those left empty are named');
	pg_assert_same(array(1, 1), $zoned[2]['vars'], 'emptied counts');
	pg_assert_same(array('', ''), $zoned[2]['suffix'], 'one zone reads singular');

	// A zone that names this state and no other state of its country covers
	// the whole country once the state is gone (commerce/zone-whole-country.md).
	$widened = pg_state_form_delete_confirm(0, 2, 3, 0, 0, 1, 2);
	pg_assert_same(
		array(
			'WARNING: This {var:1} will be permanently deleted.',
			'It will also be removed from {var:1} shipping zone{suffix:1} and {var:2} tax zone{suffix:2}.',
			'{var:1} shipping zone{suffix:1} will name no other state of the country and will then cover the whole country.',
			'{var:1} tax zone{suffix:1} will name no other state of the country and will then tax the whole country.',
		),
		commerce_delete_confirm_keys($widened),
		'the zones that will cover the whole country are named');
	pg_assert_same(array(1), $widened[2]['vars'], 'widened shipping zones');
	pg_assert_same(array(''), $widened[2]['suffix'], 'one widened zone reads singular');
	pg_assert_same(array(2), $widened[3]['vars'], 'widened tax zones');
	pg_assert_same(array('s'), $widened[3]['suffix'], 'two widened tax zones read plural');
}

function test_commerce_delete_confirm_state_widened_pure()
{
	pg_assert_same(array(), pg_zone_form_state_widened_sentences(0, 0), 'no widened zone adds nothing');
	pg_assert_same(
		array('{var:1} shipping zone{suffix:1} will name no other state of the country and will then cover the whole country.'),
		commerce_delete_confirm_keys(pg_zone_form_state_widened_sentences(3, 0)),
		'shipping zones only');
}

function test_commerce_delete_confirm_zone_members()
{
	pg_assert_same(array(), pg_zone_form_member_delete_sentences(0, 0, 0, 0), 'in no zone adds nothing');

	pg_assert_same(
		array('It will also be removed from {var:1} shipping zone{suffix:1}.'),
		commerce_delete_confirm_keys(pg_zone_form_member_delete_sentences(3, 0, 0, 0)),
		'shipping zones only, none emptied');

	pg_assert_same(
		array('It will also be removed from {var:1} tax zone{suffix:1}.', '{var:1} tax zone{suffix:1} will have no country left and will charge no tax.'),
		commerce_delete_confirm_keys(pg_zone_form_member_delete_sentences(0, 2, 0, 1)),
		'a tax zone left without tax');

	$zones = pg_zone_form_member_delete_sentences(4, 1, 2, 0);
	pg_assert_same(
		array('It will also be removed from {var:1} shipping zone{suffix:1} and {var:2} tax zone{suffix:2}.', '{var:1} shipping zone{suffix:1} will have no country left and will match no address.'),
		commerce_delete_confirm_keys($zones),
		'a shipping zone left matching nothing');
	pg_assert_same(array(4, 1), $zones[0]['vars'], 'linked counts in order');
	pg_assert_same(array('s', ''), $zones[0]['suffix'], 'each count picks its own ending');
	pg_assert_same(array('s'), $zones[1]['suffix'], 'emptied ending');

	pg_assert_same(
		array('It will also be removed from {var:1} shipping zone{suffix:1} and {var:2} tax zone{suffix:2}.', '{var:1} shipping zone{suffix:1} will have no country left and will match no address, and {var:2} tax zone{suffix:2} will have no country left and will charge no tax.'),
		commerce_delete_confirm_keys(pg_zone_form_member_delete_sentences(2, 2, 1, 1)),
		'both kinds emptied');
}

function test_commerce_delete_confirm_country()
{
	pg_assert_same(
		array('WARNING: This country and all states and verified shipping addresses in this country will be permanently deleted.'),
		commerce_delete_confirm_keys(pg_country_form_delete_confirm(0, 0, 0, 0)),
		'in no zone keeps the plain sentence');

	pg_assert_same(
		array(
			'WARNING: This country and all states and verified shipping addresses in this country will be permanently deleted.',
			'It will also be removed from {var:1} shipping zone{suffix:1} and {var:2} tax zone{suffix:2}.',
			'{var:1} tax zone{suffix:1} will have no country left and will charge no tax.',
		),
		commerce_delete_confirm_keys(pg_country_form_delete_confirm(2, 1, 0, 1)),
		'the zones of the country and its states');
}

function test_commerce_delete_confirm_member_count_queries()
{
	// The emptied zone check must look past the deleted members only: a
	// state's own rows and, for a country, its rows and its states' rows.
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/zone_form.php');
	pg_assert_contains('s.state_id = ? OR s.state_id IN (SELECT id FROM states WHERE country_id = ?)', $source, 'the deleted state rows');
	pg_assert_contains('c.country_id != ?', $source, 'the other country rows');
	// A zone's states match only inside its countries
	// (get_valid_zones_for_destination(), get_tax_rate_for_address()): a zone
	// left with states but no country matches no address, so only the other
	// countries keep it.
	pg_assert_true(strpos($source, 's.state_id != ? AND s.state_id NOT IN') === false, 'the states left do not keep a zone');
	pg_assert_contains("array('zones_states_xref', 'zones_countries_xref', 'zone_id')", $source, 'shipping zones');
	pg_assert_contains("array('tax_zones_states_xref', 'tax_zones_countries_xref', 'tax_zone_id')", $source, 'tax zones');
}

function test_commerce_delete_confirm_shipping_method()
{
	pg_assert_same(
		array('WARNING: This {var:1} will be permanently deleted.'),
		commerce_delete_confirm_keys(pg_shipping_method_form_delete_confirm(0, 0)),
		'nothing linked keeps the plain sentence');

	pg_assert_same(
		array('WARNING: This shipping method and its {var:1} ship date adjustment{suffix:1} will be permanently deleted.'),
		commerce_delete_confirm_keys(pg_shipping_method_form_delete_confirm(3, 0)),
		'adjustments only');

	pg_assert_same(
		array('WARNING: This shipping method will be permanently deleted, and {var:1} offer action{suffix:1} will no longer discount shipping on it.'),
		commerce_delete_confirm_keys(pg_shipping_method_form_delete_confirm(0, 1)),
		'offer actions only');

	$both = pg_shipping_method_form_delete_confirm(1, 2);
	pg_assert_same(
		array('WARNING: This shipping method and its {var:1} ship date adjustment{suffix:1} will be permanently deleted, and {var:2} offer action{suffix:2} will no longer discount shipping on it.'),
		commerce_delete_confirm_keys($both),
		'both');
	pg_assert_same(array(1, 2), $both[0]['vars'], 'both counts in order');
	pg_assert_same(array('', 's'), $both[0]['suffix'], 'each count picks its own ending');

	$cutoff = 'WARNING: The shipping cut-off{suffix:1} for this shipping method on {var:1} arrival date{suffix:1} will be permanently deleted too.';
	pg_assert_same(
		array('WARNING: This {var:1} will be permanently deleted.', $cutoff),
		commerce_delete_confirm_keys(pg_shipping_method_form_delete_confirm(0, 0, 1)),
		'arrival date cut-offs are named in a second sentence');

	$all = pg_shipping_method_form_delete_confirm(1, 2, 3);
	pg_assert_same(2, count($all), 'cut-offs beside both');
	pg_assert_same(array(3), $all[1]['vars'], 'the cut-off count');
	pg_assert_same(array('s'), $all[1]['suffix'], 'plural cut-offs');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/shipping_method_form.php');
	pg_assert_contains('SELECT COUNT(*) FROM shipping_cutoffs WHERE shipping_method_id = ?', $source, 'the cut-offs pg_shipping_method_delete() removes are counted');
}

function test_commerce_delete_confirm_zone()
{
	pg_assert_same(
		array('WARNING: This {var:1} will be permanently deleted.'),
		commerce_delete_confirm_keys(pg_zone_form_delete_confirm(0, 0, 0, 0)),
		'nothing linked keeps the plain sentence');

	pg_assert_same(
		array('WARNING: This zone will be permanently deleted and removed from {var:1} product{suffix:1}.'),
		commerce_delete_confirm_keys(pg_zone_form_delete_confirm(4, 0, 0, 0)),
		'products only, none left without a zone');

	pg_assert_same(
		array('WARNING: This zone will be permanently deleted and removed from {var:1} shipping method{suffix:1}.'),
		commerce_delete_confirm_keys(pg_zone_form_delete_confirm(0, 2, 0, 0)),
		'methods only');

	$all = pg_zone_form_delete_confirm(40, 3, 40, 1);
	pg_assert_same(
		array(
			'WARNING: This zone will be permanently deleted and removed from {var:1} product{suffix:1} and {var:2} shipping method{suffix:2}.',
			'{var:1} product{suffix:1} will have no other zone and cannot be shipped, and {var:2} shipping method{suffix:2} will have no other zone and will never be offered.',
		),
		commerce_delete_confirm_keys($all),
		'both linked and both left without a zone');
	pg_assert_same(array(40, 3), $all[0]['vars'], 'linked counts');
	pg_assert_same(array(40, 1), $all[1]['vars'], 'stranded counts');
	pg_assert_same(array('s', ''), $all[1]['suffix'], 'stranded endings');

	pg_assert_same(
		'{var:1} product{suffix:1} will have no other zone and cannot be shipped.',
		pg_zone_form_delete_confirm(5, 0, 2, 0)[1]['string'],
		'only products stranded');
	pg_assert_same(
		'{var:1} shipping method{suffix:1} will have no other zone and will never be offered.',
		pg_zone_form_delete_confirm(0, 5, 0, 5)[1]['string'],
		'only methods stranded');
}

function test_commerce_delete_confirm_product_attribute()
{
	pg_assert_same(
		array('WARNING: This {var:1} will be permanently deleted.'),
		commerce_delete_confirm_keys(pg_product_attribute_form_delete_confirm(0, 0)),
		'unused keeps the plain sentence');

	pg_assert_same(
		array('WARNING: This product attribute and its options will be permanently deleted and removed from {var:1} product{suffix:1}.'),
		commerce_delete_confirm_keys(pg_product_attribute_form_delete_confirm(2, 0)),
		'products only');

	pg_assert_same(
		array('WARNING: This product attribute and its options will be permanently deleted and removed from {var:1} product group{suffix:1}.'),
		commerce_delete_confirm_keys(pg_product_attribute_form_delete_confirm(0, 1)),
		'groups only');

	$both = pg_product_attribute_form_delete_confirm(1, 6);
	pg_assert_same(
		array('WARNING: This product attribute and its options will be permanently deleted and removed from {var:1} product{suffix:1} and {var:2} product group{suffix:2}.'),
		commerce_delete_confirm_keys($both),
		'both');
	pg_assert_same(array('', 's'), $both[0]['suffix'], 'endings');
}

function test_commerce_delete_confirm_screens_use_the_helpers()
{
	$pins = array(
		'edit_state.php' => 'pg_state_form_delete_confirm(...$delete_counts)',
		'edit_country.php' => 'pg_country_form_delete_confirm(...$usage)',
		'edit_shipping_method.php' => 'pg_shipping_method_form_delete_confirm(...pg_shipping_method_form_delete_counts(',
		'edit_zone.php' => 'pg_zone_form_delete_confirm(...$usage)',
		'edit_product_attribute.php' => 'pg_product_attribute_form_delete_confirm(...$usage)',
	);

	// Edit Zone reads the counts once: the summary column shows them too.
	pg_assert_contains('$usage = pg_zone_form_delete_counts($id);', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_zone.php'), 'edit_zone.php counts the zone\'s users');
	// So does Edit Country: its Summary shows the shipping and tax zones.
	pg_assert_contains('$usage = pg_zone_form_member_delete_counts(\'country\', $id);', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_country.php'), 'edit_country.php counts the country\'s zones');
	// So does Edit State: its Summary shows the zones and addresses.
	pg_assert_contains('$delete_counts = pg_state_form_delete_counts($id);', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_state.php'), 'edit_state.php counts its zones and addresses');
	// So does Edit Product Attribute: its Summary shows the products and groups.
	pg_assert_contains('$usage = pg_product_attribute_form_delete_counts($id);', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_product_attribute.php'), 'edit_product_attribute.php counts its products and groups');

	foreach ($pins as $file => $pin) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains($pin, $source, $file . ' builds its confirmation from the counts');
		pg_assert_contains("data-confirm-content=\"' . h(implode(' ', array_map('lang', ", $source, $file . ' prints the translated sentences escaped');
		pg_assert_true(strpos($source, "'This {var:1} will be permanently deleted.'") === false, $file . ' no longer prints the plain sentence itself');
	}
}

function test_commerce_delete_confirm_turkish_values()
{
	$map = pg_test_language_map('tr');
	$sentences = array_merge(
		pg_state_form_delete_confirm(2),
		pg_zone_form_member_delete_sentences(2, 2, 2, 2),
		pg_zone_form_member_delete_sentences(2, 0, 2, 0),
		pg_zone_form_member_delete_sentences(0, 2, 0, 2),
		pg_zone_form_state_widened_sentences(2, 2),
		pg_country_form_delete_confirm(0, 0, 0, 0),
		pg_shipping_method_form_delete_confirm(2, 0),
		pg_shipping_method_form_delete_confirm(0, 2),
		pg_shipping_method_form_delete_confirm(2, 2, 2),
		pg_zone_form_delete_confirm(2, 0, 0, 0),
		pg_zone_form_delete_confirm(0, 2, 0, 0),
		pg_zone_form_delete_confirm(2, 2, 2, 2),
		pg_zone_form_delete_confirm(2, 0, 2, 0),
		pg_zone_form_delete_confirm(0, 2, 0, 2),
		pg_product_attribute_form_delete_confirm(2, 0),
		pg_product_attribute_form_delete_confirm(0, 2),
		pg_product_attribute_form_delete_confirm(2, 2)
	);

	foreach ($sentences as $sentence) {
		$key = $sentence['string'];
		pg_assert_true(isset($map[$key]), 'Turkish value for: ' . $key);

		if (!isset($map[$key])) {
			continue;
		}

		foreach (array_keys(isset($sentence['vars']) ? $sentence['vars'] : array()) as $index) {
			pg_assert_contains('{var:' . ($index + 1) . '}', $map[$key], 'Turkish keeps {var:' . ($index + 1) . '}: ' . $key);
		}

		pg_assert_true(strpos($map[$key], '{suffix') === false, 'Turkish drops the English ending: ' . $key);
	}
}

function test_commerce_delete_confirm_turkish_words_match_the_screens()
{
	// The screens are "Nakliye Yöntemi" and "Eyalet/İl", an offer action is
	// "Teklif Hareketi", and a warning starts with "UYARI:" everywhere.
	$map = pg_test_language_map('tr');
	$keys = array('WARNING: This {var:1} will be permanently deleted.', 'WARNING: Selected {var:1} will be permanently deleted.');

	foreach (array_merge(
		pg_state_form_delete_confirm(2),
		pg_shipping_method_form_delete_confirm(2, 0),
		pg_shipping_method_form_delete_confirm(0, 2),
		pg_shipping_method_form_delete_confirm(2, 2, 2),
		pg_zone_form_delete_confirm(2, 2, 2, 2),
		pg_zone_form_delete_confirm(0, 2, 0, 2)
	) as $sentence) {
		$keys[] = $sentence['string'];
	}

	foreach (array_unique($keys) as $key) {
		$value = isset($map[$key]) ? $map[$key] : '';

		pg_assert_false(stripos($value, 'teslimat yöntem') !== false, 'no "teslimat yöntemi": ' . $key);
		pg_assert_false(stripos($value, 'kampanya eylem') !== false, 'no "kampanya eylemi": ' . $key);
		pg_assert_false(strpos($value, 'Uyarı:') === 0, '"UYARI:" in one form: ' . $key);

		if (stripos($key, 'shipping method') !== false) {
			pg_assert_contains('nakliye yöntem', mb_strtolower($value, 'UTF-8'), 'the screen\'s name: ' . $key);
		}

		if (stripos($key, 'offer action') !== false) {
			pg_assert_contains('teklif hareket', $value, 'the panel\'s offer action: ' . $key);
		}

		if (strpos($key, 'This state') !== false) {
			pg_assert_contains('eyalet/il', $value, 'the screen\'s state name: ' . $key);
		}
	}

	foreach (array('Shipping Methods' => 'Nakliye Yöntemleri', 'Shipping Method Code for Order Reporting' => 'Nakliye Yöntemi', 'Shipping Method is required.' => 'Nakliye yöntemi') as $key => $word) {
		pg_assert_contains($word, isset($map[$key]) ? $map[$key] : '', 'the screen\'s name: ' . $key);
	}
}
