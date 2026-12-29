<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Another language chosen in the installer (includes/fn/install_language.php):
 * what the session keeps of the form, never a password, the step that opens
 * again, the line that asks for a password again, the script's request
 * (assets/js/pg_install.js), and the warnings of the versions' database
 * steps, which every line of changelog.txt that warns must have.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/install_language.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/software_languages.php';

function test_install_language_keeps_the_form_without_passwords()
{
	$kept = pg_install_language_fields(array(
		'token' => 't', 'install_action' => 'language', 'install_step' => '3', 'typed_passwords' => 'db_password', 'local' => 'en',
		'submit' => 'install', 'reinstall_software' => '1', 'design_template_starters' => '{}',
		'db_host' => 'localhost', 'db_password' => 'a', 'admin_password' => 'b', 'admin_confirm_Password' => 'c',
		'site_name' => 'Çiçek', 'odd' => array('x'), 'default_software_language' => 'en',
	), 'tr');

	pg_assert_same(array('db_host' => 'localhost', 'site_name' => 'Çiçek', 'default_software_language' => 'tr'), $kept);
}

function test_install_language_opens_the_step_that_asks_a_password_again()
{
	pg_assert_same(array('step' => 5, 'again' => array()), pg_install_language_step('5', ''));
	pg_assert_same(array('step' => 2, 'again' => array('db_password', 'admin_password')), pg_install_language_step('5', 'admin_password,db_password'));
	pg_assert_same(array('step' => 3, 'again' => array('admin_password')), pg_install_language_step('4', 'admin_password'));
	pg_assert_same(array('step' => 1, 'again' => array('db_password')), pg_install_language_step('1', 'db_password'), 'an earlier step stays');
	pg_assert_same(array('step' => 1, 'again' => array()), pg_install_language_step(array('5'), array('db_password')));
	pg_assert_same(array('step' => 5, 'again' => array()), pg_install_language_step('99', 'other'));
}

function test_install_language_every_warning_of_the_changelog_is_translated()
{
	$version = '';
	$warned = array();

	foreach (file(PG_FUNCTIONS_DIR . '/changelog.txt', FILE_IGNORE_NEW_LINES) as $line) {
		if (preg_match('/^\s*(\d{4}\.\d{1,2}(?:\.\d+)?)\b/', $line, $match)) {
			$version = $match[1];
		}

		if (($version !== '') && preg_match('/^\[SCHEME\]/', $line)
			&& preg_match('/can take|takes? (a while|long|several)|slow|before (you )?(upgrad|updat)|copy your|back up|make sure/i', $line)) {
			$warned[] = $version;
		}
	}

	sort($warned);
	$known = array_keys(pg_install_schema_warnings());
	sort($known);

	pg_assert_same($known, $warned, 'a [SCHEME] line that warns needs its sentence in pg_install_schema_warnings()');

	foreach (array('tr', 'de', 'es', 'fr') as $language) {
		foreach (pg_install_schema_warnings() as $number => $sentence) {
			$said = lang(array('string' => $sentence, 'language' => $language));
			pg_assert_true(($said !== $sentence) && ($said !== ''), $language . ' ' . $number);
		}
	}
}

function test_install_language_a_version_without_a_warning_says_the_plain_line()
{
	pg_assert_same('the database is updated', pg_install_schema_note('2026.11.0'));
	pg_assert_contains('copy your notes', pg_install_schema_note('2026.4.2'));
}

