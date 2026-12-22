<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the designer's per-element custom style model
 * (assets/js/pg_custom_style.js): the element's pgs- class, a new class,
 * the base rule read as the field shows it, the User Styles text after a
 * write (create, change, empty, before the class's @media rules, a refused
 * brace, an @ in a url, @media inside @supports), a split, the users of a class and the warnings. Run under Node
 * with pg_user_styles.js; skipped on a machine without Node.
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

// Runs $script with the model as C; returns what it prints as JSON, null
// without Node.
function designer_custom_style_run($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgcustom');

	if ($file === false) {
		return null;
	}

	$dir = PG_FUNCTIONS_DIR . '/assets/js';
	file_put_contents($file,
		"global.window = {};\n"
		. 'require(' . json_encode($dir . '/pg_user_styles.js') . ");\n"
		. 'var C = require(' . json_encode($dir . '/pg_custom_style.js') . ");\n"
		. $script
	);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	if ($code !== 0) {
		pg_assert_false(true, implode("\n", $out));

		return null;
	}

	return json_decode(implode("\n", $out), true);
}

function test_designer_custom_style_class()
{
	$r = designer_custom_style_run(
		'var seq = [0, 0, 0, 0, 0, 0, 0.99, 0.5, 0.5, 0.5, 0.5, 0.5], i = 0;'
		. 'console.log(JSON.stringify({'
		. '  of: C.classOf("btn pgs-a1b2c3 pgs-zzzzzz"), none: C.classOf("pgs-abc pg-x"),'
		. '  fresh: C.newClass(["pgs-aaaaaa"], function () { return seq[i++ % seq.length]; }),'
		. '  shape: C.CLASS_RE.test(C.newClass({})),'
		. '  users: C.users(["a pgs-x", "pgs-x", "", null, ["pgs-x"]], "pgs-x")'
		. '}));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same('pgs-a1b2c3', $r['of'], 'the first pgs- class');
	pg_assert_same('', $r['none'], 'six characters or nothing');
	pg_assert_same('pgs-9sssss', $r['fresh'], 'a taken class is drawn again');
	pg_assert_true($r['shape']);
	pg_assert_same(3, $r['users']);
}

function test_designer_custom_style_write()
{
	$r = designer_custom_style_run(
		'var o = {}, cls = "pgs-abc123";'
		. 'var base = "/* kept */\n.a { color: red }\n";'
		. 'o.create = C.write(base, cls, "color: blue\nmargin: 0 /* m */\nfont-family: a,\n  b\n");'
		. 'o.body = C.body(o.create, cls);'
		. 'o.change = C.write(o.create, cls, "padding: 1px;");'
		. 'o.empty = C.write(o.change, cls, "  ");'
		. 'o.emptyNone = C.write(base, cls, "");'
		. 'var media = ".a{}\n@media (min-width: 768px) { .pgs-abc123 { color: red; } }\n";'
		. 'o.media = C.write(media, cls, "color: blue");'
		. 'o.mediaBody = C.body(media, cls);'
		. 'o.brace = C.write(base, cls, "color: red } .b { color: blue") === base;'
		. 'o.braceInString = C.write("", cls, "content: \"}\"");'
		. 'o.badClass = C.write(base, "abc", "color: red") === base;'
		. 'o.split = C.split(o.change, cls, "pgs-zzz999");'
		. 'console.log(JSON.stringify(o));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same("/* kept */\n.a { color: red }\n\n.pgs-abc123 {\n  color: blue;\n  margin: 0; /* m */\n  font-family: a,\n  b;\n}\n", $r['create'], 'each declaration ends, a list over lines stays one');
	pg_assert_same("color: blue;\nmargin: 0; /* m */\nfont-family: a,\nb;", $r['body'], 'the field shows one line each');
	pg_assert_same("/* kept */\n.a { color: red }\n\n.pgs-abc123 {\n  padding: 1px;\n}\n", $r['change'], 'only the rule body changes');
	pg_assert_same("/* kept */\n.a { color: red }\n", rtrim($r['empty']) . "\n", 'an empty value removes the rule');
	pg_assert_same("/* kept */\n.a { color: red }\n", $r['emptyNone']);
	pg_assert_same(".a{}\n.pgs-abc123 {\n  color: blue;\n}\n\n@media (min-width: 768px) { .pgs-abc123 { color: red; } }\n", $r['media'], 'the base rule goes before the class\'s @media rules');
	pg_assert_same('', $r['mediaBody'], 'a rule inside @media is not the base rule');
	pg_assert_true($r['brace'], 'a brace is refused');
	pg_assert_same(".pgs-abc123 {\n  content: \"}\";\n}\n", $r['braceInString'], 'a brace inside a string is fine');
	pg_assert_true($r['badClass']);
	pg_assert_same($r['change'] . "\n.pgs-zzz999 {\n  padding: 1px;\n}\n", $r['split'], 'a split copies the rule');
}

// A line followed by a custom property whose name holds a digit or an
// underscore (`--space-2`, `--my_gap`) ends its declaration too.
function test_designer_custom_style_write_before_a_custom_property()
{
	$r = designer_custom_style_run(
		'var cls = "pgs-abc123";'
		. 'console.log(JSON.stringify({'
		. ' digit: C.write("", cls, "color: red\n--space-2: 8px\nmargin: 0"),'
		. ' under: C.write("", cls, "gap: 1rem\n--my_gap: 4px")'
		. '}));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(".pgs-abc123 {\n  color: red;\n  --space-2: 8px;\n  margin: 0;\n}\n", $r['digit'], 'the line before --space-2 gets its semicolon');
	pg_assert_same(".pgs-abc123 {\n  gap: 1rem;\n  --my_gap: 4px;\n}\n", $r['under'], 'the line before --my_gap gets its semicolon');
}

// The new base rule goes at the start of the outermost at-rule holding the
// class's first @media rule, never at an @ in a url, a string or a comment.
function test_designer_custom_style_at_rule_start()
{
	$r = designer_custom_style_run(
		'var o = {}, cls = "pgs-abc123";'
		. 'var url = ".a{}\n@media (min-width: 768px) {\n  .b { background: url(hero@2x.jpg); content: \"@\"; } /* @x */\n  .pgs-abc123 { color: red; }\n}\n";'
		. 'o.url = C.write(url, cls, "color: blue");'
		. 'var sup = ".a{}\n@supports (display: grid) {\n  @media (min-width: 768px) { .pgs-abc123 { color: red; } }\n}\n";'
		. 'o.sup = C.write(sup, cls, "color: blue");'
		. 'o.supBody = C.body(o.sup, cls);'
		. 'o.supAgain = C.write(o.sup, cls, "color: green");'
		. 'console.log(JSON.stringify(o));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(".a{}\n.pgs-abc123 {\n  color: blue;\n}\n\n@media (min-width: 768px) {\n  .b { background: url(hero@2x.jpg); content: \"@\"; } /* @x */\n  .pgs-abc123 { color: red; }\n}\n", $r['url'], 'an @ in a url, a string or a comment is not the at-rule start');
	pg_assert_same(".a{}\n.pgs-abc123 {\n  color: blue;\n}\n\n@supports (display: grid) {\n  @media (min-width: 768px) { .pgs-abc123 { color: red; } }\n}\n", $r['sup'], 'an @media inside @supports puts the rule before the @supports');
	pg_assert_same('color: blue;', $r['supBody'], 'the rule is read back');
	pg_assert_same(str_replace('blue', 'green', $r['sup']), $r['supAgain'], 'a second write changes the same rule');
}

// Split gives the element a copy of every rule of its class, the
// @media rule of each screen size too (a margin at MD, a width at LG):
// before, only the base rule was copied and the split element lost its
// per-size values.
function test_designer_custom_style_split_copies_the_sizes()
{
	$r = designer_custom_style_run(
		'var t = ".pgs-abc123 {\n  margin-top: 1rem;\n}\n\n@media (min-width: 768px) {\n  .pgs-abc123 {\n    margin-top: 3rem;\n    padding: 0;\n  }\n}\n";'
		. 'var only = "@media (min-width: 992px) {\n  .pgs-abc123 {\n    width: 50%;\n  }\n}\n";'
		. 'console.log(JSON.stringify({ both: C.split(t, "pgs-abc123", "pgs-zzz999"), only: C.split(only, "pgs-abc123", "pgs-zzz999") }));'
	);

	if ($r === null) {
		return;
	}

	$copy = "@media (min-width: 768px) {\n  .pgs-zzz999 {\n    margin-top: 3rem;\n    padding: 0;\n  }\n}\n";
	pg_assert_contains(".pgs-zzz999 {\n  margin-top: 1rem;\n}\n", $r['both'], 'the base rule');
	pg_assert_contains($copy, $r['both'], 'the MD rule');
	pg_assert_contains(".pgs-abc123 {\n    margin-top: 3rem;", $r['both'], 'the original stays');
	pg_assert_contains("@media (min-width: 992px) {\n  .pgs-zzz999 {\n    width: 50%;\n  }\n}\n", $r['only'], 'a class with no base rule');
}

// Split copies the rules the Options panel's states write on the class
// (Hover, Focus, Pressed, with their line fallbacks) and a pseudo-element's
// rule: before, the split element lost every state's look. A rule that
// reaches other elements (a descendant, a list with another selector) is
// not the element's own and stays alone.
function test_designer_custom_style_split_copies_the_states()
{
	$r = designer_custom_style_run(
		'var t = ".pgs-abc123 {\n  color: red;\n}\n\n.pgs-abc123:hover {\n  color: blue !important;\n}\n\n'
		. '.pgs-abc123:focus-visible:where(:not(.border-1, .border-2)) {\n  border-width: var(--bs-border-width) !important;\n}\n\n'
		. '.pgs-abc123::before {\n  content: \"*\";\n}\n\n.pgs-abc123:active {\n  \n}\n\n.pgs-abc123 .child {\n  color: green;\n}\n\n.pgs-abc123, .other {\n  margin: 0;\n}\n\n'
		. '@media (min-width: 768px) {\n  .pgs-abc123:active {\n    opacity: .5;\n  }\n}\n";'
		. 'console.log(JSON.stringify({ out: C.split(t, "pgs-abc123", "pgs-zzz999"), was: t }));'
	);

	if ($r === null) {
		return;
	}

	$out = $r['out'];
	pg_assert_same(0, strpos($out, $r['was']), 'the original rules stay as written');
	pg_assert_contains(".pgs-zzz999 {\n  color: red;\n}\n", $out, 'the base rule');
	pg_assert_contains(".pgs-zzz999:hover {\n  color: blue !important;\n}\n", $out, 'the Hover rule');
	pg_assert_contains(".pgs-zzz999:focus-visible:where(:not(.border-1, .border-2)) {\n  border-width: var(--bs-border-width) !important;\n}\n", $out, 'the Focus line fallback');
	pg_assert_contains(".pgs-zzz999::before {\n  content: \"*\";\n}\n", $out, 'a pseudo-element');
	pg_assert_contains("@media (min-width: 768px) {\n  .pgs-zzz999:active {\n    opacity: .5;\n  }\n}\n", $out, 'a state inside a screen size');
	pg_assert_true(strpos($out, "\n.pgs-zzz999:active {") === false, 'an empty rule is not copied');
	pg_assert_true(strpos($out, '.pgs-zzz999 .child') === false, 'a descendant rule is not copied');
	pg_assert_same(1, substr_count($out, '.other'), 'a rule listing another selector is not copied');
	pg_assert_true(strpos($out, ".pgs-zzz999:hover") < strpos($out, ".pgs-zzz999:focus-visible"), 'the copies keep the order of the rules');
}

function test_designer_custom_style_warnings()
{
	$r = designer_custom_style_run(
		'console.log(JSON.stringify([C.warnings("color: red !important"), C.warnings("a: b ! important; c: }"), C.warnings("/* { */ color: red"), C.warnings("")]));'
	);

	if ($r !== null) {
		pg_assert_same(array(array('important'), array('important', 'brace'), array(), array()), $r);
	}
}

// Where the field is off (_sdCustomStyleOff() in style_designer.js), with
// stand-ins for the widget and shared component lookups.
function test_designer_custom_style_off()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($source, 'function _sdCustomStyleOff(');
	pg_assert_true($from !== false, '_sdCustomStyleOff is in the designer');

	if ($from === false) {
		return;
	}

	$end = strpos($source, "\n    }\n", $from);
	$fn = substr($source, $from, $end - $from + 6);

	$r = designer_custom_style_run(
		'function _isInsideSystemWidget(n) { return n.w ? 7 : 0; }'
		. 'function _sdSharedOwnerOf(n) { return (n.w || n.s) ? 7 : 0; }'
		. $fn
		. 'console.log(JSON.stringify([_sdCustomStyleOff({ props: {} }), _sdCustomStyleOff({ type: "shared_ref", props: {} }),'
		. ' _sdCustomStyleOff({ props: {}, w: 1 }), _sdCustomStyleOff({ props: {}, s: 1 }), _sdCustomStyleOff(null)]));'
	);

	if ($r !== null) {
		pg_assert_same(array('', 'shared', 'widget', 'shared', 'none'), $r, 'a page element only; a widget is named before the shared component it is');
	}
}
