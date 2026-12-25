<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the custom form protections: the signed fill time
 * (pg_cf_issued_token() / pg_cf_issued_verdict()), the counters a submission
 * is held against (pg_cf_throttle_subjects()), the submitter address worked
 * out before the form row is written, the staff rule
 * (waf_panel_access_from_row()) and the sweep that keeps day-long counters
 * and the sign-in throttle's buckets (waf_rate_retention_seconds()).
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
require_once(PG_FUNCTIONS_DIR . '/waf.php');

// A token signed now verifies once a person had time to fill the form.
function test_form_protection_issued_round_trip()
{
	$token = pg_cf_issued_token(1000, 'secret');

	pg_assert_true((bool) preg_match('/^1000\.[0-9a-f]{32}$/', $token), 'shape');
	pg_assert_same('ok', pg_cf_issued_verdict($token, 1010, 'secret'), 'ten seconds later');
	pg_assert_same('ok', pg_cf_issued_verdict($token, 1003, 'secret'), 'exactly the minimum');
}

// A changed time, a changed signature or another key is refused.
function test_form_protection_issued_tampered()
{
	$token = pg_cf_issued_token(1000, 'secret');
	list(, $signature) = explode('.', $token);

	pg_assert_same('bad', pg_cf_issued_verdict('900.' . $signature, 1010, 'secret'), 'earlier time, old signature');
	pg_assert_same('bad', pg_cf_issued_verdict('1000.' . str_repeat('0', 32), 1010, 'secret'), 'made-up signature');
	pg_assert_same('bad', pg_cf_issued_verdict($token, 1010, 'other'), 'another key');
	pg_assert_same('bad', pg_cf_issued_verdict('1000', 1010, 'secret'), 'time alone');
	pg_assert_same('bad', pg_cf_issued_verdict($token . 'x', 1010, 'secret'), 'trailing junk');
}

// Missing, too fast, from the future and too old.
function test_form_protection_issued_missing_fast_old()
{
	$token = pg_cf_issued_token(1000, 'secret');

	pg_assert_same('missing', pg_cf_issued_verdict('', 1010, 'secret'), 'empty');
	pg_assert_same('missing', pg_cf_issued_verdict(null, 1010, 'secret'), 'not posted');
	pg_assert_same('missing', pg_cf_issued_verdict(array('x'), 1010, 'secret'), 'array');
	pg_assert_same('fast', pg_cf_issued_verdict($token, 1002, 'secret'), 'two seconds');
	pg_assert_same('fast', pg_cf_issued_verdict($token, 990, 'secret'), 'ahead of the clock');
	pg_assert_same('ok', pg_cf_issued_verdict($token, 1000 + 86400, 'secret'), 'a day');
	pg_assert_same('old', pg_cf_issued_verdict($token, 1000 + 86401, 'secret'), 'over a day');
}

// A site without an encryption key prints no field and checks nothing.
function test_form_protection_issued_without_key()
{
	pg_assert_same('', pg_cf_issued_token(1000, ''), 'no token');
	pg_assert_same('ok', pg_cf_issued_verdict('', 1000, ''), 'nothing posted');
	pg_assert_same('ok', pg_cf_issued_verdict('junk', 1000, ''), 'anything posted');
}

// One row per counter, the address folded to one mailbox, its domain apart.
function test_form_protection_subjects_rows()
{
	$limits = array('ip_hour' => 10, 'recipient_day' => 3, 'domain_hour' => 30);

	$rows = pg_cf_throttle_subjects('  Foo.Bar@Example.COM ', '203.0.113.7', $limits);

	pg_assert_same(array(
		array('subject' => 'i|203.0.113.7', 'scope' => 'cfi', 'window' => 3600, 'limit' => 10),
		array('subject' => 'r|foo.bar@example.com', 'scope' => 'cfr', 'window' => 86400, 'limit' => 3),
		array('subject' => 'd|example.com', 'scope' => 'cfd', 'window' => 3600, 'limit' => 30),
	), $rows, 'three rows');

	$again = pg_cf_throttle_subjects('foo.bar@example.com', '203.0.113.7', $limits);

	pg_assert_same($rows, $again, 'case and spaces do not make another mailbox');
}

