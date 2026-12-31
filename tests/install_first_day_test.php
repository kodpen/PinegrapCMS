<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a new installation writes (includes/fn/install_first_day.php): the
 * "Site name" field, the first sign-in grant, the new-dashboard marker and
 * the "Order Shipped" e-mail, and the installer's calls to them.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_first_day.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');

function test_install_classic_starter()
{
	pg_assert_same('english_default', pg_install_classic_starter(array('turkish_default', 'english_default')), 'the classic sample site is English whatever the language');
	pg_assert_same('english_default', pg_install_classic_starter(array('english_default')));
	pg_assert_same('turkish_default', pg_install_classic_starter(array('turkish_default')), 'the English starter missing');
	pg_assert_same('', pg_install_classic_starter(array()), 'no starter on the server');
	pg_assert_same('', pg_install_classic_starter(null));
}

function test_install_from_baseline()
{
	pg_assert_true(pg_install_from_baseline('en', 'pinegrap-magazine', true), 'a template starts from the baseline');
	pg_assert_true(pg_install_from_baseline('tr', 'later', true), '"later" starts from the baseline');
	pg_assert_true(!pg_install_from_baseline('en', 'standard', true), 'the classic sample site loads its folder');
	pg_assert_true(!pg_install_from_baseline('en', '', true), 'the command line posts no design and loads its folder');
	pg_assert_true(!pg_install_from_baseline('', 'later', true), 'a backup is restored as it is');
	pg_assert_true(!pg_install_from_baseline('en', 'later', false), 'no baseline file: the starter folder, as before');
}

function test_install_writes_new_site_state()
{
	pg_assert_true(pg_install_writes_new_site_state('en'), 'a starter site gets the administrator\'s addresses and the installation\'s times');
	pg_assert_true(pg_install_writes_new_site_state('tr'), 'the baseline in Turkish too');
	pg_assert_true(!pg_install_writes_new_site_state(''), 'a restored backup keeps its own addresses and times');
	pg_assert_true(!pg_install_writes_new_site_state(null));
}

function test_install_restore_keeps_site_addresses()
{
	$installer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');

	$start = strpos($installer, '$settings_email_address = $liveform->get_field_value(\'admin_email_address\');');
	$guard = strpos($installer, 'if (pg_install_writes_new_site_state($install_new_site_language) == true) {', (int) $start);
	$rewrite = strpos($installer, 'UPDATE custom_form_pages SET administrator_email_to_email_address = ?', (int) $start);

	pg_assert_true(($start !== false) && ($rewrite !== false), 'the e-mail rewrite is found');
	pg_assert_true(($guard !== false) && ($guard < $rewrite), 'a restored backup\'s form, product and campaign addresses are not replaced by the administrator\'s');
}

function test_install_restore_keeps_row_times()
{
	$installer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');

	$start = strpos($installer, 'last_modified_timestamp = UNIX_TIMESTAMP()");');
	$rewrite = strpos($installer, 'submitted_timestamp = UNIX_TIMESTAMP(),', (int) $start);
	$guard = strpos($installer, 'if (pg_install_writes_new_site_state($install_new_site_language) == true) {', (int) $start);

	pg_assert_true(($start !== false) && ($rewrite !== false), 'the time rewrite is found');
	pg_assert_true(($guard !== false) && ($guard < $rewrite), 'a restored backup keeps when its forms were submitted and its rows made');
}

function test_install_encryption_key()
{
	pg_assert_same('OLDKEY0123456789', pg_install_encryption_key('', 'OLDKEY0123456789', 'NEWKEY'), 'a backup restored over its site keeps the key its sealed values need');
	pg_assert_same('NEWKEY', pg_install_encryption_key('', '', 'NEWKEY'), 'a server with no key yet gets a new one');
	pg_assert_same('NEWKEY', pg_install_encryption_key('', '   ', 'NEWKEY'));
	pg_assert_same('NEWKEY', pg_install_encryption_key('', null, 'NEWKEY'));
	pg_assert_same('NEWKEY', pg_install_encryption_key('en', 'OLDKEY0123456789', 'NEWKEY'), 'a new site starts with a new key');

	$installer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_contains("\$install_encryption_key = pg_install_encryption_key(\$install_new_site_language, defined('ENCRYPTION_KEY') ? ENCRYPTION_KEY : '', (\$install_site_key !== '') ? \$install_site_key : generate_encryption_key());", $installer, 'the helper chooses the key');
	pg_assert_contains('}, $install_encryption_key);', $installer, 'the installer writes it');
}

