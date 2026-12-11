<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The theme picker's list helpers (assets/js/pg_theme_picker.js,
 * PGThemePicker.pure) over the real catalogue (pg_design_theme_catalog()):
 * the order of a template's pairs and of the other ready themes, the family
 * and tone chips with their counts, the search across every tone, a pair's
 * name and a card's dark colours. Runs in Node; skipped where Node cannot
 * run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_themes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');

// Runs $body (JavaScript with P = PGThemePicker.pure, C = the catalogue with
// one custom look and palette added, R = the Restaurant template's pairs)
// and returns what it answers as JSON; null when Node cannot run.
function theme_picker_js_test_run($body)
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

	$catalog = pg_design_theme_builtin_catalog();
	$catalog['customLooks'] = array(array('key' => 'file-7', 'name' => 'Our look', 'base' => 'elegant'));
	$catalog['customPalettes'] = array(array('key' => 'file-8', 'name' => 'Our colours', 'primary' => '#123456', 'secondary' => '#654321',
		'dark' => pg_design_palette_dark_colors('#123456', '#654321')));
	$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-restaurant.php');

	$script = "var window = {};\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_theme_picker.js') . "\n"
		. "var P = window.PGThemePicker.pure;\n"
		. 'var C = ' . json_encode($catalog) . ";\n"
		. 'var R = ' . json_encode(pg_design_template_pairs($tpl)) . ";\n"
		. "var keys = function (a) { return a.map(function (i) { return i.key; }); };\n"
		. "var pairs = function (a) { return a.map(function (p) { return p.look + '+' + p.palette; }); };\n"
		. 'process.stdout.write(JSON.stringify((function () {' . $body . '})()));';

	$file = tempnam(sys_get_temp_dir(), 'pgthemepicker') . '.js';
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function test_theme_picker_js_pair_order()
{
	$out = theme_picker_js_test_run('var mine = P.templatePairs(C, R, 4);
		return {
			wide: pairs(P.templatePairs(C, R, 6)),
			narrow: pairs(mine),
			others: pairs(P.otherPairs(C, mine)),
			none: pairs(P.otherPairs(C, P.templatePairs(C, [], 6))),
			bad: pairs(P.templatePairs(C, [{look: "nope", palette: "olive"}, {look: "bold", palette: "amber"}, {look: "bold", palette: "amber"}, {look: "", palette: ""}], 6))
		};');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('elegant+terracotta', 'elegant+olive', 'elegant+burgundy', 'paper+terracotta', 'paper+olive', 'paper+burgundy'), $out['wide'], 'the template\'s pairs in its order');
	pg_assert_same(array('elegant+terracotta', 'elegant+olive', 'elegant+burgundy', 'paper+terracotta'), $out['narrow'], 'a narrow place shows the first four');
	pg_assert_same(array('modern-soft+classic', 'organic+pine', 'display+onyx', 'luxe+plum', 'bold+amber', 'minimal+nordic',
		'editorial+ink-sand', 'technical+graphite', 'playful+coral', 'corporate+steel', 'glass+aurora'), $out['others'], 'the ready pairs in order, less the one the template shows');
	pg_assert_same(12, count($out['none']), 'without a template all twelve');
	pg_assert_same(array('bold+amber', '+'), $out['bad'], 'an unknown key and a pair named twice are left out; the empty keys are known');
}

