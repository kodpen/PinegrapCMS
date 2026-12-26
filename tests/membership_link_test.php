<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for linking a membership to an account by member number
 * (includes/fn/membership_link.php): the decision, the end date that stays,
 * and the wait. The writes are checked on a sandbox.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/membership_link.php');

function pg_test_membership_link_account(array $change = array())
{
	return array_merge(array('user_id' => 7, 'verified' => true, 'email' => 'ayse@example.com', 'contact_id' => 20, 'member_id' => '', 'expiration_date' => '0000-00-00'), $change);
}

function pg_test_membership_link_contact(array $change = array())
{
	return array_merge(array('id' => 30, 'member_id' => 'M-100', 'email_address' => 'ayse@example.com', 'expiration_date' => '2027-06-01', 'user_id' => 0), $change);
}

function pg_test_membership_link(array $account, array $contacts, $number = 'M-100')
{
	return pg_membership_link_decision($account, $number, $contacts, '2026-12-23');
}

function test_membership_link_writes_on_the_accounts_contact()
{
	pg_assert_same(
		array('result' => 'link', 'contact_id' => 20, 'member_id' => 'M-100', 'expiration_date' => '2027-06-01'),
		pg_test_membership_link(pg_test_membership_link_account(), array(pg_test_membership_link_contact())));
}

function test_membership_link_takes_the_contact_when_the_account_has_none()
{
	pg_assert_same(
		array('result' => 'take', 'contact_id' => 30, 'member_id' => 'M-100', 'expiration_date' => '2027-06-01'),
		pg_test_membership_link(pg_test_membership_link_account(array('contact_id' => 0)), array(pg_test_membership_link_contact())));
}

function test_membership_link_asks_for_a_verified_address()
{
	$answer = pg_test_membership_link(pg_test_membership_link_account(array('verified' => false)), array(pg_test_membership_link_contact()));
	pg_assert_same('unverified', $answer['result']);
}

function test_membership_link_compares_addresses_and_numbers()
{
	$link = function ($contact, $number = 'M-100') {
		$answer = pg_test_membership_link(pg_test_membership_link_account(), array(pg_test_membership_link_contact($contact)), $number);
		return $answer['result'];
	};

	pg_assert_same('link', $link(array('email_address' => ' Ayse@Example.COM ')), 'letter case and spaces');
	pg_assert_same('link', $link(array(), ' m-100 '), 'number typed in small letters');
	pg_assert_same('refused', $link(array('email_address' => 'ayse+club@example.com')), 'a tag is another address');
	pg_assert_same('refused', $link(array('email_address' => 'ayse@exámple.com')), 'an accent is another address');
	pg_assert_same('refused', $link(array('email_address' => '')), 'no address');
	pg_assert_same('refused', $link(array('member_id' => 'M-101')), 'another number');
	pg_assert_same('refused', $link(array('member_id' => ''), ''), 'no number');
}

function test_membership_link_other_cases()
{
	$refused = array('result' => 'refused', 'contact_id' => 0, 'member_id' => '', 'expiration_date' => '');
	$account = pg_test_membership_link_account();

	pg_assert_same($refused, pg_test_membership_link($account, array()), 'no contact');
	pg_assert_same($refused, pg_test_membership_link($account, array(pg_test_membership_link_contact(array('email_address' => 'b@example.com')))), 'another address');
	pg_assert_same($refused, pg_test_membership_link($account, array(pg_test_membership_link_contact(array('expiration_date' => '2026-12-22')))), 'ended');
	pg_assert_same($refused, pg_test_membership_link($account, array(pg_test_membership_link_contact(array('user_id' => 9)))), 'of another account');
	pg_assert_same($refused, pg_test_membership_link(pg_test_membership_link_account(array('member_id' => 'M-5')), array(pg_test_membership_link_contact())), 'the account has another number');
}

function test_membership_link_same_number_on_the_accounts_contact()
{
	$answer = pg_test_membership_link(
		pg_test_membership_link_account(array('member_id' => 'm-100', 'expiration_date' => '2026-01-01')),
		array(pg_test_membership_link_contact()));

	pg_assert_same('link', $answer['result']);
	pg_assert_same('2027-06-01', $answer['expiration_date']);
}

// Staff cleared the number of a person who left and the end date stayed.
function test_membership_link_counts_no_old_date_of_an_account_without_a_number()
{
	$answer = pg_test_membership_link(
		pg_test_membership_link_account(array('expiration_date' => '2028-01-01')),
		array(pg_test_membership_link_contact()));

	pg_assert_same('2027-06-01', $answer['expiration_date']);
}

function test_membership_link_takes_the_longest_of_several_contacts()
{
	$answer = pg_test_membership_link(pg_test_membership_link_account(array('contact_id' => 0)), array(
		pg_test_membership_link_contact(array('id' => 31, 'expiration_date' => '2026-12-23')),
		pg_test_membership_link_contact(array('id' => 32, 'expiration_date' => '2028-01-01')),
		pg_test_membership_link_contact(array('id' => 33, 'expiration_date' => '2027-01-01'))));

	pg_assert_same(32, $answer['contact_id']);
}