function test_install_fill_confirm_fields()
{
	pg_assert_same(array('admin_email_address' => 'a@example.test', 'admin_password' => 'secret-12', 'admin_confirm_email_address' => 'a@example.test', 'admin_confirm_password' => 'secret-12'), pg_install_fill_confirm_fields(array('admin_email_address' => 'a@example.test', 'admin_password' => 'secret-12')), 'the screen asks once: the confirm values are the asked ones');
	pg_assert_same(array('admin_email_address' => 'a@example.test', 'admin_confirm_email_address' => 'b@example.test'), pg_install_fill_confirm_fields(array('admin_email_address' => 'a@example.test', 'admin_confirm_email_address' => 'b@example.test')), 'a posted confirm value is kept, so the server still compares');
	pg_assert_same(array('db_host' => 'localhost'), pg_install_fill_confirm_fields(array('db_host' => 'localhost')), 'nothing is added for a field not posted');
	pg_assert_same(array(), pg_install_fill_confirm_fields('x'), 'not an array');
}

function test_install_site_name_clean()
{
	pg_assert_same('Corner Bakery', pg_install_site_name_clean('  Corner   Bakery '));
	pg_assert_same('Corner Bakery', pg_install_site_name_clean("Corner\t\nBakery"), 'a pasted tab or line break is a space');
	pg_assert_same('Köşe Fırın', pg_install_site_name_clean(' Köşe Fırın '));
	pg_assert_same('', pg_install_site_name_clean(null));
	pg_assert_same('', pg_install_site_name_clean(array('x')));
	pg_assert_same('', pg_install_site_name_clean("\xC3\x28"), 'not UTF-8');
}

function test_install_site_name_refusal()
{
	pg_assert_same('', pg_install_site_name_refusal(null, false), 'a request without the field is not refused');
	pg_assert_same('', pg_install_site_name_refusal('', false));
	pg_assert_same('Site name is required.', pg_install_site_name_refusal('   ', true));
	pg_assert_same('Site name is required.', pg_install_site_name_refusal(array(), true));
	pg_assert_same('', pg_install_site_name_refusal('Corner Bakery', true));
	pg_assert_same('', pg_install_site_name_refusal(str_repeat('ş', 100), true), '100 characters, not bytes');
	pg_assert_same('The site name can be at most 100 characters long.', pg_install_site_name_refusal(str_repeat('a', 101), true));
}

function test_install_site_name_values()
{
	pg_assert_same(array('title' => 'Corner Bakery', 'organization_name' => 'Corner Bakery'), pg_install_site_name_values(' Corner  Bakery '));
	pg_assert_same(array(), pg_install_site_name_values(''), 'no name keeps the starter\'s');
	pg_assert_same(array(), pg_install_site_name_values(null));
	pg_assert_same(100, mb_strlen(pg_install_site_name_values(str_repeat('ş', 120))['organization_name'], 'UTF-8'), 'cut to the column');
}

function test_install_site_name_installer_calls()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_contains("require_once(dirname(__FILE__) . '/../includes/fn/install_first_day.php');", $source);
	pg_assert_contains("'name' => 'site_name',", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/administrator.php'), 'the field');
	pg_assert_contains("pg_install_site_name_refusal(", $source, 'its check');
	pg_assert_contains("pg_install_site_name_values(", $source, 'its values');
	pg_assert_true(strpos($source, 'pg_install_site_name_values(') > strpos($source, 'pg_schema_cache_clear();'), 'written after the starter is loaded');
}

function test_install_first_sign_in_grant()
{
	$key = str_repeat('ab', 16);
	$grant = pg_install_first_sign_in_grant(7, $key, 1000);

	pg_assert_same(7, $grant['user_id']);
	pg_assert_same(hash('sha256', $key), $grant['key'], 'only the hash is kept');
	pg_assert_same(1000 + pg_install_first_sign_in_seconds(), $grant['until']);
	pg_assert_same(array(), pg_install_first_sign_in_grant(0, $key, 1000), 'no administrator');
	pg_assert_same(array(), pg_install_first_sign_in_grant(7, 'short', 1000), 'no usable key');
	pg_assert_same(array(), pg_install_first_sign_in_grant(7, null, 1000));
}

