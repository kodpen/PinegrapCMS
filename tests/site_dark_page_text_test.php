<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a visitor whose page is dark reads in the parts that carry a colour of
 * their own: a reduced price and the price before it, the dates of an order's
 * timeline, a comment they liked (assets/css/pg_carousel_layout.css), and the
 * card fields Stripe draws in its frame (assets/js/payment_hosted.js).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The stylesheet with comments out and white space collapsed.
function site_dark_page_css()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_carousel_layout.css');

	return preg_replace('/\s+/', ' ', preg_replace('~/\*.*?\*/~s', '', $css));
}

// The declarations of a colour mode's block, which is for the screen alone:
// on paper the colours of a white page stay.
function site_dark_page_mode($mode)
{
	return preg_match('/@media screen \{.*?\[data-bs-theme=' . $mode . '\] \{([^}]*)\}/', site_dark_page_css(), $match) === 1 ? $match[1] : '';
}

// Contrast of two #rrggbb colours, the first drawn at the given opacity.
function site_dark_page_ratio($text, $ground, $opacity = 1.0)
{
	$light = array();
	$behind = sscanf($ground, '#%02x%02x%02x');

	foreach (array(sscanf($text, '#%02x%02x%02x'), $behind) as $at => $parts) {
		$sum = 0;

		foreach ($parts as $i => $part) {
			$part = ($at === 0) ? $part * $opacity + $behind[$i] * (1 - $opacity) : $part;
			$part /= 255;
			$sum += array(0.2126, 0.7152, 0.0722)[$i] * (($part <= 0.03928) ? $part / 12.92 : pow(($part + 0.055) / 1.055, 2.4));
		}

		$light[] = $sum + 0.05;
	}

	return max($light) / min($light);
}

function test_site_dark_page_reduced_price_reads()
{
	$css = site_dark_page_css();
	$dark = site_dark_page_mode('dark');

	pg_assert_contains('.pg-price-current { color: var(--pg-price-now, #198754); }', $css, 'the price now');
	pg_assert_contains('.pg-price-original { color: var(--pg-price-was, #dc3545);', $css, 'the price before');

	foreach (array('now' => array('success', 1.0), 'was' => array('danger', 0.85)) as $name => $role) {
		pg_assert_true(preg_match('/--pg-price-' . $name . ': var\(--bs-' . $role[0] . '-text-emphasis, (#[0-9a-f]{6})\);/', $dark, $match) === 1, $name . ' follows the palette on a dark page');
		pg_assert_true(site_dark_page_ratio($match[1], '#212529', $role[1]) >= 4.5, $name . ' reads on a dark page');
	}

	// A light section inside a dark page.
	pg_assert_contains('--pg-price-now: #198754; --pg-price-was: #dc3545;', site_dark_page_mode('light'), 'a light part keeps its colours');
}

function test_site_dark_page_order_dates_read()
{
	pg_assert_contains('.pg-ov-timeline-ts{color:var(--pg-order-date,#6c757d);', site_dark_page_css(), 'the date of a step');
	pg_assert_contains('--pg-order-date: var(--bs-secondary-color, #adb5bd);', site_dark_page_mode('dark'), 'dark');
	pg_assert_contains('--pg-order-date: #6c757d;', site_dark_page_mode('light'), 'a light part');
	pg_assert_true(site_dark_page_ratio('#adb5bd', '#212529') >= 4.5, 'reads');
}

// A palette's own colour can be as dark as the page (Onyx: #0b0b0f).
function test_site_dark_page_liked_comment_shows()
{
	pg_assert_contains('.pg-comment-like.pg-comment-liked{color:var(--pg-liked,var(--bs-primary))!important}', site_dark_page_css(), 'a liked comment');
	pg_assert_contains('--pg-liked: var(--bs-link-color, #6ea8fe);', site_dark_page_mode('dark'), 'dark: the colour of a link');
	pg_assert_contains('--pg-liked: var(--bs-primary);', site_dark_page_mode('light'), 'a light part');
}

