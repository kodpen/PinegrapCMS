<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a state the browser or a password manager fills in together with
 * its country: the designed address forms (pg_sa_state_script(), run in Node
 * over a small stand-in for the page) and the classic ones
 * (software.init_country() of frontend.src.js and its served twin).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $code in Node and returns its JSON answer, or null without Node.
function browser_filled_state_test_node($code)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$exit = 1;
	@exec('node --version 2>&1', $out, $exit);

	if ($exit !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgstate');
	file_put_contents($file, $code);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $exit);
	unlink($file);
	pg_assert_same(0, $exit, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_browser_filled_state_designed_forms()
{
	$script = pg_sa_state_script('f', array(
		'US' => array(array('CA', 'California'), array('WA', 'Washington')),
		'TR' => array(array('34', 'İstanbul')),
		'AU' => array(array('WA', 'Western Australia')),
	), array('US'));
	$script = str_replace(array('<script>', '</script>'), '', $script);

	$page = <<<'JS'
var now = 5000; Date.now = function () { return now; };
globalThis.Option = function (text, value) { this.text = text; this.value = value; };
globalThis.Event = function (type) { this.type = type; };
function control(name, value) {
	return { name: name, value: value, hidden: false, required: false, on: {}, options: [],
		marks: {}, style: {}, hasAttribute: function (k) { return k in this.marks; }, setAttribute: function (k, v) { this.marks[k] = v; }, removeAttribute: function (k) { delete this.marks[k]; },
		addEventListener: function (t, f) { (this.on[t] = this.on[t] || []).push(f); },
		dispatchEvent: function (e) { (this.on[e.type] || []).forEach(function (f) { f(e); }); },
		appendChild: function (o) { this.options.push(o); },
		set innerHTML(v) { this.options = []; } };
}
function page(country, pair) {
	var c = control("country", country), t = control("state", ""), l = control("", ""), z = control("zip_code", "");
	var held = ""; Object.defineProperty(l, "value", { get: function () { return held; },
		set: function (v) { held = l.options.some(function (o) { return o.value === v; }) ? v : ""; } });
	var star = { textContent: "*", hidden: false }, label = { htmlFor: "t", style: {}, querySelectorAll: function () { return [star]; } };
	var zipStar = { textContent: "*", hidden: false }, zipLabel = { htmlFor: "z", querySelectorAll: function () { return [zipStar]; } };
	z.id = "z"; z.required = true; z.setAttribute("data-pg-eo-req", "1");
	t.id = "t"; l.id = "l"; c.required = true; t.required = true; t.setAttribute("data-pg-eo-req", "1"); l.setAttribute("data-pg-eo-req", "1");
	var listLabel = { htmlFor: "l", style: {}, querySelectorAll: function () { return []; } };
	if (pair) l.setAttribute("data-pg-sa-pair", "");
	var form = { addEventListener: function () {}, querySelectorAll: function (s) { return pair && s.indexOf("\"l\"") > 0 ? [listLabel] : s.indexOf("\"z\"") > 0 ? [zipLabel] : s.indexOf("\"" + label.htmlFor + "\"") > 0 ? [label] : []; },
		querySelector: function (s) { return s.indexOf("=text]") > 0 ? t : s.indexOf("=list]") > 0 ? l : s.indexOf("zip_code") > 0 ? z : c; } };
	globalThis.document = { getElementById: function () { return form; } };
	run();
	function fill(e, v) { e.value = v; e.dispatchEvent(new Event("input")); e.dispatchEvent(new Event("change")); }
	return { country: function (v) { fill(c, v); }, text: function (v) { fill(t, v); }, list: function (v) { fill(l, v); },
		asks: function () { return [t.required, l.required, "data-pg-eo-req" in t.marks, "data-pg-eo-req" in l.marks, !star.hidden].map(Number).join(""); },
		zip: function () { return [z.required, "data-pg-eo-req" in z.marks, !zipStar.hidden].map(Number).join(""); },
		seen: function () { return [t, label, l, listLabel].map(function (o) { return Number(o.style.display !== "none"); }).join("") + label.htmlFor + listLabel.htmlFor; },
		posted: function () { return l.name === "state" ? l.value : t.value; } };
}
var r = {}, p;
p = page("");   p.text("CA"); p.country("US"); r.code = p.posted();
p = page("");   p.text("Istanbul"); p.country("TR"); r.name = p.posted();
p = page("FR"); p.text("ON"); p.country("CA"); r.text = p.posted();
p = page("US"); p.text("california"); r.late = p.posted();
p = page("US"); p.list("CA"); p.country("US"); r.same = p.posted();
p = page("FR"); p.text("Bretagne"); now += 5000; p.country("DE"); r.left = p.posted();
p = page("US"); p.list("WA"); p.country("AU"); r.other = p.posted();
p = page("DE"); r.none = p.asks(); p.country("US"); r.some = p.asks(); p.country("FR"); r.back = p.asks();
p = page("DE"); r.zipNone = p.zip(); p.country("US"); r.zipSome = p.zip().charAt(0) + p.zip().charAt(2); p.country("DE"); r.zipBack = p.zip();
p = page("US", true); r.pairList = p.seen(); p.country("DE"); r.pairText = p.seen(); p.country("US"); p.list("WA"); r.pairBack = p.seen() + p.posted();
console.log(JSON.stringify(r));
JS;

	$r = browser_filled_state_test_node('function run(){' . $script . "}\n" . $page);

	if ($r === null) {
		return;
	}

	pg_assert_same('CA', $r['code'], 'a state filled before its country is chosen in the pick list');
	pg_assert_same('34', $r['name'], 'by its name too, accents ignored');
	pg_assert_same('ON', $r['text'], 'a country without a pick list keeps the state filled with it');
	pg_assert_same('CA', $r['late'], 'a state written into the hidden text box is chosen in the pick list');
	pg_assert_same('CA', $r['same'], 'the same country again keeps the state');
	pg_assert_same('', $r['left'], 'a state typed for the country left behind is emptied');
	pg_assert_same('', $r['other'], 'a code two countries share is not carried over');

	// A classic layout's pair: text box, its label, pick list, its label.
	pg_assert_same('0011tl', $r['pairList'], 'a country with states shows the pick list and its own label');
	pg_assert_same('1100tl', $r['pairText'], 'another one the text box and its own label');
	pg_assert_same('0011tlWA', $r['pairBack'], 'and back, the chosen state posted');

	// The zip code required, its mark, its label's star.
	pg_assert_same('000', $r['zipNone'], 'a country without postcodes marks the box with no star');
	pg_assert_same('11', $r['zipSome'], 'a country that requires one has the star');
	pg_assert_same('000', $r['zipBack'], 'and it goes again');

	// Text box required, pick list required, each one's mark for "required
	// again when the billing address differs", the label's star.
	pg_assert_same('00000', $r['none'], 'a country without states asks for none');
	pg_assert_same('01', substr($r['some'], 0, 2), 'a country with states asks for one');
	pg_assert_same('1', substr($r['some'], 4), 'and says so');
	pg_assert_same('00000', $r['back'], 'and none again for the next country without states');
}

function test_browser_filled_state_classic_forms()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/frontend.src.js');
	$min = (string) file_get_contents(PG_FUNCTIONS_DIR . '/frontend.min.js');
	$bodies = array();

	foreach (array('source' => array($src, 'state_option: function(', "\n    },"), 'served' => array($min, 'state_option:function(', '},init_country:')) as $which => $at) {
		$start = strpos($at[0], $at[1]);
		$end = ($start === false) ? false : strpos($at[0], $at[2], $start);

		if (!pg_assert_true($end !== false, "the $which script has state_option()")) {
			return;
		}

		$bodies[$which] = 'function(' . substr($at[0], $start + strlen($at[1]), $end - $start - strlen($at[1])) . '}';
	}

	foreach ($bodies as $which => $body) {
		$r = browser_filled_state_test_node('var software_$ = { makeArray: function (a) { return a; }, grep: function (a, f) { return a.filter(f); } };'
			. 'var pick = ' . $body . ';'
			. 'var list = { options: [{ value: "", text: "" }, { value: "CA", text: "California" }, { value: "34", text: "İstanbul" }, { value: "東京都", text: "東京都 (Tokyo)" }, { value: "VI", text: "Virgin Islands (US)" }] };'
			. 'console.log(JSON.stringify(["CA", "california", "Istanbul", "Bavaria", "", null, "Tokyo", "東京都", "Tokio", "US"].map(function (v) { return pick(list, v); })));');

		if ($r === null) {
			return;
		}

		pg_assert_same(array('CA', 'CA', '34', '', '', '', '東京都', '東京都', '', ''), $r, "$which: by code or name");
	}

	$start = (int) strpos($src, 'init_country: function(');
	$init = substr($src, $start, (int) strpos($src, 'country_pick_list.trigger(', $start) - $start);
	pg_assert_contains('selected_country === previous_country', $init, 'the same country keeps the state');
	pg_assert_contains('Date.now() - state_typed_at < 1000', $init, 'a state filled with the country is kept');
	// A control still fading in is not filled by the browser.
	pg_assert_true(strpos($init, "state_text_box.fadeOut(") === false && strpos($init, 'state_pick_list.fadeOut(') === false, 'the controls change places at once');
	pg_assert_contains('d.hide(),f.show()', $min, 'in the served script too');
}
