<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The script of a kept page's forms (assets/js/pg_form_values.js, run by Node
 * with a window and a clock of its own): when it asks for the values, how it
 * holds a press until they came, and when they are old.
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

// Runs $scenario, which fills r, beside the script; null without Node.
function page_cache_forms_script_run($scenario, $before = '')
{
	$out = array();
	$code = 1;

	if (!function_exists('exec')) {
		return null;
	}

	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgformvalues');
	file_put_contents($file, "
		var clock = 1000000, timers = [], calls = [], says = [], sent = [], r = {};
		Date.now = function () { return clock; };
		function setTimeout(f, ms) { timers.push({ f: f, at: clock + (ms || 0) }); return timers.length; }
		function clearTimeout(n) { if (timers[n - 1]) { timers[n - 1].f = null; } }
		function pass(ms) {
			var end = clock + ms;
			for (;;) {
				var next = null;
				timers.forEach(function (t) { if (t.f && t.at <= end && (!next || t.at < next.at)) { next = t; } });
				if (!next) { break; }
				clock = Math.max(clock, next.at); var f = next.f; next.f = null; f();
			}
			clock = end;
		}
		function CustomEvent(type, options) { this.type = type; this.detail = options.detail; }
		function HTMLFormElement() {}
		HTMLFormElement.prototype.submit = function () { sent.push([this.id, 'bare', this.token.value]); };
		HTMLFormElement.prototype.checkValidity = function () { return this.valid !== false; };
		var winOn = {}, docOn = {}, navigation = 'navigate';
		var history = { state: null, replaceState: function (s) { this.state = s; } };
		var performance = { getEntriesByType: function () { return [{ type: navigation }]; } };
		var window = {
			addEventListener: function (t, f) { winOn[t] = f; },
			dispatchEvent: function (e) { says.push(e.detail.on); },
			fetch: function (url, options) {
				var call = { url: url, options: options };
				calls.push(call);
				return { then: function (read) { return { then: function (ok, no) {
					call.answer = function (status, body) { var got = read({ ok: status === 200, json: function () { return body; } }); ok(got); };
					call.fail = no;
				} }; } };
			}
		};
		function question(f) {
			f.block = { style: {}, getBoundingClientRect: function () { return { height: 47 }; } };
			f.label = { textContent: 'place', style: {}, getBoundingClientRect: function () { return { bottom: 48, height: 48 }; }, closest: function () { return f.block; } };
			f.line = { textContent: '', getAttribute: function () { return 'changed'; } };
			f.box = { value: '', required: false, hasAttribute: function (k) { return k === 'data-pg-required'; }, getBoundingClientRect: function () { return { top: 48 }; }, log: [], blur: function () { this.log.push('blur'); }, focus: function () { this.log.push(f.label.textContent); } };
			f.key = { value: '' }; f.fake = { value: '' };
		}
		function form(id, kind, action, kept) {
			var f = new HTMLFormElement();
			f.id = id; f.nodeName = 'FORM'; f.token = { value: '' };
			f.getAttribute = function (k) { return { 'data-pg-values': kind, action: action }[k] || null; };
			if (String(kind).indexOf('form:') === 0) { f.issued = { value: '' }; f.drawing = { value: '' }; if (kept === 'question') { question(f); } }
			f.querySelector = function (s) {
				var name = (s.match(/name=.(\w+)/) || [])[1];
				if (!s.match(/^input/)) { return s === '[data-pg-captcha]' ? f.label : (s === '[data-pg-captcha-changed]' ? f.line : null); }
				return { token: f.token, captcha_submitted_answer: f.box, captcha_validation: f.key, captcha_correct_answer: f.fake, pg_kept: kept === false ? null : {}, pg_form_issued: f.issued, pg_form_drawing: f.drawing }[name] || null;
			};
			f.closest = function (s) { return s === 'form' ? f : null; };
			f.requestSubmit = function (b) { press(f, b || null); };
			return f;
		}
		function part(f, type) { return { type: type || 'submit', form: f, closest: function (s) { return s === 'form' ? null : this; }, hasAttribute: function (k) { return k === 'formnovalidate' && !!this.free; }, click: function () { press(f, this); } }; }
		// A press the script lets through is what the server gets.
		function press(f, b, nameless) {
			var gone = true;
			winOn.submit({ target: f, submitter: nameless ? undefined : b, preventDefault: function () { gone = false; }, stopImmediatePropagation: function () {} });
			if (gone) { sent.push([f.id, b ? b.type : null, f.token.value]); }
		}
		function touch(target, type) { docOn[type || 'focusin']({ target: target }); }
		var cart = form('cart', 'cart', '/pinegrap/catalog_detail.php'), other = form('other', 'cart', '/pinegrap/catalog_detail.php'), all = [cart, other];
		var document = {
			visibilityState: 'visible',
			currentScript: { getAttribute: function (k) { return k === 'data-url' ? '/pinegrap/form_values.php' : null; } },
			addEventListener: function (t, f) { docOn[t] = f; },
			querySelectorAll: function () { return all; },
			getElementsByName: function () { return all.filter(function (f) { return f.drawing; }).map(function (f) { return f.drawing; }); }
		};
		function last() { return calls[calls.length - 1]; }
		function given(t, n) { return { token: t, forms: { 'form:12': { pg_form_issued: 'i' + n, pg_form_drawing: 'd' + n }, 'form:7': { pg_form_issued: 'I' + n, pg_form_drawing: 'D' + n } } }; }
		" . $before . "
		" . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_form_values.js') . "
		" . $scenario . "
		console.log(JSON.stringify(r));");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// Nothing at load; the first touch asks once, for every form of the page.
function test_page_cache_forms_script_asks_at_the_first_touch()
{
	$r = page_cache_forms_script_run("
		pass(60000); r.reading = calls.length;
		touch(form('plain', '', '/x')); r.plain = calls.length;
		touch(part(cart), 'pointerdown'); r.button = calls.length;
		touch(part(other, 'text'), 'input'); r.second = calls.length;
		r.how = [last().url, last().options.method, last().options.credentials, last().options.cache, last().options.body];
		last().answer(200, { token: 'T', forms: {} }); r.filled = [cart.token.value, other.token.value];
		touch(part(cart)); r.known = calls.length;
		press(cart, part(cart)); r.sent = sent; r.says = says;");

	if ($r === null) {
		return;
	}

	pg_assert_same(array('reading' => 0, 'plain' => 0, 'button' => 1, 'second' => 1,
		'how' => array('/pinegrap/form_values.php', 'POST', 'same-origin', 'no-store', 'forms=cart'),
		'filled' => array('T', 'T'), 'known' => 1, 'sent' => array(array('cart', 'submit', 'T')), 'says' => array()), $r);
}

// A press before the values came waits and goes once, with its own button.
function test_page_cache_forms_script_holds_a_press()
{
	$r = page_cache_forms_script_run("
		var b = part(cart, 'image');
		press(cart, b); r.held = sent.length; r.calls = calls.length;
		press(cart, part(cart)); press(other, part(other)); r.again = [sent.length, calls.length];
		pass(300); r.quiet = says.slice(); pass(200); r.slow = says.slice();
		last().answer(200, { token: 'T' }); pass(0);
		r.sent = sent.slice(); r.over = says.slice();
		press(other, part(other)); r.next = sent.length;
		// A browser whose submit event names no button.
		docOn.visibilitychange(); docOn.click({ target: b }); press(cart, b, true); last().answer(200, { token: 'U' }); pass(0); r.nameless = sent[2];
		// One without requestSubmit().
		docOn.visibilitychange(); cart.requestSubmit = null; press(cart, b); last().answer(200, { token: 'V' }); pass(0); r.old = sent[3];
		docOn.visibilitychange(); docOn.click({ target: cart }); press(cart, null); last().answer(200, { token: 'W' }); pass(0); r.bare = sent[4];");

	if ($r === null) {
		return;
	}

	pg_assert_same(array('held' => 0, 'calls' => 1, 'again' => array(0, 1), 'quiet' => array(), 'slow' => array(true),
		'sent' => array(array('cart', 'image', 'T')), 'over' => array(true, false), 'next' => 2,
		'nameless' => array('cart', 'image', 'U'), 'old' => array('cart', 'image', 'V'), 'bare' => array('cart', 'bare', 'W')), $r);
}

// A call that fails lets the form go empty: the server asks once more.
function test_page_cache_forms_script_a_failed_call()
{
	$r = page_cache_forms_script_run("
		press(cart, part(cart)); last().answer(429, null); pass(0); r.refused = sent[0];
		press(cart, part(cart)); last().fail(); pass(0); r.lost = sent[1];
		press(cart, part(cart)); last().answer(200, { token: '' }); pass(0); r.empty = sent[2];
		press(cart, part(cart)); var late = last(); pass(9999); r.waiting = sent.length; pass(1); pass(0); r.gaveUp = sent[3];
		late.answer(200, { token: 'late' }); r.late = cart.token.value;
		press(cart, part(cart)); last().answer(200, { token: 'T' }); pass(0); r.after = sent[4];
		window.fetch = null; docOn.visibilitychange(); press(cart, part(cart)); pass(0); r.noFetch = sent[5];");

	if ($r === null) {
		return;
	}

	$empty = array('cart', 'submit', '');
	pg_assert_same(array('refused' => $empty, 'lost' => $empty, 'empty' => $empty, 'waiting' => 3, 'gaveUp' => $empty, 'late' => '',
		'after' => array('cart', 'submit', 'T'), 'noFetch' => $empty), $r);
}

// A list that sends its form itself (onchange="this.form.submit()") fires no
// submit event: the call waits for the values too, and goes as it was made.
function test_page_cache_forms_script_holds_a_form_a_script_sends()
{
	$r = page_cache_forms_script_run("
		cart.submit(); r.held = [sent.length, calls.length]; cart.submit(); press(cart, part(cart)); r.once = [sent.length, calls.length];
		last().answer(200, { token: 'T' }); pass(0); r.sent = sent.slice();
		cart.submit(); r.fresh = sent[1];
		docOn.visibilitychange(); cart.submit(); last().answer(403, null); pass(0); r.failed = sent[2];");

	if ($r === null) {
		return;
	}

	pg_assert_same(array('held' => array(0, 1), 'once' => array(0, 1), 'sent' => array(array('cart', 'bare', 'T')),
		'fresh' => array('cart', 'bare', 'T'), 'failed' => array('cart', 'bare', '')), $r);
}

// Ten minutes, Back from the browser's history, a tab shown again.
function test_page_cache_forms_script_values_grow_old()
{
	$r = page_cache_forms_script_run("
		function get(t) { last().answer(200, { token: t }); pass(0); }
		touch(cart); get('A'); pass(599999); press(cart, part(cart)); r.inTime = sent[0];
		pass(1); press(cart, part(cart)); r.old = [sent.length, calls.length]; get('B'); r.renewed = sent[1];
		winOn.pageshow({ persisted: false }); press(cart, part(cart)); r.firstShow = sent[2];
		winOn.pageshow({ persisted: true }); press(cart, part(cart)); r.back = calls.length; get('C'); r.backSent = sent[3];
		document.visibilityState = 'hidden'; docOn.visibilitychange(); press(cart, part(cart)); r.hidden = calls.length;
		document.visibilityState = 'visible'; docOn.visibilitychange(); touch(cart); r.tab = calls.length;");

	if ($r === null) {
		return;
	}

	pg_assert_same(array('inTime' => array('cart', 'submit', 'A'), 'old' => array(1, 2), 'renewed' => array('cart', 'submit', 'B'),
		'firstShow' => array('cart', 'submit', 'B'), 'back' => 3, 'backSent' => array('cart', 'submit', 'C'), 'hidden' => 3, 'tab' => 4), $r);
}

// A site form waits three seconds from its drawn time, a cart form does not.
function test_page_cache_forms_script_a_site_form_is_not_too_fast()
{
	$r = page_cache_forms_script_run("
		var site = form('site', 'form:12', '/pinegrap/custom_form.php'); all.push(site);
		press(site, part(site)); r.asked = last().options.body; last().answer(200, given('T', 1));
		pass(2999); r.early = sent.length; pass(1); r.sent = sent[0];
		press(site, part(site)); r.later = sent.length;
		winOn.pageshow({ persisted: true }); press(site, part(site)); last().answer(429, null); pass(0); r.failed = sent[2];
		press(cart, part(cart)); last().answer(200, given('U', 2)); pass(0); r.cart = sent[3];
		// A site without an encryption key signs no time.
		var bare = form('bare', 'form:7', '/pinegrap/custom_form.php'); bare.issued = null; all.push(bare);
		winOn.pageshow({ persisted: true }); press(bare, part(bare)); last().answer(200, given('V', 3)); pass(0); r.bare = sent[4];");

	if ($r === null) {
		return;
	}

	pg_assert_same(array('asked' => 'forms=' . rawurlencode('cart,form:12'), 'early' => 0, 'sent' => array('site', 'submit', 'T'), 'later' => 2,
		'failed' => array('site', 'submit', ''), 'cart' => array('cart', 'submit', 'U'), 'bare' => array('bare', 'submit', 'V')), $r);
}

// The drawing a form was typed into stays that drawing: new values bring it
// the token alone, until the server would call its drawn time too old.
function test_page_cache_forms_script_a_site_form_keeps_its_drawing()
{
	$r = page_cache_forms_script_run("
		var site = form('site', 'form:12', '/pinegrap/custom_form.php'), two = form('two', 'form:7', '/pinegrap/custom_form.php'); all.push(site, two);
		function values() { return [site.token.value, site.issued.value, site.drawing.value]; }
		touch(site); last().answer(200, given('A', 1)); r.first = values(); r.two = [two.issued.value, two.drawing.value];
		r.history = history.state;
		pass(600000); press(site, part(site)); last().answer(200, given('B', 2)); pass(0); r.tenMinutes = [values(), sent.length];
		winOn.pageshow({ persisted: true }); press(site, part(site)); last().answer(200, given('B', 3)); pass(0); r.back = [values(), sent.length];
		document.visibilityState = 'visible'; docOn.visibilitychange(); touch(site); last().answer(200, given('B', 4)); r.tab = values();
		pass(86400000); press(site, part(site)); last().answer(200, given('C', 5)); pass(2999); r.overnight = [values(), sent.length]; pass(1); r.waited = sent.length;
		r.same = history.state.pgFormDrawing;");

	if ($r === null) {
		return;
	}

	$keys = array('1' => 'd1', '2' => 'D1');
	pg_assert_same(array('first' => array('A', 'i1', 'd1'), 'two' => array('I1', 'D1'), 'history' => array('pgFormDrawing' => $keys),
		'tenMinutes' => array(array('B', 'i1', 'd1'), 1), 'back' => array(array('B', 'i1', 'd1'), 2), 'tab' => array('B', 'i1', 'd1'),
		'overnight' => array(array('C', 'i5', 'd1'), 2), 'waited' => 3, 'same' => $keys), $r);
}

// Back loads the copy anew: its forms are the drawings the history names. A
// reload is a new drawing, and what else the entry holds stays.
function test_page_cache_forms_script_back_brings_the_drawing()
{
	foreach (array('back_forward' => 'old', 'reload' => 'd1') as $type => $drawing) {
		$r = page_cache_forms_script_run("
			r.loaded = site.drawing.value; touch(site); last().answer(200, given('A', 1));
			r.drawing = site.drawing.value; r.issued = site.issued.value; r.state = history.state;", "
			var site = form('site', 'form:12', '/pinegrap/custom_form.php'); all.push(site);
			navigation = '" . $type . "'; history.state = { x: 1, pgFormDrawing: { 1: 'old', 2: 'gone' } };");

		if ($r === null) {
			return;
		}

		pg_assert_same(array('loaded' => ($type === 'reload') ? '' : 'old', 'drawing' => $drawing, 'issued' => 'i1',
			'state' => array('x' => 1, 'pgFormDrawing' => array('1' => $drawing, '2' => 'gone'))), $r, $type);
	}
}

// A form that will not go says at once what is missing; a button that skips
// the check waits as any other.
function test_page_cache_forms_script_a_refused_site_form_is_not_held()
{
	$r = page_cache_forms_script_run("
		site.valid = false; press(site, part(site)); r.checked = [sent.length, calls.length];
		free.free = true; press(site, free); r.free = [sent.length, calls.length];
		cart.valid = false; press(cart, part(cart)); r.cart = sent.length;
		winOn.pageshow({ persisted: true });
		// form.submit() asks no check, as in any browser, and waits its time.
		site.submit(); last().answer(200, given('T', 1)); pass(2999); r.scriptWaits = sent.length; pass(1); r.script = sent[1];",
		"var site = form('site', 'form:12', '/pinegrap/custom_form.php'), free = part(site); all.push(site);");

	if ($r === null) {
		return;
	}

	pg_assert_same(array('checked' => array(1, 0), 'free' => array(1, 1), 'cart' => 1, 'scriptWaits' => 1, 'script' => array('site', 'bare', 'T')), $r);
}

// The token goes to no form but a kept page's own that posts to this site.
function test_page_cache_forms_script_fills_only_its_own_forms()
{
	$r = page_cache_forms_script_run("
		var away = form('away', 'cart', 'https://evil.test/pinegrap/catalog_detail.php'), rel = form('rel', 'cart', '//evil.test/pinegrap/x.php'),
			deep = form('deep', 'cart', '/pinegrap/../x/y.php'), drawn = form('drawn', 'cart', '/pinegrap/catalog_detail.php', false);
		drawn.token.value = 'own'; all = [cart, away, rel, deep, drawn];
		[away, rel, deep, drawn].forEach(function (f) { touch(f); press(f, null); }); r.calls = calls.length; r.sent = sent.length;
		touch(cart); last().answer(200, { token: 'T' });
		r.values = all.map(function (f) { return f.token.value; });");

	if ($r === null) {
		return;
	}

	pg_assert_same(array('calls' => 0, 'sent' => 4, 'values' => array('T', '', '', '', 'own')), $r);
}

// A page drawn for its visitor, signed in or with the setting off, has no
// mark: nothing is asked for and no press is held.
function test_page_cache_forms_script_leaves_a_page_without_a_mark_alone()
{
	$r = page_cache_forms_script_run("
		var site = form('site', '', '/pinegrap/custom_form.php', false); site.token.value = 'own'; all = [];
		touch(site); touch(part(site), 'pointerdown'); press(site, part(site));
		winOn.pageshow({ persisted: true }); docOn.visibilitychange(); touch(site); press(site, part(site)); pass(60000);
		r.calls = calls.length; r.sent = sent; r.says = says; r.history = history.state;");

	if ($r === null) {
		return;
	}

	$own = array('site', 'submit', 'own');
	pg_assert_same(array('calls' => 0, 'sent' => array($own, $own), 'says' => array(), 'history' => null), $r);
}

// The question goes into its place once, keeps the block's height, and stays
// until the server gives another, which alone is told.
function test_page_cache_forms_script_puts_the_question_in_its_place()
{
	$r = page_cache_forms_script_run("
		function reply(t, k) { var a = given(t, 1); if (k) { a.forms['form:12'].captcha = { question: 'What is ' + k + ' ?', key: k, fake: '9' }; } last().answer(200, a); pass(0); }
		function look() { return [site.label.textContent, site.key.value, site.fake.value, site.box.value, !site.box.required, site.line.textContent]; }
		document.activeElement = site.box;
		touch(site); r.asked = last().options.body; reply('A', 'k1'); r.first = look(); r.height = [site.block.style.minHeight, site.label.style.cssText]; r.focus = site.box.log;
		site.box.value = '7'; document.activeElement = null;
		winOn.pageshow({ persisted: true }); touch(site); r.holds = last().options.body.split('&')[1]; reply('B'); r.stays = look();
		winOn.pageshow({ persisted: true }); touch(site); reply('C', 'k2'); r.another = look(); r.quiet = site.box.log.length;", "
		var site = form('site', 'form:12', '/pinegrap/custom_form.php', 'question'); all = [site];");

	if ($r === null) {
		return;
	}

	$name = rawurlencode('captcha[form:12]');
	pg_assert_same(array('asked' => 'forms=' . rawurlencode('form:12') . '&' . $name . '=', 'first' => array(' What is k1 ?', 'k1', '9', '', false, ''),
		'height' => array('47px', 'display:inline-flex;align-items:flex-end;min-height:48px'), 'focus' => array('blur', ' What is k1 ?'), 'holds' => $name . '=k1', 'stays' => array(' What is k1 ?', 'k1', '9', '7', false, ''),
		'another' => array(' What is k2 ?', 'k2', '9', '', false, 'changed'), 'quiet' => 2), $r);
}

// Pressed before the question came: the form does not wait its three seconds
// to say that the answer is missing.
function test_page_cache_forms_script_a_press_without_an_answer()
{
	$r = page_cache_forms_script_run("
		press(site, part(site)); r.held = sent.length; site.valid = false; last().answer(200, given('A', 1)); pass(0); r.gone = sent.length;", "
		var site = form('site', 'form:12', '/pinegrap/custom_form.php', 'question'); all = [site];");

	if ($r === null) {
		return;
	}

	pg_assert_same(array('held' => 0, 'gone' => 1), $r);
}

// A classic layout that asks in the box itself: its placeholder is the question.
function test_page_cache_forms_script_a_question_in_the_box()
{
	$r = page_cache_forms_script_run("
		touch(note); r.asked = last().options.body; last().answer(200, { token: 'T', forms: { 'comment:5': { captcha: { question: 'What is k ?', key: 'k', fake: '9' } } } });
		r.box = [note.box.placeholder, !note.box.required, note.key.value, note.token.value]; press(note, part(note)); r.sent = sent.length;", "
		var note = form('note', 'comment:5', '/pinegrap/add_comment.php'); question(note); note.label = note.box; note.box.closest = function () { return null; }; all = [note];");

	if ($r === null) {
		return;
	}

	pg_assert_same(array('asked' => 'forms=' . rawurlencode('comment:5') . '&' . rawurlencode('captcha[comment:5]') . '=',
		'box' => array('What is k ?', false, 'k', 'T'), 'sent' => 1), $r);
}

// A classic form names its button "submit": the form's own method is hidden
// then and cannot be replaced, and the rest of the script still starts.
function test_page_cache_forms_script_a_button_named_submit()
{
	$r = page_cache_forms_script_run("
		press(cart, part(cart)); last().answer(200, { token: 'T' }); pass(0); r.sent = sent.slice();
		r.back = !!winOn.pageshow; r.tab = !!docOn.visibilitychange;
		other.submit(); r.other = sent.length;
		winOn.pageshow && winOn.pageshow({ persisted: true }); other.submit(); r.held = [sent.length, calls.length];",
		"Object.defineProperty(cart, 'submit', { value: part(cart) });");

	if ($r === null) {
		return;
	}

	pg_assert_same(array('sent' => array(array('cart', 'submit', 'T')), 'back' => true, 'tab' => true, 'other' => 2, 'held' => array(2, 2)), $r);
}

// The view of a kept page is counted by a call of its own, which starts the
// session of a first visit too. The values wait for its answer: whichever
// answered last would be the visit's session, and the token the other's.
function test_page_cache_forms_script_waits_for_the_page_view()
{
	$view = 'var viewed = []; window.pgPageView = { then: function (f) { viewed.push(f); } }; function seen() { viewed.splice(0).forEach(function (f) { f(); }); }';
	$r = page_cache_forms_script_run("
		press(cart, part(cart)); r.asked = calls.length;
		seen(); r.seen = calls.length; pass(3000); r.once = calls.length;
		last().answer(200, { token: 'T' }); pass(0); r.sent = sent.slice();
		pass(600000); touch(cart); r.never = calls.length; pass(2999); r.waits = calls.length; pass(1); r.gaveUp = calls.length; seen(); r.late = calls.length;", $view);

	if ($r === null) {
		return;
	}

	pg_assert_same(array('asked' => 0, 'seen' => 1, 'once' => 1, 'sent' => array(array('cart', 'submit', 'T')),
		'never' => 1, 'waits' => 1, 'gaveUp' => 2, 'late' => 2), $r);
}
