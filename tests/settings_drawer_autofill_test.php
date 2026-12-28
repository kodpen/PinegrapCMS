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
 * @param bool $page the settings page's own guard as well, after a page of
 *     two boxes and a clock the script winds (settings_drawer_autofill_test_page())
 * @return array|null null where Node cannot run
 */
function settings_drawer_autofill_test_node($script, $page = false)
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

	$guard = '';

	if ($page) {
		$from = strpos($source, "(function () {\n", (int) strpos($source, " * A settings page's guard against a password manager's fill."));
		$to = strpos($source, "    $(start);\n})();\n", (int) $from);
		pg_assert_true(($from !== false) && ($to !== false), 'the settings page\'s guard is in backend.src.js');
		$guard = settings_drawer_autofill_test_page() . substr($source, (int) $from, $to - $from) . "    $(start);\n})();\n";
	}

	file_put_contents($file, $stand_in . "\n" . substr($source, $start, $end - $start) . "\n})();\n" . $guard . $script);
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

/**
 * A page of three boxes for the settings page's guard, a clock wound by hand
 * and the hands of a person and of a password manager. masked() types as an
 * input mask does: the key is trusted, the script writes the box and raises
 * an input event of its own, and no beforeinput tells of it.
 *
 * @return string
 */
function settings_drawer_autofill_test_page()
{
	return <<<'JS'

var now = 100000, timers = [], heard = {}, toasts = [], sent = null;
Date.now = function () { return now; };
var window = {
	setTimeout: function (run, wait) { timers.push({ at: now + wait, run: run }); return timers[timers.length - 1]; },
	clearTimeout: function (timer) { timers = timers.filter(function (t) { return t !== timer; }); },
	setInterval: function (run, every) { timers.push({ at: now + every, run: run, every: every }); },
	pgToast: function (toast) { toasts.push(toast.message); }
};
var goal = el('INPUT', 'text', { name: 'goal', value: '0', offsetParent: {} });
var days = el('INPUT', 'text', { name: 'days', value: '30', offsetParent: {} });
var user = el('INPUT', 'text', { name: 'user', value: '', offsetParent: {} });
var form = {
	elements: [goal, days, user],
	addEventListener: function (type, run) { sent = run; },
	getAttribute: function (name) { return (name === 'data-pgfilled') ? 'Put back.' : ''; }
};
form.elements.forEach(function (control) { control.form = form; });
var document = {
	activeElement: null,
	getElementById: function () { return form; },
	addEventListener: function (type, run) { (heard[type] = heard[type] || []).push(run); }
};
function $(run) { run(); }
function raise(type, target, trusted) {
	(heard[type] || []).forEach(function (run) { run({ type: type, target: target, isTrusted: trusted }); });
}
function pass(ms) {
	var end = now + ms;
	for (;;) {
		var due = timers.filter(function (t) { return t.at <= end; }).sort(function (a, b) { return a.at - b.at; })[0];
		if (!due) { break; }
		now = Math.max(now, due.at);
		if (due.every) { due.at += due.every; } else { timers.splice(timers.indexOf(due), 1); }
		due.run();
	}
	now = end;
}
// leaving(): what a mask does to its box as it is left; arriving(): what a
// manager does when it hears of the focus, before anybody else does.
function focus(control, leaving, arriving) {
	if (document.activeElement) {
		if (leaving) { leaving(); }
		raise('focusout', document.activeElement, true);
	}
	document.activeElement = control;
	if (arriving) { arriving(); }
	raise('focusin', control, true);
}
function press(control, leaving, arriving) { raise('pointerdown', control, true); focus(control, leaving, arriving); }
function tab(control, arriving) { raise('keydown', document.activeElement, true); focus(control, null, arriving); }
function write(control, value) { control.value = value; raise('input', control, false); }
function masked(control, text) {
	for (var i = 1; i <= text.length; i++) { raise('keydown', control, true); write(control, text.slice(0, i)); pass(30); }
}
function seen() { var is = [goal.value, days.value, user.value, toasts.length]; toasts = []; return is; }

JS;
}

