<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in the shared code editor facade
 * (assets/js/pg_code_editor.js): the parts are run under Node on the
 * bundled engine.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs a script under Node after the bundle (window.PgCM) and the facade's
// functions between `$from` and `$to` (both markers in the facade, `$to`
// left out). Prints the script's JSON; null when there is no Node,
// ['error' => …] when a part is not found or the script fails.
function code_editor_hunt_node($from, $to, $script)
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

	$facade = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_code_editor.js');
	$a = strpos($facade, $from);
	$b = ($a !== false) ? strpos($facade, $to, $a) : false;

	if ($b === false) {
		return array('error' => 'the part of the facade was not found');
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgcodehunt');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'global.window = global;' . "\n"
		. '(0, eval)(require("fs").readFileSync(' . json_encode(PG_FUNCTIONS_DIR . '/assets/lib/code_editor/cm6.bundle.js') . ', "utf8"));' . "\n"
		. substr($facade, $a, $b - $a) . "\n"
		. $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	if ($code !== 0) {
		return array('error' => implode("\n", $out));
	}

	return json_decode(implode("\n", $out), true);
}

// The syntax lint's marks for each [language, text]: the facade's
// _syntaxLinter() with the engine's linter() replaced by one that hands
// back the check itself, run on a plain state.
function code_editor_hunt_lint($docs)
{
	return code_editor_hunt_node('    // ── Language ──', '    // ── Tracked ranges and locks', '
var cm = {}; for (var k in PgCM) cm[k] = PgCM[k];
cm.lint = { linter: function (check) { return check; } };
var docs = ' . json_encode($docs) . ';
Promise.all(docs.map(function (d) {
	var lang = d[0];
	var state = PgCM.state.EditorState.create({ doc: d[1], extensions: [_languageExtension(cm, lang)] });
	return Promise.resolve(_syntaxLinter(cm, lang, null)({ state: state })).then(function (marks) {
		return marks.map(function (m) { return [m.from, m.to]; });
	});
})).then(function (all) { console.log(JSON.stringify(all)); });
');
}

// PHP code is shown with the HTML grammar, which reads "<?php" as a
// processing instruction that must be closed. PHP leaves the closing
// tag out at the end of a file, and a Dynamic Region's code keeps its
// opening tag (prepare_for_eval() takes it off), so such a field was marked
// red at its first character. An instruction left open at the end is not
// marked; a real error before it still is.
function test_code_editor_lint_takes_a_php_tag_left_open_at_the_end()
{
	$result = code_editor_hunt_lint(array(
		array('html', "<?php\n\$a = 1;\nif (\$a < 2) { echo \"<b>x</b>\"; }\n"),
		array('html', "<div>\n<?= \$title;\n"),
		array('html', "<?php if (\$a): ?>\n<p>x</p>\n<?php endif ?>"),
		array('html', "<div class=\"a\n<?php echo 1;"),
		array('html', '<!-- open comment'),
	));

	if ($result === null) {
		return;
	}

	pg_assert_false(isset($result['error']), isset($result['error']) ? $result['error'] : 'ran');
	pg_assert_same(array(), $result[0], 'a PHP file without its closing tag');
	pg_assert_same(array(), $result[1], 'a short echo tag left open after markup');
	pg_assert_same(array(), $result[2], 'closed PHP tags');
	pg_assert_true(count($result[3]) > 0, 'an attribute left open before the tag is still marked');
	pg_assert_true(count($result[4]) > 0, 'a comment left open is still marked');
}

// A layout prints attributes from PHP. The HTML grammar takes a PHP block
// between a tag's attributes for markup and ends the tag there with an
// error, so the check reads the tag with such blocks blanked out.
function test_code_editor_lint_takes_php_inside_a_tag()
{
	$texts = array(
		'<form <?=$attributes?>>x</form>',
		'<option value="1"<?php if ($a): ?> selected<?php endif ?>>x</option>',
		'<option<?=$selected?>>x</option>',
		'<input type=<?=$type?> name="a">',
		'<br <?=$a?>/>',
		'<h<?=$n?>>x</h<?=$n?>>',
		'<<?=$tag?> class="a">x</<?=$tag?>>',
		'<a title="<?=h("x > y")?>" <?=$b?>>x</a>',
		'<div data-<?=$k?>="v" <?php if ($a->b < 2) { ?>class="c"<?php } ?>>x</div>',
		'<div <?=$a?> style="width:<?=$w?>px" onclick="go(<?=$i?>)">x</div>',
		"<div\n\t<?php if (\$a): ?>\n\tid=\"b\"\n\t<?php endif ?>\n>x</div>",
		'<script <?=$a?>>if (a<b) {}</script><p <?=$b?>>x</p>',
		'<!-- <a <?=$x?> --><p <?=$b?>>x</p>',
	);
	$result = code_editor_hunt_lint(array_map(function ($text) { return array('html', $text); }, $texts));

	if ($result === null) {
		return;
	}

	pg_assert_false(isset($result['error']), isset($result['error']) ? $result['error'] : 'ran');

	foreach ($texts as $i => $text) {
		pg_assert_same(array(), $result[$i], $text);
	}
}

// A real fault stays marked, at its own place, also in the tag that holds
// the PHP block and after it.
function test_code_editor_lint_marks_a_real_fault_beside_php_in_a_tag()
{
	$result = code_editor_hunt_lint(array(
		array('html', '<p <b>x</p>'),
		array('html', '<p <?=$a?> <b>x</p>'),
		array('html', '<form <?=$a?> class="x>y</form>'),
		array('html', '<p class="a <?=$a?>>x</p>'),
		array('html', '<p <?=$a?>>x</p><!-- open'),
	));

	if ($result === null) {
		return;
	}

	pg_assert_false(isset($result['error']), isset($result['error']) ? $result['error'] : 'ran');
	pg_assert_same(array(array(3, 4)), $result[0], 'a tag opened inside a tag');
	pg_assert_same(array(array(11, 12)), $result[1], 'a tag opened inside a tag, after a PHP block');
	pg_assert_same(31, $result[2][0][0] ?? null, 'an attribute left open after a PHP block: marked at the end');
	pg_assert_same(25, $result[3][0][0] ?? null, 'an attribute left open before a PHP block: marked at the end');
	pg_assert_same(25, $result[4][0][0] ?? null, 'a comment left open after a PHP block: marked at the end');
}

// XML and SVG close an element with "/>"; in HTML "<x/>" is a tag left
// open, so the parent's close tag was marked. A tag an XML text leaves open
// is still marked, and HTML keeps its own reading.
function test_code_editor_lint_reads_self_closing_tags_in_xml()
{
	$sitemap = "<url>\n  <loc>https://example.com/en/</loc>\n"
		. '  <xhtml:link rel="alternate" hreflang="tr" href="https://example.com/tr/"/>' . "\n"
		. '  <xhtml:link rel="alternate" hreflang="en" href="https://example.com/en/"/>' . "\n</url>";
	$result = code_editor_hunt_lint(array(
		array('xml', $sitemap),
		array('xml', '<?xml version="1.0"?><svg viewBox="0 0 1 1"><style>a{}</style><g><path d="M0 0"/></g></svg>'),
		array('xml', '<url><loc>a</url>'),
		array('xml', '<url><loc a="b>a</loc></url>'),
		array('html', '<section><div/></section>'),
		array('html', $sitemap),
	));

	if ($result === null) {
		return;
	}

	pg_assert_false(isset($result['error']), isset($result['error']) ? $result['error'] : 'ran');
	pg_assert_same(array(), $result[0], 'a sitemap entry with hreflang alternates');
	pg_assert_same(array(), $result[1], 'an SVG with a prolog and a style');
	pg_assert_same(array(array(11, 12)), $result[2], 'an element left open');
	pg_assert_true(count($result[3]) > 0, 'an attribute left open');
	pg_assert_true(count($result[4]) > 0, 'HTML reads <div/> as a tag left open');
	pg_assert_true(count($result[5]) > 0, 'the same text as HTML');
}

// The facade keeps XML and SVG apart from HTML, and everything but the
// parse stays HTML's.
function test_code_editor_xml_is_a_language_of_its_own()
{
	$result = code_editor_hunt_node('    var LANGUAGES = {', '    // ── Completion ──', '
console.log(JSON.stringify(["xml", "SVG", "html", "htmlmixed", "php", ""].map(function (l) { return [_normLanguage(l), _baseLanguage(_normLanguage(l))]; })));
');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(array('xml', 'html'), array('xml', 'html'), array('html', 'html'), array('html', 'html'), array('html', 'html'), array('html', 'html')), $result, 'the language and the one its completions come from');
	pg_assert_contains("'additional_sitemap_content', 'code_type' => 'xml')", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/seo.php'), 'the sitemap field is XML');
}

// The File Manager's file window opens .xml and .svg as XML and .html as
// HTML; a file with no grammar of its own is text, which is not checked.
function test_code_editor_file_window_opens_xml_as_xml()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
	$from = strpos($source, 'function pg_explorer_editor_language(');
	$to = ($from !== false) ? strpos($source, "\n}\n", $from) : false;

	pg_assert_true($to !== false, 'the function is found');

	if ($to === false) {
		return;
	}

	$language = eval('return function ($extension) ' . substr($source, strpos($source, '{', $from), $to + 2 - strpos($source, '{', $from)) . ';');

	pg_assert_same(array('xml', 'xml', 'html', 'html', 'css', 'json', 'text'), array_map($language, array('xml', 'svg', 'html', 'htm', 'css', 'json', 'md')), 'the languages by extension');
}
