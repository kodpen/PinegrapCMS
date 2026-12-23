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

// The part of My Account: whole for an approved affiliate, without the link
// and with the sentence for one who is off and owed, gone otherwise.
function test_affiliate_account_part()
{
	pg_assert_same(array('shown' => true, 'url' => 'https://x.test/?a=A%2B1', 'note' => ''), pg_affiliate_account_part(true, false, 'https://x.test/?a=A%2B1'), 'approved');
	pg_assert_same(array('shown' => true, 'url' => '', 'note' => lang('Your affiliate account is not active.')), pg_affiliate_account_part(false, true, 'https://x.test/?a=A'), 'off and owed');
	pg_assert_same(array('shown' => false, 'url' => '', 'note' => ''), pg_affiliate_account_part(false, false, 'https://x.test/?a=A'), 'off and paid');
}

// Every shipped layout prints the sentence, and the link only when there is one.
function test_affiliate_account_layouts()
{
	foreach (array('includes/templates/my_account.php', 'includes/templates/my_account_system.php', 'data/backups/english_default/layouts/971.php') as $file) {
		$source = _affiliate_switched_off_source($file);

		pg_assert_contains("<?php if (\$affiliate_note !== ''): ?>", $source, $file . ': the sentence');
		pg_assert_contains("<?php if (\$affiliate_url !== ''): ?>", $source, $file . ': the link');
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
	pg_assert_contains('aria-describedby="affiliate_approved_hint', $form, 'the switch names them');
}

// The sign-up form gives nobody a code that commissions already name.
function test_affiliate_sign_up_leaves_a_code_with_commissions()
{
	pg_assert_contains("pg_aff_code_earned(\$liveform->get_field_value('affiliate_code'))", _affiliate_switched_off_source('affiliate_sign_up_form.php'), 'asked for a code that is not kept');
}

// Where the shop approves, it is told how many commissions the code carries.
function test_affiliate_approval_names_the_commissions_of_the_code()
{
	pg_assert_same('', pg_affiliate_approval_commissions_note(0), 'none');
	pg_assert_contains('3', pg_affiliate_approval_commissions_note(3), 'the count');
	pg_assert_true(strpos(pg_affiliate_approval_commissions_note(1), '{var') === false, 'one, filled in');

	require_once(PG_FUNCTIONS_DIR . '/includes/forms/approve_affiliate_form.php');

	$contact = array('email_address' => 'a@example.test', 'affiliate_code' => 'AYSE10');
	$note = h(pg_affiliate_approval_commissions_note(3));

	pg_assert_contains($note, pg_approve_affiliate_form_card($contact, false, 3), 'Approve Affiliate says it');
	pg_assert_true(strpos(pg_approve_affiliate_form_card($contact, false, 0), 'approval_commissions') === false, 'not without commissions');
	pg_assert_true(strpos(pg_approve_affiliate_form_card($contact, true, 3), 'approval_commissions') === false, 'not once approved');

	pg_assert_contains('pg_affiliate_commission_count($row[\'affiliate_code\'])', _affiliate_switched_off_source('approve_affiliate.php'), 'counted for the screen');
	pg_assert_contains('pg_affiliate_commission_count($row[\'affiliate_code\'])', _affiliate_switched_off_source('edit_contact.php'), 'counted for Edit Contact');
	pg_assert_contains("pg_affiliate_approval_commissions_note(\$values['affiliate_commission_count'] ?? 0)", _affiliate_switched_off_source('includes/forms/contact_form.php'), 'Edit Contact says it');
}
