<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the palettes and looks a design template suggests
 * (pg_design_template_suggestions() in includes/fn/designer.php): every
 * shipped template names only built-in keys, three palettes and two looks
 * at most, the first pair is the one worn at Publish, no two templates
 * lead with the same pair, and every template's lists equal its line in
 * the table of docs/memory/designer/design-template-theme-suggestions.md.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_themes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');

function test_design_template_theme_suggestions_shipped_templates_name_known_keys()
{
	$files = glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php');
	pg_assert_true(is_array($files) && count($files) > 0, 'the shipped templates are found');
	$leads = array();
	foreach ($files ? $files : array() as $file) {
		$tpl = _pg_tpl_include($file);
		if (!is_array($tpl)) {
			continue;
		}
		$id = basename($file, '.php');
		pg_assert_same(array(), pg_design_template_suggestions_unknown($tpl), $id . ': palettes and looks name built-in keys only');
		if (!isset($tpl['palettes']) && !isset($tpl['looks'])) {
			continue;
		}
		$sug   = pg_design_template_suggestions($tpl);
		$theme = pg_design_template_theme($tpl);
		pg_assert_same($sug['palettes'][0], $theme['palette'], $id . ': the first palette is worn at Publish');
		pg_assert_same($sug['looks'][0], $theme['look'], $id . ': the first look is worn at Publish');
		pg_assert_same($tpl['look'], $sug['looks'][0], $id . ': the first look is the one the blocks were drawn for');
		pg_assert_true(in_array($tpl['palette'], $sug['palettes'], true), $id . ': the palette suggested until now stays in the list');
		$pair = $theme['palette'] . '/' . $theme['look'];
		pg_assert_false(isset($leads[$pair]), $id . ': leads with a pair no other template has (' . $pair . ')');
		$leads[$pair] = $id;
	}
	pg_assert_true(count($leads) >= 55, 'the shipped templates carry their lists');
}

function test_design_template_theme_suggestions_unknown_keys_refused()
{
	pg_assert_same(array(), pg_design_template_suggestions_unknown(array('look' => 'organic')), 'no lists, nothing wrong');
	pg_assert_same(array(), pg_design_template_suggestions_unknown(array('palettes' => array('pine', 'plum', 'ocean'), 'looks' => array('organic', 'pill'))), 'known keys');
	pg_assert_same(array('palettes: nope', 'palettes: Plum', 'palettes: 3'),
		pg_design_template_suggestions_unknown(array('palettes' => array('nope', 'Plum', 3))), 'unknown, wrong case and a number are refused');
	pg_assert_same(array('looks: more than 2'),
		pg_design_template_suggestions_unknown(array('looks' => array('organic', 'pill', 'paper'))), 'a third look is refused');
	pg_assert_same(array('palettes: plum twice'),
		pg_design_template_suggestions_unknown(array('palettes' => array('plum', 'plum'))), 'a repeat is refused');
	pg_assert_same(array('palettes: not a list', 'looks: not a list'),
		pg_design_template_suggestions_unknown(array('looks' => 'pill', 'palettes' => array('a' => 'plum'))), 'a string or a keyed array is no list');
}

function test_design_template_theme_suggestions_reader()
{
	pg_assert_same(array('palettes' => array('cocoa'), 'looks' => array('organic')),
		pg_design_template_suggestions(array('look' => 'organic', 'palette' => 'cocoa')), 'without lists, the single look and palette');
	pg_assert_same(array('palettes' => array('plum', 'ocean', 'pine'), 'looks' => array('pill', 'organic')),
		pg_design_template_suggestions(array('palette' => 'cocoa', 'palettes' => array('nope', 'plum', 'plum', 'ocean', 'pine', 'sky'), 'looks' => array('pill', 7, 'organic', 'paper'))),
		'known keys once each, in order, cut at three and two');
	pg_assert_same(array('palettes' => array(), 'looks' => array()), pg_design_template_suggestions(null), 'no template, no suggestions');
	$theme = pg_design_template_theme(array('look' => 'organic', 'palette' => 'cocoa', 'palettes' => array('nope', 'plum'), 'looks' => array('nope')));
	pg_assert_same(array('look' => 'organic', 'palette' => 'plum'), $theme, 'the first known entry is worn; a list of unknown keys keeps the single key');
}

// The table's lines, id => array(palettes, looks): "- cafe: clay-sky, terracotta, cocoa; organic, pill".
function _tts_table_lines($md)
{
	$lines = array();
	if (!preg_match_all('/^- ([a-z0-9]+): ([a-z0-9, -]+); ([a-z0-9, -]+)$/m', (string)$md, $m, PREG_SET_ORDER)) {
		return $lines;
	}
	foreach ($m as $row) {
		$lines[$row[1]] = array(array_map('trim', explode(',', $row[2])), array_map('trim', explode(',', $row[3])));
	}
	return $lines;
}

// What differs between a template's lists and its table line, one entry each.
function _tts_table_diff($id, $tpl, $lines)
{
	if (!isset($lines[$id])) {
		return array($id . ': no line in the table');
	}
	$diff = array();
	$palettes = isset($tpl['palettes']) ? $tpl['palettes'] : null;
	$looks    = isset($tpl['looks']) ? $tpl['looks'] : null;
	if ($palettes !== $lines[$id][0]) {
		$diff[] = $id . ': palettes differ from the table';
	}
	if ($looks !== $lines[$id][1]) {
		$diff[] = $id . ': looks differ from the table';
	}
	return $diff;
}

function test_design_template_theme_suggestions_table_diff_catches_a_broken_copy()
{
	$lines = _tts_table_lines("## Which lists?\n- cafe: clay-sky, terracotta, cocoa; organic, pill\n- not a line\n");
	pg_assert_same(array('cafe' => array(array('clay-sky', 'terracotta', 'cocoa'), array('organic', 'pill'))), $lines, 'a table line is read');
	$tpl = array('palettes' => array('clay-sky', 'terracotta', 'cocoa'), 'looks' => array('organic', 'pill'));
	pg_assert_same(array(), _tts_table_diff('cafe', $tpl, $lines), 'an equal copy passes');
	$broken = $tpl;
	$broken['palettes'] = array('terracotta', 'clay-sky', 'cocoa');
	pg_assert_same(array('cafe: palettes differ from the table'), _tts_table_diff('cafe', $broken, $lines), 'a reordered palette list is caught');
	unset($broken['palettes']);
	$broken['looks'] = array('organic');
	pg_assert_same(array('cafe: palettes differ from the table', 'cafe: looks differ from the table'), _tts_table_diff('cafe', $broken, $lines), 'a missing or cut list is caught');
	pg_assert_same(array('bakery: no line in the table'), _tts_table_diff('bakery', $tpl, $lines), 'a template with no line is caught');
}

function test_design_template_theme_suggestions_templates_equal_the_table()
{
	$md    = @pg_test_read_source(dirname(PG_FUNCTIONS_DIR) . '/docs/memory/designer/design-template-theme-suggestions.md');
	$lines = _tts_table_lines($md);
	pg_assert_true(count($lines) >= 55, 'the table is read');
	$seen = array();
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-*.php') ?: array() as $file) {
		$tpl = _pg_tpl_include($file);
		if (!is_array($tpl)) {
			continue;
		}
		$id = substr(basename($file, '.php'), strlen('pinegrap-'));
		pg_assert_same(array(), _tts_table_diff($id, $tpl, $lines), $id . ': lists equal the table line');
		$seen[$id] = true;
	}
	pg_assert_same(array(), array_values(array_diff(array_keys($lines), array_keys($seen))), 'every table line has its template');
}
