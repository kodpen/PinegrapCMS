<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a site's first encryption key: written once where none is, never
 * over one that is there, held back by what would stop working, finished by
 * the job when a run stopped, and what was stored before it still reads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A shop outside Turkey: nothing of this depends on the country.
function encryption_key_first_test_config($line = '')
{
	return "<?php\ndefine('DB_DATABASE', 'shop');\ndefine('DEFAULT_SOFTWARE_LANGUAGE', 'de');\n" . $line . "?>\n";
}

// Runs pg_encryption_key_first_set() on a temporary file. The answer, what was
// called in order, and the file afterwards.
function encryption_key_first_test_run($content, array $change = array())
{
	$path = tempnam(sys_get_temp_dir(), 'pgkey');
	file_put_contents($path, $content);
	$calls = array();

	$answer = pg_encryption_key_first_set($change + array(
		'key'      => null,
		'openssl'  => true,
		'held'     => array(),
		'path'     => $path,
		'generate' => function () {
			return str_repeat('N', 32);
		},
		'mark'     => function ($state) use (&$calls, $path) {
			$calls[] = $state . (strpos(file_get_contents($path), 'NNNN') === false ? ' before' : ' after');

			return true;
		},
		'reseal'   => function ($key) use (&$calls, $path) {
			$calls[] = 'reseal' . (($key === pg_encryption_key_config_key(file_get_contents($path))) ? ' with the key on disk' : ' with another key');
		},
	));

	$after = file_get_contents($path);
	unlink($path);

	return array($answer, $calls, $after);
}

function test_encryption_key_first_written_where_none_is()
{
	$order = array('written before', 'reseal with the key on disk');

	// No line, an empty one, and one that is commented out.
	foreach (array(
		array('', null),
		array("define('ENCRYPTION_KEY', '');\n", ''),
		array("// define('ENCRYPTION_KEY', 'OLD');\n", null),
	) as $case) {
		list($answer, $calls, $after) = encryption_key_first_test_run(encryption_key_first_test_config($case[0]), array('key' => $case[1]));

		pg_assert_same('written', $answer, $case[0]);
		pg_assert_same(str_repeat('N', 32), pg_encryption_key_config_key(pg_encryption_key_uncommented($after)), $case[0]);
		pg_assert_contains("define('DB_DATABASE', 'shop');", $after);

		if ($case[0] !== "// define('ENCRYPTION_KEY', 'OLD');\n") {
			pg_assert_same($order, $calls, $case[0]);
		}
	}
}

function test_encryption_key_first_leaves_a_key_alone()
{
	$content = encryption_key_first_test_config("define('ENCRYPTION_KEY', 'OLD');\n");

	// Held by the request, and written meanwhile by another one.
	pg_assert_same(array('has_key', array(), $content), encryption_key_first_test_run($content, array('key' => 'OLD')));
	pg_assert_same(array('has_key', array(), $content), encryption_key_first_test_run($content));
	pg_assert_same(array('has_key', array(), $content), encryption_key_first_test_run($content, array('held' => array('devices' => 1))));
}

function test_encryption_key_first_held_or_unsure_writes_nothing()
{
	$content = encryption_key_first_test_config();

	pg_assert_same(array('held', array('held before'), $content), encryption_key_first_test_run($content, array('held' => array('api_apps' => 1))));
	pg_assert_same(array('failed', array(), $content), encryption_key_first_test_run($content, array('held' => null)), 'a count that could not be read');
	pg_assert_same(array('failed', array(), $content), encryption_key_first_test_run($content, array('openssl' => false)));
	pg_assert_same(array('failed', array(), $content), encryption_key_first_test_run($content, array('mark' => function () {
		return false;
	})), 'the state could not be kept');
}

function test_encryption_key_first_file_that_cannot_be_written()
{
	$marks = array();
	$sealed = false;

	$answer = pg_encryption_key_first_set(array(
		'key'      => null,
		'openssl'  => true,
		'held'     => array(),
		'path'     => sys_get_temp_dir() . '/pgkey-no-such-folder/config.php',
		'generate' => 'generate_encryption_key',
		'mark'     => function ($state) use (&$marks) {
			$marks[] = $state;

			return true;
		},
		'reseal'   => function () use (&$sealed) {
			$sealed = true;
		},
	));

	pg_assert_same('unwritable', $answer);
	pg_assert_same(false, $sealed, 'nothing is sealed with a key that is not on disk');
	pg_assert_contains("define('ENCRYPTION_KEY', '", pg_encryption_key_line_example());
}

