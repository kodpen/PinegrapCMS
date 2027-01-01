<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An e-mail address over its limit of submissions for the day holds back what
 * the form writes to it, never the message.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(PG_FUNCTIONS_DIR . '/includes/fn/support_forms.php');

// The counters as waf_rate holds them, one total a scope.
function pg_test_address_limit_record(array &$counts)
{
	return function ($subject, $scope) use (&$counts) {
		$counts[$scope] = ($counts[$scope] ?? 0) + 1;

		return $counts[$scope];
	};
}

// The address's row refuses nothing and is handed back; the rows after it
// are counted, as the submission is taken.
function test_form_address_limit_take_hands_the_address_back()
{
	$rows = pg_cf_throttle_subjects('a@b.example', '203.0.113.7', array('ip_hour' => 5, 'recipient_day' => 1, 'domain_hour' => 3));
	$counts = array();
	$record = pg_test_address_limit_record($counts);
	$full = null;

	pg_assert_same(array(), pg_cf_throttle_take($rows, $record, $full), 'first submission');
	pg_assert_same(array(), $full, 'room left');

	pg_assert_same(array(), pg_cf_throttle_take($rows, $record, $full), 'the second is taken');
	pg_assert_same('cfr', $full['scope'] ?? '', 'and the address is over its limit');
	pg_assert_same(array('cfi' => 2, 'cfr' => 2, 'cfd' => 2), $counts, 'the domain is counted too');

	pg_cf_throttle_take($rows, $record, $full);
	pg_assert_same('cfd', pg_cf_throttle_take($rows, $record, $full)['scope'] ?? '', 'the domain limit still refuses');

	pg_cf_throttle_take($rows, $record, $full);
	pg_assert_same('cfi', pg_cf_throttle_take($rows, $record, $full)['scope'] ?? '', 'the visitor\'s own limit still refuses');
	pg_assert_same(array(), $full, 'before the address is looked at');
}

// A script is held by the visitor's own limit whether it types one address,
// used up or not, or a new one each time: the same number is stored.
function test_form_address_limit_script_stores_no_more()
{
	$stored = array();

	foreach (array('many', 'one') as $kind) {
		$counts = array();
		$stored[$kind] = 0;

		for ($i = 0; $i < 40; $i++) {
			$rows = pg_cf_throttle_subjects(($kind === 'many') ? 'a' . $i . '@b.example' : 'a@b.example', '203.0.113.7', array('ip_hour' => 10, 'recipient_day' => 3, 'domain_hour' => 0));
			$taken = pg_cf_throttle_take($rows, function ($subject) use (&$counts) {
				return $counts[$subject] = ($counts[$subject] ?? 0) + 1;
			}, $full);
			$stored[$kind] += $taken ? 0 : 1;
		}
	}

	pg_assert_same(array('many' => 10, 'one' => 10), $stored);
}

