<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Zoo and Aquarium design template following the design's look
 * and palette: no status colour stands for the zoo's green, no button, badge
 * or tag fixes its corner, a card's edge is the look's, the sample portraits
 * are neutral and no text sends the reader to marks on a sample picture.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');

// What a class list fixes that the palette or the look should give, or ''.
// A sent notice, a conservation level, a held comment and the stars say a
// status or a rating and keep their colour.
function _tzt_fault($class)
{
	$c = preg_split('/\s+/', trim($class));
	$kept = array('alert-success', 'bg-danger-subtle', 'text-danger-emphasis', 'text-warning');
	foreach ($c as $name) {
		if (preg_match('/^(btn|btn-outline|bg|text|text-bg|link|border|alert)-(success|info|warning|danger)(-|$)/', $name)
			&& !in_array($name, $kept, true)) return 'status colour ' . $name;
	}
	if (in_array('rounded-pill', $c, true) || in_array('rounded-0', $c, true)) return 'fixed corner';
	if (in_array('badge', $c, true) && in_array('rounded-circle', $c, true)) return 'fixed corner';
	if (in_array('card', $c, true) && in_array('border-0', $c, true) && !in_array('bg-body-tertiary', $c, true)) return 'card edge';
	return '';
}

function _tzt_walk($node, &$faults, &$count)
{
	if (!is_array($node)) return;
	if (isset($node['props']['cssClass']) && is_string($node['props']['cssClass'])) {
		$count++;
		$fault = _tzt_fault($node['props']['cssClass']);
		if ($fault !== '') $faults[$fault . ': ' . $node['props']['cssClass']] = true;
	}
	if (isset($node['props']['variant']) && in_array($node['props']['variant'], array('success', 'info', 'warning', 'danger'), true)) {
		$faults['variant ' . $node['props']['variant']] = true;
	}
	foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) _tzt_walk($child, $faults, $count);
}

function test_zoo_theme_finder()
{
	pg_assert_same('status colour btn-success', _tzt_fault('btn btn-success px-4'), 'a green button');
	pg_assert_same('fixed corner', _tzt_fault('btn btn-primary rounded-pill'), 'a pill button');
	pg_assert_same('card edge', _tzt_fault('card border-0 shadow-sm'), 'a card without the look\'s edge');
	pg_assert_same('', _tzt_fault('alert alert-success d-flex'), 'a sent notice says a status');
	pg_assert_same('', _tzt_fault('badge bg-danger-subtle text-danger-emphasis'), 'a conservation level says a status');
}

function test_zoo_theme_follows_look_and_palette()
{
	$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-zoo.php');
	pg_assert_true(version_compare($tpl['version'], '1.1.2', '>='), 'the version moved');
	$faults = array();
	$count = 0;
	foreach (array('pages', 'shared', 'widgets') as $set) {
		foreach ($tpl[$set] as $item) if (isset($item['tree'])) _tzt_walk($item['tree'], $faults, $count);
	}
	pg_assert_true($count > 500, 'the trees were walked');
	pg_assert_same(array(), array_keys($faults), 'the palette gives the colours, the look the corners and edges');

	$all = json_encode(array($tpl['pages'], $tpl['shared'], $tpl['widgets']), JSON_UNESCAPED_SLASHES);
	preg_match_all('~placehold\.co/\d+x\d+/([0-9a-f]{6}/[0-9a-f]{6})~', $all, $m);
	pg_assert_same(array('f1f5f9/334155'), array_values(array_unique($m[1])), 'neutral portraits');
	pg_assert_false(strpos($all, 'figcaption') !== false && strpos($all, '"Map Caption"') !== false, 'no caption names marks on the sample map');

	// Every tone a pin uses has its rule.
	$css = json_encode($tpl['assets']['css']);
	preg_match_all('/pzo-tone-[a-z]+/', $all, $m);
	foreach (array_unique($m[0]) as $tone) pg_assert_true(strpos($css, '.' . $tone) !== false, $tone . ' has a rule');
	pg_assert_true(strpos($css, 'success') === false, 'no rule for a fixed green');
}
