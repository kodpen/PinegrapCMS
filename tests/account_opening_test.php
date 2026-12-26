<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The account a form or an order opens on a site set not to say whether an
 * address has an account (includes/fn/account_opening.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_opening.php');

function test_account_opening_note_names_no_address()
{
	$note = pg_account_opening_note();

	pg_assert_same(true, pg_account_opening_one_answer($note));
	pg_assert_same(array('kiosk', 'one_answer'), array_keys($note), 'nothing about the address or its account');
	pg_assert_same(false, pg_account_opening_one_answer(array('email_address' => 'a@example.com', 'user_id' => 4, 'kiosk' => true)));
	pg_assert_same(false, pg_account_opening_one_answer(null));
}