// Somebody signed in who sends a form with the confirmed address of their own
// account is not counted by the address's day; anybody else is, and the
// visitor's and the domain's limits stay for all.
function test_form_address_limit_own_confirmed_address_is_not_counted()
{
	if (!function_exists('PgFormOwnAddress\\pg_cf_throttle_limits_for')) {
		eval('namespace PgFormOwnAddress;
			function pg_cf_throttle_limits() { return $GLOBALS["_own_address"]["limits"]; }
			function pg_email_account_proven($user_id) { return (int) $user_id === 8; }
			function db_value($sql) { $GLOBALS["_own_address"]["asked"]++; return "Marie.Dupont@Example.fr"; }
			' . pg_test_function_source('pg_email_address_proven_by') . pg_test_function_source('pg_cf_throttle_limits_for'));
	}

	$limits = array('ip_hour' => 10, 'recipient_day' => 3, 'domain_hour' => 30);
	$GLOBALS['_own_address'] = array('limits' => $limits, 'asked' => 0);
	$for = 'PgFormOwnAddress\\pg_cf_throttle_limits_for';

	pg_assert_same(array('recipient_day' => 0) + $limits, array('recipient_day' => 0) + $for('Marie.Dupont@Example.fr', 8), 'the other limits stay');
	pg_assert_same(0, $for('Marie.Dupont@Example.fr', '8')['recipient_day'], 'her own address');
	pg_assert_same(0, $for(' marie.dupont@example.FR ', 8)['recipient_day'], 'letter case is the same mailbox');

	foreach (array('mariedupont@example.fr', 'marie.dupont+a@example.fr', 'marie.dupont@example.fr,a@b.example', 'paul@example.fr', '') as $email) {
		pg_assert_same($limits, $for($email, 8), 'another address: ' . $email);
	}

	pg_assert_same($limits, $for('marie.dupont@example.fr', 9), 'an account that has not confirmed it');

	$GLOBALS['_own_address']['asked'] = 0;
	pg_assert_same($limits, $for('marie.dupont@example.fr', ''), 'not signed in');
	pg_assert_same(0, $GLOBALS['_own_address']['asked'], 'and nothing is looked up');

	$rows = pg_cf_throttle_subjects('marie.dupont@example.fr', '203.0.113.7', $for('marie.dupont@example.fr', 8));
	pg_assert_same(array('cfi', 'cfd'), array_column($rows, 'scope'), 'neither held nor counted');
}

// Every door that counts an address's day asks the same rule.
function test_form_address_limit_every_door_asks_who_sends()
{
	foreach (array('custom_form.php' => '$form_throttle_email, USER_ID', 'includes/fn/form_finish.php' => '$address, $record[\'user_id\']') as $file => $arguments) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains('pg_cf_throttle_limits_for(' . $arguments . ')', $source, $file);
		pg_assert_false(strpos($source, 'pg_cf_throttle_limits()'), $file . ' asks no second rule');
	}
}

function test_form_address_limit_outcome()
{
	$full = array('scope' => 'cfr', 'limit' => 3);
	$card = array('fee' => array('ok' => true), 'method' => 'Credit/Debit Card');
	$offline = array('method' => 'Offline Payment') + $card;

	pg_assert_same('', pg_cf_address_limit_outcome(array(), null, array('auto_registration' => 1)), 'room left');
	pg_assert_same('hold', pg_cf_address_limit_outcome($full, null, array()), 'no fee');
	pg_assert_same('hold', pg_cf_address_limit_outcome($full, null, array('contact_group_id' => 5, 'auto_registration' => 1, 'membership' => true)), 'a sign-up form keeps the message too');
	pg_assert_same('paid', pg_cf_address_limit_outcome($full, $card, array()), 'the mails and the receipt wait for the payment');
	pg_assert_same('refuse', pg_cf_address_limit_outcome($full, $offline, array()), 'an offline order is confirmed before the money comes');

	foreach (array('contact_group_id' => 5, 'auto_registration' => 1, 'membership' => true) as $key => $value) {
		pg_assert_same('refuse', pg_cf_address_limit_outcome($full, $card, array($key => $value)), 'nobody pays for a ' . $key . ' that is held back');
	}
}

// The administrator's e-mail and a watcher's copy go; the sender's does not,
// also when the watcher is the sender.
function test_form_address_limit_mails_plan()
{
	$settings = array('submitter_email' => 1, 'administrator_email' => 1, 'administrator_email_to_email_address' => 'shop@example.com');
	$mail = array('submitter_email_address' => 'a@b.example', 'watcher_email_address' => 'w@b.example', 'address_held' => true);

	$plan = pg_cf_form_mails_plan($settings, $mail);
	pg_assert_same(array('w@b.example'), $plan['submitter'], 'the watcher alone');
	pg_assert_true($plan['administrator_send'], 'staff are told');

	pg_assert_same(array(), pg_cf_form_mails_plan($settings, array('watcher_email_address' => 'A@B.example') + $mail)['submitter'], 'the watcher is the sender');
	pg_assert_same(array('a@b.example', 'w@b.example'), pg_cf_form_mails_plan($settings, array('address_held' => false) + $mail)['submitter'], 'both when nothing is held');
}

// The support request opens, and asks for no automatic answer.
function test_form_address_limit_support_request()
{
	$mail = array('from_email' => 'a@b.example', 'to' => 'help@example.com', 'subject' => 'Hi', 'text' => 'Text', 'message_id' => 'x@y', 'date' => 1);

	pg_assert_false(strpos(pg_support_form_mail_raw($mail), 'X-Auto-Response-Suppress'), 'no mark otherwise');
	pg_assert_contains("\r\nX-Auto-Response-Suppress: All\r\n", pg_support_form_mail_raw($mail + array('no_answer' => true)));
}

