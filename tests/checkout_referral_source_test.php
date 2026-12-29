<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "How did you hear about us?" on the billing information and express order
 * pages: only a referral source of the site is stored with the order and the
 * contact.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contacts.php');

// What is left in the field, and its error, after $value was checked.
function checkout_referral_source_after($value, $posted = true, $sources = null)
{
	$kept = isset($_SESSION) ? $_SESSION : null;
	$_SESSION = array();
	$liveform = new liveform('checkout_referral_source_test');
	$liveform->assign_field_value('referral_source', $value);

	if ($sources === null) {
		$sources = array(array('name' => 'Word of Mouth', 'code' => 'Referral'), array('name' => 'Facebook', 'code' => 'Facebook'));
	}

	pg_referral_source_liveform_check($liveform, $sources, $posted);
	$after = array($liveform->get_field_value('referral_source'), (bool) $liveform->check_field_error('referral_source'));
	$_SESSION = ($kept === null) ? array() : $kept;

	return $after;
}

function test_checkout_referral_source_offered_or_empty_is_kept()
{
	pg_assert_same(array('Referral', false), checkout_referral_source_after('Referral'));
	pg_assert_same(array('', false), checkout_referral_source_after(''));
	pg_assert_same(array('Referral', false), checkout_referral_source_after('word of mouth'), 'its name is taken by its code');
}

function test_checkout_referral_source_not_offered_is_refused()
{
	pg_assert_same(array('', true), checkout_referral_source_after('zz99'));
	pg_assert_same(array('', true), checkout_referral_source_after(str_repeat('z', 3000)));
	pg_assert_same(array('', true), checkout_referral_source_after("a\xff\xfeb"));
}

function test_checkout_referral_source_the_buyer_did_not_send_stops_no_order()
{
	pg_assert_same(array('Radio 2019', false), checkout_referral_source_after('Radio 2019', false), 'filled in from the contact, on a page without the field');
	pg_assert_same(array('', false), checkout_referral_source_after('Facebook', true, array()), 'the site has no referral sources');
}