function test_install_first_sign_in_user()
{
	$key = str_repeat('cd', 16);
	$grant = pg_install_first_sign_in_grant(7, $key, 1000);

	pg_assert_same(7, pg_install_first_sign_in_user($grant, $key, 1001));
	pg_assert_same(7, pg_install_first_sign_in_user($grant, $key, 1000 + pg_install_first_sign_in_seconds()), 'the last second');
	pg_assert_same(0, pg_install_first_sign_in_user($grant, $key, 1001 + pg_install_first_sign_in_seconds()), 'lapsed');
	pg_assert_same(0, pg_install_first_sign_in_user($grant, str_repeat('ef', 16), 1001), 'another key');
	pg_assert_same(0, pg_install_first_sign_in_user($grant, '', 1001));
	pg_assert_same(0, pg_install_first_sign_in_user($grant, array($key), 1001));
	pg_assert_same(0, pg_install_first_sign_in_user(null, $key, 1001), 'another browser, or the grant already used');
	pg_assert_same(0, pg_install_first_sign_in_user(array(), $key, 1001));
}

function test_install_first_sign_in_installer_calls()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_contains("md5(\$liveform->get_field_value('admin_password')) . \"',\n\t\t\t\t'0', '0', UNIX_TIMESTAMP()\")", $source, 'the created administrator has no home page');
	pg_assert_true(strpos($source, "'294', UNIX_TIMESTAMP()") === false, 'no staff-home start page');
	$owed = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/install_owed.php');

	pg_assert_contains('pg_dashboard_v2_set_enabled($user_id, true);', $owed, 'the new dashboard on, as a last step');
	pg_assert_contains("'admin_dashboard' => !empty(\$owed['admin_created'])", $owed, 'for the administrator the installer created');
	pg_assert_true(strpos($source, 'pg_install_owed_run($install_restore') > strpos($source, 'pg_password_store($user_id'), 'after the upgrades made the table');
	pg_assert_contains("pg_install_first_sign_in_grant(\$user_id, \$install_first_sign_in_key, time())", $source);
	pg_assert_true(strpos($source, 'pg_install_first_sign_in_grant(') > strpos($source, "install_cli_finish('ok'"), 'never on the command line');
	pg_assert_contains("\t\t\t\$output_install_buttons,\n", $source, 'the buttons are in the result');
	pg_assert_same(2, substr_count($source, "' . \$output_install_result . '"), 'both last screens');
	pg_assert_contains('name="key" value="\' . h($install_first_sign_in_key) . \'" form="\' . pg_install_first_sign_in_form_id() . \'"', $source, 'the key in the sign-in form');
	pg_assert_same(3, substr_count($source, "pg_install_first_sign_in_form(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/install/?install_action=first_sign_in')"), 'the form outside the wizard form, in the streamed result and on the plain page');
	pg_assert_contains("lang('View site')", $source, 'the quiet one');
	pg_assert_contains("\$_GET['install_action'] === 'first_sign_in'", $source);

	$endpoint = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install_first_sign_in.php');

	pg_assert_true(strpos($endpoint, "unset(\$_SESSION['software']['install']['first_sign_in']);") < strpos($endpoint, 'pg_install_first_sign_in_user('), 'the grant is taken before it is checked');
	pg_assert_true(strpos($endpoint, "!== 'POST'") < strpos($endpoint, 'unset($_SESSION'), 'a GET leaves the grant');
	pg_assert_contains("((int) \$fsi_user['role'] !== 0)", $endpoint, 'administrators only');
	pg_assert_true(strpos($endpoint, 'pg_mfa_gate(') < strpos($endpoint, 'pg_session_sign_in('), 'the second factor first');
}

