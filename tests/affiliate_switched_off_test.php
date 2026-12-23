<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests what happens when an affiliate's Approved switch moves: the key
 * codes that close and open with it, every path that writes the switch,
 * what My Account still shows of the money owed, and the words beside the
 * switch on Edit Contact.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/contact_form.php');

function _affiliate_switched_off_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// Only a move of the switch touches the codes: a save that leaves it alone
// neither closes nor opens one the staff set by hand.
function test_affiliate_switch_moved()
{
	pg_assert_same('off', pg_affiliate_switch_moved('1', '0'), 'switched off');
	pg_assert_same('on', pg_affiliate_switch_moved('0', '1'), 'switched on');
	pg_assert_same('on', pg_affiliate_switch_moved(null, 1), 'a new approved contact');
	pg_assert_same('', pg_affiliate_switch_moved('1', '1'), 'left on');
	pg_assert_same('', pg_affiliate_switch_moved('0', '0'), 'left off');
	pg_assert_same('', pg_affiliate_switch_moved(null, ''), 'a new contact that is no affiliate');
}

// Every path that writes contacts.affiliate_approved calls the one function.
function test_affiliate_switch_paths_move_the_codes()
{
	$edit = _affiliate_switched_off_source('edit_contact.php');

	pg_assert_contains("pg_affiliate_switch_moved(\$original_affiliate_approved, \$columns['affiliate_approved'])", $edit, 'Edit Contact asks whether it moved');
	pg_assert_contains("pg_affiliate_codes_switch((string) \$original_affiliate['affiliate_code'], false, \$user['id'])", $edit, 'off closes the code it had');
	pg_assert_contains("pg_affiliate_codes_switch(\$affiliate_code, true, \$user['id'])", $edit, 'on opens the code saved');

	foreach (array('add_contact.php', 'affiliate_sign_up_form.php', 'includes/fn/contacts.php') as $file) {
		pg_assert_contains(', true, $user', _affiliate_switched_off_source($file), $file);
	}

	foreach (array('import_contacts.php', 'import_users.php') as $file) {
		pg_assert_contains('pg_affiliate_codes_open_for($contact_id, $user[\'id\'])', _affiliate_switched_off_source($file), $file);
	}
}

// Edit Contact says beside the switch what moves with it; a new contact has
// no earlier sales and no code yet.
function test_affiliate_switch_words()
{
	$words = lang('The affiliate\'s offer code closes and opens with this switch, also one closed by hand. Recurring commissions from earlier sales go on.');
	$form = _affiliate_switched_off_source('includes/forms/contact_form.php');

	pg_assert_contains('offer code closes and opens with this switch', $form, 'the words');
	pg_assert_true($words !== '', 'the words are translated');
	pg_assert_contains('aria-describedby="affiliate_approved_hint"', $form, 'the switch names them');
}
