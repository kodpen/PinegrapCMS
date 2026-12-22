<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the flow of the System Status gauge: what the gauge hands the
 * script (includes/fn/health_gauge.php), the loader the screens print after
 * it, the script's and the stylesheet's place in their lists, and that the
 * script (assets/js/pg_health_flow.js) and its stylesheet
 * (assets/css/backend_health_flow.src.css) name the same canvases and the
 * same properties. What the script paints is checked on a sandbox.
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

// The loader prints the script's address.
foreach (array('OUTPUT_PATH' => '/', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap') as $health_gauge_flow_test_name => $health_gauge_flow_test_value) {
	if (!defined($health_gauge_flow_test_name)) {
		define($health_gauge_flow_test_name, $health_gauge_flow_test_value);
	}
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/page_status.php');

function health_gauge_flow_source($path)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path));
}

// The flow's stylesheet with its comments removed, so a word in a note
// never counts as a rule.
function health_gauge_flow_css()
{
	return (string) preg_replace('#/\*.*?\*/#s', '', health_gauge_flow_source('assets/css/backend_health_flow.src.css'));
}

function health_gauge_flow_check($group, $state)
{
	return array('group' => $group, 'key' => 'A check', 'state' => $state);
}

// Red flares for a failed check of the security group and for nothing else.
function test_health_gauge_flow_security_problem_is_a_failed_security_check()
{
	pg_assert_true(pg_system_status_security_problem(array(health_gauge_flow_check('server', 'ok'), health_gauge_flow_check('security', 'fail'))), 'one failed security check is enough');
	pg_assert_false(pg_system_status_security_problem(array(health_gauge_flow_check('security', 'warn'), health_gauge_flow_check('security', 'ok'), health_gauge_flow_check('security', 'info'))), 'a warning is not a problem');
	pg_assert_false(pg_system_status_security_problem(array(health_gauge_flow_check('server', 'fail'), health_gauge_flow_check('seo', 'fail'), health_gauge_flow_check('maintenance', 'fail'))), 'the other groups never count');
	pg_assert_false(pg_system_status_security_problem(array()), 'no checks');
	pg_assert_false(pg_system_status_security_problem(null), 'no list');
	pg_assert_false(pg_system_status_security_problem(array('fail', array('state' => 'fail'), array('group' => 'security'))), 'a check without its group or its state');
}

// Every group the checks are sorted into is one the function knows of: a
// renamed security group would end the red without a failing test.
function test_health_gauge_flow_security_group_is_named_as_the_checks_name_it()
{
	$source = health_gauge_flow_source('includes/fn/system_status.php');

	pg_assert_contains("\$group = 'security';", $source);
	pg_assert_contains("'group'   => \$group,", $source, 'every check carries its group');
}

function test_health_gauge_flow_dial_carries_the_score()
{
	pg_assert_contains('<div class="pg-health-dial" data-pg-health-score="44">', pg_health_gauge(44));
	pg_assert_contains('<div class="pg-health-dial" data-pg-health-score="73">', pg_health_gauge('73', 'dash'), 'a score read from a cache as text');
	pg_assert_contains('data-pg-health-score="0">', pg_health_gauge(-5), 'never under nothing');
	pg_assert_contains('data-pg-health-score="100">', pg_health_gauge(140), 'never over full');
}

// The failing check marks the dial; the bar itself is drawn as it is
// without one, so a browser without the script shows no red bar.
function test_health_gauge_flow_alert_marks_the_dial_and_nothing_else()
{
	foreach (array('classic', 'dash') as $palette) {

		$calm = pg_health_gauge(44, $palette);
		$alert = pg_health_gauge(44, $palette, true);

		pg_assert_false(strpos($calm, 'data-pg-health-alert') !== false, $palette . ': no mark without a failing check');
		pg_assert_same($calm, pg_health_gauge(44, $palette, false), $palette . ': no mark is the default');
		pg_assert_contains('<div class="pg-health-dial" data-pg-health-score="44" data-pg-health-alert="1">', $alert, $palette);
		pg_assert_same($calm, str_replace(' data-pg-health-alert="1"', '', $alert), $palette . ': the mark is the only difference');
	}
}

function test_health_gauge_flow_script_is_a_bundle_of_its_own()
{
	$bundles = pg_js_bundles();

	pg_assert_same(array('assets/js/pg_health_flow.js'), $bundles['assets/js/pg_health_flow.min.js'] ?? null);

	// Not a part of backend.min.js, which every panel screen loads: only a
	// screen with the gauge fetches it.
	foreach ($bundles as $bundle => $sources) {
		if ($bundle !== 'assets/js/pg_health_flow.min.js') {
			pg_assert_false(in_array('assets/js/pg_health_flow.js', $sources, true), 'not in ' . $bundle);
		}
	}
}