function test_install_order_shipped_choice()
{
	$tr_starter = array('id' => '9', 'enabled' => '0', 'action_item_id' => '0', 'format' => 'html', 'page_name' => 'order-shipped');

	pg_assert_same(array('do' => 'enable', 'id' => 9), pg_install_order_shipped_choice(array($tr_starter)), 'the Turkish starter\'s own row, its page still there');
	pg_assert_same(array('do' => 'add', 'id' => 0), pg_install_order_shipped_choice(array(array('page_name' => null) + $tr_starter)), 'its page gone with a design template');
	pg_assert_same(array('do' => 'add', 'id' => 0), pg_install_order_shipped_choice(array()), 'the English starter has none');
	pg_assert_same(array('do' => 'add', 'id' => 0), pg_install_order_shipped_choice(array(array('action_item_id' => '12') + $tr_starter)), 'one product only is not every order');
	pg_assert_same(array('do' => 'keep', 'id' => 4), pg_install_order_shipped_choice(array($tr_starter, array('id' => '4', 'enabled' => '1', 'action_item_id' => '0', 'format' => 'plain_text', 'page_name' => null))), 'one sends already');
	pg_assert_same(array('do' => 'enable', 'id' => 3), pg_install_order_shipped_choice(array(array('id' => '3', 'enabled' => '0', 'action_item_id' => '0', 'format' => 'plain_text', 'page_name' => null), $tr_starter)), 'the first that would send');
}

function test_install_order_shipped_profile()
{
	$profile = pg_install_order_shipped_profile('en', ' Corner Bakery ', ' shop@example.com ');

	pg_assert_same(pg_email_campaign_profile_columns(), array_keys($profile), 'every column the save writes, in order');
	pg_assert_true(pg_order_shipped_mail_profile_sends(array('id' => 0, 'page_name' => null) + $profile), 'the shipment card reads it as sending');
	pg_assert_same('Order Shipped', $profile['name']);
	pg_assert_same('order_shipped', $profile['action']);
	pg_assert_same('plain_text', $profile['format']);
	pg_assert_same('transactional', $profile['purpose']);
	pg_assert_same('Corner Bakery', $profile['from_name']);
	pg_assert_same('shop@example.com', $profile['from_email_address']);
	pg_assert_same('shop@example.com', $profile['reply_email_address']);
	pg_assert_same('', $profile['bcc_email_address'], 'no copy of every shipment');
	pg_assert_contains('^^order_number^^', $profile['subject']);

	foreach (array('^^order_number^^', '[[', '^^tracking_numbers^^', '^^tracking_url^^') as $field) {
		pg_assert_contains($field, $profile['body'], $field);
	}

	pg_assert_same(1, preg_match_all('/\[\[[^\]]*\^\^tracking_numbers\^\^[^\]]*\|\|\]\]/', $profile['body']), 'the tracking line drops out without numbers');

	$tr = pg_install_order_shipped_profile('tr', 'Köşe Fırın', 'a@b.c');

	pg_assert_same('Sipariş Kargoya Verildi', $tr['name'], 'in the installation\'s language');
	pg_assert_contains('kargoya verildi', $tr['body']);
	pg_assert_same('Order Shipped', pg_install_order_shipped_profile('xx', '', '')['name'], 'an unknown language is English');
	pg_assert_same(100, mb_strlen(pg_install_order_shipped_profile('en', str_repeat('ş', 120), '')['from_name'], 'UTF-8'));
}

