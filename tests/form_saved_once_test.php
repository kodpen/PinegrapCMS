<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a create form saved, gone back to and saved again
 * (includes/fn/form_saved_once.php): the same form made a second record.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
}

function test_form_saved_once_the_same_form_sent_again_is_found()
{
	$post = array('amount' => '25', 'notes' => 'Birthday', 'token' => 'aa', 'saved_once_key' => str_repeat('ab', 16));
	$kept = pg_form_saved_once_keep(array(), 'add_gift_card', $post, '/pinegrap/view_gift_cards.php', 'view_gift_cards');

	$found = pg_form_saved_once_find($kept, 'add_gift_card', $post);
	pg_assert_same('/pinegrap/view_gift_cards.php', $found['url'] ?? null, 'sent again as it was');

	$renewed = array('token' => 'bb') + $post;
	pg_assert_same('view_gift_cards', pg_form_saved_once_find($kept, 'add_gift_card', $renewed)['form'] ?? null, 'a renewed form token is the same form');
}

function test_form_saved_once_a_changed_or_new_form_is_saved()
{
	$post = array('amount' => '25', 'saved_once_key' => str_repeat('ab', 16));
	$kept = pg_form_saved_once_keep(array(), 'add_gift_card', $post, '/x', 'view_gift_cards');

	pg_assert_same(null, pg_form_saved_once_find($kept, 'add_gift_card', array('amount' => '30') + $post), 'another amount');
	pg_assert_same(null, pg_form_saved_once_find($kept, 'add_gift_card', array('saved_once_key' => str_repeat('cd', 16)) + $post), 'the form opened anew, same values');
	pg_assert_same(null, pg_form_saved_once_find($kept, 'add_contact', $post), 'another screen');
	pg_assert_same(null, pg_form_saved_once_find(null, 'add_gift_card', $post), 'nothing kept');
	pg_assert_same(null, pg_form_saved_once_find($kept, 'add_gift_card', array('amount' => '25')), 'no key posted');
	pg_assert_same(null, pg_form_saved_once_find($kept, 'add_gift_card', array('amount' => '25', 'saved_once_key' => array('x'))), 'a key posted as a list');
	pg_assert_same(array(), pg_form_saved_once_keep(array(), 'add_gift_card', array('amount' => '25', 'saved_once_key' => 'short'), '/x', 'f'), 'no usable key, nothing kept');
}

function test_form_saved_once_keeps_the_last_ones_only()
{
	$kept = array();

	for ($i = 0; $i < PG_FORM_SAVED_ONCE_KEPT + 5; $i++) {
		$kept = pg_form_saved_once_keep($kept, 'add_contact', array('n' => $i, 'saved_once_key' => str_pad(dechex($i), 32, '0', STR_PAD_LEFT)), '/x', 'f');
	}

	pg_assert_same(PG_FORM_SAVED_ONCE_KEPT, count($kept));
	pg_assert_same(null, pg_form_saved_once_find($kept, 'add_contact', array('n' => 0, 'saved_once_key' => str_repeat('0', 32))), 'the oldest is gone');
}

function test_form_saved_once_screens_print_ask_and_keep()
{
	foreach (array('add_gift_card', 'add_erp_receipt', 'add_erp_till', 'add_erp_transfer', 'add_erp_expense', 'add_erp_purchase_order', 'add_contact', 'add_email_campaign', 'add_calendar_event') as $screen) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen . '.php');

		pg_assert_true(strpos($source, 'pg_form_saved_once_field()') !== false, $screen . ' prints the key');
		$ask = strpos($source, "pg_form_saved_once_open('" . $screen . "')");
		$keep = strpos($source, "pg_form_saved_once_remember('" . $screen . "'");
		pg_assert_true(($ask !== false) && ($keep !== false) && ($ask < $keep), $screen . ' asks before it saves and keeps after');
		pg_assert_true(strrpos(substr($source, 0, (int) $ask), 'validate_token_field()') !== false, $screen . ' checks the form token first');
	}
}

function test_form_saved_once_store_credit_is_issued_once()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/store_credit_staff.php');
	$ask = strpos($source, 'pg_form_saved_once_find(');
	$issue = strpos($source, "pg_credit_issue((int) \$user_id, \$input['amount']");
	$keep = strpos($source, 'pg_form_saved_once_keep(');

	pg_assert_true(($ask !== false) && ($ask < $issue) && ($issue < $keep), 'asked before the card is made, kept after');
	pg_assert_true(strpos($source, '. $keys . pg_form_saved_once_field()') !== false, 'the issue form carries the key');
}