// A limit of 0 drops its row; no address leaves the visitor's own counter.
function test_form_protection_subjects_zero_and_empty()
{
	$rows = pg_cf_throttle_subjects('a@b.example', '203.0.113.7', array('ip_hour' => 10, 'recipient_day' => 0, 'domain_hour' => 30));

	pg_assert_same(array('cfi', 'cfd'), array_column($rows, 'scope'), 'recipient off');

	$rows = pg_cf_throttle_subjects('', '203.0.113.7', array('ip_hour' => 10, 'recipient_day' => 3, 'domain_hour' => 30));

	pg_assert_same(array('cfi'), array_column($rows, 'scope'), 'no address');

	foreach (array('no-at-sign', '@example.com', 'name@') as $broken) {
		$rows = pg_cf_throttle_subjects($broken, '', array('ip_hour' => 10, 'recipient_day' => 3, 'domain_hour' => 30));
		pg_assert_same(array(), $rows, 'not an address: ' . $broken);
	}

	$rows = pg_cf_throttle_subjects('a@b.example', '', array('ip_hour' => 0, 'recipient_day' => 0, 'domain_hour' => 0));

	pg_assert_same(array(), $rows, 'every limit off');
}

// Out of the box the domain counter is off: one counter for every visitor at
// gmail.com would let a few submissions refuse all of Gmail for the hour, so
// only the visitor and the address are counted until the setting is raised.
function test_form_protection_domain_off_by_default()
{
	// No database here: a config without the form_limit_* columns, as before
	// the 2026.11.0 step, so waf_setting() returns the code defaults.
	waf_config(array('waf_trusted_proxies' => ''));

	$limits = pg_cf_throttle_limits();

	pg_assert_same(array('ip_hour' => 10, 'recipient_day' => 3, 'domain_hour' => 0), $limits, 'defaults');

	$rows = pg_cf_throttle_subjects('victim@gmail.com', '203.0.113.7', $limits);

	pg_assert_same(array('cfi', 'cfr'), array_column($rows, 'scope'), 'no domain row');

	$rows = pg_cf_throttle_subjects('a@b.example', '203.0.113.7', array('ip_hour' => 10, 'recipient_day' => 3, 'domain_hour' => 1));

	pg_assert_same(array('cfi', 'cfr', 'cfd'), array_column($rows, 'scope'), 'switched on');
}

// The domain is what follows the last @.
function test_form_protection_subjects_last_at()
{
	$rows = pg_cf_throttle_subjects('"odd@local"@mail.example', '', array('ip_hour' => 10, 'recipient_day' => 3, 'domain_hour' => 30));

	pg_assert_same('d|mail.example', $rows[1]['subject'], 'domain');
}

// The address as custom_form.php settles it: the contact e-mail field, the
// signed-in account, then the only e-mail field.
function test_form_protection_submitter_address_guess()
{
	$fields = array(
		array('id' => 1, 'type' => 'text box', 'contact_field' => ''),
		array('id' => 2, 'type' => 'email address', 'contact_field' => ''),
		array('id' => 3, 'type' => 'email address', 'contact_field' => 'email_address'),
	);

	pg_assert_same('contact@example.com', pg_cf_submitter_address_guess($fields, array(1 => 'x', 2 => 'first@example.com', 3 => 'contact@example.com'), 'user@example.com'), 'contact field first');
	pg_assert_same('user@example.com', pg_cf_submitter_address_guess($fields, array(2 => 'first@example.com', 3 => ''), 'user@example.com'), 'then the account');
	pg_assert_same('', pg_cf_submitter_address_guess($fields, array(2 => 'first@example.com', 3 => ''), ''), 'two e-mail fields: nobody');

	$one = array(
		array('id' => 5, 'type' => 'email address', 'contact_field' => ''),
		array('id' => 6, 'type' => 'check box', 'contact_field' => ''),
	);

	pg_assert_same('only@example.com', pg_cf_submitter_address_guess($one, array(5 => 'only@example.com', 6 => array('a')), ''), 'the only e-mail field');
	pg_assert_same('', pg_cf_submitter_address_guess($one, array(5 => array('x@example.com')), ''), 'a list is no address');
}

// The address counters apply only when the form writes to the address.
function test_form_protection_form_writes_to_submitter()
{
	pg_assert_false(pg_cf_form_writes_to_submitter(array('submitter_email' => 0, 'contact_group_id' => 0, 'auto_registration' => 0)), 'stores only');
	pg_assert_true(pg_cf_form_writes_to_submitter(array('submitter_email' => 1, 'contact_group_id' => 0, 'auto_registration' => 0)), 'mails');
	pg_assert_true(pg_cf_form_writes_to_submitter(array('submitter_email' => 0, 'contact_group_id' => '4', 'auto_registration' => 0)), 'subscribes');
	pg_assert_true(pg_cf_form_writes_to_submitter(array('submitter_email' => 0, 'contact_group_id' => '', 'auto_registration' => '1')), 'registers');
}

