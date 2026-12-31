<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what no memory keeps (includes/workspace/memory_secrets.php):
 * the texts refused and the texts left alone, row by row; every door that
 * saves a memory asks; no answer repeats the value; Site Health's count.
 * The values are made up, and a provider's prefix is joined to its body here
 * so that no scanner takes this file for a leak. A failure names its row's
 * number, never the text.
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
require_once(__DIR__ . '/helpers/stopped_patterns.php');
require_once(__DIR__ . '/helpers/numbers_beside.php');

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/memory_secrets.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/memory_secret_status.php');

function workspace_memory_secrets_test_rows($rows, $kind, $contacts = true)
{
	foreach ($rows as $at => $text) {
		$found = ws_memory_secret_kind($text, $contacts);
		pg_assert_same($kind, $found, 'row ' . $at . ' of "' . ($kind ?: 'left alone') . '"');
	}
}

function test_workspace_memory_secrets_passwords()
{
	workspace_memory_secrets_test_rows(array(
		'şifre: Kedi2024',
		'ŞİFRE: KEDI2024',
		'Sifre : kedi',
		'Panelin şifresi Kedi2024, kimseye vermeyin',
		'Depo wifi şifresi 48151623',
		'Parola = kuzey!44',
		'PAROLASI: Deniz-77',
		'Parolamız artık Yaz2026',
		'the password is hunter22',
		'The password is "sunshine"',
		'The password for the warehouse panel is Kuzey-44',
		'Password: sunshine',
		'password: sunshine, user: ali',
		"Password:\nSunshine9",
		'**Password:** `Tr0ub4dor`',
		'| password | Tr0ub4dor |',
		'username/password: admin/admin',
		'password was changed to Tr0ub4dor',
		'db_password=q9w8e7r6',
		'{"password":"q9w8e7r6"}',
		'passwd q9w8e7r6',
		'Das Passwort lautet Sommer2026!',
		'WLAN-Passwort: Fluss99',
		'Kennwort: Fluss99',
		'La contraseña es Verano2026',
		'Contraseña: verano',
		'Le mot de passe est Soleil2026',
		'Mot de passe : soleil',
		'Senha: Praia2026',
		'PIN: 4821',
		'mysql://' . 'shop:q9w8e7@db.internal/shop',
		"The pass\u{200B}word is hunter22",
	), 'password');
}

function test_workspace_memory_secrets_keys()
{
	$body = 'aB3dE5fG7hJ9kL1mN3pQ5rS7tU9vW1xY3zA5bC7d';

	workspace_memory_secrets_test_rows(array(
		'pg_' . 'live_' . str_repeat('a1b2', 8),
		'pgs' . 'k_' . $body . 'Ab12',
		'pgk' . 't_pg_live_' . str_repeat('a1b2', 8) . '.x',
		'sk-' . 'ant-api03-' . $body,
		'sk-' . 'proj-' . $body,
		'sk-' . $body,
		'the key sk_' . 'live_' . $body . ' is ours',
		'whsec' . '_' . $body,
		'gh' . 'p_' . $body,
		'github' . '_pat_' . $body . $body,
		'glpat' . '-' . $body,
		'AKIA' . 'ABCDEFGH12345678',
		'AIza' . substr($body, 0, 35),
		'xox' . 'b-1234567890-' . $body,
		'123456789:' . 'AA' . substr($body, 0, 33),
		'SG.' . $body . '.' . $body,
		'shpat' . '_' . str_repeat('0a1b2c3d', 4),
		'pplx' . '-' . $body,
		'1/' . '/0' . $body . $body,
		'AQ' . '.Ab8' . $body . $body,
		'The drawings open with figd' . '_' . $body . ', ask Jo',
		'sl' . '.u.' . $body . $body,
		'Atz' . 'r|' . $body . $body,
		'Atz' . 'a|' . $body . $body,
		'eyJ' . 'hbGciOiJIUzI1NiJ9.eyJzdWIiOiIxMjM0In0.' . $body,
		'https://hooks.slack' . '.com/services/T0AB/B0CD/' . $body,
		'API key: 9f8e7d6c5b4a39281706',
		'API anahtarı: 9f8e7d6c5b4a39281706',
		'token = ' . $body,
		'client_secret: "' . $body . '"',
		'Authorization: Bearer ' . $body,
		'Schreib den API-Schlüssel: 9f8e7d6c5b4a39281706',
	), 'key');

	$pem = str_repeat('MIIEvQIBADANBgkqhkiG9w0B', 3);
	workspace_memory_secrets_test_rows(array(
		"-----BEGIN PRIVATE" . " KEY-----\n" . $pem,
		"-----BEGIN RSA PRIVATE" . " KEY-----\nProc-Type: 4,ENCRYPTED\n\n" . $pem,
		"-----BEGIN OPENSSH PRIVATE" . " KEY-----\n" . $pem,
	), 'private_key');
}

