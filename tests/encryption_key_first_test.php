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
	pg_assert_same('', pg_encryption_key_first_due($state('held', 90000), '', $now), 'what was held back stays with the administrator');
	pg_assert_same('set', pg_encryption_key_first_due($state('wanted', 901), '', $now), 'an update that ended in between');
	pg_assert_same('', pg_encryption_key_first_due($state('wanted', 901, 1), '', $now), 'then once a day');
	pg_assert_same('set', pg_encryption_key_first_due($state('wanted', 86400, 1), '', $now));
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
	$key = strpos($runner, 'pg_encryption_key_first_update()');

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

	// Nothing that is shown holds a real key: the answer is kept in a cache.
	$line = pg_encryption_key_first_status('', array(), false);
	pg_assert_contains(pg_encryption_key_line_example(), $line['text']);
	pg_assert_same($line, pg_encryption_key_first_status('', array(), false));
	pg_assert_contains(pg_encryption_key_line_example(), pg_encryption_key_install_help());

	pg_assert_true(pg_encryption_key_first_status('', array(), true)['text'] !== $line['text']);
}
