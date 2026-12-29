<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the platform scripts a visual editor page gets from its markup:
 * pg_bs_tips_inject() adds assets/js/pg_bs_tips.js (Bootstrap tooltips and
 * popovers, and the tab holding the address's anchor) to a page holding
 * data-bs-toggle="tooltip", "popover", "tab", "pill" or "list", once,
 * before the last </body>; the editor's Preview asks the same table of
 * markers (_SD_PAGE_SCRIPTS in assets/js/style_designer.src.js) with the same
 * expression, and loads the framework's script only when the design's
 * Bootstrap JS row does not.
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

// The address the tests pass, so no software directory constant is needed.
function _test_page_scripts_src()
{
	return '/pinegrap/assets/js/pg_bs_tips.js?v=1';
}

// The source of the visual editor.
function _test_page_scripts_designer_js()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
}

// The body of one function of the editor's source, from its declaration to
// the next declaration at the same indent.
function _test_page_scripts_js_function($name)
{
	$js = _test_page_scripts_designer_js();
	$start = strpos($js, "\n    function " . $name . '(');
	if ($start === false) {
		return '';
	}
	$end = strpos($js, "\n    function ", $start + 1);
	return substr($js, $start, ($end === false ? strlen($js) : $end) - $start);
}

// The rows of _SD_PAGE_SCRIPTS: expression source => file.
function _test_page_scripts_js_rows()
{
	$js = _test_page_scripts_designer_js();
	$rows = array();
	if (!preg_match('~var _SD_PAGE_SCRIPTS = \[(.*?)\n    \];~s', $js, $m)) {
		return $rows;
	}
	preg_match_all("~\{ test: /(.+?)/[a-z]*, file: '([^']+)' \}~", $m[1], $all, PREG_SET_ORDER);
	foreach ($all as $row) {
		$rows[$row[1]] = $row[2];
	}
	return $rows;
}

function test_page_scripts_pattern_finds_tooltips_popovers_and_tabs()
{
	$hits = array(
		'<p data-bs-toggle="tooltip" title="x">',
		"<button data-bs-toggle='popover'>",
		'<a data-bs-toggle=tooltip>',
		'<span DATA-BS-TOGGLE = "Popover">',
		// Tabs: the script shows the one holding the address's anchor.
		'<button data-bs-toggle="tab" data-bs-target="#day-2">',
		'<a data-bs-toggle="pill" href="#b">',
		'<a data-bs-toggle="list" href="#c">',
	);
	foreach ($hits as $html) {
		pg_assert_true((bool) preg_match(pg_bs_tips_pattern(), $html), $html);
	}
	$misses = array(
		'<button data-bs-toggle="collapse">',
		'<a data-bs-toggle="dropdown">',
		'<p data-bs-toggle="tooltips">',
		'<p title="tooltip">',
		'<table data-bs-toggle="table">',
	);
	foreach ($misses as $html) {
		pg_assert_false((bool) preg_match(pg_bs_tips_pattern(), $html), $html);
	}
}

// The attribute the panel's Tooltip option prints is the one looked for.
function test_page_scripts_pattern_matches_the_renderers_tooltip()
{
	$attrs = _pg_node_title_attrs(array('tooltipEnabled' => true, 'tooltipTitle' => 'Hi'));
	pg_assert_contains('data-bs-toggle="tooltip"', $attrs);
	pg_assert_true((bool) preg_match(pg_bs_tips_pattern(), $attrs), 'the Tooltip option is found');
}

function test_page_scripts_inject_adds_one_deferred_script_before_the_last_body()
{
	$html = '<html><body><pre>&lt;/body&gt; </body></pre><button data-bs-toggle="popover">x</button></body></html>';
	$out = pg_bs_tips_inject($html, _test_page_scripts_src());

	pg_assert_same(1, substr_count($out, 'pg_bs_tips.js'));
	pg_assert_contains('<script src="' . _test_page_scripts_src() . '" defer></script>' . "\n" . '</body></html>', $out);
	pg_assert_same($out, pg_bs_tips_inject($out, _test_page_scripts_src()), 'a second call adds nothing');
}

function test_page_scripts_inject_leaves_a_page_without_tips()
{
	$html = '<html><body><button data-bs-toggle="collapse" title="Open">x</button></body></html>';
	pg_assert_same($html, pg_bs_tips_inject($html, _test_page_scripts_src()));
}

