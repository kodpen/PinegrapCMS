<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the setting "Do not say whether an address has an account" covers on
 * the sign-up, the membership's sign-up and the storefront API's: every door
 * answers an address with an account and one without alike, nothing is opened
 * before the link's page was sent, and a site with the setting off keeps its
 * sign-up (includes/fn/email_confirmation.php, includes/fn/link_request.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_confirmation.php');

function _sign_up_same_run(array $in)
{
	return json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/sign_up_doors_run.php') . ' ' . escapeshellarg(json_encode($in))), true);
}

function _sign_up_same_form(array $change = array())
{
	return $change + array('first_name' => 'Ada', 'last_name' => 'Byron', 'username' => 'ada', 'email' => 'Ada@example.org');
}

function test_sign_up_same_answer_for_both_kinds_of_address()
{
	$new = _sign_up_same_run(array('form' => _sign_up_same_form()));
	$known = _sign_up_same_run(array('form' => _sign_up_same_form(), 'accounts' => array('ada@example.org')));

	pg_assert_same($new['answer'], $known['answer'], 'the same answer');
	pg_assert_same($new['form'], $known['form'], 'the same page');
	pg_assert_same(true, $new['answer']['sent']);
	pg_assert_contains(h(lang('Check your e-mail to finish.')), json_encode($new['form'], JSON_UNESCAPED_UNICODE));
	pg_assert_same(array(array(), array()), array($new['before'], $known['before']), 'nothing is written before the answer');

	pg_assert_same('turn ada@example.org', $new['after'][0], 'one address in two letter cases takes one turn');
	pg_assert_same('row email_confirmations ada@example.org', substr($new['after'][1], 0, 39), 'the address is kept as it is compared');
	pg_assert_same('mail Ada@example.org Your account at My Shop secret links 2', $new['after'][2], 'the links');
	pg_assert_same(3, count($new['after']), 'no account, contact, session or other mail');
	pg_assert_same(array('turn ada@example.org', 'mail Ada@example.org Your account at My Shop links 0'), $known['after'], 'the address is told');
}

function test_sign_up_same_answer_inside_the_hour()
{
	foreach (array(array(), array('ada@example.org')) as $accounts) {
		$again = _sign_up_same_run(array('form' => _sign_up_same_form(), 'accounts' => $accounts, 'held' => true));

		pg_assert_same(true, $again['answer']['sent'], 'the same answer');
		pg_assert_same(array(), $again['after'], 'nothing is changed or sent');
	}
}

function test_sign_up_same_field_errors()
{
	foreach (array(array('first_name' => ''), array('username' => 'taken'), array('username' => 'ada@example.org'), array('email_verify' => 'x@example.org')) as $change) {
		$new = _sign_up_same_run(array('form' => _sign_up_same_form($change), 'accounts' => array('taken')));
		$known = _sign_up_same_run(array('form' => _sign_up_same_form($change), 'accounts' => array('taken', 'ada@example.org')));

		pg_assert_true(count($new['errors']) > 0, json_encode($change));
		pg_assert_same($new['errors'], $known['errors'], json_encode($change));
		pg_assert_same(array(), array_merge($new['after'], $known['after']), 'no mail');
	}
}

function test_sign_up_same_no_password_is_kept()
{
	$run = _sign_up_same_run(array('form' => _sign_up_same_form(array('password' => 'Secret-1234', 'password_verify' => 'Secret-1234', 'password_hint' => 'my hint'))));

	pg_assert_same(true, $run['answer']['sent'], 'a layout that still asks for one is taken');
	pg_assert_false(strpos(json_encode($run), 'Secret-1234') !== false, 'not in the session, the request or the mail');
	pg_assert_false(strpos(json_encode($run), 'my hint') !== false, 'nor its hint');

	$error = _sign_up_same_run(array('form' => _sign_up_same_form(array('first_name' => '', 'password' => 'Secret-1234'))));
	pg_assert_false(strpos(json_encode($error), 'Secret-1234') !== false, 'nor on a form that comes back');
}

function test_sign_up_setting_off_keeps_the_sign_up()
{
	$form = _sign_up_same_form(array('password' => 'Secret-1234', 'password_verify' => 'Secret-1234'));

	foreach (array('off' => array('on' => false), 'on before the upgrade' => array('table' => false)) as $case => $site) {
		$new = _sign_up_same_run($site + array('form' => $form));
		$known = _sign_up_same_run($site + array('form' => $form, 'accounts' => array('ada@example.org')));

		pg_assert_same(array('account Ada@example.org'), $new['before'], $case . ': the account opens at once');
		pg_assert_same('email', $known['answer']['taken'], $case);
		pg_assert_same(array(), array_merge($new['after'], $known['after'], $known['before']), $case . ': nothing else');
		pg_assert_true(isset(_sign_up_same_run($site + array('form' => _sign_up_same_form()))['errors']['password']), $case . ': the password is asked for');
	}
}

// For everybody: a username that is an address is an account's way in.
function test_sign_up_username_is_no_address()
{
	foreach (array(true, false) as $on) {
		foreach (array('sign_up' => 'email', 'membership' => 'email_address') as $door => $field) {
			foreach (array(array(), array('jane@example.org')) as $accounts) {
				$form = array('first_name' => 'Ada', 'last_name' => 'Byron', 'member_id' => '7', 'username' => 'jane@example.org', $field => 'ada@example.org', 'password' => 'Secret-1234', 'password_verify' => 'Secret-1234');
				$run = _sign_up_same_run(array('on' => $on, 'door' => $door, 'form' => $form, 'accounts' => $accounts));

				pg_assert_same('A username cannot be an e-mail address. Please enter a different username.', $run['errors']['username'] ?? '', $door);
				pg_assert_same(array(), array_merge($run['before'], $run['after']), $door . ': nothing is written');
			}
		}
	}
}

function test_membership_sign_up_same_answer_for_both_kinds_of_address()
{
	$form = array('first_name' => 'Ada', 'last_name' => 'Byron', 'member_id' => '7', 'username' => 'ada', 'email_address' => 'ada@example.org');
	$contact = array('id' => 5, 'email_address' => 'file@example.org');
	$runs = array();

	foreach (array('new' => array(), 'known' => array('ada@example.org')) as $kind => $accounts) {
		foreach (array('match' => $contact, 'no match' => null) as $match => $found) {
			$runs[$kind . ', ' . $match] = _sign_up_same_run(array('door' => 'membership', 'form' => $form, 'accounts' => $accounts, 'contact' => $found));
		}
	}

	foreach ($runs as $case => $run) {
		pg_assert_same($runs['new, match']['answer'], $run['answer'], $case . ': the answer');
		pg_assert_same($runs['new, match']['form'], $run['form'], $case . ': the page');
		pg_assert_same(array(), $run['before'], $case . ': nothing before the answer');
	}

	foreach (array('known, match', 'known, no match') as $case) {
		pg_assert_same(array('turn ada@example.org', 'mail ada@example.org Your account at My Shop links 0'), $runs[$case]['after'], $case . ': the typed address is told');
	}

	$off = _sign_up_same_run(array('on' => false, 'door' => 'membership', 'form' => $form, 'accounts' => array('ada@example.org'), 'contact' => $contact));
	pg_assert_true(isset($off['errors']['email_address']), 'off: the error as before');
	pg_assert_same(array(), $off['after'], 'off: no mail');
}

// A username nobody typed is settled on the link's page, never at the form.
function test_sign_up_username_nobody_typed_is_settled_on_the_links_page()
{
	$form = _sign_up_same_form();
	unset($form['username']);
	$free = _sign_up_same_run(array('form' => $form));
	$taken = _sign_up_same_run(array('form' => $form, 'accounts' => array('ada')));

	pg_assert_same(true, $taken['answer']['sent'], 'the form ends as any other');
	pg_assert_same(array($free['answer'], $free['form']), array($taken['answer'], $taken['form']), 'the same page');

	$asks = function ($username, $accounts) {
		return _sign_up_same_run(array('door' => 'username', 'form' => array('address' => 'Ada@example.org', 'username' => $username), 'accounts' => $accounts));
	};

	pg_assert_same(false, $asks('', array()), 'made from the address and free: nothing is asked');
	pg_assert_same(true, $asks('', array('ada')), 'made from the address and taken: the page asks');
	pg_assert_same(false, $asks('countess', array('ada')), 'a typed one that is free');
}

// The request of a widget that asks everything, and what the page holds when
// nothing is touched. $change is what is touched.
// $site: others, log and session of the run.
function _sign_up_same_link(array $change = array(), array $entered = array(), array $site = array())
{
	return _sign_up_same_run($site + array('door' => 'link', 'accounts' => array('taken'), 'form' => $entered + array(
		'first_name' => 'Ada', 'last_name' => 'Byron', 'username' => 'ada', 'opt_in' => '1', 'opt_in_sms' => '1',
		'questions'  => array('opt_in' => 'News by e-mail?', 'opt_in_sms' => 'News by SMS?', 'legal_kvkk' => 'I agree.'),
		'opts'       => array('opt_in_asked' => true, 'sms_opt_in_asked' => true, 'kvkk_consent' => true, 'contact_fields' => array('mobile_phone' => '05321112233', 'company' => 'Engines Ltd')),
	), 'stands' => $change + array('first_name' => 'Ada', 'last_name' => 'Byron', 'username' => 'ada', 'mobile_phone' => '05321112233', 'opt_in' => '1', 'opt_in_sms' => '1', 'legal_kvkk' => '1')));
}

function test_sign_up_link_yes_left_standing()
{
	$run = _sign_up_same_link();

	if (!empty($run['skipped'])) {
		return;
	}

	pg_assert_same(array('first_name' => 'Ada', 'last_name' => 'Byron', 'opt_in' => '1', 'mobile_phone' => '05321112233', 'company' => 'Engines Ltd'), $run['contact']);
	pg_assert_same(array(
		'email:marketing pending signup then', 'email:marketing granted signup now',
		'sms:marketing pending signup then', 'sms:marketing granted signup now',
		'contract:kvkk pending signup then', 'contract:kvkk granted signup now',
	), $run['consents'], 'entered on one day, given on the other');
	pg_assert_same(array('audit create contacts ', 'account ada', 'unblocked ada@example.org'), $run['done']);
}

function test_sign_up_link_answers_changed_there()
{
	$away = _sign_up_same_link(array('opt_in' => '', 'opt_in_sms' => '', 'legal_kvkk' => ''));

	if (!empty($away['skipped'])) {
		return;
	}

	pg_assert_same(array('email:marketing refused signup_link now', 'sms:marketing refused signup_link now'), $away['consents'], 'a yes taken away is a no of the day of the link');
	pg_assert_same('0', $away['contact']['opt_in']);
	pg_assert_contains('audit create contacts ada@example.org · values changed at the link of the e-mail', implode("\n", $away['done']), 'the trail says so');

	$there = _sign_up_same_link(array(), array('opt_in' => '', 'opt_in_sms' => ''));
	pg_assert_same(array('email:marketing granted signup_link now', 'sms:marketing granted signup_link now'), array_slice($there['consents'], 0, 2), 'a yes ticked only there');

	$no = _sign_up_same_link(array('opt_in' => '', 'opt_in_sms' => ''), array('opt_in' => '', 'opt_in_sms' => ''));
	pg_assert_same(array('email:marketing refused signup then', 'sms:marketing refused signup then'), array_slice($no['consents'], 0, 2), 'a no left standing');
}

// The address is proven at the button: its owner's answer is every contact's
// of the address, over an earlier refusal, and none waits for a later proof.
function test_sign_up_link_answer_is_the_addresss()
{
	$refused = array('status' => 'refused', 'source' => 'unsubscribe', 'created_at' => 100);
	$yes = _sign_up_same_link(array(), array(), array('others' => array(3 => '0', 4 => '1'), 'log' => array($refused)));

	if (!empty($yes['skipped'])) {
		return;
	}

	pg_assert_same(array(1, 1, 1), array_map('intval', $yes['opt_ins']), 'a yes, for the contact that refused too');
	pg_assert_same(array('email:marketing pending signup then', 'email:marketing granted signup now'), array_values(preg_grep('/^email/', $yes['consents'])), 'written once');
	pg_assert_same(array(), $yes['waits'], 'nothing waits');

	$no = _sign_up_same_link(array('opt_in' => ''), array('opt_in' => ''), array('others' => array(3 => '1')));
	pg_assert_same(array(0, 0), array_map('intval', $no['opt_ins']), 'a no');
	pg_assert_same(array('email:marketing refused signup then'), array_values(preg_grep('/^email/', $no['consents'])));
	pg_assert_same(array(), $no['waits'], 'nor does a no');

	$opts = array('opt_in_asked' => false, 'sms_opt_in_asked' => false, 'kvkk_consent' => false, 'contact_fields' => array());
	$unasked = _sign_up_same_link(array(), array('opt_in' => '', 'opt_in_sms' => '', 'questions' => array(), 'opts' => $opts), array('others' => array(3 => '1', 4 => '0')));
	pg_assert_same(array(1, 0, 0), array_map('intval', $unasked['opt_ins']), 'not asked: the others keep theirs');
	pg_assert_same(array(), $unasked['consents']);
}

// What stands at the button counts, so a no is newer than a yes given between
// the form and the link.
function test_sign_up_link_no_against_a_yes_given_since()
{
	$no = _sign_up_same_link(array('opt_in' => ''), array('opt_in' => ''), array('log' => array(array('status' => 'granted', 'source' => 'checkout', 'created_at' => 700))));

	if (empty($no['skipped'])) {
		pg_assert_same(array('email:marketing refused signup_link now'), array_values(preg_grep('/^email/', $no['consents'])));
		pg_assert_same(array(), $no['waits']);
	}
}

function test_sign_up_link_yes_lifts_a_block_whatever_was_recorded()
{
	$again = _sign_up_same_link(array(), array(), array('log' => array(array('status' => 'granted', 'source' => 'account', 'created_at' => 100))));

	if (empty($again['skipped'])) {
		pg_assert_same(array(), preg_grep('/^email/', $again['consents']), 'the same answer is not written again');
		pg_assert_true(in_array('unblocked ada@example.org', $again['done'], true));
		pg_assert_false(in_array('unblocked ada@example.org', _sign_up_same_link(array('opt_in' => ''))['done'], true), 'a no lifts none');
	}
}

// What staff tick while signed in as a customer is recorded as theirs.
function test_sign_up_link_opened_by_staff()
{
	$staff = _sign_up_same_link(array(), array('opt_in' => ''), array('session' => array('ghost' => true)));

	if (empty($staff['skipped'])) {
		pg_assert_same(array('email:marketing granted panel now'), array_values(preg_grep('/^email/', $staff['consents'])));
	}
}

function test_sign_up_link_sms_is_for_the_number_shown()
{
	$emptied = _sign_up_same_link(array('mobile_phone' => ''));

	if (!empty($emptied['skipped'])) {
		return;
	}

	pg_assert_same(array(), preg_grep('/^sms/', $emptied['consents']), 'no number, no yes');
	pg_assert_same(array('mobile_phone' => '', 'company' => ''), array_slice($emptied['contact'], 3), 'the fields the page does not show are left out');

	$other = _sign_up_same_link(array('mobile_phone' => '05339998877'));
	pg_assert_same(array('sms:marketing granted signup_link now'), array_values(preg_grep('/^sms/', $other['consents'])), 'a yes for another number is of the day of the link');
	pg_assert_same(array('mobile_phone' => '05339998877', 'company' => ''), array_slice($other['contact'], 3));
}

function test_sign_up_link_another_name_leaves_the_fields_not_shown_out()
{
	foreach (array(array('first_name' => 'Grace'), array('last_name' => 'Hopper')) as $change) {
		$run = _sign_up_same_link($change);

		if (!empty($run['skipped'])) {
			return;
		}

		pg_assert_same($change + array('mobile_phone' => '05321112233', 'company' => ''), array_intersect_key($run['contact'], $change + array('company' => 1, 'mobile_phone' => 1)), key($change));
	}
}

function test_sign_up_link_username_is_checked_at_the_button()
{
	$run = _sign_up_same_link(array('username' => 'taken'));

	if (!empty($run['skipped'])) {
		return;
	}

	pg_assert_same(array('username' => 'The username you entered is already in use. Please enter a different username.'), $run['errors']);
	pg_assert_same(array(), $run['done'], 'nothing is opened');
	pg_assert_same('account countess', _sign_up_same_link(array('username' => 'countess'))['done'][1], 'another one');
}

// The e-mails carry nothing that was entered: that is for the link alone.
function test_sign_up_mails_hold_nothing_entered()
{
	foreach (array('pg_sign_up_text', 'pg_email_confirmation_tried_text') as $name) {
		$source = pg_test_function_source($name);
		pg_assert_same(0, preg_match('/first_name|last_name|username|\$data/', $source), $name);
	}

	pg_assert_contains('return pg_sign_up_text(pg_email_confirmation_site(), pg_tr_script_url($url . $token, $data[\'language\']), pg_tr_script_url($url . $refuse, $data[\'language\']));', pg_test_function_source('pg_sign_up_send'), 'the site and the links alone');
}

// A box is shown with the words the form put at it.
function test_sign_up_question_words_are_the_forms_own()
{
	$label = function (array $props) {
		return array('type' => 'semantic', 'props' => $props + array('tag' => 'label', '_attrs' => array(array('name' => 'for', 'value' => 'box'))));
	};
	$box = array('type' => 'semantic', 'props' => array('tag' => 'input', 'id' => 'box', '_attrs' => array(array('name' => 'type', 'value' => 'checkbox'), array('name' => 'name', 'value' => 'opt_in_sms'))));

	pg_assert_same('Text me about matches', pg_sign_up_widget_question(array('type' => 'root', 'children' => array($box, $label(array('text' => 'Text me about matches')))), 'opt_in_sms'));
	pg_assert_same('', pg_sign_up_widget_question(array('type' => 'root', 'children' => array($box)), 'opt_in_sms'), 'none: the site\'s sentence stands in');
	pg_assert_same('', pg_sign_up_widget_question(array('type' => 'root', 'children' => array()), 'opt_in'), 'no such box');
}

function test_link_request_state()
{
	$row = array('token_hash' => hash('sha256', 'yes'), 'refuse_hash' => hash('sha256', 'no'), 'expires_at' => 1000);

	pg_assert_same('confirm', pg_link_request_state($row, 'yes', 999));
	pg_assert_same('refuse', pg_link_request_state($row, 'no', 999));
	pg_assert_same('invalid', pg_link_request_state($row, 'yes', 1000), 'too old');
	pg_assert_same('invalid', pg_link_request_state($row, 'other', 999), 'replaced');
	pg_assert_same('invalid', pg_link_request_state(array('token_hash' => null, 'refuse_hash' => null) + $row, 'yes', 999), 'used');
	pg_assert_same('invalid', pg_link_request_state($row, '', 999), 'no token');
	pg_assert_same('invalid', pg_link_request_state(null, 'yes', 999), 'no request');
}

// Opening a link changes nothing: the page acts on a POST with its token.
function test_sign_up_link_page_acts_on_a_post()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/confirm_sign_up.php');

	pg_assert_contains("if (\$pg_su_post) {\n    validate_token_field();", $source);
	pg_assert_contains("if (\$pg_su_post && (\$pg_su_state === 'confirm')) {", $source);
	pg_assert_contains("if (\$pg_su_post && (\$pg_su_state === 'refuse')) {", $source);
	pg_assert_same(1, substr_count($source, 'pg_sign_up_confirm('));
	pg_assert_same(1, substr_count($source, 'pg_sign_up_refuse('));
	pg_assert_contains('t', waf_credential_params('confirm_sign_up.php'), 'the firewall log masks the token');

	$confirm = pg_test_function_source('pg_sign_up_confirm');
	pg_assert_true(strpos($confirm, 'pg_link_request_claim(') < strpos($confirm, 'pg_member_register_write('), 'the token is spent before the account opens');
	pg_assert_true(strpos($confirm, 'pg_link_request_address_known(') < strpos($confirm, 'pg_link_request_claim('), 'an address that got an account since opens none');
}

