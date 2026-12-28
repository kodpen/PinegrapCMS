<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a site full of videos and galleries as its visitor meets it: a
 * carousel that plays by itself stands still under reduced motion and holds
 * while the keyboard is inside it (assets/js/pg_carousel_calm.js), a hero
 * video's pause button follows a video the browser stopped, the product
 * carousel names its pictures and its thumbnails take the keyboard, and the
 * full screen viewer speaks the site's language. The scripts run under Node;
 * on a machine without Node those halves are skipped.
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

// $script run by Node: its last line's JSON, null without Node.
function _test_video_gallery_node($script)
{
	if (trim((string) @shell_exec('node --version 2>&1')) === '' || !preg_match('/^v\d/', trim((string) @shell_exec('node --version 2>&1')))) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgvg');
	file_put_contents($file, $script);
	$out = (string) shell_exec('node ' . escapeshellarg($file) . ' 2>&1');
	@unlink($file);
	$got = json_decode(trim($out), true);
	pg_assert_true(is_array($got), 'the script runs: ' . substr($out, 0, 400));

	return $got;
}

function test_video_gallery_calm_script_comes_with_a_playing_carousel()
{
	$page = '<html><body><div class="carousel" data-bs-ride="carousel"></div></body></html>';
	$out = pg_carousel_calm_inject($page, '/pinegrap/assets/js/pg_carousel_calm.js?v=1');
	pg_assert_contains('<script src="/pinegrap/assets/js/pg_carousel_calm.js?v=1" defer></script>' . "\n" . '</body>', $out, 'before the body ends');
	pg_assert_same($out, pg_carousel_calm_inject($out, '/x.js'), 'once');

	foreach (array('<div class="carousel" data-bs-ride="false">', '<div class="carousel">', '<p>data-bs-ride="carousel"</p>') as $still) {
		pg_assert_same($still, pg_carousel_calm_inject($still, '/x.js'), 'nothing plays: ' . $still);
	}

	$content = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');
	pg_assert_contains('$content = pg_carousel_calm_inject($content);', $content, 'every page asks');
}

function test_video_gallery_calm_script_holds_the_carousel()
{
	$script = <<<'JS'
var reduced = REDUCED, change = null, on = {}, disposed = 0, made = [], ring = true;
var inside = { matches: function () { return ring; } };
var el = {
	ride: 'carousel',
	removeAttribute: function () { el.ride = null; },
	matches: function () { return el.ride !== null; },
	contains: function (n) { return n === inside; }
};
var document = {
	activeElement: null,
	querySelectorAll: function () { return el.ride !== null ? [el] : []; },
	addEventListener: function (n, f) { on[n] = f; }
};
function Carousel(node, options) { made.push(options); }
Carousel.getInstance = function () { return { dispose: function () { disposed++; } }; };
var mm = { get matches() { return reduced; }, addEventListener: function (n, f) { change = f; } };
var window = { matchMedia: function () { return mm; }, bootstrap: { Carousel: Carousel } };
JS;
	$after = <<<'JS'
var now = 100000; Date.now = function () { return now; };
function slides() { var stopped = false; on['slide.bs.carousel']({ target: el, preventDefault: function () { stopped = true; } }); return !stopped; }
var out = { ride: el.ride, free: slides() };
document.activeElement = inside; out.keyboard = slides();
on.keydown(); out.pressed = slides(); now += 500; out.later = slides();
ring = false; out.mouse = slides();
reduced = true; change();
out.turnedOn = [el.ride, disposed, made];
console.log(JSON.stringify(out));
JS;
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_carousel_calm.js');
	$got = _test_video_gallery_node(str_replace('REDUCED', 'false', $script) . "\n" . $source . "\n" . $after);

	if ($got === null) {
		return;
	}

	pg_assert_same('carousel', $got['ride'], 'it plays for a visitor who asked for nothing');
	pg_assert_true($got['free'], 'the timer turns it');
	pg_assert_false($got['keyboard'], 'not while the keyboard is inside it');
	pg_assert_true($got['pressed'], 'a key turns it');
	pg_assert_false($got['later'], 'the timer after it does not');
	pg_assert_true($got['mouse'], 'focus a mouse press left behind holds nothing');
	pg_assert_same(array(null, 1, array(array('ride' => false))), $got['turnedOn'], 'reduced motion turned on stops it, its buttons and swipe stay');

	$got = _test_video_gallery_node(str_replace('REDUCED', 'true', $script) . "\n" . $source . "\n" . $after);
	pg_assert_same(null, $got['ride'], 'under reduced motion it never starts');
}

