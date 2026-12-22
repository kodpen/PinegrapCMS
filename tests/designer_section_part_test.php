<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a system widget's part bound to a section the server fills, on
 * the designer canvas: no text is typed into an empty one
 * (_sdSectionFilledPart()), the hint drawn in it is never part of a text
 * edit, and the Data widget's view part (with what wraps it) is never
 * deleted (_sdRequiredSectionIn()). The two predicates run under Node,
 * skipped without it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The source of function `$name` in style_designer.src.js, '' when absent.
function designer_section_part_fn($src, $name)
{
	$at = strpos($src, 'function ' . $name . '(');

	if ($at === false) {
		return '';
	}

	$depth = 0;
	$i = strpos($src, '{', $at);

	for ($n = strlen($src); $i < $n; $i++) {
		if ($src[$i] === '{') {
			$depth++;
		} elseif (($src[$i] === '}') && (--$depth === 0)) {
			break;
		}
	}

	return substr($src, $at, $i - $at + 1);
}

// Runs `$script` after the two predicates; it sets `out`. null without Node.
function designer_section_part_run($script)
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$filled = designer_section_part_fn($src, '_sdSectionFilledPart');
	$required = designer_section_part_fn($src, '_sdRequiredSectionIn');
	pg_assert_true($filled !== '' && $required !== '', 'both predicates are in the editor');
	$out = array();
	$code = 1;

	if ($filled === '' || $required === '' || !function_exists('exec') || (@exec('node --version 2>&1', $out, $code) === false) || ($code !== 0)) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgsp');

	if ($file === false) {
		return null;
	}

	$head = "var _SD_SECTION_KEEPS_CHILDREN = { recipient_picker: 1 };\nvar _SD_BOOKING_KEEPS_CHILDREN = { booking_form: 1 };\n"
		. "var _SD_REQUIRED_SECTIONS = { data_view: 1, data_chart: 1 };\n";
	file_put_contents($file, $head . $filled . "\n" . $required . "\nvar out = null;\n" . $script . "\nconsole.log(JSON.stringify(out));\n");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return ($code === 0) ? json_decode(implode("\n", $out), true) : null;
}

function test_designer_section_filled_part_takes_no_text()
{
	$out = designer_section_part_run(<<<'JS'
function part(sec, text, kids) { return { props: { _bindings: sec ? { section: sec } : {}, text: text }, children: kids || [] }; }
out = {
    data_view: _sdSectionFilledPart(part('data_view')),
    offers: _sdSectionFilledPart(part('applied_offers')),
    with_text: _sdSectionFilledPart(part('eo_submit_button', 'Complete the order')),
    with_children: _sdSectionFilledPart(part('applied_offers', undefined, [part('')])),
    kept: _sdSectionFilledPart(part('recipient_picker')),
    booking_kept: _sdSectionFilledPart(part('booking_form')),
    step: _sdSectionFilledPart(part('form_step')),
    plain: _sdSectionFilledPart(part(''))
};
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(true, $out['data_view'], 'the Data widget\'s empty view part takes no text');
	pg_assert_same(true, $out['offers'], 'nor another empty part the server fills');
	pg_assert_same(false, $out['with_text'], 'a part with its own text stays editable');
	pg_assert_same(false, $out['with_children'], 'a part with children is left to its own rules');
	pg_assert_same(false, $out['kept'], 'a part whose children the page keeps stays editable');
	pg_assert_same(false, $out['booking_kept'], 'likewise a booking part');
	pg_assert_same(false, $out['step'], 'a step break takes its title');
	pg_assert_same(false, $out['plain'], 'an unbound element is not concerned');
}

function test_designer_required_section_is_not_deleted()
{
	$out = designer_section_part_run(<<<'JS'
var view = { props: { _bindings: { section: 'data_view' } }, children: [] };
var wrap = { props: {}, children: [{ props: {}, children: [view] }] };
out = {
    view: _sdRequiredSectionIn(view),
    wrap: _sdRequiredSectionIn(wrap),
    other: _sdRequiredSectionIn({ props: { _bindings: { section: 'captcha' } }, children: [] }),
    none: _sdRequiredSectionIn(null)
};
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(true, $out['view'], 'the Data widget\'s view part is protected');
	pg_assert_same(true, $out['wrap'], 'and an area holding it');
	pg_assert_same(false, $out['other'], 'an optional section part is deleted as before');
	pg_assert_same(false, $out['none'], 'nothing selected');
}

function test_designer_section_part_hooks()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("':scope > [data-sd-section-hint], :scope > .sd-ghost'", $js, 'the hint and the drawn view stay out of a text edit');
	pg_assert_contains("_hint.setAttribute('data-sd-section-hint', '');", $js, 'the hint is marked');
	pg_assert_contains('return !!(node && (_subtreeContainsLoopArea(node) || _sdRequiredSectionIn(node)));', $js, 'delete protection takes the required part');
	pg_assert_contains("data_view:            _sdT('Data view (filled from the chosen Data table)'),", $js, 'the part has its own name on the canvas');
	pg_assert_same('Veri görünümü (seçilen Veri tablosundan doldurulur)', pg_lang_map('tr')['Data view (filled from the chosen Data table)'] ?? null, 'in Turkish');
}