// Every try counts while the setting is on, by visitor and by address.
function test_sign_up_every_try_counts()
{
	$entrance = pg_test_read_source(PG_FUNCTIONS_DIR . '/registration_entrance.php');

	pg_assert_contains('$every_try = pg_email_confirmation_on();', $entrance);
	pg_assert_contains("\$typed_throttled = \$every_try && pg_visitor_typed_address_throttled(", $entrance, 'by the address, before the visitor\'s own');
	pg_assert_contains("if (pg_visitor_write_throttled('account', \$every_try) || \$typed_throttled) {", $entrance, 'one refusal');

	$api = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_customer.php');
	$sign_up = substr($api, (int) strpos($api, 'function api_storefront_customer_sign_up('));

	pg_assert_true(strpos($sign_up, "api_storefront_sign_up_counted();\n\t\tapi_storefront_sign_up_address_guard(") < strpos($sign_up, 'pg_member_register('), 'the API counts before it asks');
	pg_assert_true(strpos($sign_up, "api_ok(array('accepted' => true), 202);") < strpos($sign_up, 'api_storefront_taken('), 'one answer');
}

function test_storefront_sign_up_document_names_the_second_answer()
{
	if (!defined('PG_API_ENTRY')) {
		define('PG_API_ENTRY', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/api/storefront.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');

	foreach (api_storefront_routes() as $route) {
		if ($route['id'] === 'storefront.customer.sign_up') {
			pg_assert_same(array('accepted' => 'boolean'), $route['also_succeeds']['202']['returns']);
			pg_assert_contains('202 with accepted: true for every address', $route['description']);

			return;
		}
	}

	pg_assert_true(false, 'the route is there');
}

// The register button of a layout without password boxes is the sign-up
// form's, never the sign-in form's above it.
function test_sign_up_layout_without_password_boxes()
{
	$html = '<form id="login-form"><input type="password" name="password" id="p"><button type="submit">In</button></form>'
		. '<form id="register-form"><input name="email"><div><label for="q">P</label><input type="password" name="password" id="q"></div><button type="submit">Up</button><input type="hidden" name="register" value="true"></form>';
	$drawn = pg_link_request_form_html($html, 'register');

	pg_assert_same('<form id="login-form"><input type="password" name="password" id="p"><button type="submit">In</button></form>'
		. '<form id="register-form"><input name="email"><button type="submit">Up</button><input type="hidden" name="register" value="true"></form>', $drawn);

	$consent = pg_legal_kvkk_signup_html($drawn, array(), '', 'I agree');
	pg_assert_true(strpos($consent, 'I agree') > strpos($consent, 'id="register-form"'), 'the consent box stands on the sign-up form');

	$membership = pg_legal_kvkk_signup_html('<form><button type="submit">In</button></form><form><input name="member_id"><button type="submit">Up</button></form>', array(), '', 'I agree');
	pg_assert_true(strpos($membership, 'I agree') > strpos($membership, 'name="member_id"'), 'and on a membership\'s');
}
