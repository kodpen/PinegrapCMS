<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the brief of the "Describe it" start of the New design window:
 * the pure checks of includes/fn/site_brief.php, their twin in
 * assets/js/designer_describe.js (run in Node when it is there), the
 * start's row, its disabled state and its pane.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_brief.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');

function _site_brief_ok()
{
	return array(
		'name' => '  Ekmek   Evi ', 'what' => "We bake sourdough bread  \n\n\n\n and cakes to order.", 'kind' => 'shop',
		'customers' => 'Families nearby', 'tone' => 'formal', 'pages' => array('home', 'About', 'about', ' ', 'Our ovens'), 'colour' => '2563EB',
	);
}

// The briefs both checks are run on, with the codes they must give.
function _site_brief_cases()
{
	$ok = _site_brief_ok();
	$with = function ($changes) use ($ok) {
		return array_merge($ok, $changes);
	};

	return array(
		'ok'          => array($ok, array()),
		'empty'       => array(array(), array('name' => 'name', 'what' => 'what', 'pages' => 'pages')),
		'not a brief' => array('text', array('name' => 'name', 'what' => 'what', 'pages' => 'pages')),
		'long name'   => array($with(array('name' => str_repeat('ü', 81))), array('name' => 'nameLong')),
		'short what'  => array($with(array('what' => 'Bread.')), array('what' => 'what')),
		'long what'   => array($with(array('what' => str_repeat('a', 2001))), array('what' => 'whatLong')),
		'customers'   => array($with(array('customers' => str_repeat('a', 301))), array('customers' => 'customers')),
		'many pages'  => array($with(array('pages' => array_map(function ($n) { return 'Page ' . $n; }, range(1, 13)))), array('pages' => 'pagesMany')),
		'long page'   => array($with(array('pages' => array('home', str_repeat('a', 41)))), array('pages' => 'pageLong')),
		'no pages'    => array($with(array('pages' => array('', '  '))), array('pages' => 'pages')),
		'bad colour'  => array($with(array('colour' => 'blue')), array('colour' => 'colour')),
		'no colour'   => array($with(array('colour' => '  ')), array()),
		'odd kind'    => array($with(array('kind' => 'castle', 'tone' => 'loud')), array()),
		'proto page'  => array($with(array('pages' => array('home', '__proto__', '__PROTO__', 'constructor'))), array()),
		// The browser's trim() takes these spaces off; a colour pasted with
		// one is the same colour on both sides.
		'colour nbsp' => array($with(array('colour' => "\u{00A0}#2563EB\u{FEFF}")), array()),
		'colour line' => array($with(array('colour' => "#2563eb\u{2028}")), array()),
		'colour nul'  => array($with(array('colour' => "#2563eb\0")), array('colour' => 'colour')),
	);
}

function test_site_brief_check_cleans()
{
	$r = pg_site_brief_check(_site_brief_ok());
	pg_assert_same(array(), $r['errors'], 'a good brief');
	pg_assert_same(array(
		'name' => 'Ekmek Evi', 'what' => "We bake sourdough bread\n\nand cakes to order.", 'kind' => 'shop', 'customers' => 'Families nearby',
		'tone' => 'formal', 'pages' => array('home', 'About', 'Our ovens'), 'colour' => '#2563eb',
	), $r['brief'], 'spaces joined, a page once in any case, the colour as #rrggbb');

	$odd = pg_site_brief_check(array_merge(_site_brief_ok(), array('kind' => 'castle', 'tone' => 'loud')));
	pg_assert_same('other', $odd['brief']['kind'], 'an unknown kind is other');
	pg_assert_same('friendly', $odd['brief']['tone'], 'an unknown tone is the first');
}

function test_site_brief_check_codes_and_words()
{
	foreach (_site_brief_cases() as $name => $case) {
		$r = pg_site_brief_check($case[0]);
		pg_assert_same($case[1], $r['codes'], $name . ': the fields to change');
		pg_assert_same(array_keys($case[1]), array_keys($r['errors']), $name . ': words for each');
	}
	$texts = pg_site_brief_texts();
	foreach (array('name', 'nameLong', 'what', 'whatLong', 'customers', 'pages', 'pagesMany', 'pageLong', 'colour') as $code) {
		pg_assert_true(isset($texts['errors'][$code]) && $texts['errors'][$code] !== '', $code . ': its words');
	}
	pg_assert_false(strpos($texts['errors']['what'], '{var:') !== false, 'the limits are written in');
}

