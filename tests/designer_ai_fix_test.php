<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Assistant's "Fix what is found" (includes/fn/designer_ai_fix.php):
 * the Studio's findings cleaned and numbered, the brief, the operations that
 * name a finding, the card's lines, the contrast pairs as findings and a
 * request for one screen size that refuses values for every size.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

function test_designer_ai_fix_clean_keeps_known_findings_once()
{
	$list = pg_design_ai_fix_clean(json_encode(array(
		array('source' => 'access', 'code' => 'a11y_img_alt', 'text' => "Picture  ·\n no text", 'node' => 'n12'),
		array('source' => 'access', 'code' => 'a11y_img_alt', 'text' => 'Picture · no text', 'node' => 'n12'),
		array('source' => 'elsewhere', 'code' => 'x', 'text' => 'Unknown source'),
		array('source' => 'audit', 'code' => 'h1<missing>', 'text' => '', 'node' => 'n1'),
		array('source' => 'audit', 'code' => 'h1_missing', 'text' => str_repeat('a', 500), 'node' => 'n"1'),
		'not a finding',
	)));

	pg_assert_same(2, count($list), 'a known source with a text, each once');
	pg_assert_same('Picture · no text', $list[0]['text'], 'white space made one');
	pg_assert_same(PG_DESIGN_AI_FIX_TEXT, mb_strlen($list[1]['text']), 'a long text is cut');
	pg_assert_same('n1', $list[1]['node'], 'an element id keeps its letters and digits');
	pg_assert_same(array(), pg_design_ai_fix_clean('not json'), 'no list is no finding');
}

function test_designer_ai_fix_number_orders_by_source_and_counts_the_rest()
{
	$input = array(
		array('source' => 'browser', 'code' => 'b', 'text' => 'The slider does nothing', 'node' => ''),
		array('source' => 'access', 'code' => 'a', 'text' => 'Link · no name', 'node' => 'n2'),
		array('source' => 'check', 'code' => 'no_file', 'text' => 'A picture has no file', 'node' => 'n3'),
	);
	$numbered = pg_design_ai_fix_number($input);

	pg_assert_same(array('F1', 'F2', 'F3'), array_column($numbered['findings'], 'id'), 'numbered from F1');
	pg_assert_same(array('access', 'check', 'browser'), array_column($numbered['findings'], 'source'), 'the Accessibility view first, the browser last');
	pg_assert_same(0, $numbered['more'], 'nothing left over');

	$many = array();

	for ($i = 0; $i < PG_DESIGN_AI_FIX_MAX + 4; $i++) {
		$many[] = array('source' => 'audit', 'code' => 'c' . $i, 'text' => 'Finding ' . $i, 'node' => '');
	}

	$numbered = pg_design_ai_fix_number($many);
	pg_assert_same(PG_DESIGN_AI_FIX_MAX, count($numbered['findings']), 'at most the limit');
	pg_assert_same(4, $numbered['more'], 'the rest counted');
}

function test_designer_ai_fix_brief_lists_findings_and_names_the_size()
{
	$fix = array('findings' => array(
		array('id' => 'F1', 'source' => 'access', 'code' => 'a11y_img_alt', 'text' => 'Picture · no text', 'node' => 'n12'),
		array('id' => 'F2', 'source' => 'contrast', 'code' => 'contrast:muted:surface:light', 'text' => 'Muted on Surface (light): 3.1:1, under 4.5:1', 'node' => ''),
	), 'more' => 2, 'size' => 'md');
	$text = implode("\n", pg_design_ai_fix_brief($fix));

	pg_assert_true(strpos($text, 'F1 [Accessibility view] Picture · no text (element n12)') !== false, 'a finding with its id, source and element');
	pg_assert_true(strpos($text, '2 more, not listed.') !== false, 'the rest counted');
	pg_assert_true(strpos($text, '<<<findings>>>') !== false || strpos($text, 'findings') !== false, 'inside a data block');
	pg_assert_true(strpos($text, 'the field finding') !== false, 'each change names its finding');
	pg_assert_true(strpos($text, '@media (min-width: 768px) and (max-width: 991.98px)') !== false, 'the size\'s own @media rule');

	$fix['size'] = '';
	pg_assert_true(strpos(implode("\n", pg_design_ai_fix_brief($fix)), '@media') === false, 'no size, no @media line');
	pg_assert_same(array(), pg_design_ai_fix_brief(null), 'not asked as a fix');
	pg_assert_same(array(), pg_design_ai_fix_brief(array('findings' => array())), 'no finding, no lines');
}