function test_workspace_memory_secrets_cards()
{
	workspace_memory_secrets_test_rows(array(
		'4111111111111111',
		'Card 4111 1111 1111 1111 12/28',
		'4111-1111-1111-1111',
		"4111\u{00A0}1111\u{00A0}1111\u{00A0}1111",
		'5555 5555 5555 4444',
		'378282246310005',
		'3782 822463 10005',
		'6011111111111117',
		'3530111333300000',
		'9792 0303 9444 0796',
		'Paid with the card of the account, 4111111111111111',
		'٤١١١ ١١١١ ١١١١ ١١١١',
	), 'card');
}

// Digits beside a card's number hide it nowhere: the whole list, one by one.
function test_workspace_memory_secrets_a_card_with_digits_beside_it()
{
	$missed = array();

	foreach (pg_test_numbers_beside(array('card', 'groups')) as $what => $text) {
		if (ws_memory_secret_kind($text) !== 'card') {
			$missed[] = $what;
		}
	}

	pg_assert_same(array(), $missed);

	workspace_memory_secrets_test_rows(array(
		'4111 1111 1111 1111 123',
		'3782 822463 10005 1234',
		'12 3782 822463 10005',
		'2026 3056 930902 5904 12',
		'1234 4111 1111 1111 1111 1234 1234',
	), 'card');
}

function test_workspace_memory_secrets_contacts()
{
	$emails = array('ayse@firma.com.tr', 'Write to <Ayse.Kaya+shop@firma.co>', 'mailto:info@firma.com', 'müşteri@örnekfirma.com', 'The invoice goes to muhasebe@firma.com.');
	$phones = array(
		'+90 532 123 45 67', '+905321234567', '0090 532 123 45 67', '0532 123 45 67', '05321234567', '0(212) 555 12 34', '(0212) 555 12 34', '532 123 45 67',
		'Tel: 444 0 850', 'Telefon numarası 2125551234', 'GSM 5321234567', 'WhatsApp: 90 532 123 45 67', 'https://wa.me/905321234567',
		'+49 171 1234567', '+44 20 7946 0958', '020 7946 0958', '07700 900123 is a mobile, phone 07700900123', '06 12 34 56 78', '06.12.34.56.78', '+34 612 345 678',
		'(212) 555-1234', '212-555-1234', 'phone: 0301234567',
	);

	workspace_memory_secrets_test_rows($emails, 'email');
	workspace_memory_secrets_test_rows($phones, 'phone');

	// A person's own memory keeps both, and still no secret.
	workspace_memory_secrets_test_rows(array_merge($emails, $phones), '', false);
	workspace_memory_secrets_test_rows(array('Ayşe 0532 123 45 67, şifre: Kedi2024'), 'password', false);
	workspace_memory_secrets_test_rows(array('Ayşe 0532 123 45 67, 4111 1111 1111 1111'), 'card', false);
}

