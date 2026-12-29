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

// The dots beside the buttons left no room for words longer than the English
// ones: in Spanish the forward button stood 17 px past the card's text.
function test_tour_engine_foot_has_room_for_long_button_words()
{
	$foot = tour_engine_test_rule('.pg-tour-foot');
	$dots = tour_engine_test_rule('.pg-tour-dots');

	pg_assert_contains('flex-wrap: wrap', $foot, 'buttons too long for one row wrap inside the card');
	pg_assert_contains('flex: 0 0 100%', $dots, 'the dots take a row of their own');
	pg_assert_contains('order: -1', $dots, 'the dots stand above the buttons, which share the next row');
	pg_assert_contains('margin-inline-start: auto', tour_engine_test_rule('.pg-tour-foot [data-part="back"]'), 'Back and the forward button end where the text ends');
}

// A drawing's fixed width won over the phone rule, and the ring of a centred
// step's parked cut-out showed in the screen's corner.
function test_tour_engine_phone_card_with_a_drawing_and_parked_ring()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_tour.css');
	$fixed = strpos($css, '.pg-tour-bubble:has(.pg-tour-art) { width: 360px; }');
	$phone = strpos($css, '.pg-tour-bubble:has(.pg-tour-art) { width: auto; }');

	pg_assert_true(($fixed !== false) && ($phone !== false) && ($phone > $fixed), 'on a phone the sheet runs from edge to edge with a drawing too');

	$paint = tour_engine_test_function('paint');

	pg_assert_contains("hole.style.left = '-20px'", $paint, 'a centred step parks the ring past the left edge');
	pg_assert_contains("hole.style.top = '-20px'", $paint, 'a centred step parks the ring past the top edge');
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

// Runs named functions of the engine in Node with a prelude and prints the
// JSON of one expression; null when Node is not there.
function tour_engine_test_node($functions, $prelude, $expression)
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

	$script = $prelude . "\n";

	foreach ($functions as $name) {
		$function = tour_engine_test_function($name);
		pg_assert_true($function !== '', 'the engine has ' . $name . '()');
		$script .= $function . "\n";
	}

	$script .= 'console.log(JSON.stringify(' . $expression . '));';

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

// On the first visit to the dashboard the "What is this site for?" dialog is
// open when the frame tour asks to start.  A Bootstrap 6 dialog sits in the
// top layer and makes the page inert, so the tour ran unseen behind it, took
// the Escape meant for the dialog and was then written down as watched.
function test_tour_engine_auto_start_waits_out_an_open_dialog()
{
	$prelude = "var open = []; var document = { querySelector: function (s) { return open.length ? { s: s } : null; } };";
	$got = tour_engine_test_node(array('dialogOpen'), $prelude, '[dialogOpen(), (open = [1], dialogOpen())]');

	if ($got !== null) {
		pg_assert_same(array(false, true), $got, 'an open dialog or drawer is noticed');
	}

	$open = tour_engine_test_function('dialogOpen');

	pg_assert_contains('dialog[open]:not(.hiding)', $open, 'a Bootstrap 6 dialog or drawer that is open and not closing counts');

	$first = tour_engine_test_function('beginFirstUnseen');
	$ask = strpos($first, 'dialogOpen()');

	pg_assert_true($ask !== false, 'the automatic start asks whether a dialog is open');
	pg_assert_true(($ask !== false) && ($ask < strpos($first, 'begin(next)')), 'and asks it before the tour begins');
	pg_assert_false(strpos(tour_engine_test_function('begin'), 'dialogOpen') !== false, 'Interface tour and Watch the tour still play at once');
}

// A step change waits 300 ms for the scroll before it paints and focuses
// Next, and a step with before() waits for its callback.  Escape in that time
// closed the tour, then the late callback painted it again and pulled focus
// onto the hidden Next button: focus ended on the page body instead of the
// My Menu toggle the tour gave it back to.
function test_tour_engine_late_step_callbacks_do_nothing_after_the_tour_moved_on()
{
	$show = tour_engine_test_function('show');

	pg_assert_true((bool) preg_match('/var reveal = function \(\) \{\s*if \(\(!running\) \|\| \(visit !== turn\)\) \{ return; \}/', $show), 'a late reveal() of a closed tour or a left step does nothing');

	$go = tour_engine_test_function('goTo');

	pg_assert_contains('var turn = ++visit;', $go, 'every landing is numbered');
	pg_assert_contains('if ((!running) || (visit !== turn)) { return; }', $go, 'a before() that calls back late does not show its step after the tour moved on');

	pg_assert_contains('visit++;', tour_engine_test_function('finish'), 'closing the tour turns every pending callback stale');
}

// The cut-out was clamped at the left and top only, with its width kept, so a
// control at the edge of the screen (the bar across the top, the menu down the
// left) had its ring drawn outside the screen on two or three sides.
function test_tour_engine_ring_stays_inside_the_screen()
{
	$got = tour_engine_test_node(array('ringBox'), 'var RING = 4;', '[ringBox({left: 0, top: 0, right: 390, bottom: 48}, 2, 390, 844), ringBox({left: 100, top: 100, right: 200, bottom: 140}, 6, 1440, 900)]');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('left' => 4, 'top' => 4, 'width' => 382, 'height' => 46, 'right' => 386, 'bottom' => 50), $got[0], 'the bar across the top keeps its ring inside a 390 px screen');
	pg_assert_same(array('left' => 94, 'top' => 94, 'width' => 112, 'height' => 52, 'right' => 206, 'bottom' => 146), $got[1], 'a control in the middle keeps its padding on every side');

	pg_assert_contains('ringBox(', tour_engine_test_function('paint'), 'paint() draws the cut-out from ringBox()');
}

// Below 576 px the bubble is a sheet at the foot of the screen.  A control in
// the lower half (the File Manager's status bar in "What you selected") was
// then covered by the very bubble that describes it.
function test_tour_engine_phone_sheet_moves_up_over_a_low_control()
{
	$got = tour_engine_test_node(array('sheetOnTop'), '', '[sheetOnTop({top: 709, bottom: 762}, 844), sheetOnTop({top: 0, bottom: 56}, 844), sheetOnTop({top: 0, bottom: 840}, 844), sheetOnTop(null, 844)]');

	if ($got !== null) {
		pg_assert_same(array(true, false, false, false), $got, 'only a control in the lower half sends the sheet to the top');
	}

	pg_assert_contains('pg-tour-sheet-top', tour_engine_test_function('paint'), 'paint() marks the bubble that goes to the top');

	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_tour.css');

	pg_assert_true((bool) preg_match('/\.pg-tour-bubble\.pg-tour-sheet-top\s*\{[^}]*top:\s*10px !important;[^}]*bottom:\s*auto;/', $css), 'the phone sheet sits at the top while it is marked');
}

// The veil, the ring and the bubble are fixed to the screen, so a page
// printed while a tour was open (a first visit opens it by itself) carried
// them on every sheet.
function test_tour_engine_is_no_part_of_a_printed_page()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_tour.css');
	$print = strpos($css, '@media print');

	pg_assert_true($print !== false, 'the tour\'s stylesheet has a print part');

	$rule = ($print === false) ? '' : substr($css, $print);

	pg_assert_same(1, preg_match('/\.pg-tour-veil,\s*\.pg-tour-hole,\s*\.pg-tour-bubble\s*\{\s*display:\s*none !important;\s*\}/', $rule), 'the three layers are left off the paper');
	pg_assert_same(1, preg_match('/body\.pg-tour-open\s*\{\s*overflow:\s*visible;\s*\}/', $rule), 'the page is not held to one screen on paper');
}
