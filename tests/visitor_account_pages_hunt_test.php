<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the visitor account pages: the address book's remove link
 * answers in the visitor's language.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Each refusal of remove_recipient.php goes through lang(); the two English
// sentences it printed before reached Turkish visitors untranslated.
function test_remove_recipient_refusals_are_translated()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/remove_recipient.php');

	pg_assert_same(0, preg_match("/output_error\\('(?!Query failed)[A-Z]/", $source), 'no untranslated refusal');
	pg_assert_contains("lang('That address is not in your address book.')", $source);
}
