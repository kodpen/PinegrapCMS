<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A password manager wrote the saved user name ("admin") into Hostname and
 * Username of the system e-mail drawer and it was saved (#13020). Every
 * control a settings screen draws -- the cards and what they hand over in
 * $pg_settings_modals (a drawer, a sheet) -- is stamped, in the dialog and on
 * the page alike (pg_settings_stamp_autocomplete(), drawer.php), and the
 * Settings dialog and the settings page share one rule for whose a change is
 * (pgSettingsFill in assets/js/backend.src.js), run here in Node.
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

if (!defined('PG_SETTINGS_ENTRY')) {
	define('PG_SETTINGS_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/settings/drawer.php');

function settings_drawer_autofill_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

// A drawer like "How should system e-mail leave?": a host, a port, a user
// name, a password, a select, a textarea, a hidden field, and a script that
// writes a control into a double-quoted string.
function settings_drawer_autofill_test_drawer($in_dialog)
{
	$body = '<input type="hidden" name="was" value="server">'
		. '<input type="text" name="system_smtp_hostname" id="system_smtp_hostname" value="">'
		. '<input type="number" name="system_smtp_port" value="587">'
		. '<input type="text" name="system_smtp_username" value="">'
		. '<input type="password" name="system_smtp_password" value="" autocomplete="new-password">'
		. '<select name="system_smtp_security"><option>tls</option></select>'
		. '<textarea name="note"></textarea>'
		. '<script>var row = "<input type=\"text\" name=\"x\">";</script>';

	return pg_settings_drawer('pgset-mail-way', 'How should system e-mail leave?', $body, $in_dialog, '<button type="submit">Save</button>');
}

function test_settings_drawer_autofill_every_control_in_a_drawer_is_stamped()
{
	if (!function_exists('pg_settings_stamp_autocomplete')) {
		pg_assert_true(false, 'pg_settings_stamp_autocomplete() is loaded with the drawers (drawer.php)');
		return;
	}

	foreach (array('dialog' => true, 'page' => false) as $where => $in_dialog) {

		$html = pg_settings_stamp_autocomplete(settings_drawer_autofill_test_drawer($in_dialog));
		$markup = preg_replace('#<script\b.*?</script>#is', '', $html);

		pg_assert_same(7, preg_match_all('/<(input|select|textarea)\b[^>]*>/i', $markup, $controls), $where . ': the drawer\'s controls');

		foreach ($controls[0] as $control) {
			pg_assert_same(1, preg_match('/\sautocomplete="[^"]+"/', $control), $where . ': an autocomplete token on ' . $control);

			foreach (array('data-lpignore="true"', 'data-1p-ignore', 'data-bwignore', 'data-form-type="other"') as $opt_out) {
				pg_assert_same(1, substr_count($control, $opt_out), $where . ': ' . $opt_out . ' once on ' . $control);
			}
		}

		pg_assert_contains('name="system_smtp_hostname"', $markup);
		pg_assert_same(1, preg_match('/<input[^>]*autocomplete="pg-no-autofill"[^>]*name="system_smtp_username"/', $markup), $where . ': the user name gets the token');
		pg_assert_same(1, preg_match('/<input[^>]*autocomplete="new-password"[^>]*name="system_smtp_password"|<input[^>]*name="system_smtp_password"[^>]*autocomplete="new-password"/', $markup), $where . ': a control naming a real token keeps it');
		pg_assert_same(0, preg_match('/autocomplete="[^"]*"[^>]*autocomplete=/', $markup), $where . ': no second autocomplete');
		pg_assert_contains('<script>var row = "<input type=\"text\" name=\"x\">";</script>', $html, $where . ': a script\'s string is left alone');

		// Stamping twice changes nothing.
		pg_assert_same($html, pg_settings_stamp_autocomplete($html), $where . ': a stamped drawer is stamped once');
	}
}

function test_settings_drawer_autofill_dialog_and_page_stamp_what_cards_hand_over()
{
	$fragment = settings_drawer_autofill_test_source('includes/settings/fragment.php');
	pg_assert_contains("'modals'   => pg_settings_stamp_autocomplete(implode('', \$pg_settings_modals)),", $fragment, 'the dialog stamps the drawers');

	$screen = settings_drawer_autofill_test_source('includes/settings/screen.php');
	pg_assert_contains('$pg_settings_body = pg_settings_stamp_autocomplete($pg_settings_body);', $screen, 'the page stamps the cards');
	pg_assert_contains("\$pg_settings_modals_html = pg_settings_stamp_autocomplete(implode('', \$pg_settings_modals));", $screen, 'the page stamps the drawers');
	pg_assert_contains("' . \$pg_settings_modals_html . '", $screen, 'and prints them stamped');
	pg_assert_false(strpos($screen, "implode('', \$pg_settings_modals) . '") !== false, 'no drawer goes out unstamped');

	// A refused save never sends a drawer's password back into the page.
	pg_assert_contains('pg_settings_typed_restorable($pg_settings_typed, $pg_settings_body . $pg_settings_modals_html)', $screen, 'a drawer\'s password is not restored');

	// The notice names the fields: the sentence on the dialog and on the page form.
	pg_assert_contains("data-pgfilledlist=\"' . h(lang('Put back: {var:1}.')) . '\"", $screen, 'the page form carries the list sentence');
	pg_assert_contains("data-pgfilled=\"' . h(lang('A password manager filled in a field nobody was editing, so it has been put back.')) . '\"", $screen, 'and the notice');
	pg_assert_contains("data-pgfilledlist=\"' . h(lang('Put back: {var:1}.')) . '\"", settings_drawer_autofill_test_source('includes/settings/modal.php'), 'the dialog carries the list sentence');
}

/**
 * Runs pgSettingsFill of backend.src.js in Node with the script, which
 * prints JSON.
 *
 * @param string $script
 * @return array|null null where Node cannot run
 */
function settings_drawer_autofill_test_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = settings_drawer_autofill_test_source('assets/js/backend.src.js');
	$start = strpos($source, 'var pgSettingsFill = (function () {');
	$end = ($start === false) ? false : strpos($source, "\n})();\n", $start);

	pg_assert_true(($start !== false) && ($end !== false), 'pgSettingsFill is in backend.src.js');

	if (($start === false) || ($end === false)) {
		return null;
	}

	$stand_in = <<<'JS'
function el(tag, type, extra) {
	var o = { tagName: tag, type: type || '', readOnly: false, disabled: false, attrs: {}, name: '', labels: [] };
	o.setAttribute = function (k, v) { this.attrs[k] = v; };
	o.removeAttribute = function (k) { delete this.attrs[k]; };
	o.getAttribute = function (k) { return (k in this.attrs) ? this.attrs[k] : null; };
	o.closest = function (sel) { return (sel === '[data-pgro]') ? (('data-pgro' in this.attrs) ? this : null) : this; };
	// :disabled also holds inside a disabled fieldset, where the property is false.
	o.matches = function (sel) { return (sel === ':disabled') && (this.disabled || !!this.inDisabledFieldset); };
	for (var k in (extra || {})) { o[k] = extra[k]; }
	return o;
}
JS;

	$file = @tempnam(sys_get_temp_dir(), 'pgfill');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $stand_in . "\n" . substr($source, $start, $end - $start) . "\n})();\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_settings_drawer_autofill_whose_a_change_is()
{
	$result = settings_drawer_autofill_test_node(<<<'JS'
var F = pgSettingsFill;
var host = el('INPUT', 'text'), port = el('INPUT', 'number'), user = el('INPUT', 'text');
var pass = el('INPUT', 'password'), security = el('SELECT', 'select-one'), box = el('INPUT', 'checkbox');
var generate = null;  // a <button>: controlOf() finds no control
function hand(age, landed, typed) { return { age: age, landed: landed, writer: F.writes(landed), typed: !!typed }; }
var out = {};

// (a) no gesture at all.
out.a = [F.owns(host, { age: Infinity, landed: null, writer: false, typed: false }), F.owns(user, { age: Infinity, landed: null, writer: false, typed: false })];
// (b) 200 ms after a press on Port.
out.b = [F.owns(host, hand(200, port)), F.owns(user, hand(200, port)), F.owns(port, hand(200, port))];
// (c) a press on Username, the manager fills on its focus.
out.c_press = [F.owns(host, hand(30, user)), F.owns(user, hand(30, user))];
// (c) a Tab from Port into Username: the key landed on Port, the focus left it.
out.c_tab = [F.owns(host, { age: 30, landed: null, writer: F.writes(port), typed: false }), F.owns(user, { age: 30, landed: null, writer: F.writes(port), typed: false })];
// Typing: a trusted beforeinput reached the field, however old the gesture.
out.typed = F.owns(user, { age: 5000, landed: null, writer: false, typed: true });
// "Generate": a press on a button writes another field, within the window only.
out.generate = [F.owns(pass, hand(300, generate)), F.owns(pass, hand(1500, generate))];
// A select browsed for seconds is still the operator's.
out.select = F.owns(security, hand(9000, security));
// A ways card (a radio) or a box to tick writes other fields.
out.writers = [F.writes(box), F.writes(security), F.writes(null), F.writes(port), F.writes(el('TEXTAREA', 'textarea')), F.writes(pass)];
// The latch: text fields only, never one the screen shut itself.
var shut = el('INPUT', 'text', { readOnly: true });
F.latch(host); F.latch(box); F.latch(security); F.latch(shut);
out.latched = [host.readOnly, 'data-pgro' in host.attrs, box.readOnly, security.readOnly, 'data-pgro' in shut.attrs];
var locked = el('INPUT', 'text', { inDisabledFieldset: true });
F.latch(locked);
out.locked = [locked.readOnly, 'data-pgro' in locked.attrs];
F.unlatch(host);
out.unlatched = [host.readOnly, 'data-pgro' in host.attrs];
// The notice names the fields by their labels.
host.labels = [{ textContent: '  Hostname\n' }];
user.labels = [{ textContent: 'Username *' }];
out.names = [F.label(host), F.label(user)];
out.named = [F.named('Put back: {var:1}.', ['Hostname', 'Username']), F.named('Put back: {var:1}.', [])];
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(false, false), $result['a'], '(a) no gesture: both put back');
	pg_assert_same(array(false, false, true), $result['b'], '(b) a press on Port: Hostname and Username put back, Port kept');
	pg_assert_same(array(false, true), $result['c_press'], '(c) a press on Username: Hostname put back');
	pg_assert_same(array(false, false), $result['c_tab'], '(c) a Tab into Username: nothing written on the focus is kept');
	pg_assert_true($result['typed'], 'a person\'s own input is kept');
	pg_assert_same(array(true, false), $result['generate'], '"Generate" writes for 1200 ms');
	pg_assert_true($result['select'], 'a browsed select is kept');
	pg_assert_same(array(true, true, true, false, false, false), $result['writers'], 'what writes other fields');
	pg_assert_same(array(true, true, false, false, false), $result['latched'], 'only text fields are shut, and not one the screen shut');
	pg_assert_same(array(false, false), $result['locked'], 'a field of a disabled fieldset is left as it is');
	pg_assert_same(array(false, false), $result['unlatched'], 'a person opens it');
	pg_assert_same(array('Hostname', 'Username'), $result['names'], 'the fields by their labels');
	pg_assert_same(array('Put back: Hostname, Username.', ''), $result['named']);
}

function test_settings_drawer_autofill_dialog_and_page_share_the_rule()
{
	$js = settings_drawer_autofill_test_source('assets/js/backend.src.js');

	$dialog = strpos($js, 'var pgSettingsModal = (function () {');
	$sweep = strpos($js, '    function sweep() {', (int) $dialog);
	$body = substr($js, (int) $sweep, 3000);
	pg_assert_contains('pgSettingsFill.owns(control, hand)', $body, 'the dialog asks the shared rule');
	pg_assert_false(strpos($body, 'var mine = (Date.now() - gesture) < 1200;') !== false, 'no change is adopted for the clock alone');
	pg_assert_contains("document.addEventListener('beforeinput', function (event) {", substr($js, (int) $dialog, 60000), 'the dialog hears a person\'s own input');

	$page = strpos($js, " * A settings page's guard against a password manager's fill.");
	pg_assert_true($page !== false, 'the settings page has the guard');
	$guard = substr($js, (int) $page, 9000);
	pg_assert_contains("form = document.getElementById('pg_settings_page_form');", $guard, 'on the page form');
	pg_assert_contains('Array.prototype.slice.call(form.elements)', $guard, 'every control of the form, a drawer\'s form= fields too');
	pg_assert_contains('controls().forEach(pgSettingsFill.latch);', $guard, 'held shut');
	pg_assert_contains('pgSettingsFill.owns(control, hand)', $guard, 'and put back by the same rule');
	pg_assert_contains("window.pgSettingsAdopt = function (list) {", $guard, 'a card\'s script adopts on the page too');
}