function test_page_scripts_inject_appends_without_a_body_tag()
{
	$html = '<p data-bs-toggle="tooltip" title="x">y</p>';
	$out = pg_bs_tips_inject($html, _test_page_scripts_src());
	pg_assert_same($html . '<script src="' . _test_page_scripts_src() . '" defer></script>' . "\n", $out);
}

// The Preview's table names files that exist, each added to the published
// page by a server step, and tests the tips with the server's expression.
function test_page_scripts_preview_table_mirrors_the_server()
{
	$rows = _test_page_scripts_js_rows();
	pg_assert_true(count($rows) >= 2, '_SD_PAGE_SCRIPTS rows are read');

	$server = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/designer.php')
		. (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/designer_fx.php')
		. (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/listen.php')
		. (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/site_push_block.php')
		. (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/place_list.php')
		. (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/course_blocks.php')
		. (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/turning_object.php');
	foreach ($rows as $file) {
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/' . $file), $file . ' exists');
		pg_assert_true(strpos($server, "'/" . $file) !== false || strpos($server, "'" . $file . "'") !== false, $file . ' is added by the server');
	}

	$php = pg_bs_tips_pattern();
	$body = substr($php, 1, strrpos($php, '/') - 1);
	pg_assert_same('assets/js/pg_bs_tips.js', isset($rows[str_replace("\\'", "'", $body)]) ? $rows[str_replace("\\'", "'", $body)] : null);
	pg_assert_same('assets/js/pg_theme_switcher.js', isset($rows['data-pg-theme-switcher']) ? $rows['data-pg-theme-switcher'] : null);

	// The "Listen" block's script, found with the server's expression.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/listen.php');
	$listen = pg_listen_pattern();
	$listen = substr($listen, 1, strrpos($listen, '/') - 1);
	pg_assert_same('assets/js/pg_listen.js', isset($rows[$listen]) ? $rows[$listen] : null, 'the Preview loads pg_listen.js with the server\'s expression');

	// The "Map of places" block's script, found with the server's expression.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/place_list.php');
	$map = pg_place_list_pattern();
	$map = substr($map, 1, strrpos($map, '/') - 1);
	pg_assert_same('assets/js/pg_map.js', isset($rows[$map]) ? $rows[$map] : null, 'the Preview loads pg_map.js with the server\'s expression');

	// The "Notify me" block's script, found with the server's expression.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_push_block.php');
	$push = pg_site_push_block_pattern();
	$push = substr($push, 1, strrpos($push, '/') - 1);
	pg_assert_same('assets/js/pg_site_push.js', isset($rows[$push]) ? $rows[$push] : null, 'the Preview loads pg_site_push.js with the server\'s expression');

	// The course blocks' script, found with the server's expression.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/course_blocks.php');
	$course = pg_course_blocks_pattern();
	$course = substr($course, 1, strrpos($course, '/') - 1);
	pg_assert_same('assets/js/pg_course.js', isset($rows[$course]) ? $rows[$course] : null, 'the Preview loads pg_course.js with the server\'s expression');
}

// The framework's script is the fallback for a page without the design's
// Bootstrap JS row, as on the published page: two copies toggle every
// dropdown and collapse twice per click. The tips come from the shared
// file, not from an inline start of the Preview's own.
function test_page_scripts_preview_loads_bootstrap_once()
{
	$fn = _test_page_scripts_js_function('_sdPreviewDocHtml');
	pg_assert_true($fn !== '', '_sdPreviewDocHtml is found');
	pg_assert_contains("f.meta === 'bootstrap-js'", $fn);
	pg_assert_contains('if (_pvFw.js && !_pvBsJsRow)', $fn);
	pg_assert_contains('_sdPageScriptFiles(html)', $fn);
	pg_assert_false(strpos($fn, 'new bootstrap.Tooltip') !== false, 'no inline tooltip start');
}

// Runs $steps after the Preview's document helpers (_sdPreviewDarkView(),
// _sdSetDarkThemeAttr(), _sdInsertBeforeBodyEnd(), _SD_ASSET_STAMP,
// _SD_PAGE_SCRIPTS, _sdPageScriptFiles()) with the editor script loaded
// from $script_src; the decoded JSON it prints, or null when Node is not
// installed (the test is skipped). Output that is not JSON fails the test
// and is shown: the extracted source ends in a comment, so $steps starts on
// a line of its own or it would be commented out and print nothing.
function _test_page_scripts_run($steps, $script_src = 'https://example.test/pinegrap/assets/js/style_designer.src.js?v=1700000000')
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}

	$source = _test_page_scripts_designer_js();
	$from = strpos($source, "\n    function _sdPreviewDarkView(");
	$to = ($from !== false) ? strpos($source, "\n    function _sdPreviewHarness(", $from) : false;
	pg_assert_true(($from !== false) && ($to !== false), 'the Preview helpers are found');
	if (($from === false) || ($to === false)) {
		return null;
	}

	$script = 'var document = { currentScript: { src: ' . json_encode($script_src) . ' }, baseURI: "https://example.test/pinegrap/" };'
		. substr($source, $from, $to - $from)
		. "\n" . $steps;

	$file = tempnam(sys_get_temp_dir(), 'pgpagescripts');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	$printed = implode("\n", $out);
	pg_assert_same(0, $code, $printed);

	$answer = json_decode($printed, true);
	pg_assert_true(($printed !== '') && (json_last_error() === JSON_ERROR_NONE), 'Node printed JSON: ' . (($printed === '') ? '(nothing)' : $printed));

	return $answer;
}

// The Preview's scripts go just before the page's own last </body>, also
// when the text before it holds letters whose lower case is longer: each
// "İ" is two code units lower-cased, and an index taken from a lower-cased
// copy cut the end tag apart (Bootstrap lost, "</body" shown as text).
function test_page_scripts_preview_inserts_before_the_last_body()
{
	$answer = _test_page_scripts_run(
		'var inj = "<script src=\"b.js\"></script>\n";'
		. 'console.log(JSON.stringify(['
		. '_sdInsertBeforeBodyEnd("<html><body><p>İSTANBUL İzmir İ</p></body></html>", inj),'
		. '_sdInsertBeforeBodyEnd("<html><body><pre>&lt;/body&gt;</pre><script>var s=\"</body>\";</script></BODY >\n</html>", inj),'
		. '_sdInsertBeforeBodyEnd("<p>İ</p>", inj)'
		. ']));'
	);
	if ($answer === null) {
		return;
	}

	pg_assert_same("<html><body><p>\u{130}STANBUL \u{130}zmir \u{130}</p><script src=\"b.js\"></script>\n</body></html>", $answer[0]);
	pg_assert_same("<html><body><pre>&lt;/body&gt;</pre><script>var s=\"</body>\";</script><script src=\"b.js\"></script>\n</BODY >\n</html>", $answer[1], 'the last end tag, in any case');
	pg_assert_same("<p>\u{130}</p><script src=\"b.js\"></script>\n", $answer[2], 'appended without an end tag');
	pg_assert_false(strpos(_test_page_scripts_js_function('_sdPreviewDocHtml'), 'toLowerCase()') !== false, 'no index from a lower-cased copy');
}

// The editor's dark view is written on <html>, where a theme switcher
// writes; on <body> too only when the page has no switcher (as on the
// canvas: Bootstrap's dark block then wins over the Themes panel's light
// block, whose `:root` also matches a dark <html>).
function test_page_scripts_preview_dark_view()
{
	$answer = _test_page_scripts_run(
		'console.log(JSON.stringify(['
		. '_sdPreviewDarkView("<html lang=\"tr\"><head></head><body class=\"x\"><p>a</p></body></html>"),'
		. '_sdPreviewDarkView("<html data-bs-theme=\"light\"><body data-bs-theme=\"light\"><button data-pg-theme-switcher=\"toggle\"></button></body></html>")'
		. ']));'
	);
	if ($answer === null) {
		return;
	}

	pg_assert_same('<html lang="tr" data-bs-theme="dark"><head></head><body class="x" data-bs-theme="dark"><p>a</p></body></html>', $answer[0]);
	pg_assert_same('<html data-bs-theme="dark"><body data-bs-theme="light"><button data-pg-theme-switcher="toggle"></button></body></html>', $answer[1], 'with a switcher <body> is left alone');
	pg_assert_contains('if (canvasDarkTheme) html = _sdPreviewDarkView(html);', _test_page_scripts_js_function('_sdPreviewDocHtml'));
}

// The platform scripts the Preview loads carry the editor's own ?v= stamp,
// so a copy cached before an upgrade is not run.
function test_page_scripts_preview_files_carry_the_editor_stamp()
{
	$answer = _test_page_scripts_run(
		'console.log(JSON.stringify([_sdPageScriptFiles("<div data-pg-theme-switcher=\"switch\"></div><a data-bs-toggle=\"popover\">x</a>"), _sdPageScriptFiles("<p>none</p>")]));'
	);
	if ($answer === null) {
		return;
	}
	pg_assert_same(array(
		'https://example.test/pinegrap/assets/js/pg_theme_switcher.js?v=1700000000',
		'https://example.test/pinegrap/assets/js/pg_bs_tips.js?v=1700000000',
	), $answer[0]);
	pg_assert_same(array(), $answer[1]);

	$bare = _test_page_scripts_run(
		'console.log(JSON.stringify(_sdPageScriptFiles("<a data-bs-toggle=\"tooltip\">x</a>")));',
		'https://example.test/pinegrap/assets/js/style_designer.src.js'
	);
	if ($bare !== null) {
		pg_assert_same(array('https://example.test/pinegrap/assets/js/pg_bs_tips.js'), $bare, 'no stamp, no ?v=');
	}
}

// The finished Preview document of $raw (a page markup) with the assets
// panel's $js_rows, built by _sdPreviewDocHtml() with the editor around it
// stubbed: the framework is Bootstrap from a CDN, no meta tags. $theme is what
// _sdThemeInUse() answers (null: the design has no theme file), $css_rows the
// panel's CSS rows.
function _test_page_scripts_preview_doc($raw, $js_rows, $theme = null, $css_rows = array())
{
	$fn = _test_page_scripts_js_function('_sdPreviewDocHtml');
	pg_assert_true($fn !== '', '_sdPreviewDocHtml is found');
	if ($fn === '') {
		return null;
	}

	return _test_page_scripts_run(
		$fn . "\n"
		. _test_page_scripts_js_function('_sdSetLookAttr') . "\n"
		. implode("\n", array_map('_test_page_scripts_js_function', array('_sdPathFill', '_sdSitePath', '_sdCanvasPageNames', '_sdPreviewPageNames'))) . "\n"
		. 'function _sdThemeWornLook() { return "organic"; }'
		. 'var _SD_OFFCANVAS_RESP = { pattern: /(?!)/, css: "" };'
		. 'var _SD_OVERLINE = { pattern: /(?!)/, css: "" };'
		. 'var canvasDarkTheme = false, location = { protocol: "https:", host: "example.test" }, window = { OUTPUT_PATH: "/" };'
		. 'function esc(s) { return String(s).replace(/&/g, "&amp;").replace(/"/g, "&quot;").replace(/</g, "&lt;"); }'
		. 'function _sdT(s) { return s; }'
		. 'function _sdMetaTagsEffective() { return []; }'
		. 'function _sdMetaTagAttr() { return "name"; }'
		. 'function _readAssetsFromFields() { return { cssFiles: ' . json_encode($css_rows) . ', jsFiles: ' . json_encode($js_rows) . ', gfFonts: [] }; }'
		. 'function _sdAssetsInPlay(list) { return (list || []).filter(function (f) { return f && f.enabled !== false; }); }'
		. 'function _sdFrameworkInfo() { return { css: "https://cdn.test/bootstrap.min.css", js: "https://cdn.test/bootstrap.bundle.min.js" }; }'
		. 'function _sdThemeHeadHtml() { return ""; } function _sdThemes() { return null; }'
		. 'function _sdThemeInUse() { return ' . json_encode($theme) . '; }'
		. 'function _sdIconsUrl() { return "https://cdn.test/bootstrap-icons.min.css"; }'
		. 'function _sdDocRtl() { return false; } function _sdDirSheet(h) { return h; } function _sdRtlSheet() { return ""; }'
		. 'function _sdIsBootstrapCssHref(h) { return /bootstrap(\.min)?\.css/.test(h || ""); }'
		. 'function _sdPreviewHarness() { return ""; }'
		. 'function _sdPreviewPlayHarness() { return ""; }'
		. 'console.log(JSON.stringify(_sdPreviewDocHtml({}, ' . json_encode($raw) . ')));'
	);
}

// One Bootstrap script per Preview: the assets panel's enabled Bootstrap JS
// row, or the framework's file when there is none (or it is switched off),
// never both. The marker scripts the page asks for come after it, deferred.
function test_page_scripts_preview_document_loads_one_bootstrap_bundle()
{
	$raw = '<html><head><meta charset="utf-8"></head><body><a data-bs-toggle="tooltip" title="x">y</a></body></html>';
	$row = array('type' => 'external-js', 'meta' => 'bootstrap-js', 'name' => 'Bootstrap JS', 'content' => 'https://cdn.test/own/bootstrap.bundle.js', 'enabled' => true);

	$with_row = _test_page_scripts_preview_doc($raw, array($row));
	if ($with_row === null) {
		return;
	}
	pg_assert_same(1, substr_count($with_row, 'bootstrap.bundle'), 'with the row: one bundle');
	pg_assert_contains('<script src="https://cdn.test/own/bootstrap.bundle.js"></script>', $with_row);
	pg_assert_same(1, substr_count($with_row, 'pg_bs_tips.js'), 'the tooltip marker loads the tips once');
	pg_assert_contains('<html data-pg-look="organic">', $with_row, 'the worn look is named on <html>');

	$row['enabled'] = false;
	foreach (array('without a row' => array(), 'with the row off' => array($row)) as $label => $rows) {
		$doc = (string) _test_page_scripts_preview_doc($raw, $rows);
		pg_assert_same(1, substr_count($doc, 'bootstrap.bundle'), $label . ': one bundle');
		pg_assert_contains('<script src="https://cdn.test/bootstrap.bundle.min.js"></script>', $doc);
		pg_assert_true(strpos($doc, 'pg_bs_tips.js') > strpos($doc, 'bootstrap.bundle.min.js'), $label . ': the tips after the framework');
	}
}

// The design's theme file is the last stylesheet of the Preview, as on the
// page; a design without one, or on a theme that is no .css file, gives the
// document without that line and nothing else changes.
function test_page_scripts_preview_document_loads_the_theme_file_last()
{
	$raw = '<html><head><meta charset="utf-8"><stylesheet></stylesheet></head><body><p>x</p></body></html>';
	$css = array(
		array('type' => 'external-css', 'meta' => '', 'name' => 'Own', 'content' => 'https://cdn.test/own.css', 'enabled' => true),
		array('type' => 'inline-css', 'meta' => '', 'name' => 'page.css', 'content' => '.a { color: red; }', 'enabled' => true),
		array('type' => 'inline-css', 'meta' => 'user-styles', 'name' => 'User Styles', 'content' => '.b { color: red; }', 'enabled' => true),
	);
	$theme = array('id' => 7, 'name' => 'theme-blue.css', 'url' => '/theme-blue.css', 'inherited' => false);

	$plain = _test_page_scripts_preview_doc($raw, array(), null, $css);
	if ($plain === null) {
		return;
	}
	$doc = (string) _test_page_scripts_preview_doc($raw, array(), $theme, $css);
	$line = '    <link rel="stylesheet" href="https://example.test/theme-blue.css">' . "\n";

	pg_assert_same(1, substr_count($doc, $line), 'the theme file is loaded once, by its full address');
	$head = substr($doc, 0, (int) strpos($doc, '</head>'));
	foreach (array('cdn.test/bootstrap.min.css', 'cdn.test/own.css', 'id="pg-page-css"', 'id="pg-user-styles"') as $before) {
		pg_assert_contains($before, $head);
		pg_assert_true(strpos($head, $before) < strpos($head, $line), $before . ' stands ahead of the theme file');
	}
	pg_assert_same($plain, str_replace($line, '', $doc), 'the rest of the document is the same');

	$theme['name'] = 'theme-blue';
	pg_assert_same($plain, _test_page_scripts_preview_doc($raw, array(), $theme, $css), 'a theme that is no .css file is not loaded, as on the canvas');
}

// A picture of the Prototype view kept from before is drawn again once the
// design has another theme file, or none.
function test_page_scripts_prototype_picture_key_names_the_theme_file()
{
	$fn = _test_page_scripts_js_function('_sdProtoPicInput');
	pg_assert_true($fn !== '', '_sdProtoPicInput is found');
	$keys = _test_page_scripts_run(
		$fn . "\n"
		. 'var canvasDarkTheme = false, theme = null, _sdProto = { pics: { gen: 1, prep: { a: { gen: 1, raw: "<p>x</p>" } } } };'
		. 'function _sdThemeInUse() { return theme; } function _pgPageByKey() { return null; } function _sdPreviewWidgetPayload() { return null; } function _sdProtoPicLook() { return ""; }'
		. 'var out = [null, { url: "/theme-blue.css" }, { url: "/theme-orange.css" }, null].map(function (t) { theme = t; return _sdProtoPicInput({ id: "a", key: "a" }, false).key; });'
		. 'console.log(JSON.stringify(out));'
	);
	if ($keys === null) {
		return;
	}
	pg_assert_same(3, count(array_unique($keys)), 'no theme and two themes: three keys');
	pg_assert_same($keys[0], $keys[3], 'the same choice, the same picture');
}

// A kept picture is drawn again once the look, the palette, a font or a
// stylesheet row its page loads changes; a script row, a row of another page
// or another page's markup leaves it, and the rows are read again only when
// one of the inputs changed.
function test_page_scripts_prototype_picture_key_follows_the_look()
{
	$code = '';
	foreach (array('_sdProtoPicInput', '_sdProtoPicLook', '_sdAssetPageRef', '_sdAssetOnPage', '_sdAssetsInPlay', '_sdGfHrefs') as $name) {
		$fn = _test_page_scripts_js_function($name);
		pg_assert_true($fn !== '', $name . ' is found');
		$code .= $fn . "\n";
	}
	$module = json_encode(dirname(__DIR__) . '/pinegrap/assets/js/pg_proto_hotspots.js');
	$out = _test_page_scripts_run(
		'var window = global.window = {}; (0, eval)(require("fs").readFileSync(' . $module . ', "utf8"));'
		. $code
		. 'var canvasDarkTheme = false, look = "", palette = "", reads = 0;'
		. 'var pages = { a: { key: "a", page_id: 1 }, b: { key: "b", page_id: 2 } }, active = pages.b;'
		. 'var _sdProto = { pics: { gen: 1, look: {}, prep: { a: { gen: 1, raw: "<p>a</p>" }, b: { gen: 1, raw: "<p>b</p>" } } } };'
		. 'var fields = { "sd-custom-css-field": { value: "[]" }, "sd-custom-js-field": { value: "[]" }, "sd-custom-fonts-field": { value: "[]" } };'
		. 'var document = { getElementById: function (id) { return fields[id] || null; } };'
		. 'function set(kind, rows) { fields["sd-custom-" + kind + "-field"].value = JSON.stringify(rows); }'
		. 'function _readAssetsFromFields() { reads++; return { cssFiles: JSON.parse(fields["sd-custom-css-field"].value), jsFiles: [], gfFonts: JSON.parse(fields["sd-custom-fonts-field"].value) }; }'
		. 'function _sdThemeInUse() { return null; } function _sdPreviewWidgetPayload() { return null; }'
		. 'function _pgPageByKey(k) { return pages[k] || null; } function _pgActivePage() { return active; }'
		. 'function _sdThemeWornLook() { return look; } function _sdThemeHeadHtml() { return look + "|" + palette; }'
		. 'function key(id) { return _sdProtoPicInput({ id: id, key: id, kind: "page" }, false).key; }'
		. 'var out = {}, was; function step(name, change) { was = [key("a"), key("b")]; change(); out[name] = [key("a") !== was[0], key("b") !== was[1]]; }'
		. 'var row = function (css, more) { return Object.assign({ name: "own.css", type: "css", content: css }, more || {}); };'
		. 'step("nothing", function () {});'
		. 'step("palette", function () { palette = "/ink.css"; });'
		. 'step("look", function () { look = "minimal"; });'
		. 'step("row", function () { set("css", [row("h1{color:red}")]); });'
		. 'step("row edited", function () { set("css", [row("h1{color:tan}")]); });'
		. 'step("font", function () { set("fonts", [{ family: "Lora" }]); });'
		. 'step("script", function () { set("js", [{ name: "own.js", type: "js", content: "var a;" }]); });'
		. 'step("row of page a", function () { set("css", [row("h1{color:tan}"), row("h2{color:red}", { pages: ["1"] })]); });'
		. 'step("row switched off", function () { set("css", [row("h1{color:tan}"), row("h2{color:red}", { pages: ["1"] }), row("h3{color:red}", { enabled: false })]); });'
		. 'step("canvas page", function () { active = pages.a; });'
		. 'step("markup of page b", function () { _sdProto.pics.prep.b.raw = "<p>c</p>"; });'
		. 'reads = 0; key("a"); key("b"); key("a"); out.reads = reads; out.long = key("a").length < 200;'
		. 'console.log(JSON.stringify(out));'
	);
	if ($out === null) {
		return;
	}
	foreach (array(
		'nothing' => array(false, false),
		'palette' => array(true, true),
		'look' => array(true, true),
		'row' => array(true, true),
		'row edited' => array(true, true),
		'font' => array(true, true),
		'script' => array(false, false),
		'row of page a' => array(true, false),
		'row switched off' => array(false, false),
		'canvas page' => array(false, false),
		'markup of page b' => array(false, true),
	) as $step => $changed) {
		pg_assert_same($changed, $out[$step], $step . ': which of the two pictures are drawn again');
	}
	pg_assert_same(0, $out['reads'], 'with nothing changed the rows are not read again');
	pg_assert_true($out['long'], 'the key holds a short name of the stylesheets, not their text');
}

// The names a published page gives a design's scripts stand in the Preview's
// head, as frontend.js does on the page: the same three files as on the
// canvas, in their order, ahead of every script of the design, whose linked
// files keep their own order at the end of the body.
function test_page_scripts_preview_gives_the_names_of_the_page()
{
	$raw = '<html><head><meta charset="utf-8"></head><body><p>x</p></body></html>';
	$js = function ($content, $type = 'external-js') {
		return array('type' => $type, 'name' => 'own', 'content' => $content);
	};
	$doc = _test_page_scripts_preview_doc($raw, array($js('var last = 1;', 'js'), $js('/jquery.min.js'), $js('{path}scripts.js')));
	if ($doc === null) {
		return;
	}
	preg_match_all('~<script src="([^"]+)"~', $doc, $m);
	$root = 'https://example.test/pinegrap/assets/';
	pg_assert_same(array(
		$root . 'lib/Jquery/jquery.min.js?v=1700000000',
		$root . 'lib/Jquery/ui/jquery-ui.min.js?v=1700000000',
		$root . 'js/pg_canvas_names.js?v=1700000000',
		'/jquery.min.js',
		'/scripts.js',
		'https://cdn.test/bootstrap.bundle.min.js',
	), $m[1], 'the names, then the files of the design, each once');
	pg_assert_true(strpos($doc, 'pg_canvas_names.js') < strpos($doc, '</head>'), 'the names are in the head');
	pg_assert_true(strpos($doc, '"/jquery.min.js"') > strpos($doc, '<p>x</p>'), 'the design\'s files are after the page');
	pg_assert_true(strpos($doc, 'var last = 1;') > strpos($doc, '"/scripts.js"'), 'inline code after the linked files');
}

// A design without a script gets no more files, unless a Custom HTML
// element on the page uses the name.
function test_page_scripts_preview_names_only_where_a_script_can_use_them()
{
	$page = function ($body) {
		return '<html><head><meta charset="utf-8"></head><body>' . $body . '</body></html>';
	};
	$none = _test_page_scripts_preview_doc($page('<p>x</p><script>var a = 1;</script>'), array());
	if ($none === null) {
		return;
	}
	pg_assert_false(strpos($none, 'pg_canvas_names.js') !== false, 'no script of the design uses a name');
	$own = _test_page_scripts_preview_doc($page('<script>software_$("p").hide();</script>'), array());
	pg_assert_same(1, substr_count((string) $own, 'pg_canvas_names.js'), 'a Custom HTML script uses it');
	pg_assert_true(strpos($own, 'pg_canvas_names.js') < strpos($own, 'software_$("p")'), 'and finds it');
}