function test_install_order_shipped_profile_in_every_language()
{
	$subjects = array(
		'en' => 'Your order 1001 has been shipped',
		'tr' => '1001 numaralı siparişiniz kargoya verildi',
		'de' => 'Ihre Bestellung 1001 wurde versandt',
		'es' => 'Se ha enviado su pedido 1001',
		'fr' => 'Votre commande 1001 a été expédiée',
	);
	$for = array('en' => 'For: ', 'tr' => 'Alıcı: ', 'de' => 'Für: ', 'es' => 'Para: ', 'fr' => "Pour\u{00A0}: ");
	$lines = array('Hello,', 'Tracking number: {var:1}', 'Track your parcel: {var:1}', 'Thank you for shopping with us.', 'This is a part of your order. Still to come: {var:1}');
	$merge = function ($text, $values) {
		$fields = array();

		foreach ($values as $name => $data) {
			$fields[] = array('name' => $name, 'data' => $data);
		}

		return replace_variables(array('content' => $text, 'fields' => $fields, 'format' => 'plain_text'));
	};
	$sent = array('order_number' => '1001', 'tracking_numbers' => 'TRK77', 'tracking_url' => 'https://carrier.example/TRK77', 'recipient_names' => '', 'still_to_come' => '');
	$unsent = array('order_number' => '1001', 'tracking_numbers' => '', 'tracking_url' => '', 'recipient_names' => '', 'still_to_come' => '');

	pg_assert_same(array(), array_diff(array_keys(pg_software_languages()), array_keys($subjects)), 'every offered language is read here');

	foreach ($subjects as $language => $subject) {
		$profile = pg_install_order_shipped_profile($language, 'Shop', 'a@b.c');
		$say = function ($string, $value = '') use ($language) {
			return lang(array('string' => $string, 'vars' => array($value), 'language' => $language));
		};

		pg_assert_same($say('Order Shipped'), $profile['name'], $language . ': the name');
		pg_assert_same($subject, $merge($profile['subject'], $sent), $language . ': the subject');

		pg_assert_same(
			$say($lines[0]) . "\n\n" . $subject . ".\n\n" . $say($lines[1], 'TRK77') . "\n" . $say($lines[2], 'https://carrier.example/TRK77') . "\n\n" . $say($lines[3]),
			$merge($profile['body'], $sent), $language . ': the body with a tracking number');
		pg_assert_same(
			$say($lines[0]) . "\n\n" . $subject . ".\n\n" . $say($lines[3]),
			$merge($profile['body'], $unsent), $language . ': the body without one');
		pg_assert_same(
			$say($lines[0]) . "\n\n" . $subject . ".\n" . $for[$language] . "Ava Miller, Acme Inc.\n\n" . $say($lines[1], 'TRK77') . "\n" . $say($lines[2], 'https://carrier.example/TRK77') . "\n\n" . $say($lines[3]),
			$merge($profile['body'], array('recipient_names' => 'Ava Miller, Acme Inc.') + $sent), $language . ': an order to several addresses names them on a line of its own');
		pg_assert_same(
			$say($lines[0]) . "\n\n" . $subject . ".\n\n" . $say($lines[1], 'TRK77') . "\n" . $say($lines[2], 'https://carrier.example/TRK77') . "\n\n" . $say($lines[4], '6 × Red wine') . "\n\n" . $say($lines[3]),
			$merge($profile['body'], array('still_to_come' => '6 × Red wine') + $sent), $language . ': a part shipment says what waits');

		if ($language !== 'en') {
			foreach (array_merge(array('Order Shipped'), $lines) as $line) {
				pg_assert_true($say($line) !== lang(array('string' => $line, 'vars' => array(''), 'language' => 'en')), $language . ' has: ' . $line);
			}
		}
	}

	foreach (array('xx', '', null) as $language) {
		pg_assert_same('Order Shipped', pg_install_order_shipped_profile($language, '', '')['name'], 'a language without a pack is English');
	}
}

function test_install_new_site_installer_calls()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');

	$owed = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/install_owed.php');

	pg_assert_contains("'new_site_mark' => \$starter,", $owed, 'the marker on a starter site only');
	pg_assert_contains('pg_install_mark_new_site(time()) == true', $owed, 'written by the last steps');
	pg_assert_true(strpos($source, 'pg_install_owed_run($install_restore') > strpos($source, "'deadline' => \$install_versions_deadline"), 'after the upgrades made config_text');
	pg_assert_contains("'shipping_mail' => \$starter && !\$design,", $owed, 'the e-mail here without a design template');
	pg_assert_true(strpos($owed, "case 'shipping_mail':") > strpos($owed, "case 'design_template':"), 'after the note decides');
	pg_assert_true(strpos($owed, "case 'shipping_mail':") > strpos($owed, "case 'site_name':"), 'from the site\'s name');

	$template = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install_design_template.php');

	pg_assert_true(strpos($template, 'pg_install_order_shipped_mail(') > strpos($template, '$idt_removed = pg_idt_remove_starter('), 'once the starter\'s pages are gone');
}

// Both ways the installer writes the shipping e-mail mark it to become a
// flow, after the write; a run again once it is a flow turns nothing on.
function test_install_order_shipped_mail_marks_the_flow()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/install_first_day.php');
	$mail = substr($source, strpos($source, 'function pg_install_order_shipped_mail('));
	$mail = substr($mail, 0, strpos($mail, "\n}\n"));

	$write = strpos($mail, 'pg_install_order_shipped_write(');
	$mark = strpos($mail, 'pg_profile_flow_switch_mark_new_site(');

	pg_assert_true($write !== false && $mark !== false && $mark > $write);
	pg_assert_true(strpos($mail, 'pg_profile_flow_converted()') < $write, 'asked before anything is enabled');
}