// The ready themes shown before "Show all": six places, one of them the
// host's first card (the New design window's "Each template in its own
// theme"); every one once opened.
function test_theme_picker_js_ready_shown()
{
	$out = theme_picker_js_test_run('var all = P.otherPairs(C, []);
		return {
			plain: pairs(P.readyShown(all, false, false)).length,
			first: pairs(P.readyShown(all, false, true)),
			more: pairs(P.readyShown(all, true, true)).length,
			none: P.readyShown(null, false, true).length
		};');

	if ($out === null) {
		return;
	}

	pg_assert_same(6, $out['plain'], 'six ready themes');
	pg_assert_same(array('modern-soft+classic', 'organic+pine', 'display+onyx', 'luxe+plum', 'bold+amber'), $out['first'], 'five beside the host\'s first card, in order');
	pg_assert_same(12, $out['more'], '"Show all" shows the twelve');
	pg_assert_same(0, $out['none'], 'no list, none');
}

function test_theme_picker_js_family_filter()
{
	$out = theme_picker_js_test_run('return {
		all: keys(P.looksOf(C, "all", true)),
		soft: keys(P.looksOf(C, "soft", true)),
		plain: keys(P.looksOf(C, "plain", true)),
		yours: keys(P.looksOf(C, "yours", true)),
		hidden: keys(P.looksOf(C, "yours", false)),
		chips: P.chips(C, "look", true).map(function (c) { return c.key + ":" + c.count; }),
		chipsNoOwn: P.chips(C, "look", false).map(function (c) { return c.key; })
	};');

	if ($out === null) {
		return;
	}

	$soft = array_keys(array_filter(pg_design_looks(), function ($l) {
		return $l['family'] === 'soft';
	}));
	pg_assert_same(7, count($soft));
	pg_assert_same($soft, $out['soft'], 'Soft in the catalogue\'s order');
	pg_assert_same(array('minimal', 'corporate', ''), $out['plain'], 'No theme last under Plain');
	pg_assert_same(18, count($out['all']), 'All: seventeen looks and No theme, not one\'s own');
	pg_assert_same(array('file-7'), $out['yours'], 'one\'s own under Yours');
	pg_assert_same(array(), $out['hidden'], 'one\'s own left out where the host shows none');
	pg_assert_same(array('all:18', 'soft:7', 'sharp:4', 'serif:4', 'plain:3', 'yours:1'), $out['chips'], 'the chips in order with their counts');
	pg_assert_same(array('all', 'soft', 'sharp', 'serif', 'plain'), $out['chipsNoOwn'], 'no Yours chip where the host shows none');
}

function test_theme_picker_js_tone_filter()
{
	$out = theme_picker_js_test_run('return {
		nature: keys(P.palettesOf(C, "nature", true)),
		cool: keys(P.palettesOf(C, "cool", true)),
		purple: keys(P.palettesOf(C, "purple", false)),
		chips: P.chips(C, "palette", true).map(function (c) { return c.key + ":" + c.count; })
	};');

	if ($out === null) {
		return;
	}

	pg_assert_same(array_keys(array_filter(pg_design_palettes(), function ($p) {
		return $p['tone'] === 'nature';
	})), $out['nature'], 'Nature in the catalogue\'s order');
	pg_assert_same('', end($out['cool']), 'Bootstrap last under Cool');
	pg_assert_same(12, count($out['cool']), 'eleven cool palettes and Bootstrap');
	pg_assert_same(array('plum', 'lavender', 'fuchsia'), $out['purple']);
	pg_assert_same(array('all:35', 'warm:10', 'nature:5', 'cool:12', 'purple:3', 'neutral:5', 'yours:1'), $out['chips'], 'the tone chips with their counts');
}

function test_theme_picker_js_search()
{
	$out = theme_picker_js_test_run('var names = {noPalette: "Bootstrap"};
		return {
			empty: P.searchPalettes(C, "  ", names, true),
			blue: keys(P.searchPalettes(C, "BLUE", names, true)),
			every: keys(P.searchPalettes(C, "o", names, true)).length,
			boot: keys(P.searchPalettes(C, "boot", names, true)),
			own: keys(P.searchPalettes(C, "our", names, true)),
			ownHidden: keys(P.searchPalettes(C, "our", names, false)),
			none: keys(P.searchPalettes(C, "zzz", names, true)),
			folded: [P.fold("  İnk  and SAND "), P.fold("Çağrı")]
		};');

	if ($out === null) {
		return;
	}

	pg_assert_same(null, $out['empty'], 'an empty search leaves the chip to decide');
	pg_assert_same(array('classic', 'electric'), $out['blue'], 'by name, whatever the case, across tones');
	pg_assert_true($out['every'] > 10, 'every tone is searched');
	pg_assert_same(array(''), $out['boot'], 'Bootstrap is found by its name');
	pg_assert_same(array('file-8'), $out['own'], 'one\'s own palettes are searched');
	pg_assert_same(array(), $out['ownHidden'], 'not where the host shows none');
	pg_assert_same(array(), $out['none'], 'no match');
	pg_assert_same(array('ink and sand', 'cagri'), $out['folded'], 'case, accents and the Turkish i folded');
}

function test_theme_picker_js_names_and_colours()
{
	$out = theme_picker_js_test_run('var t = {noLook: "No theme", noPalette: "Bootstrap"};
		var terra = P.findPalette(C, "terracotta");
		return {
			name: P.pairName(C, "elegant", "terracotta", t),
			empty: P.pairName(C, "", "", t),
			own: P.pairName(C, "file-7", "file-8", t),
			light: P.paletteColors(terra, "light"),
			dark: P.paletteColors(terra, "dark"),
			on: [P.onColor("#d97706"), P.onColor("#1f2933"), P.onColor("x")],
			ownBase: P.findLook(C, "file-7").preview
		};');

	if ($out === null) {
		return;
	}

	$dark = pg_design_palette_dark_colors('#a8492a', '#2f3e46', '#fbf6f0', '#e9c46a');

	pg_assert_same('Terracotta · Elegant', $out['name'], 'the palette\'s name, a middle dot, the look\'s');
	pg_assert_same('Bootstrap · No theme', $out['empty']);
	pg_assert_same('Our colours · Our look', $out['own']);
	pg_assert_same(array('primary' => '#a8492a', 'secondary' => '#2f3e46', 'paper' => '#fbf6f0', 'accent' => '#e9c46a', 'dark' => false), $out['light']);
	pg_assert_same(array('primary' => $dark['primary'], 'secondary' => $dark['secondary'], 'paper' => '#212529', 'accent' => '#e9c46a', 'dark' => true), $out['dark'], 'a card drawn dark wears the dark block\'s colours');
	pg_assert_same(array('#111827', '#fff', '#fff'), $out['on'], 'dark text on amber');
	$looks = pg_design_looks();
	pg_assert_same($looks['elegant']['preview'], $out['ownBase'], 'one\'s own look is drawn as the look it is based on');
}

// The bundle is its own and the stylesheet sits beside it; neither uses
// jQuery or the editor.
function test_theme_picker_js_bundle_and_stylesheet()
{
	$bundles = pg_js_bundles();
	pg_assert_same(array('assets/js/pg_theme_picker.js'), $bundles['assets/js/pg_theme_picker.min.js'], 'a bundle of its own');
	$css = pg_css_bundles();
	pg_assert_same(array('assets/css/pg_theme_picker.src.css'), $css['assets/css/pg_theme_picker.min.css'], 'one stylesheet');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_theme_picker.js');
	pg_assert_same(0, preg_match('/\$\(|jQuery[.(]|_sdT\(|StyleDesigner\.|pgUI\./', $js), 'no jQuery, panel or editor names');

	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_theme_picker.src.css');
	foreach (array('--pgtp-surface', '--pgtp-line', '--pgtp-text', '--pgtp-accent') as $name) {
		pg_assert_contains('var(' . $name . ',', $src, $name . ' is read with a fallback');
	}
}

// cardsOnly (the installer's block) draws the template's cards alone: no
// group line, no other ready themes, no fold.
function test_theme_picker_js_cards_only()
{
	$out = theme_picker_js_test_run(
		"var fake = function () { return { innerHTML: '', className: '', addEventListener: function () {}, querySelectorAll: function () { return []; }, appendChild: function () {} }; };\n"
		. "var doc = { createElement: fake };\n"
		. "var host = fake(); host.ownerDocument = doc;\n"
		. "var draw = function (only) { var p = window.PGThemePicker.mount(host, { catalog: C, templatePairs: R, look: 'elegant', palette: 'terracotta', width: 'column', head: false, templateLimit: 4, cardsOnly: only }); return p.element.innerHTML; };\n"
		. "var whole = draw(false), only = draw(true);\n"
		. "var count = function (h, s) { return h.split(s).length - 1; };\n"
		. "return { wholeFold: count(whole, 'pgtp-fold'), wholeReady: count(whole, 'pgtp-grid-ready'), onlyCards: count(only, 'class=\"pgtp-card'), onlyGroup: count(only, 'pgtp-group'), onlyReady: count(only, 'pgtp-grid-ready'), onlyFold: count(only, 'pgtp-fold'), onlyOn: count(only, 'aria-checked=\"true\"') };"
	);

	if ($out === null) {
		return;
	}

	pg_assert_true($out['wholeFold'] > 0 && $out['wholeReady'] === 1, 'without it the other ready themes and the fold are drawn');
	pg_assert_same(4, $out['onlyCards'], 'four of the template\'s cards');
	pg_assert_same(0, $out['onlyGroup'], 'no group line');
	pg_assert_same(0, $out['onlyReady'], 'no other ready themes');
	pg_assert_same(0, $out['onlyFold'], 'no fold');
	pg_assert_same(1, $out['onlyOn'], 'the worn card is marked');
}

// A look or palette of one's own newly worn (saved by a builder in the
// designer's drawer) only shows under "Yours": its chip is chosen, so the
// worn card is in sight; a built-in one worn keeps the chip chosen.
function test_theme_picker_js_own_item_worn_shows_yours()
{
	$out = theme_picker_js_test_run(
		"var fake = function () { return { innerHTML: '', className: '', addEventListener: function () {}, querySelectorAll: function () { return []; }, appendChild: function () {} }; };\n"
		. "var doc = { createElement: fake };\n"
		. "var host = fake(); host.ownerDocument = doc;\n"
		. "var p = window.PGThemePicker.mount(host, { catalog: C, look: 'elegant', palette: 'terracotta', width: 'drawer', open: true, own: true, head: false });\n"
		. "var chip = function (kind) { var m = new RegExp('aria-selected=\"true\"[^>]*data-pgtp-chip=\"' + kind + '\" data-key=\"([a-z]+)\"').exec(p.element.innerHTML); return m ? m[1] : null; };\n"
		. "var start = [chip('look'), chip('palette')];\n"
		. "p.set('elegant', 'file-8');\n"
		. "var setPal = [chip('look'), chip('palette')];\n"
		. "p.update({ look: 'file-7', palette: 'file-8' });\n"
		. "var updLook = [chip('look'), chip('palette')];\n"
		. "p.set('minimal', 'file-8');\n"
		. "var builtIn = [chip('look'), chip('palette')];\n"
		. "var on = (p.element.innerHTML.match(/pgtp-grid-pals[\\s\\S]*/) || [''])[0].indexOf('aria-checked=\"true\" data-pgtp-palette=\"file-8\"') >= 0;\n"
		. "return { start: start, setPal: setPal, updLook: updLook, builtIn: builtIn, on: on };"
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('all', 'all'), $out['start'], 'built-in pair worn: "All" chosen');
	pg_assert_same(array('all', 'yours'), $out['setPal'], 'own palette worn: its tone chip is "Yours"');
	pg_assert_same(array('yours', 'yours'), $out['updLook'], 'own look worn through update(): its family chip is "Yours"');
	pg_assert_same(array('yours', 'yours'), $out['builtIn'], 'a built-in look worn later leaves the chips as they are');
	pg_assert_true($out['on'], 'the worn palette of one\'s own is drawn and marked');
}

// A template's pair card too narrow for both names on one line (the
// installer's two a row on a phone) puts the look's name under the
// palette's instead of cutting both ("Boots… Modern …").
function test_theme_picker_css_narrow_pair_card_wraps_names()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_theme_picker.src.css');
	$at = strpos($css, '.pgtp-grid-tpl .pgtp-name {');
	pg_assert_true($at !== false, 'the template group has its own name rule');
	$rule = substr($css, (int) $at, 120);
	pg_assert_contains('flex-wrap: wrap;', $rule);
	pg_assert_contains('row-gap: 0;', $rule);
}

// A look or palette card three a row (the drawer, the installer's column,
// a phone) is too narrow for names such as "Hap (tam yuvarlak)" or "Sıcak
// Tek Renk": the name wraps instead of ending in "…" with no way to read it.
function test_theme_picker_css_look_and_palette_names_wrap()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_theme_picker.src.css');
	$at = strpos($css, '.pgtp-card-look .pgtp-name strong,');
	pg_assert_true($at !== false, 'the look and palette cards have their own name rule');
	$rule = substr($css, (int) $at, 200);
	pg_assert_contains('.pgtp-card-pal .pgtp-name strong {', $rule);
	pg_assert_contains('white-space: normal;', $rule);
	pg_assert_contains('overflow-wrap: anywhere;', $rule);
}

// The fold's count reads as many looks and palettes as its "All" chips:
// it said "17 looks, 34 palettes" over chips reading "All 18" and "All 35",
// leaving out "No theme" and "Bootstrap", which the chips count.
function test_theme_picker_js_fold_count_matches_all_chips()
{
	$out = theme_picker_js_test_run(
		"var fake = function () { return { innerHTML: '', className: '', addEventListener: function () {}, querySelectorAll: function () { return []; }, appendChild: function () {} }; };\n"
		. "var doc = { createElement: fake };\n"
		. "var host = fake(); host.ownerDocument = doc;\n"
		. "var p = window.PGThemePicker.mount(host, { catalog: C, look: 'elegant', palette: 'terracotta', width: 'drawer', open: true, own: true, head: false, texts: { foldCount: '{looks}|{palettes}' } });\n"
		. "var h = p.element.innerHTML;\n"
		. "var fold = /pgtp-quiet\">(\\d+)\\|(\\d+)</.exec(h);\n"
		. "var all = function (kind) { var m = new RegExp('data-pgtp-chip=\"' + kind + '\" data-key=\"all\">[^<]*<span class=\"pgtp-seg-count\">(\\\\d+)').exec(h); return m ? +m[1] : -1; };\n"
		. "return { fold: fold ? [+fold[1], +fold[2]] : null, chips: [all('look'), all('palette')] };"
	);

	if ($out === null) {
		return;
	}

	pg_assert_true(is_array($out['fold']), 'the fold carries its count');
	pg_assert_true($out['chips'][0] > 0 && $out['chips'][1] > 0, 'the "All" chips carry their counts');
	pg_assert_same($out['chips'], $out['fold'], 'the fold counts what the "All" chips count');
}