function test_encryption_key_first_job_goes_on()
{
	$now = 1000000;
	$state = function ($name, $ago, $tries = 0) use ($now) {
		return array('state' => $name, 'at' => $now - $ago, 'tries' => $tries);
	};

	pg_assert_same('', pg_encryption_key_first_due(null, 'KEY', $now));
	pg_assert_same('', pg_encryption_key_first_due($state('written', 60), 'KEY', $now), 'requests without the key may still run');
	pg_assert_same('reseal', pg_encryption_key_first_due($state('written', 901), 'KEY', $now));
	pg_assert_same('reseal', pg_encryption_key_first_due($state('held', 901), 'KEY', $now), 'a line added by hand');
	pg_assert_same('', pg_encryption_key_first_due($state('held', 80000), '', $now));
	pg_assert_same('set', pg_encryption_key_first_due($state('held', 86400), '', $now), 'what held it back may be revoked by now');
	pg_assert_same('set', pg_encryption_key_first_due($state('wanted', 901), '', $now), 'an update that ended in between');
	pg_assert_same('', pg_encryption_key_first_due($state('wanted', 901, 1), '', $now), 'then once a day');
	pg_assert_same('set', pg_encryption_key_first_due($state('wanted', 86400, 1), '', $now));
}

// A run cut off half way: the next one writes no second key, and the values
// left are sealed again beside those already done.
function test_encryption_key_first_cut_off_and_run_twice()
{
	$path = tempnam(sys_get_temp_dir(), 'pgkey');
	file_put_contents($path, "<?php\ndefine('DB_HOST', 'localhost');\n");

	$entry = array('kind' => 'card');
	$stored = array('4111111111111111', '5500000000000004', '340000000000009');
	$numbers = $stored;
	$cut = 1;
	$made = 0;
	$keys = array();
	$marks = array();
	$reseal = function ($key) use (&$stored, &$cut, &$keys, $entry) {
		$keys[] = $key;

		foreach ($stored as $i => $value) {
			if ($i === $cut) {
				throw new RuntimeException('cut');
			}

			$result = pg_reseal_value($entry, $value, '', '', $key);
			$stored[$i] = ($result['status'] === 'done') ? $result['value'] : $value;
		}
	};
	$io = array(
		'key'      => null,
		'openssl'  => true,
		'held'     => array(),
		'path'     => $path,
		'generate' => function () use (&$made) {
			$made++;

			return str_repeat((string) $made, 32);
		},
		'mark'     => function ($state) use (&$marks) {
			$marks[] = $state;

			return true;
		},
		'reseal'   => $reseal,
	);

	try {
		pg_encryption_key_first_set($io);
		pg_assert_true(false, 'the run was cut');
	} catch (RuntimeException $e) {
		pg_assert_same('cut', $e->getMessage());
	}

	$file = file_get_contents($path);

	pg_assert_same('written', end($marks), 'the job knows there is work left');
	pg_assert_same($numbers[1], $stored[1], 'not reached yet');

	// A second update.
	pg_assert_same('has_key', pg_encryption_key_first_set($io));
	pg_assert_same(1, $made, 'no second key');
	pg_assert_same(true, $file === file_get_contents($path), 'the file stays');

	// The job goes on, twice.
	$cut = -1;
	$reseal($keys[0]);
	$after = $stored;
	$reseal($keys[0]);

	pg_assert_same(true, $after === $stored, 'nothing is sealed twice');

	foreach ($numbers as $i => $number) {
		pg_assert_same($number, (string) decrypt_credit_card_number($stored[$i], $keys[0]));
	}

	unlink($path);
}

