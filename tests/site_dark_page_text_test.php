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