// The inks of a page without a look, a palette or variables, comments out and
// white space collapsed.
function site_dark_page_inks()
{
	return preg_replace('/\s+/', ' ', preg_replace('~/\*.*?\*/~s', '', (string) @file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/themes/dark_text.css')));
}

// Bootstrap keeps the colours of a white page for its coloured words and
// outline buttons: 3.3 to 3.4:1 on the dark one.
function test_site_dark_page_coloured_words_read_without_a_palette()
{
	$css = site_dark_page_inks();

	pg_assert_true(strpos(ltrim($css), '@media screen {') === 0, 'for the screen alone: paper keeps the light colours');

	foreach (array('danger', 'success', 'primary', 'secondary') as $role) {
		pg_assert_true(preg_match('/:where\(\[data-bs-theme=dark\]\) \{[^}]*--pg-' . $role . '-ink: (#[0-9a-f]{6}); --pg-' . $role . '-ink-rgb: (\d+), (\d+), (\d+);/', $css, $match) === 1, $role . ' has an ink on a dark page');
		pg_assert_true(preg_match('/:where\(\[data-bs-theme=light\], \.bg-white, [^)]*\) \{[^}]*--pg-' . $role . '-ink: initial; --pg-' . $role . '-ink-rgb: initial;/', $css) === 1, $role . ' is taken back in a light part');
		pg_assert_same($match[1], vsprintf('#%02x%02x%02x', array_slice($match, 2)), $role . ' is one colour in both forms');

		foreach (array('#212529', '#2b3035') as $ground) {
			pg_assert_true(site_dark_page_ratio($match[1], $ground) >= 4.5, $role . ' reads on ' . $ground);
		}
	}
}

// Linked right after Bootstrap, a rule of the site's own (.text-danger,
// .btn-outline-secondary in its User Styles) comes later: it wins as long as
// no selector here weighs more than one class.
function test_site_dark_page_inks_leave_a_rule_of_the_site_in_charge()
{
	preg_match_all('/([^{};]+)\{/', site_dark_page_inks(), $match);
	$rules = 0;

	foreach ($match[1] as $selector) {
		$selector = trim($selector);

		if ($selector[0] === '@') {
			continue;
		}

		$rules++;
		pg_assert_true(preg_match('/^(:where\(.*\)|\.[a-z-]+)$/', $selector) === 1, $selector . ' weighs one class at most');
	}

	pg_assert_true($rules >= 8, 'the rules were read');
}

// Which page links the inks, and where.
function test_site_dark_page_inks_are_linked_after_bootstrap()
{
	$bootstrap = '<link rel="stylesheet" href="/pinegrap/lib/bootstrap/css/bootstrap.min.css?v=1">';
	$framework = array('bootstrap' => true);
	$page = '<html><head><stylesheet></stylesheet></head><body><p class="text-danger">x</p></body></html>';
	$linked = function ($content, $mode, $theme = '', $framework = array('bootstrap' => true)) use ($bootstrap) {
		list($after, $sheets) = pg_design_dark_text_place($content, $bootstrap . '<link rel="stylesheet" href="/site.css">', $theme, $framework, $mode);
		pg_assert_same($content, $after, 'the markup stays');
		return preg_match('~^' . preg_quote($bootstrap, '~') . '<link rel="stylesheet" id="pg-dark-text" href="[^"]*/themes/dark_text\.css\?v=\d+"><link rel="stylesheet" href="/site\.css">$~', $sheets) === 1;
	};

	foreach (array('light', 'dark', 'auto') as $mode) {
		pg_assert_true($linked($page, $mode), 'the mode ' . $mode . ': a visitor\'s own choice beats it');
	}

	pg_assert_true($linked(str_replace('<body>', '<body><button data-pg-theme-switcher="1">', $page), ''), 'a theme switcher');
	pg_assert_true($linked(str_replace('<body>', '<body><footer class="x" data-bs-theme="dark">', $page), ''), 'a dark section');
	pg_assert_true(!$linked($page, ''), 'a page that is never dark gets no request');
	pg_assert_true(!$linked(str_replace('<body>', '<body><style>[data-bs-theme="dark"] a{color:red}</style>', $page), ''), 'a rule is not a dark section');
	pg_assert_true(!$linked($page, 'dark', '<link rel="stylesheet" id="pg-theme-bridge" href="/b.css">'), 'the bridge has the inks');
	pg_assert_true(!$linked($page, 'dark', '', array('bootstrap' => false)), 'a design without Bootstrap');

	// The Bootstrap row of the assets panel, already in the head.
	list($content, $sheets) = pg_design_dark_text_place('<head>' . $bootstrap . '<link rel="stylesheet" href="/own.css"></head>', '', '', $framework, 'dark');
	pg_assert_same('', $sheets, 'the other stylesheets stay');
	pg_assert_true(preg_match('~bootstrap\.min\.css\?v=1"><link rel="stylesheet" id="pg-dark-text"[^>]*><link rel="stylesheet" href="/own\.css">~', $content) === 1, 'after that row');
}

// The designer's canvas and its Preview show the inks a page would have.
function test_site_dark_page_inks_are_on_the_canvas_and_in_the_preview()
{
	pg_assert_contains("'darkText'       => pg_design_theme_url('dark_text.css'),", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/design_themes.php'), 'the designer is told the address');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(strpos($js, "if (!want.length && th && th.darkText && _sdUsesBootstrap()) want.push({ id: 'pg-dark-text', url: th.darkText });") !== false, 'the canvas, on a Bootstrap design without the bridge');
	pg_assert_true(strpos($js, 'if (!_pvTheme && _pvThemes && _pvThemes.darkText && _sdUsesBootstrap()) {') !== false, 'the Preview, on the same designs');
}

// Stripe draws its labels in a frame of its own, near black on nothing.
// Skipped without Node.
function test_site_dark_page_card_fields_take_the_mode()
{
	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	if ($code !== 0) {
		return;
	}

	$script = <<<'JS'
var source = require('fs').readFileSync(process.argv[2], 'utf8');
var seen = [];

// [the page's mode, a nearer mode around the box, the page's mode afterwards]
[['light', null, 'light'], [null, null, null], ['dark', null, 'dark'], ['dark', 'light', 'dark'], ['dark', null, 'light'], ['light', null, 'dark']].forEach(function (c) {
    var mode = c[0], watch = null, row = { first: null, later: [] };
    var node = function (value) { return value() === null ? null : { getAttribute: value }; };
    var mount = { closest: function () { return c[1] !== null ? node(function () { return c[1]; }) : node(function () { return mode; }); } };
    var client = { publishable_key: 'pk_test_123', amount: 100, currency: 'try', payment_method_types: ['card'] };
    var form = {
        querySelector: function (selector) { return selector.indexOf('payment_token') > 0 ? { value: '' } : null; },
        querySelectorAll: function () { return []; },
        addEventListener: function () {}, contains: function () { return true; }
    };
    var box = {
        style: {}, parentNode: form,
        closest: function () { return form; },
        getAttribute: function () { return JSON.stringify({ driver: 'stripe', client: client }); },
        querySelector: function (selector) { return selector === '.pg-eo-hosted-card-element' ? mount : null; }
    };
    var win = {
        Stripe: function () {
            return { elements: function (options) {
                row.first = options.appearance || null;
                return { create: function () { return { mount: function () {} }; }, update: function (options) { row.later.push(options.appearance.theme); } };
            } };
        },
        MutationObserver: function (fn) { this.observe = function () { watch = fn; }; }
    };
    var doc = {
        readyState: 'complete', documentElement: {}, addEventListener: function () {},
        querySelectorAll: function (selector) { return selector === '[data-pg-payment-hosted]' ? [box] : []; }
    };
    new Function('window', 'document', source)(win, doc);
    mode = c[2];
    if (watch) { watch(); watch(); }
    seen.push(row);
});

console.log(JSON.stringify(seen));
JS;

	$file = tempnam(sys_get_temp_dir(), 'pgdark');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR . '/assets/js/payment_hosted.js') . ' 2>&1', $out, $code);
	unlink($file);

	$seen = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($seen), 'node ran: ' . implode("\n", $out));

	$night = array('theme' => 'night');
	pg_assert_same(array('first' => null, 'later' => array()), $seen[0], 'a light page as before');
	pg_assert_same(array('first' => null, 'later' => array()), $seen[1], 'a page without a mode as before');
	pg_assert_same(array('first' => $night, 'later' => array()), $seen[2], 'a dark page');
	pg_assert_same(array('first' => null, 'later' => array()), $seen[3], 'a light part of a dark page');
	pg_assert_same(array('first' => $night, 'later' => array('stripe')), $seen[4], 'switched to light, told once');
	pg_assert_same(array('first' => null, 'later' => array('night')), $seen[5], 'switched to dark');
}