// Card numbers kept without a key: plain (16 and 19 digits), or in the older
// form sealed with the empty key. All read after the first key, and a second
// run changes nothing.
function test_encryption_key_first_card_numbers_still_read()
{
	$entry = array('kind' => 'card');
	$iv = str_repeat('i', openssl_cipher_iv_length('aes-256-cbc'));
	$older = PG_CARD_NUMBER_CIPHER_PREFIX . base64_encode($iv . openssl_encrypt('4111111111111111', 'aes-256-cbc', hash('sha256', '', true), OPENSSL_RAW_DATA, $iv));

	foreach (array('4111111111111111' => '4111111111111111', '6212345678901234567' => '6212345678901234567', $older => '4111111111111111') as $stored => $number) {
		$first = pg_reseal_value($entry, (string) $stored, '', '', 'NEW-KEY');

		pg_assert_same('done', $first['status']);
		pg_assert_true(strlen($first['value']) > 16, 'the reports open what is longer than a number');
		pg_assert_same((string) $number, (string) decrypt_credit_card_number($first['value'], 'NEW-KEY'));
		pg_assert_same('skipped', pg_reseal_value($entry, $first['value'], '', '', 'NEW-KEY')['status'], 'the second run');
	}
}

// The number a shopper typed before the key was there is still in the checkout
// form after it. ENCRYPTION_KEY is a constant, so each state is its own
// process: no key, an empty one, then the key, over one session.
function test_encryption_key_first_checkout_form_keeps_the_number()
{
	$script = tempnam(sys_get_temp_dir(), 'pgkey');
	file_put_contents($script, '<?php
		error_reporting(E_ALL);
		if ($argv[1] !== "none") { define("ENCRYPTION_KEY", $argv[1] === "empty" ? "" : "A-TEST-KEY"); }
		require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ';
		require_once ' . var_export(PG_FUNCTIONS_DIR . '/liveform.class.php', true) . ';
		$_SESSION = json_decode($argv[2], true);
		$form = new liveform("checkout");
		if ($argv[3] !== "") { $form->assign_field_value("card_number", $argv[3]); }
		echo json_encode(array($form->get_field_value("card_number"), $form->get("card_number"), $_SESSION));
	');
	$run = function ($key, array $session, $typed) use ($script) {
		$output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' ' . $key . ' ' . escapeshellarg(json_encode($session)) . ' ' . escapeshellarg($typed) . ' 2>&1');

		return json_decode((string) $output, true) ?: array($output, '', array());
	};

	foreach (array('none', 'empty') as $before) {
		$first = $run($before, array(), '4111 1111 1111 1111');
		pg_assert_same('4111 1111 1111 1111', $first[0], $before);

		$after = $run('key', $first[2], '');
		pg_assert_same('4111 1111 1111 1111', $after[0], $before . ', then a key');
		pg_assert_same('4111 1111 1111 1111', $after[1], $before . ', then a key');
	}

	// With a key the session never holds the number itself.
	$sealed = $run('key', array(), '4111111111111111');
	pg_assert_same('4111111111111111', $sealed[0]);
	pg_assert_false(strpos(json_encode($sealed[2]), '4111111111111111'), 'sealed in the session');
	pg_assert_same('4111111111111111', $run('key', $sealed[2], '')[0]);

	// What the session holds in a sealed form that no longer opens is not shown as a number.
	$session = $sealed[2];
	array_walk_recursive($session, function (&$value) {
		$value = 'bm90IGEgbnVtYmVy';
	});
	pg_assert_same('', $run('key', $session, '')[0]);

	unlink($script);
}

function encryption_key_first_test_signature($key)
{
	$record = array(
		'id' => 7, 'form_id' => 12, 'form_field_id' => 3, 'file_id' => 9, 'page_id' => 4,
		'document_hash' => str_repeat('a', 64), 'consent_text' => 'Ich stimme zu.', 'strokes' => '[[1,2]]',
		'signed_at' => 1780000000, 'ip_address' => '192.0.2.10', 'user_agent' => 'Browser', 'user_id' => 0,
		'image_hash' => str_repeat('b', 64), 'stamp_digest' => '', 'stamp_time' => 0, 'stamp_authority' => '', 'stamp_token' => '',
	);
	$record['seal'] = pg_signature_seal($record, $key);

	return $record;
}