function test_site_brief_colour()
{
	pg_assert_same('#2563eb', pg_site_brief_colour('#2563EB'), 'lower case');
	pg_assert_same('#2563eb', pg_site_brief_colour(' 2563eb '), 'the # may be left out');
	pg_assert_same('', pg_site_brief_colour('#fff'), 'three digits are not taken');
	pg_assert_same('', pg_site_brief_colour(array('#2563eb')), 'not text');
	pg_assert_same('#2563eb', pg_site_brief_colour("\u{00A0}2563eb\u{3000}"), 'the spaces the browser trims');
	pg_assert_same('', pg_site_brief_colour("#2563eb\0"), 'a NUL is not a space');
}

// Every kind starts with Home and Contact-like pages from the chips' list.
function test_site_brief_pages_for()
{
	$keys = pg_site_brief_page_keys();
	foreach (pg_launch_journey_purposes() as $purpose) {
		$pages = pg_site_brief_pages_for($purpose);
		pg_assert_same('home', $pages[0], $purpose . ': Home first');
		pg_assert_same(array(), array_values(array_diff($pages, $keys)), $purpose . ': chips the pane shows');
		pg_assert_true(count($pages) <= pg_site_brief_limits()['pages'], $purpose . ': within the limit');
	}
	pg_assert_same(pg_site_brief_pages_for('other'), pg_site_brief_pages_for('castle'), 'an unknown kind');
	pg_assert_same($keys, array_keys(pg_site_brief_page_names()), 'a name a chip');
}

// The browser's check gives what the server's gives.
function test_site_brief_check_twin()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return;
	}
	$cases = _site_brief_cases();
	$inputs = array();
	foreach ($cases as $name => $case) {
		$inputs[$name] = $case[0];
	}
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/designer_describe.js');
	$script = "var window = {};\n" . $js . "\nvar d = window.sdStartParts.describe;\n"
		. 'var inputs = ' . json_encode($inputs) . ";\n"
		. 'var limits = ' . json_encode(pg_site_brief_limits()) . ";\n"
		. "var out = {};\nObject.keys(inputs).forEach(function (k) { out[k] = d.check(inputs[k], limits); });\n"
		. "out['first'] = [d.firstMarked({pages: 'pages', colour: 'colour'}), d.firstMarked({what: 'what', name: 'name'}), d.firstMarked({})];\n"
		. "console.log(JSON.stringify(out));\n";
	$file = tempnam(sys_get_temp_dir(), 'pgsb') . '.js';
	file_put_contents($file, $script);
	$lines = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);
	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $lines));
	$r = json_decode(implode("\n", $lines), true);

	pg_assert_same(array('colour', 'name', ''), $r['first'], 'the first marked field in the pane\'s order: the colour above the pages');
	foreach ($cases as $name => $case) {
		$php = pg_site_brief_check($case[0]);
		pg_assert_same($php['brief'], $r[$name]['brief'], $name . ': the same brief');
		pg_assert_same($php['codes'], is_array($r[$name]['codes']) ? $r[$name]['codes'] : array(), $name . ': the same codes');
	}
}

// "Describe it" sits in "Start new" after Template; without Pinegrap AI it
// is shown disabled with the reason, as Template without templates.
function test_site_brief_start_row()
{
	$kinds = pg_designer_start_kinds(true, false, '');
	$keys = array_map(function ($k) { return $k['key']; }, $kinds);
	pg_assert_same(array('blank', 'template', 'describe', 'canva', 'document', 'import', 'paste'), $keys, 'after Template');
	pg_assert_same('new', $kinds[2]['group'], 'in Start new');
	pg_assert_same('bi-stars', $kinds[2]['icon'], 'its icon');
	pg_assert_false($kinds[2]['disabled'], 'open with Pinegrap AI');
	pg_assert_same('', $kinds[2]['go'], 'its part draws the foot');
	pg_assert_same('describe', pg_designer_start_key('describe', $kinds), '?start=describe');

	$off = pg_designer_start_kinds(true, false, 'Pinegrap AI is not set up.');
	pg_assert_true($off[2]['disabled'], 'disabled without Pinegrap AI');
	pg_assert_same('blank', pg_designer_start_key('describe', $off), '?start=describe falls back to Blank');

	$html = pg_designer_start_window(array(), false, 'Pinegrap AI is not set up.');
	pg_assert_true(preg_match('/<button[^>]*id="sd-ns-tab-describe"[^>]*aria-disabled="true" title="Pinegrap AI is not set up\."/', $html) === 1, 'the reason on the row');
	pg_assert_contains(h(lang('Needs Pinegrap AI')), $html);
	pg_assert_false(strpos($html, 'class="sd-sb"') !== false, 'no fields while disabled');
	pg_assert_contains(h(lang('There are no templates.')), $html);

	$on = pg_designer_start_window(array(), false, '');
	pg_assert_true(preg_match('/id="sd-ns-pane-describe"[^>]*data-part="describe" data-part-stamp="[^"]*"/', $on) === 1, 'the pane loads its part');
}