function test_workspace_memory_secrets_left_alone()
{
	workspace_memory_secrets_test_rows(array(
		// Passwords and keys spoken of.
		'Password resets are sent by mail.',
		'The password is sent by e-mail and is valid for 24 hours.',
		'The password is required.',
		'The password is case-sensitive.',
		'Passwords: at least 8 characters, one digit.',
		'Password: min. 8 characters',
		'Password: 8-20 characters',
		'The password is 12-64 characters long.',
		'Password: required',
		'Şifre: zorunlu',
		'Şifreler müşteriye e-posta ile gider.',
		'Şifre sıfırlama bağlantısı 24 saat geçerlidir.',
		'Parola en az 8 karakterdir.',
		'Şifre kasada duruyor.',
		'Şifre: 1Password\'de duruyor',
		'Şifreleme: AES-256-GCM',
		'Das Passwort wird per E-Mail gesendet.',
		'Das Passwort ist mindestens 8 Zeichen lang.',
		'El restablecimiento de la contraseña es por correo.',
		'Le mot de passe est envoyé par e-mail.',
		'password: ********',
		'password: <your password>',
		'DB_PASSWORD=$DB_PASSWORD',
		'password: varchar(255)',
		'password = $_POST[\'password\']',
		'<input type="password" name="password" id="password2">',
		'Password: https://firma.com/reset',
		'Change password: throttle, the fields cleared',
		'The feed address is like a password: everyone, whoever has it, sees the tasks.',
		'We write "şifre": "şifreleme", "şifreli"',
		'Change password: `!empty($set)` or `!$screen`',
		'Orders taken by phone (2026-12-25): what was left',
		'The password hash is SHA256.',
		'Passwords are hashed with password_hash() and bcrypt.',
		'The secret of our style: short sentences.',
		'Design token: color-primary-500-hover',
		'The API key is kept in Site Settings › Connections.',
		'API key: ask the administrator of the site',
		'Token limit: 200000 a day',
		'The line "-----BEGIN PRIVATE' . ' KEY-----" goes into the box',
		'pinned: 2024 campaign, PIN code: 110001',
		'sk-blue-cotton-tshirt-large-2026',
		// The beginning of a key, and no key.
		'PRD-1001 is sold out, PRD-0A1B2C3D4E5F-0A1B-2C3D-4E5F-6A7B is not',
		'Order 1//' . str_repeat('20261228', 6),
		'Parcel 1Z999AA10123456784, then JD014600006281230704 and 00340434161094042557',
		'AQ.' . str_repeat('AB12-', 10),
		'sl.' . str_repeat('4711-ab-', 8),
		'The page /archive/1//a-very-long-name-of-a-page-with-28-photos-of-the-shop',
		'figd_4 is the drawing, pplx-70b-online the model and pplx-' . str_repeat('ab-12-', 8) . ' a file',
		'Atza|12 and Atzr|34 are shelves',
		// Numbers of a shop.
		'Order 1002345678 was sent on 24.12.2026',
		'Sipariş no: 10234567890',
		'Order number 05321234567',
		'Order 4111111111111112',
		'Order 4539578763621486',
		'Bank account 0012 3456 7890 1234',
		'SMS 1000000 a month',
		'SKU KZ-4418-2026-0532',
		'SKU 0532-1234-567-88',
		'GTIN 8690637012345, EAN 4006381333931',
		'Barcode 00012345678905',
		'GTIN 30012345678906',
		'ISBN 0-306-40615-2',
		'ISBN 978-0-306-40615-7',
		'IBAN TR33 0006 1005 1978 6457 8413 26',
		'TR330006100519786457841326',
		'DE89 3704 0044 0532 0130 00',
		'FR14 2004 1010 0505 0001 3M02 606',
		'BE68 5390 0754 7034',
		'VAT DE123456789, BE 0123.456.789, GB 123 4567 89',
		'Vergi no 0532 123 45 67',
		'24.12.2026 - 31.12.2026, 2026-12-24 10:30:00',
		'01.02.2026-05.03.2026',
		'Colours: #053212 and #1A2B3C, rgb(12, 34, 56)',
		'Commit b49c6e8aa1f0d2c3b4a5968778695a4b3c2d1e0f',
		'sha256 e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855',
		'md5 d41d8cd98f00b204e9800998ecf8427e',
		'Prices: 1.250,00 TL; 12.500 TL; +1.250.000 TL; 1 250 000 TL',
		'4500 4500 4600 4720',
		'4500 5200 4100 3900 2800',
		'Sizes 100 200 300 400 500 600',
		'https://firma.com/catalogue/2026/winter/4111111111111111/05321234567/details?page=2',
		'https://www.google.com/maps/@41.0082,28.9784,15z',
		'https://medium.com/@firma/how-we-write',
		'bootstrap@5.3.8, logo@2x.png, git@github.com:kodpen/pinegrapcms.git',
		'Example: ali@example.com',
		'192.168.100.200, 010.020.030.040',
		'uuid 41111111-1111-4111-8111-111111111111',
		'iPhone 15 Pro, phone 6.1 inch, telefon satışı 1.250.000 TL',
		'Opening hours 09:00-18:00, 0850 is a prefix',
		'We write to customers formally and sign with the shop\'s name.',
		'',
	), '');
}

