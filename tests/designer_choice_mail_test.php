<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Send the answer by choice" of Custom Form Settings in the
 * designer (assets/js/pg_choice_mail.js): an address follows its choice
 * through a rename, a removal, undo and a save that runs meanwhile, and what
 * the save sends. The writer's half is in custom_form_choice_settings_test.php.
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

function _test_choice_mail_function($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($source, '    function ' . $name . '(');
	pg_assert_true($from !== false, 'the designer has ' . $name . '()');

	return substr($source, $from, strpos($source, "\n    function ", $from + 10) - $from);
}

// What $body returns, run in Node with the real functions over a form whose
// choices are `now`: [element id, value, label]; null without Node.
function _test_choice_mail_node($body)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	// The form as the editor's own readings give it: one pick list `branch`.
	$script = 'var window = {};
		var now = [["n1", "a", "Berlin"], ["n2", "b", "Paris"]], lead = {_id: "f1", props: {_cf: {ids: {"3": 7}}}};
		function stored(list) { return {exists: true, form_name: "F", choice_mail: [{id: 7, name: "branch",
			options: list.map(function (o) { return {value: o[0], label: o[1], mail: o[2]}; })}]}; }
		var p = {page_id: 3, formSettings: stored([["a", "Berlin", "a@x.test"], ["b", "Paris", "b@x.test"]])};
		' . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_choice_mail.js') . '
		var mail = window.PGChoiceMail({
			_sdT: function (k, v) { return k + "|" + (v === undefined ? "" : v); }, esc: String,
			pages: function () { return [p]; }, _pgActivePage: function () { return p; }, _pgTreeOf: function () { return {}; },
			_cfWidgetsOn: function () { return now.length ? [{sid: 5, owns: true, tree: {}}] : []; }, _cfControls: function () { return []; },
			_cfFieldsOf: function () { return [{key: "branch", name: "branch", label: "Branch", type: "pick list", lead: lead, members: [lead]},
				{key: "message", name: "message", label: "Message", type: "text box", lead: {_id: "f2"}, members: []}]; },
			_sdReadChoices: function () { return [{cid: "n0", value: "", label: "Choose"}].concat(now.map(function (c) { return {cid: c[0], value: c[1], label: c[2]}; })); }
		});
		function sent() { return mail.send(p).choice_mail.map(function (e) {
			return [e.value, e.from ? e.from.value + "/" + e.from.label : null, e.was, e.mail]; }); }
		';

	$file = tempnam(sys_get_temp_dir(), 'pgmail');
	file_put_contents($file, $script . "\nconsole.log(JSON.stringify((function () {" . $body . "})()));\n");
	$lines = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);
	$got = json_decode(implode("\n", $lines), true);
	pg_assert_true($got !== null, implode("\n", array_slice($lines, 0, 12)));

	return $got;
}

function test_designer_choice_mail_follows_the_element()
{
	$got = _test_choice_mail_node('mail.bind(p);
		now = [["n2", "q", "Oslo"], ["n9", "a", "Rome"]]; var renamed = sent();
		now = [["n1", "a", "Berlin"], ["n2", "b", "Paris"]]; var undone = sent();
		now = [["m1", "b", "Paris"]]; var moved = sent();
		return [renamed, undone, moved];');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(array('q', 'b/Paris', 'b@x.test', 'b@x.test'), array('a', null, '', '')), $got[0],
		'renamed whole it keeps its address; a new choice under a removed one\'s value starts without');
	pg_assert_same(array(array('a', 'a/Berlin', 'a@x.test', 'a@x.test'), array('b', 'b/Paris', 'b@x.test', 'b@x.test')), $got[1], 'undo brings the element back, and its address with it');
	pg_assert_same(array(array('b', 'b/Paris', 'b@x.test', 'b@x.test')), $got[2], 'moved by cut and paste: found by its text');
}