function test_designer_ai_fix_named_and_steps()
{
	$ops = array(
		array('op' => 'update', 'node' => 'n12', 'attrs' => array('alt' => 'Team'), 'finding' => 'f1'),
		array('op' => 'update', 'node' => 'n13', 'text' => 'Read more', 'finding' => 'F1'),
		array('op' => 'css', 'css' => '', 'finding' => 'F9'),
		array('op' => 'remove', 'node' => 'n2', 'finding' => 'X'),
		array('op' => 'remove', 'node' => 'n3'),
	);

	pg_assert_same(array('F1', 'F9'), pg_design_ai_fix_named($ops), 'each id once, in order');

	$fix = array('findings' => array(array('id' => 'F1', 'source' => 'access', 'code' => 'a11y_img_alt', 'text' => 'Picture · no text', 'node' => 'n12')), 'size' => 'xs');
	$steps = pg_design_ai_fix_steps($fix, $ops);

	pg_assert_same(array(array('id' => 'F1', 'source' => 'access', 'text' => 'Picture · no text')), $steps['findings'], 'an id the request has not given is left out');
	pg_assert_same('xs', $steps['size'], 'the size kept');
	pg_assert_same(null, pg_design_ai_fix_steps(null, $ops), 'not asked as a fix');

	$lines = pg_design_ai_fix_present($steps);
	pg_assert_same(2, count($lines), 'a line a finding, then the size');
	pg_assert_true(strpos($lines[0]['line'], 'F1') !== false && strpos($lines[0]['line'], 'Picture · no text') !== false, 'the finding named in its line');
	pg_assert_same(array(), pg_design_ai_fix_present(null), 'no fixes, no lines');
}

function test_designer_ai_fix_size_refuses_values_for_every_size()
{
	$then = ".hero { padding: 2rem; }\n@media (max-width: 575.98px) { .hero { padding: 1rem; } }";

	pg_assert_same('', pg_design_ai_fix_size_refusal(array(array('op' => 'update', 'node' => 'n1', 'style' => 'padding:0')), '', $then), 'no size, anything goes');
	pg_assert_true(pg_design_ai_fix_size_refusal(array(array('op' => 'update', 'node' => 'n1', 'style' => 'padding:0')), 'xs', $then) !== '', 'a style attribute takes every size');
	pg_assert_same('', pg_design_ai_fix_size_refusal(array(array('op' => 'update', 'node' => 'n1', 'style' => '')), 'xs', $then), 'an empty style changes nothing');
	pg_assert_same('', pg_design_ai_fix_size_refusal(array(array('op' => 'css', 'css' => ".hero { padding: 2rem; }\n@media (max-width: 575.98px) { .hero { padding: .5rem; margin: 0 } }")), 'xs', $then), 'a change inside @media');
	pg_assert_true(pg_design_ai_fix_size_refusal(array(array('op' => 'css', 'css' => ".hero { padding: 3rem; }")), 'xs', $then) !== '', 'a change outside @media');
	pg_assert_same('', pg_design_ai_fix_size_refusal(array(array('op' => 'update', 'node' => 'n1', 'attrs' => array('alt' => 'x'))), 'xs', $then), 'words and names are for every size');
	pg_assert_true(pg_design_ai_fix_size_refusal(array(array('op' => 'css', 'css' => $then . "\n@media (min-width: 1400px) { .hero { padding: 0; } }")), 'xs', $then) !== '', 'another size\'s @media is outside this size');
	pg_assert_true(pg_design_ai_fix_size_refusal(array(array('op' => 'css', 'css' => $then . "\n@media (min-width: 576px) { .hero { padding: 0; } }")), 'sm', $then) !== '', 'a range wider than the size is outside it');
	pg_assert_same('', pg_design_ai_fix_size_refusal(array(array('op' => 'css', 'css' => ".hero { padding: 2rem; }\n@MEDIA (max-width:575.98px) { .hero { padding: 0; } }")), 'xs', $then), 'the size\'s own condition, spaced or cased another way');
	pg_assert_same('', pg_design_ai_fix_size_refusal(array(array('op' => 'css', 'css' => $then . "\n@media (max-width: 575.98px) { .card { gap: 0; } }")), 'xs', $then), 'a second block of the size');
	pg_assert_same('', pg_design_ai_fix_size('huge'), 'an unknown size is every size');
	pg_assert_same('.a { b: c } .d { e: f }', pg_design_ai_fix_css_outside("/* x */ .a { b: c }\n@media (min-width: 1px) { .x { y: z } @supports (a: b) { .q { r: s } } }\n.d { e: f }"), 'nested blocks skipped');
}

