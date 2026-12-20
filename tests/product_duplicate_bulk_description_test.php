<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the short description of a bulk copy (duplicate_products.php):
 * "Number of Letters to Remove" counts letters, not bytes, so a Turkish
 * description loses exactly that many letters and stays valid UTF-8.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_duplicate_products_description_removes_letters()
{
	pg_assert_same('Shirt Blue', pg_duplicate_products_description('Shirt Red', 3, 'Blue'));
	pg_assert_same('Gömlek Mavi', pg_duplicate_products_description('Gömlek Kırmızı', 7, 'Mavi'), 'seven letters, of which three are two bytes');

	$cut = pg_duplicate_products_description('Kumaş', 1, '');

	pg_assert_same('Kuma', $cut, 'a two-byte last letter goes whole');
	pg_assert_true(mb_check_encoding($cut, 'UTF-8'));
}

function test_duplicate_products_description_more_letters_than_the_text()
{
	pg_assert_same('Yeni', pg_duplicate_products_description('Eski', 10, 'Yeni'));
	pg_assert_same('X', pg_duplicate_products_description('', 1, 'X'));
}

function test_duplicate_products_uses_the_letter_cut()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/duplicate_products.php');

	pg_assert_contains("\$short_description = pg_duplicate_products_description(\$row['short_description'], \$lettertodelete, \$newletter);", $source);
	pg_assert_false(strpos($source, "substr(\$row['short_description'], 0, -\$lettertodelete)") !== false, 'no byte cut left');
}

// The copy's address is made from the copy's own short description: made from
// the original's, "Gömlek Mavi" was reached at gomlek_kirmizi[1].
function test_duplicate_products_address_source_is_the_copy()
{
	pg_assert_same('Gömlek Mavi', pg_duplicate_products_address_source('Gömlek Mavi', 'GML-M', 12));
	pg_assert_same('GML-M', pg_duplicate_products_address_source('', 'GML-M', 12), 'no description: the copy\'s code');
	pg_assert_same('12', pg_duplicate_products_address_source('', '', 12), 'neither: the id');
}

function test_duplicate_products_uses_the_copy_address_source()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/duplicate_products.php');

	pg_assert_contains('prepare_catalog_item_address_name(pg_duplicate_products_address_source($short_description, $product_name, $id))', $source);
}

// A copy of a variant set member stays in the set only with a combination of
// its own: one equal to another member's (the original's, when no option was
// chosen) could not be told apart by the storefront picker.
function test_duplicate_products_leaves_set()
{
	$members = array(5 => array(1 => 10, 2 => 20), 6 => array(2 => 21, 1 => 10));

	pg_assert_true(pg_duplicate_products_leaves_set(array(1 => 10, 2 => 20), array(1, 2), $members), 'same as the original');
	pg_assert_true(pg_duplicate_products_leaves_set(array(2 => 21, 1 => 10), array(1, 2), $members), 'same as another member, keys in another order');
	pg_assert_false(pg_duplicate_products_leaves_set(array(1 => 11, 2 => 20), array(1, 2), $members), 'a new combination stays');
	pg_assert_true(pg_duplicate_products_leaves_set(array(1 => 11, 3 => 30), array(1, 2), $members), 'a set attribute missing beside one outside the set');
	pg_assert_false(pg_duplicate_products_leaves_set(array(1 => 11, 2 => 20, 3 => 30), array(1, 2), $members), 'an option outside the set beside a combination of its own');
	pg_assert_true(pg_duplicate_products_leaves_set(array(1 => 10, 2 => 20, 3 => 30), array(1, 2), $members), 'the original\'s combination with an option outside the set');
	pg_assert_true(pg_duplicate_products_leaves_set(array(1 => 11), array(1, 2), $members), 'a set attribute missing');
	pg_assert_true(pg_duplicate_products_leaves_set(array(), array(1, 2), $members), 'no combination at all');
	pg_assert_false(pg_duplicate_products_leaves_set(array(1 => 12), array(), $members), 'a set naming no attributes: only the clash counts');
}

function test_duplicate_products_uses_the_set_check()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/duplicate_products.php');

	pg_assert_contains('if (pg_duplicate_products_leaves_set($copy_options, $set_attributes, $members)) {', $source);
}