// Staff: role 0-2, or role 3 with a panel area or an editable folder.
function test_form_protection_panel_access_from_row()
{
	for ($role = 0; $role <= 2; $role++) {
		pg_assert_true(waf_panel_access_from_row(array('user_role' => (string) $role), false), 'role ' . $role);
	}

	$member = array('user_role' => '3', 'user_manage_contacts' => 'no', 'user_manage_visitors' => 'no',
		'user_manage_ecommerce' => 'no', 'user_manage_forms' => 'no', 'user_manage_calendars' => 'no',
		'user_manage_emails' => 'no', 'manage_ecommerce_reports' => '0', 'manage_erp' => '0', 'manage_workspace' => '0');

	pg_assert_false(waf_panel_access_from_row($member, false), 'member');
	pg_assert_true(waf_panel_access_from_row($member, true), 'member who edits a folder');

	foreach (array('user_manage_contacts', 'user_manage_visitors', 'user_manage_ecommerce',
	               'user_manage_forms', 'user_manage_calendars', 'user_manage_emails') as $flag) {
		$row = $member;
		$row[$flag] = 'yes';
		pg_assert_true(waf_panel_access_from_row($row, false), $flag);
	}

	foreach (array('manage_ecommerce_reports', 'manage_erp', 'manage_workspace') as $flag) {
		$row = $member;
		$row[$flag] = '1';
		pg_assert_true(waf_panel_access_from_row($row, false), $flag);
	}

	pg_assert_false(waf_panel_access_from_row(array(), true), 'no row');
	pg_assert_false(waf_panel_access_from_row(null, true), 'not a row');
}

// The shared sweep spares the day-long counters; they get their own.
function test_form_protection_sweep_keeps_day_counters()
{
	$queries = waf_rate_sweep_queries(100000, 3600);

	pg_assert_same(array(
		"DELETE FROM waf_rate WHERE window_start < 96400 AND bucket_key NOT LIKE '%|cfr' AND bucket_key NOT LIKE '%|eaf' AND bucket_key NOT LIKE '%|epo' AND bucket_key NOT LIKE '%|epn' AND bucket_key NOT LIKE '%|shipmail' AND bucket_key NOT LIKE '%|dts' AND bucket_key NOT LIKE '%|memlink' AND bucket_key NOT LIKE '%|mactmail' LIMIT 5000",
		"DELETE FROM waf_rate WHERE window_start < 13600 AND bucket_key LIKE '%|cfr' LIMIT 5000",
		"DELETE FROM waf_rate WHERE window_start < 13600 AND bucket_key LIKE '%|eaf' LIMIT 5000",
		"DELETE FROM waf_rate WHERE window_start < 13600 AND bucket_key LIKE '%|epo' LIMIT 5000",
		"DELETE FROM waf_rate WHERE window_start < 13600 AND bucket_key LIKE '%|epn' LIMIT 5000",
		"DELETE FROM waf_rate WHERE window_start < 13600 AND bucket_key LIKE '%|shipmail' LIMIT 5000",
		"DELETE FROM waf_rate WHERE window_start < 13600 AND bucket_key LIKE '%|dts' LIMIT 5000",
		"DELETE FROM waf_rate WHERE window_start < 13600 AND bucket_key LIKE '%|memlink' LIMIT 5000",
		"DELETE FROM waf_rate WHERE window_start < 13600 AND bucket_key LIKE '%|mactmail' LIMIT 5000",
	), $queries, 'hour retention');

	// A sign-in lockout longer than a day already covers them.
	pg_assert_same(array(
		"DELETE FROM waf_rate WHERE window_start < 0 LIMIT 5000",
	), waf_rate_sweep_queries(100000, 100000), 'retention past a day');
}

