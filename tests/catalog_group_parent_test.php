<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the parent a new product group is filed under
 * (pg_catalog_group_parent_id(), includes/fn/ecommerce.php): a group with no
 * parent named goes under the top of the catalogue, so the catalogue keeps a
 * single root. Read from the source, since they need a database: the variant
 * set writer (the product screen's '-None-' parent, the Workspace, the API)
 * and the browse group writer both resolve through it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function catalog_group_parent_test_body($relative, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative);
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$next = strpos($source, "\nfunction ", $start + 1);

	return ($next === false) ? substr($source, $start) : substr($source, $start, $next - $start);
}

function test_catalog_group_parent_named_is_kept()
{
	$asked = 0;
	$top = function () use (&$asked) {
		$asked++;
		return 31;
	};

	pg_assert_same(62, pg_catalog_group_parent_id(62, $top), 'the parent named');
	pg_assert_same(62, pg_catalog_group_parent_id('62', $top), 'a posted string');
	pg_assert_same(0, $asked, 'the top is not read when a parent is named');
}

function test_catalog_group_parent_none_goes_under_the_top()
{
	$top = function () {
		return 31;
	};

	pg_assert_same(31, pg_catalog_group_parent_id(0, $top), '-None- (0)');
	pg_assert_same(31, pg_catalog_group_parent_id('0', $top), 'a posted 0');
	pg_assert_same(31, pg_catalog_group_parent_id('', $top), 'an empty choice');
	pg_assert_same(31, pg_catalog_group_parent_id(null, $top), 'no parent sent');
	pg_assert_same(31, pg_catalog_group_parent_id(-4, $top), 'below zero');
}

function test_catalog_group_parent_empty_catalogue_makes_the_first_root()
{
	pg_assert_same(0, pg_catalog_group_parent_id(0, function () {
		return 0;
	}), 'no group yet: the new one is the root');
}

function test_catalog_group_parent_writers_resolve_through_it()
{
	$set = catalog_group_parent_test_body('includes/fn/ecommerce.php', 'pg_catalog_variant_set_create');
	$resolved = strpos($set, 'pg_catalog_group_parent_id(');
	$written = strpos($set, 'pg_pb_create_group(');

	pg_assert_true($resolved !== false, 'the variant set writer resolves the parent');
	pg_assert_true(($resolved !== false) && ($written !== false) && ($resolved < $written), 'before the group row is written');

	$input = catalog_group_parent_test_body('includes/fn/ecommerce.php', 'pg_catalog_group_create_input');

	pg_assert_contains('pg_catalog_group_parent_id(', $input, 'the browse group writer shares the resolver');
}