// The pane: every field of the brief, the kind's pages pressed, the
// language as a line.
function test_site_brief_pane()
{
	$html = pg_site_brief_pane('Ekmek "Evi"', 'clinic', 'English');
	foreach (array('name', 'kind', 'what', 'customers', 'colour', 'page') as $id) {
		pg_assert_contains('id="sd-sb-' . $id . '"', $html);
	}
	pg_assert_contains('value="Ekmek &quot;Evi&quot;"', $html);
	pg_assert_true(preg_match('/<option value="clinic" selected>/', $html) === 1, 'the set-up card\'s purpose chosen');
	pg_assert_same(3, substr_count($html, 'data-tone='), 'three tones');
	pg_assert_true(preg_match('/data-tone="friendly" aria-pressed="true"/', $html) === 1, 'friendly first');
	pg_assert_same(count(pg_site_brief_page_keys()), substr_count($html, 'class="pg-button pg-button-quiet pg-button-sm sd-sb-chip"'), 'a chip a page');
	foreach (pg_site_brief_pages_for('clinic') as $key) {
		pg_assert_true(strpos($html, 'data-page="' . $key . '" aria-pressed="true"') !== false, $key . ': pressed for a clinic');
	}
	pg_assert_true(strpos($html, 'data-page="products" aria-pressed="false"') !== false, 'products not pressed for a clinic');
	pg_assert_contains('English', $html);
	pg_assert_same(0, preg_match('/\bbtn btn-|nav-tabs|nav-pills|form-control/', $html), 'look A parts only');
	$none = pg_site_brief_pane('', '', 'English');
	pg_assert_true(preg_match('/<option value="other" selected>/', $none) === 1, 'no purpose: other');
}