function test_encryption_key_first_form_signature_carried_over()
{
	foreach (array('', 'old-key') as $old) {
		$record = encryption_key_first_test_signature($old);
		$result = pg_reseal_erp_signature($record, $old, 'new-key', 'pg_signature_seal');

		pg_assert_same('done', $result['status']);
		pg_assert_same(pg_signature_seal($record, 'new-key'), $result['seal']);

		// Carried over already, and changed after signing.
		pg_assert_same('skipped', pg_reseal_erp_signature(array('seal' => $result['seal']) + $record, $old, 'new-key', 'pg_signature_seal')['status']);
		pg_assert_same('skipped', pg_reseal_erp_signature(array('consent_text' => 'x') + $record, $old, 'new-key', 'pg_signature_seal')['status']);
	}

	// Every column of the seal is read for the re-seal.
	$columns = explode(', ', PG_RESEAL_FORM_SIGNATURE_COLUMNS);
	$record = encryption_key_first_test_signature('');
	$keys = array_keys($record);
	sort($columns);
	sort($keys);
	pg_assert_same($keys, $columns);

	pg_assert_true(isset(pg_encryption_key_reset_labels()['form_signatures']), 'the area has a label');
	pg_assert_contains('pg_reseal_form_signatures(', file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/reseal.php'));
}

function test_encryption_key_first_at_the_end_of_an_update()
{
	$runner = file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/runner.php');
	$purge = strpos($runner, 'pg_cloudflare_purge_with_pinegrap()');
	$key = strpos($runner, 'pg_encryption_key_first_update(install_pass_seconds() >= install_pause_budget())');

	pg_assert_true(($purge !== false) && ($key > $purge), 'after what still opens values with the old key');
	pg_assert_contains("pg_encryption_key_first_mark('written')", file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/security.save.php'));
	pg_assert_true(isset(pg_ops_alert_codes()['encryption_key_set']));
}

function test_encryption_key_first_site_health_text()
{
	pg_assert_same(null, pg_encryption_key_first_status('KEY', array('devices' => 1), false), 'no row with a key');

	$held = pg_encryption_key_first_status('', array('api_apps' => 2, 'devices' => 1), true);
	$labels = pg_encryption_key_reset_labels();
	pg_assert_contains($labels['api_apps'] . ' (2), ' . $labels['devices'] . ' (1)', $held['text']);

	// A value that does not count: a row, and the reset, never a line by hand.
	$shipped = encryption_key_first_test_shipped();

	foreach (array(array(null, true), array(array('devices' => 1), true), array(array(), false)) as $case) {
		$row = pg_encryption_key_first_status($shipped[0], $case[0], $case[1], $shipped[1]);
		pg_assert_true(is_array($row));
		pg_assert_false(strpos($row['text'], pg_encryption_key_line_example()));
		pg_assert_false(strpos($row['text'], $shipped[0]), 'the value is not shown');
	}

	// Nothing that is shown holds a real key: the answer is kept in a cache.
	$line = pg_encryption_key_first_status('', array(), false);
	pg_assert_contains(pg_encryption_key_line_example(), $line['text']);
	pg_assert_same($line, pg_encryption_key_first_status('', array(), false));
	pg_assert_contains(pg_encryption_key_line_example(), pg_encryption_key_install_help());

	pg_assert_true(pg_encryption_key_first_status('', array(), true)['text'] !== $line['text']);
}

// A stand-in for a value that does not count, with its hash.
function encryption_key_first_test_shipped()
{
	return array('a-shipped-value', hash('sha256', 'a-shipped-value'));
}

function test_encryption_key_first_own_key()
{
	list($value, $hash) = encryption_key_first_test_shipped();

	pg_assert_same(false, pg_encryption_key_is_own('', $hash));
	pg_assert_same(false, pg_encryption_key_is_own('  ', $hash));
	pg_assert_same(false, pg_encryption_key_is_own(null, $hash));
	pg_assert_same(false, pg_encryption_key_is_own($value, $hash));
	pg_assert_same(true, pg_encryption_key_is_own('OLDKEY0123456789', $hash));
	pg_assert_same(1, preg_match('/^[0-9a-f]{64}$/', PG_ENCRYPTION_KEY_SHIPPED));

	// The runner defines no key.
	pg_assert_same('', pg_encryption_key_own());

	// The shipped file sets none.
	$default = file_get_contents(PG_FUNCTIONS_DIR . '/data/config(default).php');
	pg_assert_true(pg_encryption_key_config_key(pg_encryption_key_uncommented($default)) === '', 'the shipped file sets no key');
}

// An update never resets a value that does not count: the button does.
function test_encryption_key_first_update_holds_back_on_the_shipped_value()
{
	list($value, $hash) = encryption_key_first_test_shipped();
	$content = encryption_key_first_test_config("define('ENCRYPTION_KEY', '" . $value . "');\n");

	pg_assert_same(array('held', array('held before'), $content), encryption_key_first_test_run($content, array('key' => $value, 'shipped' => $hash)));
	pg_assert_same(array('held', array('held before'), $content), encryption_key_first_test_run($content, array('shipped' => $hash)));
}

// Told once: the row keeps that it was, whatever state follows.
function test_encryption_key_first_told_once()
{
	$first = json_decode(pg_encryption_key_first_row('held', 0, null, 100), true);
	pg_assert_same(false, $first['told']);

	$told = json_decode(pg_encryption_key_first_row('held', 0, $first, 100, true), true);
	pg_assert_same(true, $told['told']);
	pg_assert_same(true, json_decode(pg_encryption_key_first_row('held', 1, $told, 200), true)['told'], 'the next day');
	pg_assert_same(true, json_decode(pg_encryption_key_first_row('wanted', 0, $told, 300), true)['told'], 'the next update');
	pg_assert_same('', pg_encryption_key_first_row('', 0, $told, 300));

	$code = pg_ops_alert_codes()['encryption_key_wanted'];
	pg_assert_same('error', $code['type']);
	pg_assert_same('settings_security.php#pgset-encryption', $code['url']);
}

// Every place that opens an account, a person's data or a file by a signed
// mark asks the one function, and none reads the constant itself.
function test_encryption_key_first_marks_that_open_ask_for_an_own_key()
{
	$places = array(
		'includes/fn/bookings.php', 'includes/fn/form_subscription.php', 'includes/fn/feedback.php', 'includes/fn/support_requests.php',
		'includes/workspace/app_answers.php', 'includes/workspace/api_assist_jobs.php', 'includes/fn/volunteer_messages.php', 'includes/fn/volunteer_signup.php',
		'includes/fn/data_site.php', 'subscription_card.php', 'prototype.php', 'includes/api/storefront_session.php', 'includes/api/resources/storefront_customer.php',
	);

	foreach ($places as $place) {
		$code = pg_encryption_key_uncommented(file_get_contents(PG_FUNCTIONS_DIR . '/' . $place));
		pg_assert_contains('pg_encryption_key_own()', $code, $place);
		pg_assert_false(strpos($code, 'ENCRYPTION_KEY'), $place . ' reads the constant itself');
	}

	// A link found by a stored hash is refused without an own key as well.
	foreach (array(
		'includes/fn/booking_manage.php' => 2, 'includes/fn/walk_in_queue_tickets.php' => 1, 'includes/fn/volunteer_signup.php' => 1,
		'includes/fn/application_jurors.php' => 1, 'launch_summary.php' => 1, 'includes/fn/volunteer_programmes.php' => 1,
	) as $place => $times) {
		pg_assert_same($times, substr_count(file_get_contents(PG_FUNCTIONS_DIR . '/' . $place), "(pg_encryption_key_own() === '')"), $place);
	}
}

function test_encryption_key_first_installer_leaves_no_shipped_value()
{
	list($value, $hash) = encryption_key_first_test_shipped();

	pg_assert_same('NEWKEY', pg_install_encryption_key('', $value, 'NEWKEY', $hash), 'a restored backup');
	pg_assert_same('NEWKEY', pg_install_encryption_key('en', $value, 'NEWKEY', $hash));
	pg_assert_contains("\$liveform->mark_error('', pg_encryption_key_install_help());", file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php'));
}

function test_encryption_key_first_card_names_storefront_sessions()
{
	$counts = pg_encryption_key_reset_counts(array('devices' => 1, 'storefront' => 3));
	pg_assert_same(array('devices' => 1, 'storefront' => 3), $counts);
	pg_assert_same($counts, pg_encryption_key_reset_split($counts, pg_encryption_key_reset_carried_areas(pg_reseal_registry()))['lost']);
	pg_assert_true(isset(pg_encryption_key_reset_labels()['storefront']));
}

// The alert keeps 250 characters, in Turkish as well.
function test_encryption_key_first_tell_fits_an_alert()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/encryption_key.php');
	pg_assert_same(1, preg_match('/\$detail = lang\(\'(This site has no encryption key[^\']+)\'\);/', $source, $found));

	$turkish = '';

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/tr/*.json') as $file) {
		$turkish = json_decode(file_get_contents($file), true)[$found[1]] ?? $turkish;
	}

	pg_assert_true($turkish !== '');

	foreach (array($found[1], $turkish) as $text) {
		pg_assert_same($text, pg_ops_alert_clean_detail($text));
	}
}

// Every link that sets a password asks the same function; the mail's own
// random token needs no key.
function test_encryption_key_first_set_password_link()
{
	pg_assert_same(true, pg_set_password_token_refused(str_repeat('a', 64)));
	pg_assert_same(false, pg_set_password_token_refused('AbCdEfGh12345678'));

	foreach (array('set_password.php', 'get_set_password.php', 'includes/fn/widgets_account.php') as $place) {
		pg_assert_contains('pg_set_password_token_refused($token)', file_get_contents(PG_FUNCTIONS_DIR . '/' . $place), $place);
	}

	pg_assert_same('', pg_set_password_no_way_in_html('https://example.com/set-password?k=abc', false), 'a link is a way');
	// The screens call it without the module that knows whether mail works.
	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_settings.php');\n\n    if ((\$sent !== false) && pg_mail_settings_ready()", file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/auth.php'));

	foreach (array('add_user.php', 'reset_password.php', 'import_users.php', 'includes/erp/accountant.php') as $place) {
		pg_assert_contains('pg_set_password_no_way_in_html(', file_get_contents(PG_FUNCTIONS_DIR . '/' . $place), $place);
	}
}

// The hash kept of a link is made under the new key: the link the site writes
// again opens by it, one made with the value before does not.
function test_encryption_key_first_links_are_made_with_the_new_key()
{
	$dir = PG_FUNCTIONS_DIR . '/includes/fn/';

	foreach (array('bookings', 'walk_in_queue', 'volunteer_shifts', 'application_jurors') as $module) {
		require_once($dir . $module . '.php');
	}

	$row = array('id' => 7, 'end_at' => 2000, 'joined_at' => 1000, 'link_issued_at' => 1000, 'created_at' => 1000);
	$old = str_repeat('o', 32);
	$new = str_repeat('n', 32);
	$opens = array(
		'booking'   => function ($token, $hash) {
			return pg_booking_manage_token_valid($token, array('id' => 7, 'manage_token' => $hash, 'end_at' => 2000), str_repeat('n', 32), 1500);
		},
		'waiting'   => 'pg_waiting_ticket_token_valid',
		'volunteer' => 'pg_volunteer_link_token_valid',
		'juror'     => 'pg_application_link_token_valid',
	);
	$kinds = pg_encryption_key_link_kinds(1500);

	pg_assert_same(array_keys($opens), array_keys($kinds));

	foreach ($kinds as $name => $kind) {
		$hash = hash('sha256', $kind[4]($row, $new));

		pg_assert_true($opens[$name]($kind[4]($row, $new), $hash), $name . ': the link under the new key opens');
		pg_assert_false($opens[$name]($kind[4]($row, $old), $hash), $name . ': one from before does not');
	}

	// The save writes the file only through the order pg_encryption_key_reset_write()
	// keeps, for whatever key was there before.
	$save = file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/security.save.php');

	pg_assert_contains('pg_encryption_key_reset_write(pg_encryption_key_is_own(', $save);
	pg_assert_same(1, substr_count($save, 'pg_encryption_key_links_remake('));
	pg_assert_same(1, substr_count($save, 'pg_write_config_file($config_content)'));
}