function test_designer_ai_fix_contrast_rows_name_the_failing_pairs()
{
	$colours = array(array('key' => 'muted', 'name' => 'Muted'), array('key' => 'surface', 'name' => 'Surface'));
	$pairs = array(
		array('text' => 'muted', 'surface' => 'surface', 'mode' => 'light', 'ratio' => 3.1, 'ok' => false),
		array('text' => 'muted', 'surface' => 'surface', 'mode' => 'dark', 'ratio' => 7.2, 'ok' => true),
	);
	$rows = pg_design_ai_fix_contrast_rows($colours, $pairs);

	pg_assert_same(1, count($rows), 'only a pair under 4.5:1');
	pg_assert_same('contrast', $rows[0]['source'], 'a contrast finding');
	pg_assert_true(strpos($rows[0]['text'], 'Muted') !== false && strpos($rows[0]['text'], '3.10') !== false, 'the colours and the ratio named');
}

function test_designer_ai_fix_tools_add_the_finding_field()
{
	$tools = pg_design_ai_fix_tools(pg_design_ai_tools());
	$by = array();

	foreach ($tools as $tool) {
		$by[$tool['function']['name']] = (array) $tool['function']['parameters']['properties'];
	}

	pg_assert_true(isset($by['page_set']['finding']), 'page_set names a finding');
	pg_assert_true(!isset($by['read_page']['finding']), 'reading changes nothing');
	pg_assert_true(!isset(((array) pg_design_ai_tools()[1]['function']['parameters']['properties'])['finding']), 'not on a request asked otherwise');
}

// The browser findings are those of the proposal the page is now: the newest
// applied one. A dismissed, open or taken back proposal's result is of a page
// that is not there, and an older applied one's is of the page before the
// newest change.
function test_designer_ai_fix_browser_of_the_page_as_it_is()
{
	$browser = array('v' => 1, 'drawn' => true, 'wide' => array(array('sel' => '.hero', 'w' => 500)));
	$steps = function ($b) { return json_encode(($b !== null) ? array('browser' => $b) : array('fixes' => array('findings' => array(array('source' => 'browser'))))); };

	pg_assert_same(null, pg_design_ai_fix_browser_of(array(
		array('status' => 'dismissed', 'steps' => $steps($browser)),
		array('status' => 'pending', 'steps' => $steps($browser)),
		array('status' => 'reverted', 'steps' => $steps($browser)),
		array('status' => 'applied', 'steps' => $steps(null)),
		array('status' => 'applied', 'steps' => $steps($browser)),
	)), 'the newest applied proposal was not checked');
	pg_assert_same($browser, pg_design_ai_fix_browser_of(array(
		array('status' => 'dismissed', 'steps' => $steps(array('v' => 1, 'drawn' => false))),
		array('status' => 'applied', 'steps' => $steps($browser)),
	)), 'the newest applied proposal\'s result');
	pg_assert_same(null, pg_design_ai_fix_browser_of(array()), 'none');
}

// Findings and operations sent with a list where a word belongs are read
// without a PHP warning.
function test_designer_ai_fix_reads_odd_input_without_warnings()
{
	$warnings = array();
	set_error_handler(function ($no, $str) use (&$warnings) { $warnings[] = $str; return true; });
	$list = pg_design_ai_fix_clean(array(
		array('source' => array('access'), 'code' => 'a', 'text' => 'x'),
		array('source' => 'access', 'code' => array('a'), 'text' => array('x'), 'node' => array('n')),
		array('source' => 'access', 'code' => array('a'), 'text' => 'Kept', 'node' => array('n')),
	));
	$named = pg_design_ai_fix_named(array(array('finding' => array('F1')), array('finding' => 'F2')));
	restore_error_handler();

	pg_assert_same(array(), $warnings, 'no warning');
	pg_assert_same(array(array('source' => 'access', 'code' => '', 'text' => 'Kept', 'node' => '')), $list, 'only a finding with a text');
	pg_assert_same(array('F2'), $named, 'a list is no finding id');
}