// The language line names the language in the panel's language ("Türkçe"),
// not by the English name the model is asked with.
function test_site_brief_language_in_the_panels_words()
{
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	preg_match('/function pg_designer_describe_pane\(.*?\n}/s', $src, $body);
	pg_assert_contains("lang(\$language['name'])", $body[0]);

	$tr = json_decode((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/local/tr/t.json'), true);
	pg_assert_same('Türkçe', $tr['Turkish']);
	$tr = json_decode((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/local/tr/f.json'), true);
	pg_assert_contains('sipariş üzerine pasta', $tr['For example: a family bakery, sourdough bread and cakes to order, open since 1998.']);
}

// A chip's name is the page's name the plan is asked with, so its key must
// read as a page in Turkish: the shared "Home" is "Ev" (a house) and
// "Contact" is "Kişi" (a person) there.
function test_site_brief_page_names_read_as_pages()
{
	$tr = array();
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/tr/*.json') as $file) {
		$shard = json_decode((string) pg_test_read_source($file), true);
		if (is_array($shard)) {
			$tr += $shard;
		}
	}
	$keys = array();
	$file = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/site_brief.php');
	preg_match('/function pg_site_brief_page_names\(\).*?\n}/s', $file, $body);
	// A name is lang('…'), or a key of its own read with if_known first.
	preg_match_all("/'([a-z]+)'\s*=>\s*\(?lang\((?:array\('string' => )?'([^']+)'/", $body[0], $m, PREG_SET_ORDER);
	foreach ($m as $row) {
		$keys[$row[1]] = $row[2];
	}
	pg_assert_same(pg_site_brief_page_keys(), array_keys($keys), 'a key a chip, read from its lang()');
	pg_assert_same('Ana sayfa', isset($tr[$keys['home']]) ? $tr[$keys['home']] : '', 'Home reads as the home page');
	pg_assert_same('İletişim', isset($tr[$keys['contact']]) ? $tr[$keys['contact']] : '', 'Contact reads as the contact page');
	pg_assert_same('Hizmetler', isset($tr[$keys['services']]) ? $tr[$keys['services']] : '', 'Services reads as what the business offers');
	foreach ($keys as $key => $english) {
		pg_assert_true(isset($tr[$english]) && $tr[$english] !== '', $key . ': translated');
	}
}

// The foot's line is the window's, shared by every start: a plan answer
// that arrives while another start is shown leaves it alone, and the words
// come back when "Describe it" is shown again. The over-the-drafts colour
// sits on the words, so a start that writes the line next does not wear it.
function test_site_brief_line_only_while_shown()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return;
	}
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/designer_describe.js');
	$script = "var window = {};\n"
		. "function El(tag) { this.tag = tag; this.kids = []; this.hidden = false; this.className = ''; this.attrs = {}; this.text = ''; }\n"
		. "Object.defineProperty(El.prototype, 'textContent', { get: function () { return this.kids.length ? this.kids.map(function (k) { return k.textContent; }).join('') : this.text; }, set: function (v) { this.kids = []; this.text = String(v); } });\n"
		. "El.prototype.appendChild = function (k) { if (!this.kids.length && this.text) { var t = new El('#text'); t.text = this.text; this.kids.push(t); this.text = ''; } this.kids.push(k); return k; };\n"
		. "El.prototype.getAttribute = function (n) { return this.attrs[n] == null ? null : this.attrs[n]; };\n"
		. "El.prototype.setAttribute = function (n, v) { this.attrs[n] = String(v); };\n"
		. "El.prototype.classList = null;\n"
		. "var document = { createElement: function (t) { return new El(t); }, createTextNode: function (v) { var e = new El('#text'); e.text = String(v); return e; } };\n"
		. $js . "\nvar d = window.sdStartParts.describe;\n"
		. "var line = new El('p'); line.hidden = true;\n"
		. "line.classList = { set: {}, toggle: function (c, on) { if (on) { this.set[c] = 1; } else { delete this.set[c]; } }, remove: function (c) { delete this.set[c]; }, contains: function (c) { return !!this.set[c]; } };\n"
		. "var foot = new El('div'); foot.setAttribute('data-part', 'describe');\n"
		. "var s = { win: { querySelector: function (q) { return q === '.sd-ns-count' ? line : (q === '.sd-ns-part-foot' ? foot : null); } } };\n"
		. "var r = {};\n"
		. "d.say(s, 'Planning your pages');\n"
		. "r.shown = [line.textContent, line.hidden];\n"
		. "foot.setAttribute('data-part', ''); line.hidden = true; line.textContent = '';\n"
		. "d.say(s, 'Takes 9 of 150');\n"
		. "r.blank = [line.textContent, line.hidden];\n"
		. "foot.setAttribute('data-part', 'figma'); line.hidden = false; line.textContent = '3 frames';\n"
		. "d.say(s, 'Takes 9 of 150');\n"
		. "r.figma = [line.textContent, line.hidden];\n"
		. "foot.setAttribute('data-part', 'describe');\n"
		. "d.sayAgain(s);\n"
		. "r.back = [line.textContent, line.hidden];\n"
		. "d.say(s, 'Takes 300 of 150', '', true);\n"
		. "r.over = [line.textContent, line.classList.contains('sd-sp-over'), line.kids.length === 1 && line.kids[0].className === 'sd-sp-over'];\n"
		. "console.log(JSON.stringify(r));\n";
	$file = tempnam(sys_get_temp_dir(), 'pgsb') . '.js';
	file_put_contents($file, $script);
	$lines = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);
	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $lines));
	$r = json_decode(implode("\n", $lines), true);

	pg_assert_same(array('Planning your pages', false), $r['shown'], 'written while Describe it is shown');
	pg_assert_same(array('', true), $r['blank'], 'a late answer stays off the Blank start');
	pg_assert_same(array('3 frames', false), $r['figma'], 'and off the Figma start\'s count');
	pg_assert_same(array('Takes 9 of 150', false), $r['back'], 'back on Describe it, the words come back');
	pg_assert_same(array('Takes 300 of 150', false, true), $r['over'], 'the colour on the words, not on the shared line');
}