// The shared retention outlives the sign-in throttle's lockout and its
// failure window, with the throttle's own clamps, read without auth.php.
function test_form_protection_retention_covers_sign_in_throttle()
{
	pg_assert_same(3600, waf_rate_retention_seconds(60, 15), 'defaults: the hour');
	pg_assert_same(86400, waf_rate_retention_seconds(1440, 15), 'a day-long lockout');
	pg_assert_same(86400, waf_rate_retention_seconds(60, 1440), 'a day-long failure window');
	pg_assert_same(43200 * 60, waf_rate_retention_seconds(999999, 15), 'the lockout clamped to a month');
	pg_assert_same(86400, waf_rate_retention_seconds(1, 999999), 'the window clamped to a day');
	pg_assert_same(3600, waf_rate_retention_seconds(0, -5), 'nonsense settings');
}

// The day counters: the custom form's per-address limit, E-mail a Friend's
// ten e-mails a day per visitor address, and the e-mail preferences page's
// address confirmation mail per old and per new address, and the guest
// parcel lookup's failed lookups per e-mail address, and the membership link
// form per account.
function test_form_protection_long_scopes()
{
	pg_assert_same(array('cfr' => 86400, 'eaf' => 86400, 'epo' => 86400, 'epn' => 86400, 'shipmail' => 86400, 'dts' => 86400, 'memlink' => 86400, 'mactmail' => 86400), waf_rate_long_scopes());
}

// A "+tag" reaches the same inbox, and Gmail ignores dots in the name, so
// none of them opens a counter of its own.
function test_form_protection_subjects_one_inbox()
{
	$limits = array('ip_hour' => 0, 'recipient_day' => 3, 'domain_hour' => 30);

	foreach (array('victim+1@gmail.com', 'v.ic.tim@gmail.com', 'V.Ictim+news@GoogleMail.com', 'victim@gmail.com') as $email) {
		pg_assert_same(array('r|victim@gmail.com', 'd|gmail.com'), array_column(pg_cf_throttle_subjects($email, '', $limits), 'subject'), $email);
	}

	pg_assert_same(array('r|first.last@outlook.com', 'd|outlook.com'), array_column(pg_cf_throttle_subjects('First.Last+shop@outlook.com', '', $limits), 'subject'), 'dots kept elsewhere');
	pg_assert_same(array('r|+x@example.com', 'd|example.com'), array_column(pg_cf_throttle_subjects('+x@example.com', '', $limits), 'subject'), 'a name that is only a tag stays');
}

// Every counter is counted before anything is sent, in order; the first one
// past its limit refuses and the ones after it are left alone. Counting and
// testing are one atomic step, so parallel requests cannot all pass a read.
function test_form_protection_throttle_take()
{
	$rows = pg_cf_throttle_subjects('a@b.example', '203.0.113.7', array('ip_hour' => 2, 'recipient_day' => 1, 'domain_hour' => 5));

	$counts = array();
	$record = function ($subject, $scope, $window) use (&$counts) {
		$counts[$scope] = isset($counts[$scope]) ? $counts[$scope] + 1 : 1;
		return $counts[$scope];
	};

	pg_assert_same(array(), pg_cf_throttle_take($rows, $record), 'first submission');
	pg_assert_same(array('cfi' => 1, 'cfr' => 1, 'cfd' => 1), $counts, 'all counted');

	$full = pg_cf_throttle_take($rows, $record);
	pg_assert_same('cfr', isset($full['scope']) ? $full['scope'] : '', 'second to the same address');
	pg_assert_same(array('cfi' => 2, 'cfr' => 2, 'cfd' => 1), $counts, 'the domain is not counted after a refusal');

	$full = pg_cf_throttle_take($rows, $record);
	pg_assert_same('cfi', isset($full['scope']) ? $full['scope'] : '', 'the visitor is over first');
	pg_assert_same(array('cfi' => 3, 'cfr' => 2, 'cfd' => 1), $counts, 'nothing after the visitor counter');

	// A counter that could not be written (0) fails open.
	pg_assert_same(array(), pg_cf_throttle_take($rows, function () { return 0; }), 'fails open');
	pg_assert_same(array(), pg_cf_throttle_take(array(), $record), 'no rows');
}

// A visitor sent back with an error gets a form signed the minimum time ago,
// so a quick second submit is not refused as too fast; only a recent note
// counts.
function test_form_protection_issued_time_after_retry()
{
	pg_assert_same(1000, pg_cf_issued_time(1000, 0), 'first draw');
	pg_assert_same(997, pg_cf_issued_time(1000, 995), 'sent back moments ago');
	pg_assert_same(997, pg_cf_issued_time(1000, 400), 'ten minutes ago');
	pg_assert_same(1000, pg_cf_issued_time(1000, 399), 'older than ten minutes');
	pg_assert_same(1000, pg_cf_issued_time(1000, 1005), 'a note from the future');

	$token = pg_cf_issued_token(pg_cf_issued_time(1000, 999), 'secret');
	pg_assert_same('ok', pg_cf_issued_verdict($token, 1000, 'secret'), 'submitted again at once');
}