// The browser pauses and starts a muted video by itself (battery saver, a
// tab in the background): the button says what the video does.
function test_video_gallery_pause_button_follows_the_browser()
{
	$script = <<<'JS'
function El(tag, attrs) {
	var el = this;
	el.tagName = tag; el.attrs = attrs; el.on = {}; el.paused = true;
	el.getAttribute = function (n) { return el.attrs[n] === undefined ? null : el.attrs[n]; };
	el.setAttribute = function (n, v) { el.attrs[n] = String(v); };
	el.addEventListener = function (n, f) { el.on[n] = f; };
	el.play = function () { el.paused = false; };
	el.pause = function () { el.paused = true; };
}
var video = new El('VIDEO', { 'data-pg-fx': 'autoplay', id: 'film' });
var btn = new El('BUTTON', { 'data-pg-video-toggle': '', 'aria-controls': 'film', 'aria-pressed': 'false' });
var document = {
	readyState: 'complete',
	querySelectorAll: function (sel) { return sel === '[data-pg-fx]' ? [video] : [btn]; },
	getElementById: function () { return video; },
	documentElement: { contains: function () { return true; }, clientHeight: 800, scrollHeight: 800 },
	addEventListener: function () {}
};
var window = {
	innerHeight: 800, pageYOffset: 0, addEventListener: function () {},
	requestAnimationFrame: function (f) { f(); },
	matchMedia: function () { return { matches: false, addEventListener: function () {} }; }
};
JS;
	$script .= "\n" . (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_fx.src.js') . "\n" . <<<'JS'
var out = [btn.attrs['aria-pressed']];
if (video.on.pause) video.on.pause();
out.push(btn.attrs['aria-pressed']);
if (video.on.play) video.on.play();
out.push(btn.attrs['aria-pressed']);
console.log(JSON.stringify(out));
JS;
	$got = _test_video_gallery_node($script);

	if ($got !== null) {
		pg_assert_same(array('false', 'true', 'false'), $got, 'playing, stopped by the browser, playing again');
	}
}

function test_video_gallery_product_pictures_have_names()
{
	$html = _render_content_html(array('contentType' => 'carousel', 'lightbox' => false, 'slides' => array('/a.jpg', '/b.jpg')), '');
	pg_assert_same(2, preg_match_all('/<div class="carousel-item[^>]*><img [^>]*alt="Image [12] of 2"/', $html), 'each slide is named');
	pg_assert_same(2, preg_match_all('/<button type="button" data-bs-target="#[^"]+" data-bs-slide-to="[01]"[^>]*><img [^>]*alt="Image [12] of 2"[^>]*><\/button>/', $html), 'each thumbnail is a button');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_civ_variants.js');
	pg_assert_same(2, substr_count($js, "alt=\"' + escAttr(texts[i] || imageLabel(i, gallery.length)) + '\""), 'and so after a variant is picked');
}

function test_video_gallery_viewer_words()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/lib/fancybox/fancybox.umd.js');

	foreach (pg_fancybox_words() as $key => $word) {
		pg_assert_true(preg_match('/\b' . $key . ':`/', $source) === 1, $key . ' is a key of the viewer');
		pg_assert_true($word !== '', $key . ' has a word');
	}

	$render = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	pg_assert_same(2, substr_count($render, 'names();window.Fancybox.bind("[data-fancybox]",opts);'), 'both binds take the words and the pictures\' names');
}