function test_install_new_site_dashboard_default()
{
	pg_assert_same('new_installation', pg_session_new_installation_name());

	$auth = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/authentication.php');

	pg_assert_contains("INSERT INTO dashboard_layout (user_id, role, signed_in_at, enabled)", $auth, 'the first sign-in row carries the default');
	pg_assert_contains("ON DUPLICATE KEY UPDATE signed_in_before = signed_in_at, signed_in_at = VALUES(signed_in_at)\");", $auth, 'a row that is there keeps its switch');

	$layout = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');

	pg_assert_contains("INSERT INTO dashboard_layout (user_id, role, enabled, layout, look, updated_at, updated_by)", $layout);
	pg_assert_true(strpos($layout, 'enabled = VALUES(enabled), updated_at') !== false, 'only the switch itself writes enabled on a row that is there');
	pg_assert_same(1, substr_count($layout, 'enabled = VALUES(enabled)'), 'the layout save leaves the switch');
	pg_assert_contains("return pg_session_new_installation();", $layout, 'no row reads the site\'s default');
}

// The wizard copies the streamed result into #pg_run_result, which sits inside
// the installer's own <form>: an HTML parser drops a <form> opened there, and
// the button then submitted the installer again instead of signing in.
function test_install_first_sign_in_buttons_open_no_form()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');
	$start = strpos($source, '$output_install_buttons = pg_install_ui_result_actions(');
	$buttons = substr($source, $start, strpos($source, '} else {', $start) - $start);

	pg_assert_same(false, stripos($buttons, '<form'), 'no form nested in the installer form');
	pg_assert_contains('type="submit" form="\' . pg_install_first_sign_in_form_id() . \'"', $buttons, 'the button submits the sign-in form');
	pg_assert_contains("lang('Set up your site')", $buttons, 'the filled button');

	$form = pg_install_first_sign_in_form('/pg/install/?install_action=first_sign_in');
	pg_assert_same('<form id="' . pg_install_first_sign_in_form_id() . '" method="post" action="/pg/install/?install_action=first_sign_in" class="d-none"></form>', $form);
}

// The baseline leaves config.url_scheme empty: a site from it whose scheme was
// not written sent every redirect to "host/path" without "http://", which the
// browser read as a relative address (the panel's sign-in answered Not Found).
function test_install_url_scheme()
{
	pg_assert_same('http://', pg_install_url_scheme(null), 'the baseline leaves it NULL');
	pg_assert_same('http://', pg_install_url_scheme(''));
	pg_assert_same('http://', pg_install_url_scheme('ftp://'));
	pg_assert_same('http://', pg_install_url_scheme('http://'), 'the classic sample site keeps its own');
	pg_assert_same('https://', pg_install_url_scheme('https://'), 'a backup in Secure Mode keeps it');

	$installer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');
	pg_assert_contains('url_scheme = ?, hostname = ?, path = ?', $installer, 'written with the host name and the path');
	pg_assert_contains('pg_install_url_scheme(db_value("SELECT url_scheme FROM config"), $install_plain)', $installer);
}

// A Secure Mode backup set up on a new server that has no certificate yet: every
// address, the panel's too, went to an https address nobody answered.
function test_install_restore_on_a_new_server_over_http()
{
	pg_assert_same('http://', pg_install_url_scheme('https://', true), 'the site starts on http there');

	pg_assert_true(pg_install_restore_plain(false, true, false), 'another address, opened over http');
	pg_assert_true(pg_install_restore_plain(false, false, true), 'the same address on a new server');
	pg_assert_false(pg_install_restore_plain(false, false, false), 'a restore in place keeps Secure Mode');
	pg_assert_false(pg_install_restore_plain(true, true, true), 'opened over https it stays');

	pg_assert_contains('Secure Mode is off here', pg_install_restore_plain_line());

	$installer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');
	pg_assert_contains('$install_plain = ($install_cli == false)', $installer, 'the command line keeps the backup\'s');
	pg_assert_contains('h(pg_install_restore_plain_line())', $installer, 'the result says it');
	pg_assert_true(strpos($installer, "\$install_restore['new_server'] = ") < strpos($installer, "\$install_restore['key_missing'] = "), 'asked before the key is written');
}

