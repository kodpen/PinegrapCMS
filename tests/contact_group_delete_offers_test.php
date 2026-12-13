<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Delete confirmation of Edit Contact Group: an offer whose
 * "The customer is in the contact group" condition names the group applies
 * to nobody once the group is deleted, so the confirmation names those
 * offers; a group no offer names keeps the plain warning.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_contact_group_delete_confirm_without_offers()
{
	pg_assert_same(array(), pg_contact_group_delete_offer_sentences(array()), 'no offer, no extra sentence');
}

function test_contact_group_delete_confirm_names_its_offer()
{
	$sentences = pg_contact_group_delete_offer_sentences(array('VIP10'));

	pg_assert_same(1, count($sentences), 'one sentence');
	pg_assert_same('Offers that will apply to nobody once this contact group is deleted: {var:1}.', $sentences[0]['string'], 'the offers sentence');
	pg_assert_same(array('VIP10'), $sentences[0]['vars'], 'the offer by name');
}

function test_contact_group_delete_confirm_long_list_counts_the_rest()
{
	$names = array('A1', 'B2', 'C3', 'D4', 'E5', 'F6', 'G7');
	$sentences = pg_contact_group_delete_offer_sentences($names);

	pg_assert_same('Offers that will apply to nobody once this contact group is deleted: {var:1} and {var:2} more.', $sentences[0]['string'], 'the long-list sentence');
	pg_assert_same(array('A1, B2, C3, D4, E5', 2), $sentences[0]['vars'], 'the first five and the count of the rest');

	$sentences = pg_contact_group_delete_offer_sentences(array('A1', 'B2', 'C3', 'D4', 'E5'));
	pg_assert_same(array('A1, B2, C3, D4, E5'), $sentences[0]['vars'], 'five are all listed');
}

function test_contact_group_delete_confirm_on_the_screen()
{
	$edit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_contact_group.php');
	pg_assert_contains('pg_contact_group_delete_offer_sentences(pg_contact_group_offer_names($id))', $edit, 'Edit Contact Group asks for the offers');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	preg_match('/^function pg_contact_group_offer_names\(.*?^\}/ms', $source, $match);
	pg_assert_contains("'contact group'", $match[0] ?? '', 'reads the group condition rows');
	pg_assert_contains('offer_conditions', $match[0] ?? '', 'from offer_conditions');
}

function test_contact_group_delete_confirm_turkish_values()
{
	$map = pg_test_language_map('tr');
	$sentences = array_merge(
		pg_contact_group_delete_offer_sentences(array('A')),
		pg_contact_group_delete_offer_sentences(array('A', 'B', 'C', 'D', 'E', 'F'))
	);

	foreach ($sentences as $sentence) {
		$key = $sentence['string'];
		pg_assert_true(isset($map[$key]), 'Turkish value for: ' . $key);

		foreach (array_keys($sentence['vars']) as $index) {
			pg_assert_contains('{var:' . ($index + 1) . '}', $map[$key] ?? '', 'Turkish keeps {var:' . ($index + 1) . '}: ' . $key);
		}
	}
}
