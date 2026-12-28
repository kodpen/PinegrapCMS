<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/account_address_changed.php: when an account's
 * address changes, its old address is told and its other sessions end. Every
 * write of the address goes through it; an import and an erasure do not.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_address_changed.php');

function _account_address_run(array $input)
{
	$output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/account_address_changed_run.php') . ' '
		. escapeshellarg((string) json_encode($input + array('old' => 'ana@example.com', 'new' => 'bea@example.org'))) . ' 2>&1');
	$seen = json_decode((string) $output, true);
	pg_assert_true(is_array($seen), 'the helper answered: ' . (is_array($seen) ? '' : (string) $output));

	return (is_array($seen) ? $seen : array()) + array('changed' => null, 'sessions' => null, 'devices' => null, 'mails' => array(), 'language' => null, 'log' => array(), 'requests' => array());
}

function _account_address_source($file)
{
	return (string) preg_replace('/\s+/', ' ', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

// The account's own browser stays, its others and its devices end, a pinned
// one too, as after a password change. Nobody else's session is touched.
function test_account_address_own_change_keeps_the_present_session()
{
	$seen = _account_address_run(array('session' => 1, 'cookie' => 'a'));

	pg_assert_same(true, $seen['changed']);
	pg_assert_same('ad', $seen['sessions'], 'the present browser and the other account\'s');
	pg_assert_same(array(21), $seen['devices'], 'the account\'s devices end');
	pg_assert_same(array('lines 1 ana@example.com', 'follow 1'), $seen['requests'], 'its support requests keep a line, then follow when proven');
}

function test_account_address_staff_change_ends_every_session()
{
	$seen = _account_address_run(array('session' => 2, 'cookie' => 'd'));

	pg_assert_same('d', $seen['sessions'], 'staff stays signed in, the account does not');
	pg_assert_same(array(21), $seen['devices']);

	$seen = _account_address_run(array());
	pg_assert_same('d', $seen['sessions'], 'a request without a session ends them all');

	// "Log in as": the session is the member's, the cookie the operator's.
	$seen = _account_address_run(array('session' => 1, 'cookie' => 'd'));
	pg_assert_same('d', $seen['sessions'], 'the member\'s own browsers end');
}

function test_account_address_change_from_a_device_keeps_that_device()
{
	$seen = _account_address_run(array('device' => array('id' => 12, 'user_id' => 1)));
	pg_assert_same(array(12, 21), $seen['devices'], 'the account\'s own device stays');
	pg_assert_same('d', $seen['sessions']);

	$seen = _account_address_run(array('device' => array('id' => 21, 'user_id' => 2)));
	pg_assert_same(array(21), $seen['devices'], 'staff\'s device: all of the account\'s end');
}

function test_account_address_old_one_is_told_when_proven()
{
	$seen = _account_address_run(array());

	pg_assert_same(1, count($seen['mails']), 'one mail');
	pg_assert_same('ana@example.com', $seen['mails'][0]['to'] ?? null, 'to the old address');
	pg_assert_same(true, $seen['mails'][0]['queue'] ?? null, 'the save does not wait for it');
	pg_assert_same(array('contact_id' => 41, 'user_id' => 1, 'email' => 'ana@example.com'), $seen['language'], 'in the person\'s language');

	$text = json_encode($seen['mails'], JSON_UNESCAPED_SLASHES);
	pg_assert_contains('Example Shop', $text);
	pg_assert_contains('write to us: info@shop.example.com', $text);
	pg_assert_false(strpos($text, 'bea'), 'not the new address');

	$seen = _account_address_run(array('panel' => true));
	pg_assert_same('staff', $seen['language'], 'an account of the panel reads the panel\'s language');

	$seen = _account_address_run(array('proven' => false));
	pg_assert_same(array(), $seen['mails'], 'an address never proven is not told');
	pg_assert_same('d', $seen['sessions'], 'the sessions end all the same');

	$seen = _account_address_run(array('old' => ''));
	pg_assert_same(array(), $seen['mails'], 'no address before');
}

// The text takes the site's name and address and nothing of the account.
function test_account_address_mail_text_names_nobody()
{
	$method = new ReflectionFunction('pg_account_address_mail_text');
	pg_assert_same(array('site', 'contact'), array_map(function ($p) { return $p->getName(); }, $method->getParameters()));
}

function test_account_address_same_address_is_no_change()
{
	foreach (array('ANA@Example.com', ' ana@example.com ', '') as $new) {
		$seen = _account_address_run(array('new' => $new));
		pg_assert_same(array(false, 'abcd', array()), array($seen['changed'], $seen['sessions'], $seen['mails']), json_encode($new));
	}
}

function test_account_address_mail_that_fails_stops_nothing()
{
	foreach (array('refused', 'throws') as $mail) {
		$seen = _account_address_run(array('mail' => $mail));
		pg_assert_same(true, $seen['changed'], $mail);
		pg_assert_same('d', $seen['sessions'], $mail);
	}

	pg_assert_same(1, count($seen['log']), 'the Site Log says so');
	pg_assert_false(strpos($seen['log'][0], '@'), 'without an address');
}

function test_account_address_doors_call_it()
{
	$doors = array(
		'email_preferences.php' => "pg_account_address_changed((int) \$user_id, \$current_email_address, \$liveform->get_field_value('email_address'), \$address_proven);",
		'affiliate_sign_up_form.php' => "pg_account_address_changed((int) \$user_id, \$current_user_email, \$liveform->get_field_value('email_address'), \$address_proven);",
		'includes/fn/user_write.php' => "pg_account_address_changed(\$user_id, \$stored['user_email'], \$fields['email'] ?? '', \$address_proven);",
		'includes/fn/user_list_edit.php' => "pg_account_address_changed(\$user_id, \$stored['email'], \$change['value'], \$address_proven);",
		'includes/workspace/changes.php' => "pg_account_address_changed((int) \$record['id'], \$record['user_email'] ?? '', \$values['email'], \$address_proven);",
	);

	foreach ($doors as $file => $call) {
		$source = _account_address_source($file);
		$proof = strpos($source, '$address_proven = pg_email_account_proven(');
		$write = strpos($source, 'pg_user_reset_link_clear_sql(', (int) $proof);
		$told = strpos($source, $call);

		pg_assert_true(($proof !== false) && ($write !== false) && ($told !== false) && ($proof < $write) && ($write < $told),
			$file . ': the proof is read, the address written, then the change told');
	}
}

// A door added later is found here: whatever updates user.user_email calls
// the function. The erasure of personal data stays silent, and an import
// never changes an account's address.
function test_account_address_every_writer_is_a_door()
{
	$files = new RegexIterator(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)), '/\.php$/');
	$writers = array();

	foreach ($files as $file) {
		$path = str_replace('\\', '/', substr((string) $file, strlen(PG_FUNCTIONS_DIR) + 1));
		$source = (string) file_get_contents((string) $file);

		if ((strpos($source, 'user_email') === false) || (strpos($path, 'includes/migrations/') === 0)) {
			continue;
		}

		if (preg_match('/UPDATE\s+`?user`?\s+SET\b(?:(?!\bWHERE\b|;\s*\n).)*?\buser_email\s*=(?!=)/s', $source)
			|| (preg_match('/(?<!function )pg_user_reset_link_clear_sql\(/', $source) === 1)) {
			$writers[] = $path;

			pg_assert_contains('pg_account_address_changed(', $source, $path . ' writes user.user_email and tells the change');
		}
	}

	sort($writers);
	pg_assert_same(array('affiliate_sign_up_form.php', 'email_preferences.php', 'includes/fn/account_address_link.php', 'includes/fn/user_list_edit.php', 'includes/fn/user_write.php', 'includes/workspace/changes.php'), $writers, 'the doors');

	foreach (array('includes/fn/privacy.php', 'import_users.php', 'includes/import/write_user.php') as $silent) {
		pg_assert_false(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $silent), 'pg_account_address_changed('), $silent . ' is silent');
	}
}