// A private or reserved address is a proxy's or the local network's, shared
// by every visitor behind it; the visitor counter leaves it alone.
function test_form_protection_visitor_address_counted()
{
	pg_assert_true(pg_cf_visitor_address_counted('8.8.8.8'), 'public IPv4');
	pg_assert_true(pg_cf_visitor_address_counted('2a00:1450:4001:80b::200e'), 'public IPv6');

	foreach (array('', '10.0.0.5', '172.16.3.4', '192.168.1.10', '127.0.0.1', '::1', 'fd12:3456::1', 'not an address') as $ip) {
		pg_assert_false(pg_cf_visitor_address_counted($ip), 'not counted: ' . $ip);
	}
}

// A designed form whose CAPTCHA block was removed still gets one, before its
// submit button, so a visitor can answer the question custom_form.php asks.
function test_form_protection_captcha_section_added()
{
	$submit = array('type' => 'semantic', 'children' => array(), 'props' => array('tag' => 'button', 'btnType' => 'submit', 'text' => 'Send'));
	$input = array('type' => 'semantic', 'children' => array(), 'props' => array('tag' => 'input'));
	$tree = array('type' => 'semantic', 'props' => array(), 'children' => array(
		$input,
		array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array($submit)),
	));

	pg_assert_true(pg_cf_ensure_section($tree, 'captcha'), 'added');
	pg_assert_same('captcha', $tree['children'][1]['children'][0]['props']['_bindings']['section'], 'right before the submit, in its container');
	pg_assert_same('button', $tree['children'][1]['children'][1]['props']['tag'], 'the submit follows');

	pg_assert_true(!pg_cf_ensure_section($tree, 'captcha'), 'a tree that has the section is left alone');
	pg_assert_same(2, count($tree['children'][1]['children']), 'not added twice');

	$bare = array('type' => 'semantic', 'props' => array(), 'children' => array($input));
	pg_assert_true(pg_cf_ensure_section($bare, 'captcha'), 'no submit: added');
	pg_assert_same('captcha', $bare['children'][1]['props']['_bindings']['section'], 'at the end of the form');

	pg_cf_apply_section_bindings($bare, array('captcha' => '<div class="captcha">What is 1 + 2 ?</div>'));
	pg_assert_contains('What is 1 + 2 ?', $bare['children'][1]['children'][0]['props']['html'], 'filled by the section binding');

	$widgets = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	$ensure = strpos($widgets, "pg_cf_ensure_section(\$tree_decoded, 'captcha');");
	pg_assert_true(($ensure !== false) && ($ensure < strpos($widgets, 'pg_cf_apply_section_bindings($tree_decoded, $cf_sections);')), 'the form widget adds the section before filling it');
	$register = strpos($widgets, "if (\$captcha !== '') pg_cf_ensure_section(\$tree, 'captcha');");
	pg_assert_true(($register !== false) && ($register < strpos($widgets, "pg_cf_apply_section_bindings(\$tree, array(\n        'captcha'        => \$captcha,")), 'the sign-up widget adds it too');
}

// Only a visitor sent back for another fault gets the next form signed the
// minimum time ago: a post refused as too fast would otherwise be let
// through by its own refusal on an immediate second post.
function test_form_protection_retry_noted()
{
	pg_assert_true(pg_cf_retry_noted(true, true, 'ok'), 'a field error after a fill time that passed');
	pg_assert_true(pg_cf_retry_noted(true, true, ''), 'a field error before the fill time was judged');
	pg_assert_true(pg_cf_retry_noted(true, true, 'old'), 'an expired form: the person has waited long enough');
	pg_assert_true(!pg_cf_retry_noted(true, true, 'fast'), 'refused as too fast: no head start for the next post');
	pg_assert_true(!pg_cf_retry_noted(true, false, 'ok'), 'no error: nothing to note');
	pg_assert_true(!pg_cf_retry_noted(false, true, 'ok'), 'staff or saving for later: unprotected');

	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/custom_form.php');
	pg_assert_contains("if (pg_cf_retry_noted(\$form_protected, \$liveform->check_form_errors(), \$form_issued)) {", $form, 'custom_form.php notes the retry through the rule');
}