// Everything a record is made of is looked at, and the field is named.
function test_workspace_memory_secrets_fields()
{
	$clean = array('title' => 'Style', 'text' => 'Short sentences.', 'project' => 'Shop', 'tags' => array('style'));

	pg_assert_same(null, ws_memory_secret_fault($clean, false));

	foreach (array('title' => 'şifre: Kedi2024', 'text' => 'şifre: Kedi2024', 'project' => 'şifre: Kedi2024', 'tags' => array('style', 'gh' . 'p_' . str_repeat('a1b2', 9))) as $field => $value) {
		$fault = ws_memory_secret_fault(array($field => $value) + $clean, true);
		pg_assert_same($field, $fault['field'] ?? null, 'the field ' . $field);
		pg_assert_same(lang('This looks like a password or a key. Memory does not keep these.'), $fault['error'] ?? null);
	}

	// The title names it, the text says it.
	$fault = ws_memory_secret_fault(array('title' => 'Depo wifi şifresi', 'text' => 'Kedi2024') + $clean, true);
	pg_assert_same(array('text', 'password'), array($fault['field'] ?? null, $fault['kind'] ?? null));
	pg_assert_same(null, ws_memory_secret_fault(array('title' => 'Password', 'text' => 'Customers set their own on the account page.') + $clean, true));

	// Stored tags are one text.
	pg_assert_same('tags', ws_memory_secret_fault(array('tags' => 'style,gh' . 'p_' . str_repeat('a1b2', 9)) + $clean, true)['field'] ?? null);

	$phone = array('text' => 'Ayşe: 0532 123 45 67') + $clean;
	pg_assert_same('phone', ws_memory_secret_fault($phone, false)['kind'] ?? null);
	pg_assert_same(null, ws_memory_secret_fault($phone, true), 'a person\'s own memory keeps it');

	// What is said never holds the value.
	foreach (array('password', 'key', 'private_key', 'card', 'email', 'phone') as $kind) {
		pg_assert_true(ws_memory_secret_message($kind) !== '');
	}

	pg_assert_same(5, count(array_unique(array_map('ws_memory_secret_message', array('password', 'key', 'private_key', 'card', 'email', 'phone', 'unread')))));
}

// Where a pattern gave up nobody knows what the text holds: it is not kept.
function test_workspace_memory_secrets_a_text_not_read_is_not_kept()
{
	$texts = array(
		'password'    => 'Short sentences for the depot, and the password is hunter22',
		'key'         => 'Short sentences for the depot, API key: 9f8e7d6c5b4a39281706',
		'private_key' => '-----BEGIN PRIVATE' . " KEY-----\n" . str_repeat('MIIEvQIBADANBgkqhkiG9w0B', 3),
		'card'        => 'Short sentences for the depot, 4111 1111 1111 1111',
		'email'       => 'Short sentences for the depot, jo@doe.com',
		'phone'       => 'Short sentences for the depot, 0532 123 45 67',
	);
	$unread = 0;

	foreach ($texts as $kind => $text) {
		pg_assert_same($kind, ws_memory_secret_kind($text));

		foreach (array(0, 1, 2, 3, 5, 8, 12, 20, 35, 60, 100, 200, 400, 1000) as $steps) {
			$found = pg_test_patterns_stopped(function () use ($text) {
				return ws_memory_secret_kind($text);
			}, $steps);
			$unread += ($found === 'unread') ? 1 : 0;
			pg_assert_true(in_array($found, array($kind, 'unread'), true), $kind . ' at ' . $steps . ': "' . $found . '"');
		}
	}

	pg_assert_true($unread > 20, 'texts were not read: ' . $unread);

	$clean = array('title' => 'Style', 'text' => 'Short sentences.', 'project' => 'Shop', 'tags' => array('style'));
	$fault = pg_test_patterns_stopped(function () use ($clean) {
		return ws_memory_secret_fault($clean, true);
	});
	pg_assert_same(array('title', 'unread'), array($fault['field'] ?? null, $fault['kind'] ?? null));
	pg_assert_same(lang('This text could not be checked for passwords, keys and card numbers, so memory does not keep it. Shorten it and try again.'), $fault['error']);
	pg_assert_same(null, ws_memory_secret_fault($clean, true), 'read, it is kept');
	pg_assert_same('', ws_memory_secret_kind("\u{200B}\u{00AD}"), 'a text nobody sees was read');
}

