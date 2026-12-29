<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the create forms whose answer was lost and which are sent again
 * (includes/fn/form_saved_once.php): a batch of key codes, a volunteer
 * programme and its shifts, a queue place, a stock count, a booking service.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The form carries the key; the screen asks after the form token's check,
// before the work, and remembers the save before the redirect.
function form_saved_once_records_check($file, $name, $work, $printed_in)
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$ask = strpos($source, "pg_form_saved_once_open('" . $name . "')");
	$make = strpos($source, $work, (int) $ask);
	$keep = strpos($source, "pg_form_saved_once_remember('" . $name . "'");

	pg_assert_true($ask !== false, $file . ' asks for the first save');
	pg_assert_true(strpos(substr($source, 0, (int) $ask), 'validate_token_field()') !== false, $file . ' checks the form token first');
	pg_assert_true(($make !== false) && ($keep !== false) && ($make < $keep), $file . ' asks, then makes, then keeps');
	pg_assert_true(strpos(pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $printed_in), 'pg_form_saved_once_field()') !== false, $printed_in . ' prints the key');
}

function test_form_saved_once_a_batch_of_key_codes_is_made_once()
{
	form_saved_once_records_check('add_key_code.php', 'add_key_code', 'INSERT INTO key_codes', 'includes/templates/edit_key_code.php');
}
