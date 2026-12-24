<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a form of papers a client saves half way and finishes another
 * day: the Save for Later button beside empty required fields, the folder the
 * later files are filed in, what a finished draft tells, and what the
 * record page's own edit form says of a file the server did not take.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php');

// Saving for later asks for no answer, so the browser must not ask either.
function test_client_documents_save_for_later_skips_the_browser_checks()
{
	pg_assert_same(
		'<button type="submit" name="save_button" class="btn" formnovalidate>Later</button>',
		pg_cf_save_button_unchecked('<button type="submit" name="save_button" class="btn">Later</button>'),
		'a stored layout\'s button');
	pg_assert_same(
		'<input name=\'save_button\' type="submit" value="a > b" formnovalidate />',
		pg_cf_save_button_unchecked('<input name=\'save_button\' type="submit" value="a > b" />'),
		'an input button that closes itself, with a > in its value');

	foreach (array(
		'<button type="submit" name="save_button" formnovalidate>Later</button>',
		'<button type="submit" name="submit_button">Send</button>',
		'<input type="text" name="note" value="save_button" required="true">',
	) as $html) {
		pg_assert_same($html, pg_cf_save_button_unchecked($html), 'left as it is: ' . $html);
	}

	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/get_custom_form_screen_content.php');
	pg_assert_same(2, substr_count($screen, 'pg_cf_save_button_unchecked('), 'the system layout and a custom layout');
}