// An unfinished run of a new site (the baseline) is continued from the new
// site with a design template or "later", never by choosing a backup; the
// alert told it to choose the same backup.
function test_install_unfinished_restore_hint()
{
	$backup = pg_install_unfinished_restore_hint(false);
	$new_site = pg_install_unfinished_restore_hint(true);

	pg_assert_contains('Choose the same backup', $backup);
	pg_assert_true(strpos($new_site, 'backup') === false, 'a new site names no backup');
	pg_assert_contains('with a design template or with the design chosen later', $new_site);
	pg_assert_contains('pg_install_unfinished_restore_hint($install_unfinished_baseline, ', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php'));
}

function test_install_admin_problems()
{
	pg_assert_same(array(), pg_install_admin_problems('admin', 'owner@example.com'));
	pg_assert_same(array(), pg_install_admin_problems(str_repeat('ş', 100), 'owner@example.com'), '100 characters, not bytes');
	pg_assert_same(array('admin_username' => 'Username can be at most 100 characters long.'), pg_install_admin_problems(str_repeat('a', 101), 'owner@example.com'), 'longer than user_username holds');
	pg_assert_same(array('admin_email_address' => 'Please enter a valid e-mail address.'), pg_install_admin_problems('admin', 'owner@example'), 'no domain ending');
	pg_assert_same(array('admin_email_address' => 'E-mail Address can be at most 100 characters long.'), pg_install_admin_problems('admin', str_repeat('a', 90) . '@example.com'), 'longer than user_email holds');
	pg_assert_same(array(), pg_install_admin_problems('', ''), 'a missing value is the required check\'s');
	pg_assert_same(array(), pg_install_admin_problems(null, array()), 'not strings: nothing to measure');
}

function test_install_admin_problems_installer_calls()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_contains('pg_install_admin_problems(', $source, 'the server checks the administrator');
	pg_assert_contains("'maxlength' => (string) pg_install_admin_max_length(),", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/administrator.php'), 'the username field stops at the column');
}

function test_install_forgets_replaced_site_health_caches()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');
	$swap = strpos($source, "lang('Put the loaded tables in place of the old ones')");
	$forget = strpos($source, 'pg_db_forget_health_caches();');

	pg_assert_true(($swap !== false) && ($forget !== false) && ($forget > $swap), 'the System Status and table sweep caches go once the new tables are in place');
}

function test_install_posted_from_screen()
{
	pg_assert_true(pg_install_posted_from_screen(array('progress_id' => '2e30b4b0ea2cb18a')), 'the screen names its progress file');
	pg_assert_true(!pg_install_posted_from_screen(array()), 'the command line posts none');
	pg_assert_true(!pg_install_posted_from_screen(array('progress_id' => '')));
	pg_assert_true(!pg_install_posted_from_screen(array('progress_id' => '../x')));
	pg_assert_true(!pg_install_posted_from_screen(array('progress_id' => array('2e30b4b0ea2cb18a'))));
	pg_assert_true(!pg_install_posted_from_screen(null));

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');
	$back = strpos($source, 'function return_to_form()');

	pg_assert_true(($back !== false) && (strpos($source, 'pg_install_posted_from_screen($_POST)', $back) !== false), 'a refused post from the screen is answered in its frame, not redirected');
}

function test_install_restore_scheduler_line_on_a_new_server_alone()
{
	pg_assert_contains('until you add it on this server', pg_install_restore_scheduler_line());

	$installer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_same(1, preg_match("/if \\(!empty\\(\\\$install_restore\\['new_server'\\]\\)\\) \\{\\s+array_unshift\\(\\\$install_result_moved, h\\(pg_install_restore_scheduler_line\\(\\)\\)\\);/", $installer));
}

