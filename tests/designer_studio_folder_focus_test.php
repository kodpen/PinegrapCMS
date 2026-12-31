<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Page Design Studio (assets/js/style_designer.src.js) on a
 * site in a subfolder and for its save buttons under the keyboard: "Preview
 * in a new window" writes the site's folder into an address once, and a
 * save keeps the focus on the button that started it while a second press
 * is turned down. The functions are cut out of the source and run under
 * Node; on a machine without Node those cases are skipped. The Publish
 * window's focus needs a browser: tests/js/designer_publish_focus.js.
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

// One function of the editor's source; '' when it is not there.
function _test_studio_focus_function($name)
{
	$source = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	$from = strpos($source, "\n    function " . $name . '(');
	$to = ($from === false) ? false : strpos($source, "\n    }\n", $from);

	return ($to === false) ? '' : substr($source, $from, $to + 7 - $from);
}

// The JSON a script prints under Node; null without Node.
function _test_studio_focus_run($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgstudio');
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// The preview document of $body on a site whose folder is $folder.
function _test_studio_focus_preview($folder, $body)
{
	return _test_studio_focus_run(
		_test_studio_focus_function('_sdPreviewDocHtml') . _test_studio_focus_function('_sdPathFill') . _test_studio_focus_function('_sdSitePath')
		. 'var canvasDarkTheme = false, location = { protocol: "https:", host: "example.test" }, window = { OUTPUT_PATH: ' . json_encode($folder) . ' };'
		. 'function esc(s) { return String(s); } function _sdT(s) { return s; }'
		. 'var _SD_OFFCANVAS_RESP = { pattern: /(?!)/, css: "" };'
		. 'var _SD_OVERLINE = { pattern: /(?!)/, css: "" };'
		. 'function _sdSetLookAttr(h) { return h; } function _sdThemeWornLook() { return ""; }'
		. 'function _sdMetaTagsEffective() { return []; } function _sdMetaTagAttr() { return "name"; }'
		. 'function _readAssetsFromFields() { return { cssFiles: [], jsFiles: [], gfFonts: [] }; }'
		. 'function _sdAssetsInPlay(l) { return l || []; }'
		. 'function _sdFrameworkInfo() { return { css: "https://cdn.test/b.css", js: "https://cdn.test/b.js" }; }'
		. 'function _sdThemeHeadHtml() { return ""; } function _sdThemes() { return null; } function _sdThemeInUse() { return null; } function _sdIconsUrl() { return "https://cdn.test/i.css"; }'
		. 'function _sdDocRtl() { return false; } function _sdDirSheet(h) { return h; } function _sdRtlSheet() { return ""; }'
		. 'function _sdIsBootstrapCssHref() { return false; }'
		. 'function _sdPreviewHarness() { return ""; } function _sdPreviewPlayHarness() { return ""; }'
		. 'function _sdPageScriptFiles() { return []; } function _sdPreviewPageNames() { return ""; } function _sdInsertBeforeBodyEnd(h) { return h; }'
		. 'console.log(JSON.stringify(_sdPreviewDocHtml({}, ' . json_encode('<html><head><meta charset="utf-8"></head><body>' . $body . '</body></html>') . ')));'
	);
}

function test_studio_preview_names_the_site_folder_once()
{
	$sites = array(
		'/shop/' => array(
			'/shop/about' => '/shop/about',
			'/shop/' => '/shop/',
			'/shop' => '/shop',
			'/shop?a=1' => '/shop?a=1',
			'/shop#top' => '/shop#top',
			'/shop/a (1).jpg' => '/shop/a (1).jpg',
			'/about' => '/shop/about',
			'/' => '/shop/',
			// Another path that begins with the folder's name.
			'/shop-a' => '/shop/shop-a',
			'/shop-a/b' => '/shop/shop-a/b',
			'/shopping' => '/shop/shopping',
			'/a/shop/b' => '/shop/a/shop/b',
			'/about?back=/shop/' => '/shop/about?back=/shop/',
		),
		'/a$1b/c/' => array(
			'/a$1b/c/x' => '/a$1b/c/x',
			'/a$1b/x' => '/a$1b/c/a$1b/x',
		),
		'/' => array(
			'/about' => '/about',
			'/' => '/',
			'/shop/about' => '/shop/about',
		),
	);

	foreach ($sites as $folder => $addresses) {
		$body = '';
		foreach (array_keys($addresses) as $address) {
			$body .= '<a href="' . $address . '">x</a><img src=\'' . $address . '\'>';
		}
		$doc = _test_studio_focus_preview($folder, $body);
		if ($doc === null) {
			return;
		}
		foreach ($addresses as $address => $wanted) {
			pg_assert_contains('<a href="https://example.test' . $wanted . '">x</a><img src=\'https://example.test' . $wanted . '\'>', $doc, $folder . ': ' . $address);
		}
		pg_assert_contains('<base href="https://example.test' . $folder . '">', $doc);
	}
}

function test_studio_preview_style_addresses_and_addresses_left_alone()
{
	$doc = _test_studio_focus_preview('/shop/', '<p style="background:url(/shop/a.png)"></p><p style="background:url(\'/b.png\')"></p>'
		. '<script src="//cdn.test/x.js"></script><a href="https://other.test/shop/">o</a><a href="about">r</a>');
	if ($doc === null) {
		return;
	}
	pg_assert_contains('url(https://example.test/shop/a.png)', $doc);
	pg_assert_contains("url('https://example.test/shop/b.png')", $doc);
	pg_assert_contains('src="//cdn.test/x.js"', $doc);
	pg_assert_contains('<a href="https://other.test/shop/">o</a><a href="about">r</a>', $doc);
}

// saveAjax() with stand-ins for what it calls. `press()` saves with the
// button; the request waits for `answer(reply)` (null: the network fails).
function _test_studio_focus_save($steps)
{
	$functions = '';
	foreach (array('_sdSaveButtonBusy', '_sdSaveRunning', 'saveAjax', '_saveAjaxImpl', '_sdSaveMoveNone', '_sdSaveReply', '_sdSaveRefusal', '_pgPublishHasSheet', '_pgPublishSheet') as $name) {
		$functions .= _test_studio_focus_function($name);
	}

	return _test_studio_focus_run($functions . <<<'JS'

var log = { sent: 0, refused: 0, toasts: [], disabled: 0, opened: 0 };
var body = {}, window = {}, answer = null;
var document = { body: body, activeElement: body, getElementById: function (id) { return id === 'sd-ajax-save' ? btn : { id: id, action: '/save' }; } };
var btn = {
	_off: false, attrs: {}, classes: {},
	get disabled() { return this._off; },
	// A browser takes the focus from a control that is disabled.
	set disabled(v) { this._off = v; if (v) { log.disabled++; if (document.activeElement === this) document.activeElement = body; } },
	setAttribute: function (k, v) { this.attrs[k] = v; }, removeAttribute: function (k) { delete this.attrs[k]; },
	focus: function () { document.activeElement = this; },
	classList: {
		add: function (c) { btn.classes[c] = 1; }, remove: function (c) { delete btn.classes[c]; },
		contains: function (c) { return !!btn.classes[c]; },
		toggle: function (c, on) { if (on) btn.classes[c] = 1; else delete btn.classes[c]; }
	}
};
function FormData() {} FormData.prototype.has = function () { return false; }; FormData.prototype.append = function () {}; FormData.prototype.set = function () {};
function fetch() {
	log.sent++;
	return new Promise(function (ok, no) {
		answer = function (reply) {
			if (reply === null) no(new Error('x')); else ok({ ok: true, status: 200, text: function () { return Promise.resolve(JSON.stringify(reply)); } });
			return new Promise(function (r) { setTimeout(r, 5); });
		};
	});
}
var none = function () {};
var _sharedLoadInFlight = 0, _collab = { mayEdit: true }, _pages = [], _sharedCache = {}, _sharedDirty = {}, _design = null,
	_activeKey = 'a', _styleBaseline = null, _pgSaveHold = {}, _sharedFlushPromise = null, _sdFormAnswersWord = [], _sdFormAnswersStop = {}, _sdChangedStop = {}, _suppressUnloadWarn = false, _sdSaveLost = null, _sdSaveMove = null;
var _sdCodeFlush = none, _sdLgCancel = none, _sdSharedCatchEdits = none, _sdAutosaveFlush = none, _sdSharedBasesHeld = none, _pgStyleAdopt = none, _sdLegacyRegionForget = none,
	_pgTabsAfterSave = none, _pgSentMark = function () { return {}; }, _pgChangedSince = function () { return { style: null, pages: [] }; }, _pgPageDirty = none, _pgPageByKey = none, _pgSaveRefused = function () { return []; }, _pgSaveHoldWith = function (hold) { return hold; }, _pgKeepUnsaved = none, _pgTemplateReplace = null, _pgTemplateReplaceApply = none, _pgPublishSaid = { warnings: [], notes: [] }, _sdSavedToast = none, _sdShowSaveMessages = none, _sdSaveComponentOnly = none, _pgPublishFocusKeep = none, _pgWaitingCount = function () { return 0; }, _pgWaitingText = none;
var _sdComponentOnly = function () { return false; }, _pgActiveIsDraft = function () { return true; }, _sdAutosaveSid = function () { return ''; },
	prepareFormData = function () { return true; }, _sdAutosaveStore = function () { return null; }, _sdIsContentLevel = function () { return false; },
	_sdSiteLegalAfterSave = function () { return Promise.resolve(); }, _pgSavedMessage = function () { return ''; }, _pgSavedViewUrl = function () { return ''; },
	_pgActivePage = function () { return null; }, _pgDesignOnSite = function () { return false; }, _pgDraftSavedText = function () { return "Saved."; }, _flushPendingOverlays = function (f) { f(); }, esc = String, _sdT = String,
	_pgTreeOf = function (p) { return p.tree; }, collectSharedIds = function (t, into) { t.forEach(function (i) { into[i] = 1; }); },
	_pgDraftsReady = function () { return true; }, _pgDraftsCanChange = function () { return true; }, _sdPartLoaded = function () { return false; },
	_sdSaveKey = function () { return 'k'; }, _sdPartUrls = function () { return false; }, _pgPublishRows = none, _pgTemplateReplaceApply = none;
var sdToast = function (t, k) { log.toasts.push(k); };
var PgDesignerPublish = window.PgDesignerPublish = { open: function () { log.opened++; } };
// The load disables the button and gives it back, as _updateSaveButtonState().
function prefetchShared(ids, cb) { btn.disabled = true; setTimeout(function () { ids.forEach(function (i) { _sharedCache[i] = {}; }); btn.disabled = false; cb(); }, 1); }
var press = function () { saveAjax({ button: btn, onError: function () { log.refused++; } }); return new Promise(function (r) { setTimeout(r, 5); }); };
var state = function () { return { focus: document.activeElement === btn, busy: btn.attrs['aria-disabled'] === 'true' && btn.attrs['aria-busy'] === 'true' && !!btn.classes.disabled && !!btn.classes['sd-saving'] }; };
(async function () {
	var seen = [];

JS
		. $steps . "\n\tconsole.log(JSON.stringify({ seen: seen, log: log }));\n})();\n");
}

function test_studio_save_keeps_the_focus_on_its_button()
{
	foreach (array('{ status: "success" }', '{ status: "error", message: "x" }', 'null') as $reply) {
		$ran = _test_studio_focus_save('btn.focus(); await press(); seen.push(state()); await answer(' . $reply . '); seen.push(state());');
		if ($ran === null) {
			return;
		}
		pg_assert_same(array('focus' => true, 'busy' => true), $ran['seen'][0], $reply . ': while it runs');
		pg_assert_same(array('focus' => true, 'busy' => false), $ran['seen'][1], $reply . ': once it is over');
		pg_assert_same(0, $ran['log']['disabled'], 'the button is never disabled');
	}
}

function test_studio_save_turns_a_second_press_down()
{
	$ran = _test_studio_focus_save('btn.focus(); await press(); await press(); await press(); _pgPublishSheet({ button: btn }); seen.push(state());'
		. 'await answer({ status: "success" }); await press(); seen.push(state()); await press();');
	if ($ran === null) {
		return;
	}
	pg_assert_same(2, $ran['log']['sent'], 'one request a save');
	pg_assert_same(3, $ran['log']['refused'], 'the caller of a refused save is told');
	pg_assert_same(array('info', 'info'), $ran['log']['toasts'], 'it is said once a save');
	pg_assert_same(0, $ran['log']['opened'], 'the Publish window does not open over a running save');
	pg_assert_same(array('focus' => true, 'busy' => true), $ran['seen'][1]);
}

// The other tabs' shared components are loaded first, which disables the
// save buttons.
function test_studio_save_gives_the_focus_back_after_the_components_load()
{
	$ran = _test_studio_focus_save('_pages = [{ tree: [7], access: "", key: "a" }]; var _pgPageDirty = function () { return false; }; btn.focus(); await press(); await press(); seen.push(state());');
	if ($ran === null) {
		return;
	}
	pg_assert_same(array(array('focus' => true, 'busy' => true)), $ran['seen']);
	pg_assert_same(1, $ran['log']['sent']);
}

function test_studio_publish_window_is_watched_before_it_opens()
{
	$sheet = _test_studio_focus_function('_pgPublishSheet');
	$keep = strpos($sheet, '_pgPublishFocusKeep(sheet);');
	pg_assert_true($keep !== false && $keep < strpos($sheet, 'PgDesignerPublish.open(bridge)'), 'the focus keeper is on first');
}
