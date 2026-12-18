<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Application Access's edit drawer after a refused Save
 * (api_app_drawer_typed() in includes/api/app_drawer_view.php): the values
 * kept for the drawer to show again, the tab that holds the fault, and no
 * secret handed back.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/app_drawer_view.php');

function api_app_drawer_typed_test_post()
{
	return array(
		'api_action'         => 'update',
		'app_id'             => '12',
		'name'               => '',
		'description'        => 'Orders <b>sync</b>',
		'ip_allowlist'       => '10.0.0.1, nonsense',
		'expires_at'         => '2027-03-01',
		'rate_limit_per_min' => '120',
		'scope'              => array('orders' => 'write', 'pages' => 'read', 'files' => '', 'unknown' => 'write', 'products' => 'admin'),
		'mail_send'          => '1',
		'mail_send_boxes'    => '3,5',
		'mail_send_daily'    => '40',
		'api_secret'         => 'sk_live_secret',
		'secret'             => 'sk_other',
		'token'              => 'tok_abc'
	);
}

// A refused Save keeps every field the drawer posts, in the shape the
// drawer is filled from, so the other tabs keep what was typed.
function test_api_app_drawer_typed_keeps_the_values()
{
	$typed = api_app_drawer_typed(12, api_app_drawer_typed_test_post(), 'name', array('orders', 'pages', 'files', 'products'), array(3, 5, 8));

	pg_assert_same(12, $typed['app_id'], 'the application');
	pg_assert_same('#d_general', $typed['tab'], 'a blank name opens Overview');
	pg_assert_same(array(
		'name'        => '',
		'description' => 'Orders <b>sync</b>',
		'status'      => 'disabled',
		'ip'          => '10.0.0.1, nonsense',
		'expires'     => '2027-03-01',
		'rate'        => '120',
		'scopes'      => array('orders' => 'write', 'pages' => 'read', 'files' => '', 'products' => ''),
		'mail_boxes'  => array('3', '5'),
		'mail_daily'  => '40'
	), $typed['values'], 'the values, known permission groups and positions only');
}

// No secret or token is ever handed back through the session.
function test_api_app_drawer_typed_hands_back_no_secret()
{
	$typed = api_app_drawer_typed(12, api_app_drawer_typed_test_post(), 'ip', array('orders'), array(3, 5));
	$flat = json_encode($typed);

	pg_assert_true(strpos($flat, 'sk_live_secret') === false, 'no application secret');
	pg_assert_true(strpos($flat, 'sk_other') === false, 'no secret');
	pg_assert_true(strpos($flat, 'tok_abc') === false, 'no token');
}

// The tab named is the one that holds the fault.
function test_api_app_drawer_typed_picks_the_faults_tab()
{
	foreach (array('name', 'description', 'ip_allowlist', 'ip', 'rate') as $fault) {
		pg_assert_same('#d_general', api_app_drawer_fault_tab($fault), $fault . ' sits on Overview');
	}

	pg_assert_same('#d_perms', api_app_drawer_fault_tab('mail'), 'Send e-mail without approval sits on Permissions');
	pg_assert_same('#d_general', api_app_drawer_fault_tab('other'), 'anything else opens Overview');

	foreach (array('ip', 'ip_allowlist', 'rate') as $fault) {
		pg_assert_same('pg-fold-d-advanced', api_app_drawer_fault_fold($fault), $fault . ' sits in Advanced, shown open');
	}

	foreach (array('name', 'description', 'mail') as $fault) {
		pg_assert_same('', api_app_drawer_fault_fold($fault), $fault . ' sits in no fold');
	}

	$typed = api_app_drawer_typed(12, array('ip_allowlist' => 'x'), 'ip', array(), array());

	pg_assert_same('pg-fold-d-advanced', $typed['fold'], 'handed with the values');
}

// A switched-on status, a section not posted and odd input types.
function test_api_app_drawer_typed_edges()
{
	$typed = api_app_drawer_typed(3, array('name' => array('x'), 'status' => 'active', 'scope' => 'x'), 'rate', array('orders'), array());

	pg_assert_same('', $typed['values']['name'], 'an array is no name');
	pg_assert_same('active', $typed['values']['status'], 'switched on');
	pg_assert_same(array('orders' => ''), $typed['values']['scopes'], 'no scope posted');
	pg_assert_true(!array_key_exists('mail_boxes', $typed['values']), 'mail section not posted: the saved one stays');

	$off = api_app_drawer_typed(3, array('mail_send' => ''), 'mail', array(), array(3));

	pg_assert_same(array(), $off['values']['mail_boxes'], 'switched off');
	pg_assert_same(0, $off['values']['mail_daily'], 'no limit');
	pg_assert_same('#d_perms', $off['tab'], 'the mail fault');

	$long = api_app_drawer_typed(3, array('ip_allowlist' => str_repeat('1', 9000)), 'ip_allowlist', array(), array());

	pg_assert_same(5000, strlen($long['values']['ip']), 'cut so the session stays small');
}