// A long text is read quickly, whatever it is made of.
function test_workspace_memory_secrets_speed()
{
	$start = microtime(true);

	// A title that names a password is read in one text with the entry's own.
	$long = WS_MEMORY_TITLE_MAX + 2 + WS_MEMORY_TEXT_MAX;

	foreach (array('password ', 'the password for a ', '4111 ', '0 5 ', 'a@', 'token: a-', '+9 ', 'şifre: ', 'a1.') as $piece) {
		pg_assert_true(ws_memory_secret_kind(mb_substr(str_repeat($piece, $long), 0, $long)) !== 'unread', 'the patterns stay inside their limit');
	}

	pg_assert_true((microtime(true) - $start) < 2, 'nine hard texts of ' . $long . ' characters');
}

function test_workspace_memory_secrets_unchanged_words()
{
	$row = array('title' => 'Team', 'text' => "a\nb", 'tags' => 'style,team', 'project' => 'Shop');
	$entry = array('title' => 'Team', 'text' => "a\nb", 'tags' => array('style', 'team'), 'project' => 'Shop');

	pg_assert_false(ws_memory_words_changed($row, $entry), 'pinning an old entry writes no words');

	foreach (array('title' => 'x', 'text' => 'x', 'tags' => array('x'), 'project' => 'x') as $field => $value) {
		pg_assert_true(ws_memory_words_changed($row, array($field => $value) + $entry), $field);
	}
}

// One check for every door: whoever saves asks ws_memory_check() before, and
// the move to the general memory asks for the record it moves.
function test_workspace_memory_secrets_every_door_asks()
{
	pg_assert_contains('ws_memory_secret_fault($entry, $kind === \'person\')', pg_test_function_source('ws_memory_check'));
	pg_assert_contains('ws_memory_secret_fault($row, false)', pg_test_function_source('ws_memory_move_check'));

	$doors = 0;

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php') as $file) {
		$source = (string) pg_test_read_source($file);

		foreach (array('ws_memory_save(' => '/ws_memory_check\(|ws_api_memory_checked\(/', 'ws_memory_move_general(' => '/ws_memory_move_check\(/') as $write => $check) {
			$at = 0;

			while (($at = strpos($source, $write, $at + 1)) !== false) {
				if (preg_match('/(?:function |\* .*)$/', substr($source, max(0, $at - 60), min(60, $at)))) {
					continue;
				}

				$doors++;
				pg_assert_true((bool) preg_match($check, substr($source, max(0, $at - 1500), min(1500, $at))), basename($file) . ': ' . $write . ') is asked first');
			}
		}
	}

	pg_assert_true($doors >= 9, 'the doors that write are found (' . $doors . ')');

	$api = pg_test_function_source('ws_api_memory_secret_refused');
	pg_assert_contains("api_fail(422, 'memory_not_kept', \$check['error']", $api);
	pg_assert_contains("array('kind' => \$check['secret'])", $api);
}

function test_workspace_memory_secrets_health()
{
	$rows = array(
		array('channel_id' => 0, 'user_id' => 0, 'title' => 'Style', 'text' => 'Short.', 'tags' => '', 'project' => ''),
		array('channel_id' => 0, 'user_id' => 0, 'title' => 'Login', 'text' => 'şifre: Kedi2024', 'tags' => '', 'project' => ''),
		array('channel_id' => 5, 'user_id' => 0, 'title' => 'Team', 'text' => '0532 123 45 67', 'tags' => '', 'project' => ''),
		array('channel_id' => 0, 'user_id' => 7, 'title' => 'Mine', 'text' => '0532 123 45 67', 'tags' => '', 'project' => ''),
		array('channel_id' => 0, 'user_id' => 7, 'title' => 'Mine', 'text' => 'the password is hunter22', 'tags' => '', 'project' => ''),
	);

	pg_assert_same(array('general' => 1, 'channel' => 1, 'person' => 1), pg_memory_secret_counts($rows));

	$status = json_encode(pg_memory_secret_status_of(array('general' => 1, 'channel' => 2, 'person' => 3), false));
	pg_assert_true(is_string($status));
	pg_assert_false((bool) preg_match('/Kedi|hunter|Login|Mine|Team/', (string) $status), 'numbers alone');
	pg_assert_same(null, pg_memory_secret_status_of(array('general' => 0, 'channel' => 0, 'person' => 0), true), 'no tile while there is none');
}
