<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a custom form drawn with the system layout (get_form_info() in
 * includes/fn/content.php, called by get_custom_form_screen_content.php)
 * offers the signature pad. The field fell through to the default row: its
 * label beside an empty cell, and no capture script, so a required
 * signature could never be given and the form never sent.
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

function _signature_system_layout_form_info()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/content.php');
	$start = strpos($source, 'function get_form_info(');
	$end = strpos($source, "\nfunction ", $start + 10);

	return substr($source, $start, $end - $start);
}

// The row of a signature field draws the pad and says the form has one.
function test_signature_system_layout_draws_the_pad()
{
	$body = _signature_system_layout_form_info();

	pg_assert_contains("case 'signature':", $body);
	pg_assert_contains('pg_signature_field($signature_field)', $body);
	pg_assert_contains("\$form_info['signature_exists'] = true;", $body);
}

// The pad prints its own label and star, so it gets the label as written.
function test_signature_system_layout_passes_the_plain_label()
{
	$body = _signature_system_layout_form_info();

	pg_assert_contains("\$signature_field['label'] = \$plain_label;", $body);
}

// The system layout loads the capture script when the form has a pad.
function test_signature_system_layout_loads_the_script()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/get_custom_form_screen_content.php');

	pg_assert_contains("!empty(\$form_info['signature_exists'])", $source);
}
