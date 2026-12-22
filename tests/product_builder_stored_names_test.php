<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the stored names Create Product and Edit Product print: each is
 * escaped, and a long one stays inside its card.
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

function test_product_builder_membership_group_name_is_escaped()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/product_builder.php');

	pg_assert_contains("'vars'   => array(h(\$membership_contact_group_name))", $source);
}
