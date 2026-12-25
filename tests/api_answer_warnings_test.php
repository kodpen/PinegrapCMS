<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the sentences a write of the site API says beside its answer
 * (includes/api/response.php, api_answer_warnings()) and the product update
 * that says where a product taken off sale goes on.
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
require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/products.php');

function test_api_answer_carries_the_noted_warnings()
{
	pg_assert_same(array('id' => 1), api_answer_warned(array('id' => 1), null), 'nothing noted, no field');
	pg_assert_same(array('id' => 1, 'warnings' => array()), api_answer_warned(array('id' => 1), array()), 'an empty list is an answer too');
	pg_assert_same(array('dry_run' => true, 'warnings' => array('A.')), api_answer_warned(array('dry_run' => true), array('A.')), 'a rehearsal');
	pg_assert_same(array('First.', 'A.'), api_answer_warned(array('warnings' => array('First.')), array('A.'))['warnings'], 'after what the handler wrote');
	pg_assert_same(array(1, 2), api_answer_warned(array(1, 2), array('A.')), 'a list has no place for it');
}

function test_api_product_update_says_where_it_goes_on()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/products.php');
	$noted = strpos($source, 'api_answer_warnings(');

	pg_assert_true(($noted !== false) && ($noted < strpos($source, "api_dry_run_stop('updated', 'product'")), 'noted before the rehearsal stops');
	pg_assert_same('string[]', api_product_updated_schema()['warnings']);

	foreach (api_schema() as $route) {
		if ($route['id'] === 'products.update') {
			pg_assert_same('ProductUpdated', $route['returns']);
		}
	}
}
