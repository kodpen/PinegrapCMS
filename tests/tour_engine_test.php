<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the guided tour engine (assets/js/pg_tour.js and pg_tour.css):
 * every step is read out to a screen reader, the count and the dots leave
 * out steps that are passed over, Back never walks off the start, focus goes
 * back to a menu's toggle when the row that started the tour is hidden, the
 * Next button is readable and the bubble scrolls instead of leaving the
 * screen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function tour_engine_test_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_tour.js');
}

// The body of one function of the engine, up to the next one at the same depth.
function tour_engine_test_function($name)
{
	$source = tour_engine_test_source();
	$from = strpos($source, 'function ' . $name . '(');
	$to = ($from === false) ? false : strpos($source, "\n    function ", $from + 1);

	if ($from === false) {
		return '';
	}

	return ($to === false) ? substr($source, $from) : substr($source, $from, $to - $from);
}

// The declarations of one CSS rule, by its exact selector.
function tour_engine_test_rule($selector)
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_tour.css');

	if (!preg_match('/(?:^|\n)\s*' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/', $css, $match)) {
		return '';
	}

	return $match[1];
}

function test_tour_engine_bubble_is_described_and_announces_each_step()
{
	$build = tour_engine_test_function('build');

	pg_assert_contains("'aria-describedby'", $build, 'the bubble is described by its count and text, not named by its title only');
	pg_assert_contains('role="status"', $build, 'the bubble carries a polite status region');
	pg_assert_contains('aria-live="polite"', $build, 'the status region is polite');
	pg_assert_contains('data-part="status"', $build, 'the status region is one of the bubble parts');

	$show = tour_engine_test_function('show');

	pg_assert_contains('parts.status', $show, 'show() fills the status region, so a step reached with focus already on Next is still read out');
}

function test_tour_engine_count_and_dots_use_shown_steps_only()
{
	$show = tour_engine_test_function('show');

	pg_assert_false(strpos($show, 'steps.length') !== false, 'show() does not count steps that will be passed over');
	pg_assert_contains('shownSteps()', $show, 'show() counts and numbers only the steps that will show');

	$shown = tour_engine_test_function('shownSteps');

	pg_assert_contains('ruledOut(', $shown, 'a step ruled out by skipIf is not counted');
	pg_assert_contains('targetReady(', $shown, 'a step whose target is missing is not counted');
}

function test_tour_engine_back_is_hidden_without_an_earlier_shown_step()
{
	$show = tour_engine_test_function('show');

	pg_assert_false(strpos($show, '(index === 0)') !== false, 'Back is not hidden only on the first registered step');
	pg_assert_contains('position === 0', $show, 'Back is hidden on the first step that shows');

	$move = tour_engine_test_function('move');

	pg_assert_contains('shownSteps().indexOf(index) === 0', $move, 'Back and ArrowLeft do nothing on the first step that shows');
}

function test_tour_engine_go_to_turns_forward_at_the_start()
{
	$go = tour_engine_test_function('goTo');

	pg_assert_true((bool) preg_match('/if \(next < 0\) \{[^}]*direction = 1;/', $go), 'goTo() turns forward at the start instead of clamping to 0 and recursing for ever');
}

function test_tour_engine_focus_falls_back_to_the_menu_toggle()
{
	$back = tour_engine_test_function('focusBack');

	pg_assert_contains("closest('.menu')", $back, 'a row inside a menu hands focus to its menu');
	pg_assert_contains('[data-bs-toggle="menu"]', $back, 'focus goes to the toggle of that menu');
	pg_assert_contains('isConnected', $back, 'a row taken out of the page counts as gone');

	$finish = tour_engine_test_function('finish');

	pg_assert_contains('focusBack(', $finish, 'finish() returns focus through the fallback');
}

function test_tour_engine_next_button_uses_the_accent_ink()
{
	$rule = tour_engine_test_rule('.pg-tour-primary');

	pg_assert_contains('color: var(--pg-on-accent)', $rule, 'Next and Finish use the panel ink for filled accents');
	pg_assert_false(strpos($rule, '#fff') !== false, 'Next and Finish are not white on the light accent');
}

function test_tour_engine_bubble_scrolls_and_keeps_its_foot()
{
	$bubble = tour_engine_test_rule('.pg-tour-bubble');

	pg_assert_contains('max-height:', $bubble, 'the bubble never grows past the screen');
	pg_assert_false((bool) preg_match('/overflow(-[xy])?\s*:/', $bubble), 'the bubble itself does not clip, so its arrow stays visible');

	$body = tour_engine_test_rule('.pg-tour-body');

	pg_assert_contains('overflow-y: auto', $body, 'the count, title and text scroll inside the bubble');
	pg_assert_contains('class="pg-tour-body"', tour_engine_test_function('build'), 'the bubble wraps its words in the scrolling body');

	$foot = tour_engine_test_rule('.pg-tour-foot');

	pg_assert_contains('flex: none', $foot, 'the foot with Skip and Next keeps its height');
}