function test_settings_drawer_autofill_a_number_typed_fast_is_kept()
{
	$result = settings_drawer_autofill_test_node(<<<'JS'
var out = {};
pass(1000);

// A number typed into a masked box and left with Tab at once.
press(goal); masked(goal, '2500'); tab(days); pass(1500);
out.tab = seen();
// Left with a press on another box.
press(goal); masked(goal, '4800'); press(days); pass(1500);
out.press = seen();
// The mask tidies the box as the press takes the focus from it.
press(goal); masked(goal, '12.'); press(days, function () { goal.value = '12'; }); pass(1500);
out.tidied = seen();

// A manager fills the box that takes the focus and its neighbour, and the
// person tabs or types on before anything looked.
press(goal); masked(goal, '100'); tab(days, function () { days.value = '77'; user.value = 'admin'; }); pass(20); tab(user); pass(1500);
out.fill_tab = seen();
press(goal); tab(days, function () { days.value = '77'; }); pass(20); masked(days, '5'); tab(user); pass(1500);
out.fill_key = seen();
// It writes the box that was just left.
press(goal); masked(goal, '200'); tab(days, function () { goal.value = '99'; }); pass(1500);
out.fill_back = seen();
// It writes with nobody's hand on the page.
raise('focusout', user, true); pass(3000); user.value = 'admin'; pass(1500);
out.fill_idle = seen();

// Enter sends the form from a box a fill was put back in before: what the
// person has typed since goes with it, a fill of another box does not.
press(user); pass(200); press(goal); masked(goal, '300'); raise('keydown', goal, true); user.value = 'admin'; sent();
out.sent = seen();
console.log(JSON.stringify(out));
JS
	, true);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('2500', '30', '', 0), $result['tab'], 'a number left with Tab at once is whole, and nothing is said');
	pg_assert_same(array('4800', '30', '', 0), $result['press'], 'and one left with a press');
	pg_assert_same(array('12', '30', '', 0), $result['tidied'], 'a box its mask tidies on the way out keeps what the mask left');
	pg_assert_same(array('100', '30', '', 1), array_merge(array_slice($result['fill_tab'], 0, 3), array(min(1, $result['fill_tab'][3]))), 'a fill is put back though the person tabs on at once');
	pg_assert_same(array('100', '5', '', 1), $result['fill_key'], 'a fill is put back though the person types on at once');
	pg_assert_same(array('200', '5', '', 1), $result['fill_back'], 'a fill of the box just left is put back');
	pg_assert_same(array('200', '5', '', 1), $result['fill_idle'], 'a fill nobody led is put back');
	pg_assert_same(array('300', '5', ''), array_slice($result['sent'], 0, 3), 'Enter sends what is typed, not what was filled');
}

// A slider writes its number into an <output>, one of form.elements: the
// bubble is nobody's field, on the page and in the dialog alike.
function test_settings_drawer_autofill_a_sliders_bubble_is_not_held()
{
	$js = settings_drawer_autofill_test_source('assets/js/backend.src.js');
	$dialog = (int) strpos($js, 'var pgSettingsModal = (function () {');
	$from = strpos($js, "    function keep(control) {\n", $dialog);
	$to = strpos($js, "\n    }\n", (int) $from);
	pg_assert_true(($from !== false) && ($to !== false), 'the dialog\'s keep() is in backend.src.js');
	$keep = substr($js, (int) $from, (int) $to - (int) $from) . "\n    }\n";

	$result = settings_drawer_autofill_test_node(<<<'JS'
var out = {};
var quality = el('INPUT', 'range', { name: 'quality', value: '82', offsetParent: {} });
var bubble = el('OUTPUT', 'output', { value: '%82', offsetParent: {} });
[quality, bubble].forEach(function (control) { control.form = form; form.elements.push(control); });
pass(1000);

// Held for two seconds, then moved on: the slider is the hand's own, and its
// bubble follows it.
press(quality); pass(2000); quality.value = '50'; bubble.value = '%50'; raise('input', quality, true); pass(1500);
out.moved = [quality.value, bubble.value, toasts.length];
// A script fills the slider and names it, with nobody's hand on the page.
raise('focusout', quality, true); pass(3000);
quality.value = '65'; bubble.value = '%65'; window.pgSettingsAdopt([quality]); pass(1500);
out.filled = [quality.value, bubble.value, toasts.length];
// A field a manager fills is still put back.
user.value = 'admin'; pass(1500);
out.fill = [user.value, toasts.length];

out.dialog = (function () {
	var held = [], heldSet = new Set();
	function valueOf(control) { return String(control.value); }
	function latch() {}
JS
		. "\n" . $keep . <<<'JS'
	[quality, bubble, goal].forEach(keep);
	return held.map(function (entry) { return entry[0].name; });
})();
console.log(JSON.stringify(out));
JS
	, true);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('50', '%50', 0), $result['moved'], 'a slider held and moved on');
	pg_assert_same(array('65', '%65', 0), $result['filled'], 'a slider a script fills');
	pg_assert_same(array('', 1), $result['fill'], 'a fill is still put back');
	pg_assert_same(array('quality', 'goal'), $result['dialog'], 'the dialog holds the slider, not its bubble');
}

function test_settings_drawer_autofill_the_dialog_settles_a_box_as_it_is_left()
{
	$js = settings_drawer_autofill_test_source('assets/js/backend.src.js');
	$dialog = substr($js, (int) strpos($js, 'var pgSettingsModal = (function () {'), 60000);

	pg_assert_same(2, substr_count($dialog, 'land(controlOf(event.target), '), 'a press and a key judge the changes before they claim a box');
	pg_assert_same(1, preg_match("/addEventListener\('focusout', function \(event\) \{\s+var control = controlOf\(event\.target\);\s+if \(control && \(\(control === gestureControl\) \|\| \(control === gestureLeft\)\)\) \{\s+patrol\(control\);/", $dialog), 'and the box is judged as it is left');
}