// The loader fetches the script once; printed again by a card drawn again,
// it only asks the script to look for the new dial.
function test_health_gauge_flow_loader()
{
	$loader = pg_health_gauge_flow_script();
	$urls = pg_js_bundle_urls('assets/js/pg_health_flow.min.js');

	pg_assert_true(count($urls) > 0, 'the bundle has an address');

	foreach ($urls as $url) {
		pg_assert_true((bool) preg_match('#^' . preg_quote(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY, '#') . '/assets/js/pg_health_flow(\.min)?\.js\?v=\d+$#', $url), $url . ' is versioned by its file\'s time');
	}

	pg_assert_contains('var urls = ' . json_encode(array_values($urls), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';', $loader);
	pg_assert_contains('if (window.PgHealthFlow) { window.PgHealthFlow.mount(); return; }', $loader, 'a card drawn again only asks for its dial');
	pg_assert_contains('if (window.pgHealthFlowWait) { return; }', $loader, 'never fetched twice');
	pg_assert_same(1, substr_count($loader, '<script>'), 'one script');
	pg_assert_same(1, substr_count($loader, '</script>'), 'closed once');

	// The gauge's markup is a function of the score alone: the address,
	// which changes with the file's time, is not in it.
	pg_assert_false(strpos(pg_health_gauge(44), 'pg_health_flow') !== false, 'the gauge carries no address');
	pg_assert_contains('window.PgHealthFlow = { mount: mount };', health_gauge_flow_source('assets/js/pg_health_flow.js'), 'what the loader calls');
}

function test_health_gauge_flow_screens_print_the_loader_after_the_gauge()
{
	pg_assert_contains("pg_health_gauge(\$health_score, 'classic', pg_system_status_security_problem(\$health_checks)) . pg_health_gauge_flow_script()", health_gauge_flow_source('includes/dashboard/widgets/widget_2.php'), 'widget 2');
	pg_assert_contains("pg_health_gauge(\$score, 'dash', pg_system_status_security_problem(\$checks)) . pg_health_gauge_flow_script()", health_gauge_flow_source('includes/dashboard/v2/page_status.php'), 'the System Status card');
}

function test_health_gauge_flow_card_marks_a_failed_security_check()
{
	$checks = json_decode((string) file_get_contents(__DIR__ . '/fixtures/health_gauge/checks.json'), true);

	$calm = pg_dashboard_v2_status(array('role' => 2), array('score' => 44, 'checks' => $checks), false, array());

	pg_assert_false(strpos($calm, 'data-pg-health-alert') !== false, 'checks of no security group: no mark');
	pg_assert_contains(pg_health_gauge(44, 'dash') . pg_health_gauge_flow_script(), $calm, 'the loader follows the gauge');

	foreach ($checks as $index => $check) {
		if ($check['state'] === 'fail') {
			$checks[$index]['group'] = 'security';
		}
	}

	$alert = pg_dashboard_v2_status(array('role' => 2), array('score' => 44, 'checks' => $checks), false, array());

	pg_assert_contains(pg_health_gauge(44, 'dash', true) . pg_health_gauge_flow_script(), $alert, 'a failed security check marks the dial');
}

function test_health_gauge_flow_stylesheet_is_a_source_of_the_panel_sheet()
{
	$lists = pg_asset_lists('css');

	pg_assert_true(in_array('assets/css/backend_health_flow.src.css', $lists['backend'], true), 'listed in css/backend.txt');
	pg_assert_contains('.pg-health-dial.is-flowing', pg_test_css_bundle_text('assets/css/backend.min.css'), 'its rules are in the sheet that is built');

	$css = health_gauge_flow_css();

	pg_assert_same(1, substr_count($css, '@layer custom {'), 'one block in the layer the panel\'s own rules are in');
	pg_assert_same(substr_count($css, '{'), substr_count($css, '}'), 'every block is closed');
	pg_assert_false(strpos($css, '@keyframes') !== false, 'the flow moves in its script, not in the sheet');
}

// The canvases lie over the dial and take no pointer; a frame on screen is
// what takes the SVG's bar away, never the script's mere arrival.
function test_health_gauge_flow_canvases_replace_the_bar_once_drawn()
{
	$css = health_gauge_flow_css();
	$js = health_gauge_flow_source('assets/js/pg_health_flow.js');

	pg_assert_true((bool) preg_match('/\.pg-health-flow\s*\{[^}]*position:\s*absolute;[^}]*inset:\s*0;[^}]*pointer-events:\s*none;/', $css), 'over the dial, out of the pointer\'s way');
	pg_assert_true((bool) preg_match('/\.pg-health-dial\.is-flowing > \.pg-health-layer-bloom,\s*\.pg-health-dial\.is-flowing > \.pg-health-layer-glow,\s*\.pg-health-dial\.is-flowing > \.pg-health-layer-halo,\s*\.pg-health-dial\.is-flowing \.pg-health-cells\s*\{\s*display:\s*none;\s*\}/', $css), 'the squares, their halo and the two glows give way');
	pg_assert_false((bool) preg_match('/is-flowing[^{}]*\.pg-health-(track|inner|layer-base|readout|score|label)/', $css), 'the groove, the hairline and the readout stay the SVG\'s');

	pg_assert_contains('canvas.className = "pg-health-flow pg-health-flow-" + name;', $js);
	pg_assert_contains('canvas.setAttribute("aria-hidden", "true");', $js, 'the SVG stays the image a screen reader meets');
	pg_assert_contains('this.dial.classList.add("is-flowing");', $js);
	pg_assert_contains('this.dial.classList.remove("is-flowing");', $js, 'a gauge that is dropped hands the bar back');

	// The four canvases, in paint order, each one styled or left alone on
	// purpose: the squares take no opacity of their own.
	preg_match_all('/canvasFor\(dial, "([a-z]+)", top\)/', $js, $made);
	pg_assert_same(array('bloom', 'glow', 'halo', 'cells'), $made[1]);

	foreach (array('bloom', 'glow', 'halo') as $layer) {
		pg_assert_true((bool) preg_match('/(^|\})\s*\.pg-health-flow-' . $layer . '\s*\{\s*opacity:\s*\.\d+;\s*\}/', $css), $layer . ' has its strength on a dark card');
	}

	pg_assert_false(strpos($css, '.pg-health-flow-cells') !== false, 'the squares are drawn at full strength');
	pg_assert_true((bool) preg_match('/html\[data-bs-theme="light"\] \.pg-health-flow-bloom\s*\{\s*display:\s*none;\s*\}/', $css), 'no bloom on a light card');
}

// Every strength the script reads from the dial is set for a dark card and
// again for a light one.
function test_health_gauge_flow_script_reads_what_the_stylesheet_sets()
{
	$css = health_gauge_flow_css();
	$js = health_gauge_flow_source('assets/js/pg_health_flow.js');

	preg_match_all('/"--pg-health-flow-([a-z]+)"/', $js, $read);
	$read = array_values(array_unique($read[1]));
	sort($read);

	pg_assert_same(array('alert', 'flare', 'floor', 'rim', 'shade'), $read);

	pg_assert_true((bool) preg_match('/(^|\})\s*\.pg-health-dial\s*\{([^}]*)\}/', $css, $dark), 'the dial\'s own block');
	pg_assert_true((bool) preg_match('/html\[data-bs-theme="light"\] \.pg-health-dial\s*\{([^}]*)\}/', $css, $light), 'the light card\'s block');

	foreach ($read as $name) {
		pg_assert_contains('--pg-health-flow-' . $name . ':', $dark[2], $name . ' on a dark card');
		pg_assert_contains('--pg-health-flow-' . $name . ':', $light[1], $name . ' on a light card');
	}

	// The bar's own colours are the ones the stylesheet already picks for
	// the theme, so the flow follows the score's band and the palette.
	pg_assert_contains('style.getPropertyValue("--pg-health-s" + (i + 1))', $js);
}

// The pace the owner set: 1.0 unit a second at a score of 10, 4.0 at 50 and
// 9.0 at 100, on one curve.
function test_health_gauge_flow_pace_follows_the_score()
{
	$js = health_gauge_flow_source('assets/js/pg_health_flow.js');

	pg_assert_true((bool) preg_match('#function speedFor\(score\) \{\s*return score \* score / (\d+) \+ score \* (\d+) / (\d+) \+ (\d+) / (\d+);\s*\}#', $js, $part), 'the curve as written');

	$pace = function ($score) use ($part) {
		return $score * $score / $part[1] + $score * $part[2] / $part[3] + $part[4] / $part[5];
	};

	foreach (array(10 => 1.0, 50 => 4.0, 100 => 9.0) as $score => $expected) {
		pg_assert_true(abs($pace($score) - $expected) < 0.000001, 'score ' . $score . ' flows at ' . $expected);
	}

	pg_assert_true($pace(0) > 0.3, 'an empty gauge still drifts');
}

// Red only for a marked dial; a still frame for reduced motion; the SVG
// where the system paints its own colours.
function test_health_gauge_flow_script_knows_when_not_to_run()
{
	$js = health_gauge_flow_source('assets/js/pg_health_flow.js');

	pg_assert_true((bool) preg_match('/this\.red = \(dial\.getAttribute\("data-pg-health-alert"\) === "1"\) \? [^;:]+ : 0;/', $js), 'no mark, no red');
	pg_assert_contains('window.matchMedia("(prefers-reduced-motion: reduce)")', $js);
	pg_assert_contains('if (running || still() || covered() || !gauges.length) {', $js, 'reduced motion and a covered page never start the loop');
	pg_assert_contains('window.matchMedia("(forced-colors: active)").matches', $js);
	pg_assert_contains('document.querySelectorAll(".pg-health-dial[data-pg-health-score]:not([data-pg-health-flow])")', $js, 'a dial is taken once');
	pg_assert_contains('new IntersectionObserver(', $js, 'a dial off screen is not drawn');
}
