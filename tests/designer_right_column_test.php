<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Visual Page Editor's right column and bottom panel
 * (assets/js/style_designer.src.js): whether the bottom panel opens from
 * the state this browser kept (a browser that never chose gets the closed
 * strip), and which right column width a stored layout brings back (only a
 * width the user dragged; the old defaults saved by every layout write are
 * not one), and how the bottom panel lays out its parts by its own width
 * (the form, the open tab, the fitted widths, a splitter drag). The
 * readers are cut out of the source and run under Node; on a machine
 * without Node those cases are skipped.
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

function designer_right_column_test_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
}

// The source of one function of the editor, from its header to the first
// line that closes a block at the function's indent; '' when it is not there.
function designer_right_column_test_function($source, $name)
{
	$from = strpos($source, '    function ' . $name . '(');

	if ($from === false) {
		return '';
	}

	$to = strpos($source, "\n    }\n", $from);

	return ($to === false) ? '' : substr($source, $from, $to + 6 - $from);
}

// Runs $code after the two readers; its `out` comes back decoded. Null
// without Node.
function designer_right_column_test_run($code)
{
	$source = designer_right_column_test_source();
	$fns = '';

	foreach (array('_sdBpOpenRead', '_sdLayoutRightWidth', '_sdBpForm', '_sdBpTab', '_sdBpFitCols', '_sdBpDragCols') as $name) {
		$fn = designer_right_column_test_function($source, $name);
		pg_assert_true($fn !== '', 'the editor has ' . $name . '()');

		if ($fn === '') {
			return null;
		}

		$fns .= $fn . "\n";
	}

	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgrcol');
	file_put_contents($file, $fns . "var out = null;\n" . $code . "\nconsole.log(JSON.stringify(out));");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	unlink($file);

	pg_assert_same(0, $status, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// The bottom panel opens only where this browser last left it open ('0' in
// pinegrap_designer_bp_collapsed); nothing stored, '1' or anything else
// gives the closed strip.
function test_designer_bottom_panel_open_state()
{
	$answer = designer_right_column_test_run(
		"out = [null, undefined, '', '0', ' 0 ', '1', 'true', 0].map(_sdBpOpenRead);"
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(false, false, false, true, true, false, false, false), $answer);
}

// A width saved by a drag comes back; a layout saved before (no version)
// that holds one of the two old defaults (260, 240 at 1024 px and below) was
// written by a save that did not drag the column, so the default applies;
// a value out of the drag's bounds or not a number is none.
function test_designer_right_column_stored_width()
{
	$answer = designer_right_column_test_run(<<<'JS'
out = [
	null,
	{},
	{ rightW: 260 },
	{ rightW: 240 },
	{ rightW: 312 },
	{ rightW: 260, v: 2 },
	{ rightW: 240, v: 2 },
	{ rightW: 180 },
	{ rightW: 900, v: 2 },
	{ rightW: 'wide' },
	{ leftW: 300, bottomH: 220, v: 2 }
].map(_sdLayoutRightWidth);
JS
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(0, 0, 0, 0, 312, 260, 240, 0, 0, 0, 0), $answer);
}

// Three parts from 860 px of the panel's own width, two from 520 px, one
// under it; a panel not laid out (0, shut or docked) keeps three.
function test_designer_bottom_panel_form_by_width()
{
	$answer = designer_right_column_test_run(
		"out = [0, -1, null, 1600, 860, 859.5, 859, 694, 520, 519, 438, 120].map(_sdBpForm);"
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(3, 3, 3, 3, 3, 2, 2, 2, 2, 1, 1, 1), $answer);
}

// The third part shows Styles unless the kept tab is still a tab in this
// form: Attributes with two parts, HTML or Attributes with one, the Console
// in every form.
function test_designer_bottom_panel_open_tab()
{
	$answer = designer_right_column_test_run(<<<'JS'
out = [
	_sdBpTab(null, 3), _sdBpTab('attrs', 3), _sdBpTab('html', 3),
	_sdBpTab('attrs', 2), _sdBpTab('html', 2), _sdBpTab('styles', 2),
	_sdBpTab('html', 1), _sdBpTab('attrs', 1), _sdBpTab('styles', 1), _sdBpTab('console', 1), _sdBpTab(undefined, 1)
];
JS
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('styles', 'styles', 'styles', 'attrs', 'styles', 'styles', 'html', 'attrs', 'styles', 'console', 'styles'), $answer);
}

// Widths that no longer fit are fitted: HTML gives way first, then
// Attributes, never under 200 px each, and the third part keeps 300 px.
// Unset widths stay unset; with two parts only HTML is fitted.
function test_designer_bottom_panel_fit_widths()
{
	$answer = designer_right_column_test_run(<<<'JS'
out = [
	_sdBpFitCols(3, 1200, 0, 0),
	_sdBpFitCols(3, 1200, 400, 240),
	_sdBpFitCols(3, 900, 600, 300),
	_sdBpFitCols(3, 860, 900, 700),
	_sdBpFitCols(3, 900, 120, 90),
	_sdBpFitCols(3, 860, 0, 600),
	_sdBpFitCols(2, 700, 600, 300),
	_sdBpFitCols(2, 700, 0, 300),
	_sdBpFitCols(1, 400, 600, 300)
];
JS
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		array(0, 0),
		array(400, 240),
		array(290, 300),
		array(200, 350),
		array(200, 200),
		array(0, 350),
		array(395, 300),
		array(0, 300),
		array(600, 300),
	), $answer);
}

// The first splitter moves the line between HTML and Attributes and keeps
// their sum; the second moves Attributes against the third part and keeps
// HTML. A drag stops at a floor. With two parts the one splitter moves HTML
// against the third part.
function test_designer_bottom_panel_drag_widths()
{
	$answer = designer_right_column_test_run(<<<'JS'
out = [
	_sdBpDragCols(1, 3, 1200, 400, 240, 20),
	_sdBpDragCols(1, 3, 1200, 400, 240, -500),
	_sdBpDragCols(1, 3, 1200, 400, 240, 500),
	_sdBpDragCols(2, 3, 1200, 400, 240, 100),
	_sdBpDragCols(2, 3, 1200, 400, 240, 900),
	_sdBpDragCols(2, 3, 1200, 400, 240, -100),
	_sdBpDragCols(1, 2, 700, 300, 0, 900)
];
JS
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		array(420, 220),
		array(200, 440),
		array(440, 200),
		array(400, 340),
		array(400, 490),
		array(400, 200),
		array(395, 0),
	), $answer);
}