function test_settings_drawer_autofill_dialog_and_page_share_the_rule()
{
	$js = settings_drawer_autofill_test_source('assets/js/backend.src.js');

	$dialog = strpos($js, 'var pgSettingsModal = (function () {');
	$sweep = strpos($js, '    function sweep(on) {', (int) $dialog);
	$body = substr($js, (int) $sweep, 3000);
	pg_assert_contains('pgSettingsFill.owns(control, hand)', $body, 'the dialog asks the shared rule');
	pg_assert_false(strpos($body, 'var mine = (Date.now() - gesture) < 1200;') !== false, 'no change is adopted for the clock alone');
	pg_assert_contains("document.addEventListener('beforeinput', function (event) {", substr($js, (int) $dialog, 60000), 'the dialog hears a person\'s own input');

	$page = strpos($js, " * A settings page's guard against a password manager's fill.");
	pg_assert_true($page !== false, 'the settings page has the guard');
	$guard = substr($js, (int) $page, 12000);
	pg_assert_contains("form = document.getElementById('pg_settings_page_form');", $guard, 'on the page form');
	pg_assert_contains('Array.prototype.slice.call(form.elements)', $guard, 'every control of the form, a drawer\'s form= fields too');
	pg_assert_contains('controls().forEach(pgSettingsFill.latch);', $guard, 'held shut');
	pg_assert_contains('pgSettingsFill.owns(control, hand)', $guard, 'and put back by the same rule');
	pg_assert_contains("window.pgSettingsAdopt = function (list) {", $guard, 'a card\'s script adopts on the page too');
}

function test_settings_drawer_autofill_a_tab_on_a_button_writes_nothing()
{
	$result = settings_drawer_autofill_test_node(<<<'JS'
var out = {};
// A widget the selector of passes() finds, or a box it does not.
function widget(found, attrs) {
	var o = { getAttribute: function (k) { return (attrs && (k in attrs)) ? attrs[k] : null; } };
	o.closest = function () { return found ? o : null; };
	return o;
}
function key(name, target, more) { return Object.assign({ type: 'keydown', key: name, target: target }, more || {}); }
var button = widget(true), text = widget(false);
out.passes = [key('Tab', button), key('Tab', button, { shiftKey: true }), key('Shift', button)].map(pgSettingsFill.passes);
out.counts = [
	key('Tab', text), key('Enter', button), key(' ', button), key('Control', button), key('Shift', button, { ctrlKey: true }),
	key('Tab', button, { altKey: true }), key('l', button, { ctrlKey: true, shiftKey: true }), { type: 'pointerdown', target: button },
	key('Tab', widget(true, { role: 'combobox' })), key('Tab', widget(true, { 'aria-expanded': 'true' }))
].map(pgSettingsFill.passes);

// The page: a Tab from a button into a box a manager fills, neighbours and all.
var generate = Object.assign(el('BUTTON', 'button'), { form: form });
function keyed(name, target) { (heard.keydown || []).forEach(function (run) { run(key(name, target, { isTrusted: true })); }); }
pass(3000);
document.activeElement = generate;
keyed('Tab', generate); focus(user, null, function () { user.value = 'admin'; days.value = '77'; }); pass(1500);
out.tab = seen();
// "Generate" pressed, and a Tab before it wrote: what it writes is kept.
document.activeElement = generate;
keyed('Enter', generate); pass(100); keyed('Tab', generate); focus(goal); pass(200); days.value = '45'; pass(1500);
out.generate = seen();
// A manager's own shortcut on the button goes on filling.
document.activeElement = generate;
keyed('l', generate); pass(60); user.value = 'me'; pass(1500);
out.shortcut = seen();
console.log(JSON.stringify(out));
JS
	, true);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(true, true, true), $result['passes'], 'Tab and Shift+Tab on a button only carry the focus on');
	pg_assert_same(array_fill(0, 10, false), $result['counts'], 'every other key or press counts');
	pg_assert_same('30', $result['tab'][1], 'the neighbour a manager filled is put back');
	pg_assert_same('45', $result['generate'][1], 'a Tab after "Generate" does not end what it writes');
	pg_assert_same('me', $result['shortcut'][2], 'a shortcut\'s fill is kept');
}

function test_settings_drawer_autofill_the_dialog_masks_its_boxes_before_it_holds_them()
{
	$js = settings_drawer_autofill_test_source('assets/js/backend.src.js');
	$at = strpos($js, '        maskBoxes($pane);');

	pg_assert_true($at !== false, 'the pane\'s number and e-mail boxes get their masks');
	pg_assert_contains("maskBoxes($('#pg_settings_modal_drawers'));", $js, 'a drawer\'s too');
	$held = strpos($js, 'baseline = snapshot();', (int) $at);
	pg_assert_true(($held !== false) && ($held - (int) $at < 6000), 'before the values are held');

	$binding = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/lib/Inputmask-5.x/bindings/inputmask.binding.js');
	pg_assert_contains('[data-inputmask-alias]', $binding);
}