// The upgrade that removes the old dashboard's note shows it first: the
// panel is closed while the upgrade waits.
function test_install_language_the_old_dashboard_note_is_shown()
{
	$stored = base64_encode(quoted_printable_encode('<h1>Pano</h1><p>Şifre: a &amp; b=c<br>satır 2</p><p><br></p><p><br></p><ul><li>bir</li><li>iki</li></ul>'));

	pg_assert_same("Pano\nŞifre: a & b=c\nsatır 2\n\n- bir\n- iki", pg_install_dashboard_note($stored));
	pg_assert_same('', pg_install_dashboard_note(null));
	pg_assert_same('', pg_install_dashboard_note(base64_encode('<p><br></p>')), 'an emptied note');

	$legacy = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/legacy.php');
	pg_assert_same(1, preg_match("/notes_widget_data = '([A-Za-z0-9+\/=]+)'/", $legacy, $sample));
	pg_assert_same('', pg_install_dashboard_note($sample[1]), 'the sample of a new site');

	require_once PG_FUNCTIONS_DIR . '/includes/install/states.php';
	$args = array('state' => 'ready', 'from' => '2026.3.1', 'to' => '2026.11.0', 'software' => '2026.11.0', 'count' => 1, 'versions' => '', 'checks' => '', 'changes' => '', 'touches' => true, 'rollback' => '', 'radios' => '', 'install_radio' => '');
	pg_assert_contains('readonly', pg_install_ui_upgrade($args + array('note' => '</textarea><b>'), false));
	pg_assert_contains('&lt;/textarea&gt;&lt;b&gt;</textarea>', pg_install_ui_upgrade($args + array('note' => '</textarea><b>'), false));
	pg_assert_false(strpos(pg_install_ui_upgrade($args + array('note' => ''), false), 'pg_upgrade_note'), 'no box without a note');
	pg_assert_contains("'note' => \$upgrade_dashboard_note", (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php'));
}

function test_install_language_requests_carry_the_language()
{
	$page = file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_same(2, substr_count($page, 'window.location.pathname'), 'the address in the page\'s language, and the design preview with its own');
	pg_assert_contains('pg_install_address = window.location.pathname + "?local=', $page);
}

function test_install_language_script_posts_the_choice()
{
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		pg_skip('node is not installed');
	}

	$file = tempnam(sys_get_temp_dir(), 'pgl') . '.js';
	file_put_contents($file, '
var on = {}, made = [], sent = null;
function el(o) { return Object.assign({ appendChild: function (c) { (this.kids = this.kids || []).push(c); }, setAttribute: function () {}, removeAttribute: function () {}, dispatchEvent: function () {}, submit: function () { sent = this; } }, o); }
var field = el({ value: "en" });
var form = el({ getAttribute: function () { return "en"; }, elements: [
	{ name: "db_host", type: "text", value: "h" }, { name: "db_password", type: "text", value: "secret1" }, { name: "admin_password", type: "password", value: "" },
	{ name: "install_country", type: "select-one", value: "US" }, { name: "zip", type: "file", value: "x" },
	{ name: "install_type", type: "radio", value: "install", checked: true }, { name: "install_type", type: "radio", value: "upgrade", checked: false } ] });
global.window = global; global.location = { pathname: "/pinegrap/install/", search: "" }; global.pg_install_step = 4;
global.Event = function () {};
global.document = { readyState: "complete", body: el({}), createElement: function () { return el({}); },
	getElementById: function (id) { return { default_software_language: field, install_form: form }[id] || null; },
	querySelector: function () { return { closest: function () { return null; } }; }, querySelectorAll: function () { return []; },
	addEventListener: function (n, f) { (on[n] = on[n] || []).push(f); } };
require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_install.js') . ');
function pick(code) { on.click[0]({ target: { closest: function (s) { return s === "[data-pg-install-language]" ? { getAttribute: function () { return code; } } : null; } } }); }
pick("en");
setTimeout(function () {
	var stayed = sent === null;
	global.pg_install_started = true; pick("tr");
	setTimeout(function () {
		var running = sent === null;
		global.pg_install_started = false; pick("de");
		setTimeout(function () {
			var got = {}; sent.kids.forEach(function (k) { got[k.name] = k.value; });
			console.log(JSON.stringify([stayed, running, sent.method, sent.action, got]));
		}, 5);
	}, 5);
}, 5);
');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	pg_assert_same(array(true, true, 'post', '/pinegrap/install/', array(
		'db_host' => 'h', 'install_type' => 'install', 'install_action' => 'language', 'install_step' => '4', 'typed_passwords' => 'db_password',
	)), json_decode(implode("\n", $out), true), implode("\n", $out));
}