function test_designer_choice_mail_through_a_save()
{
	$got = _test_choice_mail_node('mail.bind(p);
		now[0][1] = "q"; now[0][2] = "Oslo"; p.formSettings.choice_mail_to = {"5:n1": "new@x.test"}; p.choiceMail.to = p.formSettings.choice_mail_to;
		var first = sent();
		/* while the save runs: another rename, another address, a new choice */
		now[0][1] = "r"; now[0][2] = "Riga"; p.choiceMail.to["5:n2"] = "late@x.test"; now.push(["n8", "b2", "Bern"]);
		p.formSettings = stored([["q", "Oslo", "new@x.test"], ["b", "Paris", "b@x.test"]]);
		return [first, sent(), Object.keys(mail.send(p)).sort()];');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('q', 'a/Berlin', 'a@x.test', 'new@x.test'), $got[0][0]);
	pg_assert_same(array(
		array('r', 'q/Oslo', 'new@x.test', 'new@x.test'),
		array('b', 'b/Paris', 'b@x.test', 'late@x.test'),
		array('b2', null, '', '')), $got[1], 'what changed while the save ran is the next save\'s');
	pg_assert_same(array('choice_mail', 'exists', 'form_name'), $got[2], 'the editor\'s own books are not sent');
}

function test_designer_choice_mail_waits_for_the_widget()
{
	$got = _test_choice_mail_node('now = []; var out = mail.send(p); return [out.choice_mail === undefined, mail.rowsOf(p)];');

	if ($got !== null) {
		pg_assert_same(array(true, array()), $got, 'nothing is sent, so the server keeps what is stored');
	}

	$new = _test_choice_mail_node('p.page_id = 0; lead.props._cf = {}; return sent();');

	if ($new !== null) {
		pg_assert_same(array('a', 'a/Berlin', '', 'a@x.test'), $new[0], 'a page made from this one takes the addresses along');
	}
}

function test_designer_choice_mail_check_is_the_field_screens()
{
	$cases = array('a@x.test', ' a@x.test , A@x.test, b@y.co.uk ', '', 'nobody', 'a@x.test, b@', 'yıldız@x.test', 'a@x', "o'neil+x@sub.x.test", 'a b@x.test', str_repeat('x', 95) . '@x.test');
	$got = _test_choice_mail_node('return ' . json_encode($cases) . '.map(mail.read);');

	if ($got === null) {
		return;
	}

	foreach ($cases as $i => $text) {
		$ok = strlen($text) < 100;

		foreach (array_filter(array_map('trim', explode(',', $text)), 'strlen') as $address) {
			$ok = $ok && validate_email_address($address);
		}

		pg_assert_same($ok, $got[$i]['error'] === '', $text);
	}

	pg_assert_same('a@x.test, b@y.co.uk', $got[1]['mail'], 'each address once');
}

// The two halves say which choice is which by one rule.
function test_designer_choice_mail_same_choices_as_the_server()
{
	$list = function ($pairs) {
		return array_map(function ($pair) { return array('value' => $pair[0], 'label' => $pair[1]); }, $pairs);
	};
	$stored = $list(array(array('a', 'Berlin'), array('x', 'Paris'), array('x', 'Lyon'), array('c', 'Other'), array('d', 'Other')));

	foreach (array(
		array(array('x', 'Lyon'), array('x', 'Paris centre'), array('A', 'City')),
		array(array('q', 'Berlin'), array('e', 'Other')),
		array(array('q', 'Oslo')),
	) as $pairs) {
		$got = _test_choice_mail_node('return mail.same(' . json_encode($stored) . ', ' . json_encode($list($pairs)) . ');');

		if ($got === null) {
			return;
		}

		ksort($got);
		pg_assert_same(pg_cf_same_choices($stored, $list($pairs)), $got, json_encode($pairs));
	}
}

// A form whose choices have addresses tells somebody: the panel does not say
// it notifies nobody.
function test_designer_choice_mail_any()
{
	$got = _test_choice_mail_node('var out = [mail.any(p)];
		mail.rowsOf(p); p.formSettings.choice_mail_to = {"5:n1": "", "5:n2": ""}; out.push(mail.any(p));
		p = {page_id: 3, formSettings: stored([["a", "Berlin", "a@x.test"]])}; now = []; out.push(mail.any(p));
		p = {page_id: 3, formSettings: stored([["a", "Berlin", ""]])}; out.push(mail.any(p)); out.push(mail.any(null)); return out;');

	if ($got !== null) {
		pg_assert_same(array(true, false, true, false, false), $got, 'stored; both taken out; the tree on its way; none; no page');
	}
}

function test_designer_choice_mail_wiring()
{
	pg_assert_contains('_cfMail().bindAll();', _test_choice_mail_function('saveState'), 'read before the first change');
	pg_assert_contains('settings: _cfMail().send(p)', _test_choice_mail_function('_pgTabsSerialize'));
	pg_assert_contains('option._id = c.cid', _test_choice_mail_function('_sdWriteChoices'), 'a choice keeps its element\'s id');
	pg_assert_contains('_cfMail().same(had, l)', _test_choice_mail_function('_sdBindChoices'), 'the bulk editor keeps the choices it still holds');
	pg_assert_contains('pg_cf_choice_mail_refused()', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/form_widget_settle.php'), 'an address the server refuses is said');
	pg_assert_true(in_array('Send the answer by choice', pg_designer_i18n_keys(), true) && in_array('{var:1} of {var:2} with an address', pg_designer_i18n_keys(), true), 'its texts reach the editor');
}
