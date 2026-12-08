<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the customer a Workspace channel is about
 * (includes/workspace/customer.php) that need no database: a customer
 * deleted since it was chosen is nobody, and the channel's head draws no
 * "Deleted record" chip for it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

// A tag as ws_refs_resolve() hands it over.
function workspace_channel_customer_hunt_test_ref($type, $id, $label, $known, $gone = false)
{
	$ref = array('type' => $type, 'id' => $id, 'label' => $label, 'url' => $known ? '/p/x.php?id=' . $id : '', 'meta' => '', 'status' => '', 'icon' => 'bi-person-vcard', 'known' => $known);

	if ($gone) {
		$ref['gone'] = true;
	}

	return $ref;
}

// A customer deleted since it was chosen is nobody; one the reader may not
// see stays, named by its kind; a tie the reader may not see is left out.
function test_ws_customer_present_build_deleted_customer_is_nobody()
{
	$links = array(array('sigil' => '#', 'type' => 'contact', 'id' => 7));
	$gone = array(
		'user_account:31' => workspace_channel_customer_hunt_test_ref('user_account', 31, 'Deleted record', false, true),
		'contact:7'       => workspace_channel_customer_hunt_test_ref('contact', 7, 'Ayşe Demir', true),
	);

	pg_assert_same(null, ws_customer_present_build('user_account', 31, $links, $gone), 'a deleted user is no customer');
	pg_assert_same(null, ws_customer_present_build('user_account', 31, $links, array()), 'nor one not resolved at all');

	$hidden = array(
		'user_account:31' => workspace_channel_customer_hunt_test_ref('user_account', 31, '', false),
		'contact:7'       => workspace_channel_customer_hunt_test_ref('contact', 7, 'Ayşe Demir', false),
	);
	$out = ws_customer_present_build('user_account', 31, $links, $hidden);

	pg_assert_true(is_array($out), 'a customer the reader may not see stays');
	pg_assert_same('User #31', $out['customer']['label'], 'named by its kind and number');
	pg_assert_same(array(), $out['links'], 'a tie the reader may not see is left out');

	$seen = array(
		'user_account:31' => workspace_channel_customer_hunt_test_ref('user_account', 31, 'ayse', true),
		'contact:7'       => workspace_channel_customer_hunt_test_ref('contact', 7, 'Ayşe Demir', true),
	);
	$out = ws_customer_present_build('user_account', 31, $links, $seen);

	pg_assert_same('ayse', $out['customer']['label'], 'the customer by its name');
	pg_assert_same('Ayşe Demir', $out['links'][0]['label'] ?? '', 'with its contact');
}

// With Accounting off the contact of a current account cannot be read
// (ws_customer_contact_of() answers 0): a channel about one keeps its
// contact_id instead of losing it on the next listing. A user's contact is
// always read; a contact is its own.
function test_ws_customer_tie_readable()
{
	pg_assert_false(defined('ERP_ENABLED') && ERP_ENABLED, 'the runner has Accounting off');
	pg_assert_same(0, ws_customer_contact_of('erp_account', 9), 'an account\'s contact reads as none with Accounting off');
	pg_assert_false(ws_customer_tie_readable('erp_account'), 'so it is not brought in step');
	pg_assert_true(ws_customer_tie_readable('user_account'), 'a user\'s contact is');
	pg_assert_false(ws_customer_tie_readable('contact'), 'a contact is its own');

	$reflection = new ReflectionFunction('ws_channel_customer_present');
	$source = implode('', array_slice(file($reflection->getFileName()), $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));

	pg_assert_contains('ws_customer_tie_readable($type)', $source, 'the channel\'s contact is written only when it can be read');
}

// A lead's channel is named by what is left once # and spaces are taken off
// the front: a first name of "#" gives way to the company, not to an empty
// name that ws_channel_create() refuses.
function test_ws_lead_channel_name_skips_what_is_only_hashes()
{
	pg_assert_same('Acme', ws_lead_channel_name(array('first_name' => '#', 'company' => 'Acme'), 9), 'the company after a name of #');
	pg_assert_same('a@example.com', ws_lead_channel_name(array('first_name' => '# #', 'company' => '##', 'email_address' => 'a@example.com'), 9), 'the address after them');
	pg_assert_same('Contact #9', ws_lead_channel_name(array('company' => '#'), 9), 'the contact\'s number when nothing is left');
	pg_assert_same('1 Store', ws_lead_channel_name(array('company' => '#1 Store'), 9), 'a leading # is still taken off');
}