function test_tour_engine_centred_bubble_is_clamped_to_the_edge()
{
	$place = tour_engine_test_function('placeBubble');
	$paint = tour_engine_test_function('paint');

	pg_assert_false(strpos($place, 'Math.round((viewportHeight - height) / 2)') !== false, 'the centred fallback of placeBubble() never gets a negative top');
	pg_assert_false(strpos($paint, 'Math.round((viewportHeight - bubble.offsetHeight) / 2)') !== false, 'a centred step never gets a negative top');
}

function test_tour_engine_tab_ring_takes_step_text_that_scrolls()
{
	$key = tour_engine_test_function('onKey');

	pg_assert_contains("querySelectorAll('[tabindex=\"0\"], button:not([disabled])')", $key, 'Tab walks the step text while it scrolls (tabindex=0 from fitBody()) as well as the buttons');
}

// A tour that opens on its own after a click or a key reached the page put its
// click-swallowing layer under that click (#12594): it waits for a later visit.
function test_tour_engine_auto_start_yields_to_a_first_click()
{
	$source = tour_engine_test_source();

	pg_assert_contains("document.addEventListener('pointerdown', noteTouch, true);", $source, 'a press anywhere on the page is noted, in the capture phase');
	pg_assert_contains("document.addEventListener('keydown', noteTouch, true);", $source, 'a key is noted too');

	$note = tour_engine_test_function('noteTouch');

	pg_assert_contains('if (running) { return; }', $note, 'a press on a running tour is not a press on the screen');
	pg_assert_contains('Shift|Control|Alt|Meta', $note, 'a modifier key alone does not count');

	$first = tour_engine_test_function('beginFirstUnseen');

	pg_assert_true(strpos($first, 'if (touched) { return; }') !== false, 'the automatic start gives up once the page was touched');
	pg_assert_true(strpos($first, 'if (touched) { return; }') < strpos($first, 'next.ready()'), 'asked before every wait for ready(), so a click while the screen loads counts');

	$finish = tour_engine_test_function('finish');

	pg_assert_true(strpos($finish, 'touched = false;') !== false, 'presses on a watched tour do not hold back the next one');
	pg_assert_true(strpos($finish, 'touched = false;') < strpos($finish, 'beginFirstUnseen(0)'), 'cleared before the next one is asked for');

	pg_assert_false(strpos(tour_engine_test_function('begin'), 'touched') !== false, 'start() from the menu plays whatever was clicked before');
}

// Runs keyIsForTour() of the engine in Node against stand-in nodes; null when
// Node is not there.
function tour_engine_test_key_is_for_tour($cases)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$function = tour_engine_test_function('keyIsForTour');
	pg_assert_true($function !== '', 'the engine has keyIsForTour()');

	$script = "var document = { body: { id: 'body' }, documentElement: { id: 'html' } };\n"
		. "var bubble = { kids: ['next', 'skip', 'back', 'text'], contains: function (n) { return !!n && (this.kids.indexOf(n.id) !== -1); } };\n"
		. $function . "\n"
		. 'var nodes = { body: document.body, html: document.documentElement, none: null, doc: document };' . "\n"
		. 'var cases = ' . json_encode($cases) . ";\n"
		. 'console.log(JSON.stringify(cases.map(function (id) { return keyIsForTour(id in nodes ? nodes[id] : { id: id }, bubble); })));';

	$file = @tempnam(sys_get_temp_dir(), 'pgtour');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// Issue #15119: the tour read Enter and the arrow keys wherever they were
// pressed, so a person typing in a page field or pressing Enter on a page
// button got the tour's Next instead.  The tour takes a key only from its own
// bubble, or when nothing on the page has focus.
function test_tour_engine_leaves_keys_in_the_page_to_the_page()
{
	$cases = array('next', 'skip', 'text', 'body', 'html', 'none', 'doc', 'product_name', 'save_button');
	$got = tour_engine_test_key_is_for_tour($cases);

	if ($got === null) {
		return;
	}

	pg_assert_same(array(true, true, true, true, true, true, true, false, false), $got, 'bubble parts and an unfocused page are the tour\'s; a page field or button is not');

	$key = tour_engine_test_function('onKey');
	$guard = strpos($key, 'keyIsForTour(event.target, bubble)');
	$escape = strpos($key, "event.key === 'Escape'");
	$enter = strpos($key, "(event.key === 'Enter')) { event.preventDefault(); move(1)");

	pg_assert_true($guard !== false, 'onKey asks keyIsForTour() where the key was pressed');
	pg_assert_true(($guard !== false) && ($enter !== false) && ($guard < $enter), 'asked before Enter or an arrow is read as a move');
	pg_assert_true(($escape !== false) && ($guard !== false) && ($escape < $guard), 'Escape still closes the tour from anywhere');
}
