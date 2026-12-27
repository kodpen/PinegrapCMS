<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for where a field's error message goes on Bootstrap 6 panel screens:
 * pgPlaceInlineFeedback() in backend.src.js, run under Node on a small fake
 * document, moves or makes the message after an .input-group, .form-adorn,
 * .chip-input or .switch (at the end of the .form-field for a switch) and
 * never doubles it; source pins for the forms that print their own message,
 * for toasts hosted in the top dialog and for Ctrl+Q driving the bell.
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

function pg_inline_feedback_test_backend()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
}

// The placement code of backend.src.js: from the wrapper list to the
// auto-injector that calls it.
function pg_inline_feedback_test_source()
{
	$source = pg_inline_feedback_test_backend();
	$start = strpos($source, 'var PG_FEEDBACK_WRAPPERS');
	$end = strpos($source, '// Auto-injectors: aria-invalid', (int) $start);

	if ($start === false || $end === false) {
		return '';
	}

	return substr($source, $start, $end - $start);
}

// Runs the scenarios with Node and returns their JSON; null without Node,
// array('error' => output) when the script fails.
function pg_inline_feedback_test_run()
{
	static $result = false;

	if ($result !== false) {
		return $result;
	}

	if (!function_exists('exec')) {
		return $result = null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return $result = null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgfb');

	if ($file === false) {
		return $result = null;
	}

	file_put_contents($file, 'var PG_SOURCE = ' . json_encode(pg_inline_feedback_test_source()) . ";\n" . pg_inline_feedback_test_harness());
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$text = implode("\n", $out);
	$json = json_decode($text, true);

	if ($code !== 0 || !is_array($json)) {
		return $result = array('error' => $text);
	}

	return $result = $json;
}

function pg_inline_feedback_test_harness()
{
	return <<<'JS'
var ALL = [];
function El(tag, cls, attrs) {
    var self = this;
    ALL.push(this);
    this.tagName = tag.toUpperCase();
    this.className = cls || '';
    this.attributes = attrs || {};
    this.children = [];
    this.parentNode = null;
    this.dataset = {};
    this.id = this.attributes.id || '';
    this.textContent = '';
    this.classList = {
        contains: function (c) { return self.className.split(/\s+/).indexOf(c) !== -1; },
        add: function (c) { if (!this.contains(c)) { self.className = (self.className + ' ' + c).trim(); } },
        remove: function (c) { self.className = self.className.split(/\s+/).filter(function (x) { return x !== c; }).join(' '); },
        toggle: function (c, on) { if (on) { this.add(c); } else { this.remove(c); } return on; }
    };
}
El.prototype.getAttribute = function (k) { return Object.prototype.hasOwnProperty.call(this.attributes, k) ? this.attributes[k] : null; };
El.prototype.hasAttribute = function (k) { return Object.prototype.hasOwnProperty.call(this.attributes, k); };
El.prototype.setAttribute = function (k, v) { this.attributes[k] = String(v); };
El.prototype.removeAttribute = function (k) { delete this.attributes[k]; };
El.prototype.querySelector = function (sel) {
    var tags = sel.split(',').map(function (t) { return t.trim().toUpperCase(); });
    for (var i = 0; i < this.children.length; i++) {
        var c = this.children[i];
        if (tags.indexOf(c.tagName) !== -1) { return c; }
        var deep = c.querySelector(sel);
        if (deep) { return deep; }
    }
    return null;
};
El.prototype.remove = function () {
    if (this.parentNode) { var s = this.parentNode.children; s.splice(s.indexOf(this), 1); this.parentNode = null; }
};
El.prototype.appendChild = function (c) { c.remove(); c.parentNode = this; this.children.push(c); return c; };
El.prototype.insertAdjacentElement = function (where, c) {
    c.remove();
    var s = this.parentNode.children;
    s.splice(s.indexOf(this) + 1, 0, c);
    c.parentNode = this.parentNode;
    return c;
};
Object.defineProperty(El.prototype, 'nextElementSibling', { get: function () {
    if (!this.parentNode) { return null; }
    var s = this.parentNode.children;
    return s[s.indexOf(this) + 1] || null;
} });
Object.defineProperty(El.prototype, 'lastElementChild', { get: function () { return this.children[this.children.length - 1] || null; } });
El.prototype.matches = function (sel) {
    var self = this;
    return sel.split(',').some(function (one) {
        var m = one.trim().match(/^([a-z]*)\.(.+)$/);
        return !!m && (!m[1] || self.tagName === m[1].toUpperCase()) && self.classList.contains(m[2]);
    });
};
El.prototype.closest = function (sel) {
    for (var el = this; el; el = el.parentNode) { if (el.matches(sel)) { return el; } }
    return null;
};
function tree(el, kids) { kids.forEach(function (k) { el.appendChild(k); }); return el; }
// The parent's children as tag.class, the field as "FIELD", a message by its text.
function shape(el) {
    return el.children.map(function (c) {
        if (c.classList.contains('invalid-feedback')) { return 'MSG:' + c.textContent; }
        if (c.isField) { return 'FIELD'; }
        return c.className.split(' ')[0] + (c.children.length ? '[' + shape(c).join(' ') + ']' : '');
    });
}
function field(name) { var f = new El('input', 'form-control is-invalid', { name: name }); f.isField = true; return f; }
function server(text) { var m = new El('div', 'invalid-feedback d-block pg-inline-feedback'); m.textContent = text; return m; }

var document = {
    createElement: function (tag) { return new El(tag); },
    getElementById: function (id) { for (var i = 0; i < ALL.length; i++) { if (id && ALL[i].id === id) { return ALL[i]; } } return null; }
};
var window = {};
new Function('document', 'window', PG_SOURCE + '\nwindow.place = pgPlaceInlineFeedback; window.mark = pgFieldInvalid; window.aria = pgFieldAria;')(document, window);
var place = window.place, mark = window.mark, aria = window.aria, out = {};

// Server message inside an input-group: moved after the group.
var f1 = field('name'), box1 = tree(new El('div', 'col'), [tree(new El('div', 'input-group'), [new El('span', 'input-group-text'), f1, server('Required')])]);
place(f1, null);
out.group_server = shape(box1);

// Injected message for a form-adorn field, run twice: one message.
var f2 = field('price'), box2 = tree(new El('div', 'col'), [tree(new El('label', 'form-control form-adorn'), [new El('span', 'form-adorn-text'), f2])]);
place(f2, { price: 'Bad price' });
f2.dataset.pgFeedbackInjected = '';
place(f2, { price: 'Bad price' });
out.adorn_injected = shape(box2);
out.adorn_described = f2.getAttribute('aria-describedby');

// A switch inside a .form-field: at the end of the .form-field.
var f3 = field('on'), box3 = tree(new El('div', 'form-field'), [tree(new El('div', 'switch'), [f3, server('Pick one')]), new El('label', 'form-label')]);
place(f3, null);
out.switch_field = shape(box3);

// A message already after the wrapper (the output_errors() call ran first):
// the server one inside goes, nothing is added.
var f4 = field('tags'), already = server('Too many'), inner = server('Too many');
var box4 = tree(new El('div', 'col'), [tree(new El('div', 'chip-input'), [f4, inner]), already]);
place(f4, { tags: 'Too many' });
out.chips_no_double = shape(box4);

// A plain field keeps its message right after it.
var f5 = field('title'), box5 = tree(new El('div', 'col'), [f5]);
place(f5, { 'title': 'Empty' });
out.plain = shape(box5);

// A look A wrapper (span.pg-input with its end part): after the wrapper;
// a box that is itself .pg-input keeps its message right after it.
var fp = field('mail'), boxp = tree(new El('div', 'col'), [tree(new El('span', 'pg-input'), [fp, new El('a', 'pg-icon-button')])]);
place(fp, { mail: 'Bad address' });
out.look_wrapper = shape(boxp);
var fq = field('city'); fq.className = 'pg-input is-invalid';
var boxq = tree(new El('div', 'col'), [fq]);
place(fq, { city: 'Empty' });
out.look_box = shape(boxq);

// A page's own static message inside a group stays.
var f6 = field('x'), stat = new El('div', 'invalid-feedback'); stat.textContent = 'Static';
var box6 = tree(new El('div', 'col'), [tree(new El('div', 'input-group'), [f6, stat])]);
place(f6, { x: 'Other' });
out.static_kept = shape(box6);

// A script marks a field with a static message: aria-invalid, and the
// message joins the hint in aria-describedby; clearing takes both back.
var f7 = field('code'), stat7 = new El('div', 'invalid-feedback'); stat7.textContent = 'Taken';
f7.className = 'form-control'; f7.id = 'code'; f7.attributes['aria-describedby'] = 'hint';
var box7 = tree(new El('div', 'col'), [f7, stat7]);
f7.classList.add('is-invalid'); aria(f7);
out.script_on = [f7.getAttribute('aria-invalid'), f7.getAttribute('aria-describedby'), stat7.id];
f7.classList.remove('is-invalid'); aria(f7);
out.script_off = [f7.getAttribute('aria-invalid'), f7.getAttribute('aria-describedby')];

// A field in an input-group: the message after the group is the one linked.
var f8 = field('sku'), after8 = server('Empty SKU'); after8.id = 'sku-msg';
tree(new El('div', 'col'), [tree(new El('div', 'input-group'), [f8, new El('button', 'btn')]), after8]);
aria(f8);
out.group_linked = f8.getAttribute('aria-describedby');

// pgFieldInvalid() with a sentence and no message on the page makes one
// after the wrapper, and takes it away again when the mark goes.
var f9 = field('key'); f9.className = 'form-control';
var box9 = tree(new El('div', 'col'), [tree(new El('label', 'form-control form-adorn'), [f9])]);
mark(f9, true, 'Bad key');
out.made_on = shape(box9).concat([f9.getAttribute('aria-invalid'), String(f9.getAttribute('aria-describedby') === box9.children[1].id)]);
mark(f9, false);
out.made_off = shape(box9).concat([String(f9.getAttribute('aria-invalid')), String(f9.getAttribute('aria-describedby')), String(f9.classList.contains('is-invalid'))]);

// Another control's message is never borrowed.
var fa = field('a'), fb = field('b'), msgb = server('B wrong'); msgb.id = 'b-msg';
tree(new El('div', 'col'), [fa, fb, msgb]);
aria(fa);
out.not_borrowed = [fa.getAttribute('aria-invalid'), String(fa.getAttribute('aria-describedby'))];

// A switch at the end of a list row names the row's text column
// (data-pg-feedback-in): the sentence goes there, under the label and its
// meta line, never beside the switch; it is linked beside the meta line and
// goes with the mark.
function rowSwitch(prefix) {
    var sw = new El('input', 'pg-switch', { id: prefix + '_on', 'data-pg-feedback-in': prefix + '_text', 'aria-describedby': prefix + '_line' });
    sw.isField = true;
    var text = tree(new El('div', 'flex-grow-1', { id: prefix + '_text' }), [new El('label', 'pg-list-row-title'), new El('div', 'pg-text-meta', { id: prefix + '_line' })]);
    return { sw: sw, text: text, row: tree(new El('div', 'pg-card-inner-row'), [new El('span', 'pg-icon-tile'), text, sw]) };
}
var rs = rowSwitch('d_mail');
mark(rs.sw, true, 'Tick a mailbox');
var made = rs.text.lastElementChild;
out.row_switch_on = shape(rs.row).concat([rs.sw.getAttribute('aria-invalid'), String(rs.sw.getAttribute('aria-describedby') === 'd_mail_line ' + made.id)]);
mark(rs.sw, false);
out.row_switch_off = shape(rs.row).concat([String(rs.sw.getAttribute('aria-invalid')), String(rs.sw.getAttribute('aria-describedby'))]);

// A server message printed after such a switch moves into its column.
var rt = rowSwitch('n_mail');
rt.sw.className = 'pg-switch is-invalid';
rt.row.appendChild(server('Pick one'));
place(rt.sw, null);
out.row_switch_server = shape(rt.row);

// A switch before its label (Settings > Bookings): the cell holding the row and
// its help is named, so the sentence stands under both and the label stays.
var cs = new El('input', 'pg-switch', { id: 'svc_alone', 'data-pg-feedback-in': 'svc_alone_cell', 'aria-describedby': 'svc_alone_help' });
cs.isField = true;
var cell = tree(new El('div', 'col-12', { id: 'svc_alone_cell' }), [tree(new El('div', 'd-flex'), [cs, new El('label', 'pg-text-2')]), new El('div', 'form-text', { id: 'svc_alone_help' })]);
mark(cs, true, 'Add a room');
out.cell_switch_on = shape(cell).concat([String(cs.getAttribute('aria-describedby') === 'svc_alone_help ' + cell.lastElementChild.id)]);

console.log(JSON.stringify(out));
JS;
}

function test_bs6_inline_feedback_placement()
{
	pg_assert_true(pg_inline_feedback_test_source() !== '', 'placement code found in backend.src.js');

	$r = pg_inline_feedback_test_run();

	if ($r === null) {
		return;
	}

	if (isset($r['error'])) {
		pg_assert_same('', $r['error'], 'placement code under Node');
		return;
	}

	pg_assert_same(array('input-group[input-group-text FIELD]', 'MSG:Required'), $r['group_server'], 'server message moved after the input-group');
	pg_assert_same(array('form-control[form-adorn-text FIELD]', 'MSG:Bad price'), $r['adorn_injected'], 'injected after the form-adorn, once');
	pg_assert_true(is_string($r['adorn_described']) && substr($r['adorn_described'], -9) === '-feedback', 'aria-describedby names the message');
	pg_assert_same(array('switch[FIELD]', 'form-label', 'MSG:Pick one'), $r['switch_field'], 'switch: end of the .form-field');
	pg_assert_same(array('chip-input[FIELD]', 'MSG:Too many'), $r['chips_no_double'], 'no second message');
	pg_assert_same(array('FIELD', 'MSG:Empty'), $r['plain'], 'plain field: right after it');
	pg_assert_same(array('input-group[FIELD MSG:Static]'), $r['static_kept'], 'a static message of the page stays');
	pg_assert_same(array('pg-input[FIELD pg-icon-button]', 'MSG:Bad address'), $r['look_wrapper'], 'look A wrapper: after it, not inside the field');
	pg_assert_same(array('FIELD', 'MSG:Empty'), $r['look_box'], 'a .pg-input box: right after it');
}

// Marks a script sets or clears after the page is drawn keep aria-invalid and
// the message link in step with the class.
function test_bs6_inline_feedback_script_marks()
{
	$r = pg_inline_feedback_test_run();

	if ($r === null) {
		return;
	}

	if (isset($r['error'])) {
		pg_assert_same('', $r['error'], 'mark code under Node');
		return;
	}

	pg_assert_same(array('true', 'hint code-feedback', 'code-feedback'), $r['script_on'], 'marked: aria-invalid, message linked beside the hint');
	pg_assert_same(array(null, 'hint'), $r['script_off'], 'cleared: aria-invalid and the link go, the hint stays');
	pg_assert_same('sku-msg', $r['group_linked'], 'input-group: the message after the group');
	pg_assert_same(array('form-control[FIELD]', 'MSG:Bad key', 'true', 'true'), $r['made_on'], 'sentence made after the form-adorn and linked');
	pg_assert_same(array('form-control[FIELD]', 'null', 'null', 'false'), $r['made_off'], 'made message removed with the mark');
	pg_assert_same(array('true', 'null'), $r['not_borrowed'], 'a later control\'s message is not borrowed');
	pg_assert_same(array('pg-icon-tile', 'flex-grow-1[pg-list-row-title pg-text-meta MSG:Tick a mailbox]', 'FIELD', 'true', 'true'), $r['row_switch_on'], 'row-end switch: sentence in the named text column, linked');
	pg_assert_same(array('pg-icon-tile', 'flex-grow-1[pg-list-row-title pg-text-meta]', 'FIELD', 'null', 'd_mail_line'), $r['row_switch_off'], 'row-end switch: sentence and link go with the mark');
	pg_assert_same(array('pg-icon-tile', 'flex-grow-1[pg-list-row-title pg-text-meta MSG:Pick one]', 'FIELD'), $r['row_switch_server'], 'row-end switch: a server message moves into the column');

	pg_assert_same(array('d-flex[FIELD pg-text-2]', 'form-text', 'MSG:Add a room', 'true'), $r['cell_switch_on'], 'a switch before its label: the sentence under the row, linked beside the help');

	$js = pg_inline_feedback_test_backend();
	pg_assert_contains("attributeFilter: ['class']", $js, 'class observer');
	pg_assert_contains('window.pgFieldInvalid = pgFieldInvalid;', $js);
}

function test_bs6_inline_feedback_forms()
{
	$short = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/short_link_form.php');
	$at = strpos($short, "'placeholder'=>lang('Short Link Name')");
	$group_end = strpos($short, '</div>', (int) $at);
	pg_assert_true($at !== false && strpos(substr($short, $at, $group_end - $at), 'invalid-feedback') === false, 'short link name: no message inside its group');

	$quick = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/account_quick.php');
	$lookup_end = strpos($quick, "(\$lookup ? '</div>' : '')");
	$message = strpos($quick, 'data-erp-quick-error="tax_number"');
	pg_assert_true($lookup_end !== false && $message > $lookup_end, 'tax number message after the lookup group');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/erp_account_quick.js');
	pg_assert_contains("feedback.classList.add('d-block')", $js);
	pg_assert_contains("node.classList.remove('d-block')", $js);
}

// Toasts go into the top open dialog; Ctrl+Q toggles the bell's drawer and
// its events load the list.
function test_bs6_toasts_and_notifications_menu()
{
	$js = pg_inline_feedback_test_backend();
	$toast = strpos($js, 'function pgToastMake(');
	pg_assert_true($toast !== false && strpos($js, 'pgUI.hostLayer(container)', $toast) !== false, 'pgToast hosts its container in the top dialog');

	$folders = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');
	pg_assert_contains("container: document.getElementById('explorer_toasts')", $folders, 'explorer toast hosted in the top dialog by pgToast()');

	pg_assert_contains("pgUI.drawer.toggle('#notifications');", $js, 'Ctrl+Q toggles the drawer');
	pg_assert_false(strpos($js, 'notification_toggle.click();') !== false, 'Ctrl+Q no longer clicks the bell');
	pg_assert_false(strpos($js, "pgUI.menu.on('#notification_toggle'") !== false, 'no menu events left on the bell');
	pg_assert_false(strpos($js, "pgUI.menu.isOpen('#notification_toggle')") !== false, 'the open state is the drawer\'s');
	pg_assert_contains("pgUI.drawer.on('#notifications', 'show', function () {", $js, 'the drawer\'s show event');
	pg_assert_contains("\$('#notification_toggle').addClass('show');\n        get_notifications();", $js, 'the show handler loads the list');
	pg_assert_same(0, substr_count($js, 'get_notifications(true, '), 'no list request asks to mark read');
}