function test_membership_link_end_date()
{
	pg_assert_same('2027-06-01', pg_membership_link_end('', '0000-00-00', '2027-06-01'), 'a blank date without a number is no end');
	pg_assert_same('2027-06-01', pg_membership_link_end('', '2026-01-01', '2027-06-01'));
	pg_assert_same('2027-06-01', pg_membership_link_end('', '2028-01-01', '2027-06-01'), 'an old date without a number is no membership');
	pg_assert_same('2027-06-01', pg_membership_link_end(' ', '2028-01-01', '2027-06-01'), 'a blank number is none');
	pg_assert_same('2028-01-01', pg_membership_link_end('M-100', '2028-01-01', '2027-06-01'), 'with a number the later one stays');
	pg_assert_same('0000-00-00', pg_membership_link_end('', '2028-01-01', '0000-00-00'), 'lifetime wins');
	pg_assert_same('0000-00-00', pg_membership_link_end('', '2028-01-01', ''), 'a blank end is lifetime');
	pg_assert_same('0000-00-00', pg_membership_link_end('M-100', '0000-00-00', '2027-06-01'), 'the account is a lifetime member');
}

function test_membership_link_retry_after()
{
	pg_assert_same(0, pg_membership_link_retry_after(array('hits' => 9, 'window_start' => 86400), 90000));
	pg_assert_same(82800, pg_membership_link_retry_after(array('hits' => 10, 'window_start' => 86400), 90000));
	pg_assert_same(1, pg_membership_link_retry_after(array('hits' => 11, 'window_start' => 86400), 172800));

	$scopes = waf_rate_long_scopes();
	pg_assert_same(86400, $scopes['memlink'] ?? null);
}

// The designed Membership widget draws the form for a signed-in account: the
// answers of membership_entrance.php come back to the widget's page, checked
// as a local address, and its Messages block prints them once.
function test_membership_link_form_on_a_designed_page()
{
	require_once(__DIR__ . '/helpers/source_reader.php');

	$screen = pg_test_function_source('pg_membership_link_screen');
	pg_assert_contains('<input type="hidden" name="return_to" value="\' . h($return_to) . \'">', $screen, 'the page it came from');
	pg_assert_contains("\$messages = (\$return_to === '') ? \$form->get_messages() : '';", $screen, 'the widget prints the messages');

	$widget = pg_test_function_source('_render_system_widget_membership');
	pg_assert_contains("if (!pg_preview_as_viewer()['preview'] && (USER_MEMBER != true) && pg_membership_link_visitor()) {", $widget, 'a member account without a running membership');

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/membership_entrance.php');
	$start = (int) strpos($source, 'if ($pg_link_submit) {');
	$branch = substr($source, $start, (int) strpos($source, '// if the login form was submitted') - $start);
	pg_assert_contains("pg_safe_redirect_path((string) (\$_POST['return_to'] ?? ''), '/__none__')", $branch, 'only a local address');
	pg_assert_same(false, strpos($branch, "HOSTNAME . \$_POST"), 'never the posted address');
	pg_assert_same(1, substr_count($branch, 'pg_membership_link_refused_message()'), 'one sentence for every reason');
}

function test_membership_link_form_in_a_widget_tree()
{
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'content', 'props' => array('contentType' => 'paragraph', 'text' => 'Members'), 'children' => array()),
		array('type' => 'content', 'props' => array('contentType' => 'messages'), 'children' => array())));
	$form = new liveform('membership_entrance');
	$html = _pg_member_render_signed_in($tree, $form, 'membership_entrance', '', '/join', array(), array(), array(), '<form>number</form>');

	pg_assert_contains('<p>Members</p>', $html);
	pg_assert_true(strpos($html, h(lang('You are already signed in.'))) < strpos($html, '<form>number</form>'), 'after the messages');
}

// A page of the Membership Entrance type is where the receipt's "Open your
// membership" leads: it stays open to a signed-in account that has none yet,
// and forwards everybody else as the screen of the software directory does.
function test_membership_entrance_page_stays_open_to_an_account_without_one()
{
	pg_assert_same(false, pg_membership_entrance_forwards(true, false), 'a customer account without a membership types its number');
	pg_assert_same(true, pg_membership_entrance_forwards(true, true), 'a member has nothing to type');
	pg_assert_same(true, pg_membership_entrance_forwards(false, false), 'staff');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page.php');
	$start = (int) strpos($source, "case 'membership entrance':");
	pg_assert_contains('pg_membership_entrance_forwards(pg_membership_link_visitor(), USER_MEMBER == true)', substr($source, $start, (int) strpos($source, 'break;', $start) - $start));
}