function test_install_restore_keeps_the_settings_of_config()
{
	$own = "<?php\r\n// set by hand\r\ndefine('DB_HOST', 'localhost');\r\ndefine('DB_USERNAME', 'shop');\ndefine('DB_PASSWORD', 'o\\'ld?>');\r\ndefine('DB_DATABASE', 'shop');\r\ndefine('ENCRYPTION_KEY', 'OLDKEY0123456789'); // DO NOT MODIFY OR SHARE\r\n// define('PHP_REGIONS', true);\r\ndefine('PHP_REGIONS', false);\r\ndefine('SYSTEM_SMTP_HOSTNAME', 'mail.example.test');\r\ndefine('EMAIL_CAMPAIGN_JOB', false);\r\ndefine('JOB_TIME_LIMIT', 30);\r\n?>";
	$defined = array('DB_HOST' => 'localhost', 'DB_USERNAME' => 'shop', 'DB_PASSWORD' => "o'ld?>", 'DB_DATABASE' => 'shop', 'ENCRYPTION_KEY' => 'OLDKEY0123456789');
	$fields = array('db_host' => 'localhost', 'db_username' => 'shop', 'db_password' => 'n$1\\w\'?>', 'db_database' => 'shop2', 'default_software_language' => 'de');
	$fresh = pg_config_install_content(function ($name) use ($fields) {
		return $fields[$name] ?? '';
	}, 'OLDKEY0123456789');

	$text = pg_install_config_content('', $own, $fresh, $defined);

	pg_assert_contains("define('SYSTEM_SMTP_HOSTNAME', 'mail.example.test');", $text, 'the mail server stays');
	pg_assert_contains("define('JOB_TIME_LIMIT', 30);", $text, 'and so does every line the installer knows nothing of');
	pg_assert_contains("define('EMAIL_CAMPAIGN_JOB', false);", $text);
	pg_assert_contains("\ndefine('PHP_REGIONS', false);", $text, 'a switch of the site stays as it was set');
	pg_assert_contains("define('DB_DATABASE', 'shop2');", $text, 'the form names the database');
	pg_assert_contains("define('DB_PASSWORD', " . pg_config_php_string($fields['db_password']) . ');', $text, 'the password reads back as it was typed');
	pg_assert_contains("define('DEFAULT_SOFTWARE_LANGUAGE', 'de');\r\n?>", $text, 'what the file did not have is added at its end');
	pg_assert_same(1, substr_count($text, "define('ENCRYPTION_KEY'"));
	pg_assert_same(1, substr_count($text, "define('DB_HOST'"));

	pg_assert_same($fresh, pg_install_config_content('en', $own, $fresh, $defined), 'a new site starts with a file of its own');
	pg_assert_same($fresh, pg_install_config_content('', '<?php ?>', $fresh, array()), 'a new server has nothing to keep');
	pg_assert_same($fresh, pg_install_config_content('', '', $fresh, $defined), 'a file that could not be read is written whole');

	$computed = str_replace("define('DB_DATABASE', 'shop');", "define('DB_DATABASE', getenv('SHOP_DB'));", $own);

	pg_assert_same($fresh, pg_install_config_content('', $computed, $fresh, $defined), 'a line that cannot be rewritten must not lead to the wrong database');
	pg_assert_contains("getenv('SHOP_DB')", pg_install_config_content('', $computed, $fresh, array('DB_DATABASE' => 'shop2') + $defined), 'it stays when it already names the right one');

	pg_assert_contains('$config_data = pg_install_config_content($install_new_site_language,', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php'), 'the installer writes it');
}

// Tables of another program that carry a name the software uses are replaced by an
// installation, so they are named before it. Without a site's own tables nothing else says so.
function test_install_replaced_tables()
{
	$system = array('config', 'orders', 'page', 'products', 'user');

	pg_assert_same(array(), pg_install_replaced_tables(array(), $system));
	pg_assert_same(array(), pg_install_replaced_tables(array('wp_posts', 'pgr_new_orders'), $system), 'another name is left alone');
	pg_assert_same(array('orders', 'products'), pg_install_replaced_tables(array('products', 'wp_posts', 'orders'), $system));
	pg_assert_same(array(), pg_install_replaced_tables(array('config', 'orders'), $system), 'a site has its own question');
}

function test_install_table_names_text()
{
	pg_assert_same('orders, products', pg_install_table_names_text(array('orders', 'products')));
	pg_assert_same('t1, t2, t3, t4, t5, t6, t7, t8 (+2)', pg_install_table_names_text(array('t1', 't2', 't3', 't4', 't5', 't6', 't7', 't8', 't9', 't10')));
}