// A mailbox removed between the drawer's Allow and its Save is dropped from
// what is handed back: with none left the section reads Off and asks for a
// mailbox again. It stayed switched on with a blank mailbox name, and the
// hidden field posted the removed id, so Save was refused again (#16425).
function test_api_app_drawer_typed_drops_a_removed_mailbox()
{
	$post = array('mail_send' => '1', 'mail_send_boxes' => '7', 'mail_send_daily' => '25');
	$gone = api_app_drawer_typed(4, $post, 'mail', array(), array(3));

	pg_assert_same(array(), $gone['values']['mail_boxes'], 'the removed mailbox is not handed back');
	pg_assert_same(0, $gone['values']['mail_daily'], 'no mailbox, no limit: the switch reads Off');

	$post['mail_send_boxes'] = '7, 3';
	$kept = api_app_drawer_typed(4, $post, 'mail', array(), array('3', '5'));

	pg_assert_same(array('3'), $kept['values']['mail_boxes'], 'the mailbox that is still there stays');
	pg_assert_same('25', $kept['values']['mail_daily'], 'with its limit');
}

// The field a refused Save names gets the focus once the drawer is open;
// the IP list sits below the fold on a phone (#16364).
function test_api_app_drawer_typed_names_the_field_to_focus()
{
	$fields = array('name' => 'd_name', 'description' => 'd_description', 'ip' => 'd_ip', 'ip_allowlist' => 'd_ip', 'rate' => 'd_rate', 'mail' => 'd_mail_on');

	foreach ($fields as $fault => $id) {
		pg_assert_same($id, api_app_drawer_fault_field($fault), $fault);
	}

	pg_assert_same('', api_app_drawer_fault_field('other'), 'anything else: no field');
	pg_assert_same('d_rate', api_app_drawer_typed(4, array(), 'rate', array(), array())['focus'], 'handed with the values');
}

// The picker's counts are read again when the drawer opens: a reopen after
// a refused Save sets the radios on page load, with no click or key to
// recount them, and the counts read "0 / 38" (#16424).
function test_api_app_drawer_recounts_the_picker_on_open()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/api_settings.php');
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/api_app_access.js');

	pg_assert_contains('root.pgAppAccess.refreshAll = ', $script, 'the picker script recounts on request');
	pg_assert_contains('window.pgAppAccess.refreshAll()', $screen, 'opening an application recounts');
	pg_assert_contains('back.focus', $screen, 'the faulty field gets the focus');
}

// The screen's update branch hands the typed values on every refusal, and
// the script reopens the drawer on the tab with them.
function test_api_app_drawer_typed_is_wired()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/api_settings.php');

	pg_assert_true(substr_count($screen, 'api_app_drawer_refused(') >= 4, 'every refusal of the update branch keeps what was typed');
	pg_assert_contains("unset(\$_SESSION['software']['api_drawer_typed'])", $screen, 'read once');
	pg_assert_contains('var DRAWER_TYPED = ', $screen, 'handed to the script');
	pg_assert_contains('back.typed', $screen, 'the drawer fills from them');
}

// A refused Save hands the drawer its sentence and, for the IP list, every
// value that failed the check, so the drawer writes the refusal under the
// field and marks the rejected chips. The sentence was only in the page's
// notice behind the drawer, hidden by it on a phone (#16453).
function test_api_app_drawer_typed_carries_the_refusal()
{
	$typed = api_app_drawer_typed(12, array('ip_allowlist' => '999.1.1.1, 10.0.0.1, x'), 'ip', array(), array(), 'Not an IP address or range: 999.1.1.1', array('999.1.1.1', 'x'));

	pg_assert_same('Not an IP address or range: 999.1.1.1', $typed['message'], 'the sentence');
	pg_assert_same(array('999.1.1.1', 'x'), $typed['rejected'], 'every rejected value');

	$plain = api_app_drawer_typed(12, array(), 'rate', array(), array(), 'The rate limit is a whole number of requests a minute, from 1 to 6000.', array('kept only for the IP list'));

	pg_assert_same(array(), $plain['rejected'], 'no rejected chips outside the IP list');

	$none = api_app_drawer_typed(12, array(), 'name', array(), array());

	pg_assert_same('', $none['message'], 'no sentence given: none');
	pg_assert_same(array(), $none['rejected'], 'no rejected values');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/api_settings.php');

	pg_assert_contains('pgFieldInvalid(', $screen, 'the drawer marks the field with the look\'s field error');
	pg_assert_contains('theme-danger', $screen, 'the rejected chips take the danger tone');
	pg_assert_contains('back.message', $screen, 'the sentence reaches the drawer');
}
