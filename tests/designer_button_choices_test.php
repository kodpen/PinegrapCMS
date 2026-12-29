<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the choices the Visual Page Editor offers for the palette's Button
 * (propsButtonLinkOptions(), assets/js/style_designer.src.js): the component
 * is always drawn as a Bootstrap button with a colour, so "No styling" and the
 * variant "None" are offered only where they change something. The panel is cut
 * out of the source and run under Node; without Node the test is skipped.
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

// The panel of $node as text; null without Node.
function designer_button_choices_test_panel($node)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$block = '';
	foreach (array('_sdNormalizeBtnVariant', 'propsButtonLinkOptions') as $name) {
		$from = strpos($source, '    function ' . $name . '(');
		$to = ($from === false) ? false : strpos($source, "\n    }\n", $from);
		pg_assert_true($to !== false, 'the editor has ' . $name . '()');
		if ($to === false) return null;
		$block .= substr($source, $from, $to - $from + 7);
	}

	if (!function_exists('exec')) return null;
	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);
	if ($status !== 0) return null;

	$stubs = "function _sdT(s) { return s; }\nfunction esc(s) { return String(s); }\n"
		. "function row(label, html) { return '[' + label + ']' + html + '\\n'; }\nfunction sect(i, l, html) { return html; }\n"
		. "function sw() { return ''; }\nfunction swAttr() { return ''; }\nfunction fontPickerRow() { return ''; }\n"
		. "function _sdHrefIsBound() { return false; }\nfunction _sdOpensRow() { return ''; }\nfunction _sdStretchHint() { return ''; }\n"
		. "function sel(p, opts, val) { return opts.map(function (o) { return '<option value=\"' + o[0] + '\"' + (o[0] === val ? ' selected' : '') + '>' + o[1] + '</option>'; }).join(''); }\n";
	$file = tempnam(sys_get_temp_dir(), 'pgbtn');
	file_put_contents($file, $stubs . $block . "\nconsole.log(propsButtonLinkOptions(" . json_encode($node) . '));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	unlink($file);
	pg_assert_same(0, $status, implode("\n", $out));

	return implode("\n", $out);
}

// The values offered in the row $label.
function designer_button_choices_test_values($panel, $label)
{
	if (!preg_match('/^\[' . preg_quote($label, '/') . '\](.*)$/m', $panel, $line)) return array('no such row');
	preg_match_all('/<option value="([^"]*)"/', $line[1], $found);
	return $found[1];
}

// The component is always drawn as a coloured button: only the looks it takes.
function test_palette_button_offers_only_the_looks_it_takes()
{
	$panel = designer_button_choices_test_panel(array('type' => 'component', 'props' => array('componentType' => 'btn', 'variant' => 'primary')));
	if ($panel === null) return;

	pg_assert_same(array('btn', 'btn-link'), designer_button_choices_test_values($panel, 'Button Style'), 'no "No styling": the component is always a button');
	pg_assert_same(array('primary', 'secondary', 'success', 'danger', 'warning', 'info', 'light', 'dark'), designer_button_choices_test_values($panel, 'Variant'), 'no "None": without a variant it is drawn as primary');
}

function test_button_styled_by_classes_keeps_both_choices()
{
	$panel = designer_button_choices_test_panel(array('type' => 'semantic', 'props' => array('tag' => 'button', 'cssClass' => 'btn btn-primary')));
	if ($panel === null) return;

	pg_assert_same(array('', 'btn', 'btn-link'), designer_button_choices_test_values($panel, 'Button Style'), 'the classes can be taken off');
	pg_assert_same('', designer_button_choices_test_values($panel, 'Variant')[0], 'and so can the colour');
}