// A flow's e-mail, SMS and WhatsApp boxes ask before they write to the
// person (the WhatsApp box reads its number and address through the two).
function test_form_address_limit_flow_boxes()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_mail_person.php');

	pg_assert_same('', ws_flow_address_held_line(array('event' => 'form.submitted', 'event_payload' => array('id' => 3, 'address_held' => false))));
	pg_assert_same('', ws_flow_address_held_line(array()));
	pg_assert_true(ws_flow_address_held_line(array('event' => 'form.submitted', 'event_payload' => array('id' => 3, 'address_held' => true))) !== '');

	foreach (array('flow_mail_person.php' => 'ws_flow_mail_person', 'flow_sms_box.php' => 'ws_step_sms_person') as $file => $function) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
		$body = substr($source, strpos($source, 'function ' . $function . '('), 2500);
		pg_assert_contains('ws_flow_address_held_line(', $body, $function);
	}
}

// What staff read on the submission.
function test_form_address_limit_sentence()
{
	pg_assert_same('', pg_cf_address_limit_sentence(null), 'nothing kept');
	pg_assert_same('', pg_cf_address_limit_sentence(array('outcome' => 'other')), 'an unknown outcome');
	pg_assert_contains('3', pg_cf_address_limit_sentence(array('outcome' => 'hold', 'limit' => '3')));
	pg_assert_true(pg_cf_address_limit_sentence(array('outcome' => 'hold', 'limit' => 3)) !== pg_cf_address_limit_sentence(array('outcome' => 'paid', 'limit' => 3)));
}

// custom_form.php: every thing written to the typed address follows the one
// decision.
function test_form_address_limit_custom_form_asks_once()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/custom_form.php');

	pg_assert_same(1, substr_count($source, 'pg_cf_address_limit_outcome(array') + substr_count($source, 'pg_cf_address_limit_outcome($form_address_full'), 'one place decides');

	$hold = substr($source, strpos($source, "if (\$form_address_outcome === 'hold') {"), 400);

	foreach (array('$auto_registration = 0;', '$contact_group_id = 0;', '$offer_id = 0;', '$membership = 0;', "\$sql_update_contact = '';") as $line) {
		pg_assert_contains($line, $hold, 'held back');
	}

	pg_assert_true(strpos($source, "if (\$form_address_outcome === 'hold') {") < strpos($source, 'create_member_user('), 'before the account');
	pg_assert_true(preg_match('/if \(\(\$form_address_outcome === \'\'\) && \(\$form_fee === null\)\) \{\s*create_auto_email_campaigns\(/', $source) === 1, 'the campaigns');
	pg_assert_true(preg_match('/if \(\$form_address_outcome === \'\'\) \{\s*pg_feedback_heard\(/', $source) === 1, 'the surveys');
	pg_assert_contains("'address_held'   => (\$form_address_outcome !== '')", $source, 'the event');
	pg_assert_contains("'address_held'                  => (\$form_address_outcome === 'hold')", $source, 'the e-mails');
}

// No shipped thank-you says an e-mail was sent: the visitor of a held
// submission reads the same one.
function test_form_address_limit_templates_promise_no_sent_mail()
{
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/{*,*/*}.php', GLOB_BRACE) as $file) {
		preg_match_all("/'confirmation_message' *=> lang\('((?:[^'\\\\]|\\\\.)*)'\)/", (string) file_get_contents($file), $found);

		foreach ($found[1] as $message) {
			pg_assert_same(0, preg_match('/(have|just) (sent|e-?mailed) you|check your (inbox|e-?mail)/i', $message), basename($file) . ': ' . $message);
		}
	}
}

// Forty people at a stand fill the form in on one tablet: the setting's help
// says that they share the limit, or the eleventh of an hour is refused and
// nobody knows why.
function test_form_limits_help_names_a_shared_device()
{
	pg_assert_contains(
		"lang('People who use one device or one connection, at a stand, in a shop or in an office, share the visitor address limit: raise it, or turn it off, for the days when many of them fill in a form.')",
		(string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/security.php'));
}
