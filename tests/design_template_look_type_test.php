<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Car Rental, Art Gallery, Ski Resort and Recruitment under a look
 * that is not their own: the weights and tracking drawn for their own fonts
 * stay under their first look, their headings and cards leave the weight, the
 * line and the shadow to the look, and what was a fixed colour follows the
 * palette (but for the blue runs' mark, whose colour is a piste sign).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_themes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');

// id => the prefix of its classes, its first look, the version it was moved in.
function _tltype_templates()
{
	return array(
		'pinegrap-carrental'   => array('pcr', 'modern-soft', '2.1.2'),
		'pinegrap-gallery'     => array('pgl', 'precision', '1.3.1'),
		'pinegrap-skiresort'   => array('psk', 'minimal', '1.1.1'),
		'pinegrap-recruitment' => array('prc', 'modern-soft', '2.0.1'),
	);
}

function _tltype_css($tpl)
{
	$css = '';
	foreach (json_decode($tpl['assets']['css'], true) as $sheet) $css .= $sheet['content'] . "\n";
	return $css;
}

// Every node under the template's pages, shared parts and widgets, e-mails
// left out: calls $visit($node, $where).
function _tltype_walk($tpl, $visit)
{
	$walk = function ($node, $where) use (&$walk, $visit) {
		if (!is_array($node)) return;
		$visit($node, $where);
		foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) $walk($child, $where);
	};
	$email = pg_design_template_email_pages($tpl);
	foreach ($tpl['pages'] as $p) if (!isset($email[(string)$p['key']])) $walk($p['tree'], 'page ' . $p['key']);
	foreach (array('shared', 'widgets') as $part) {
		foreach ($tpl[$part] as $key => $row) {
			if ((strpos((string)$key, 'email_') !== 0) && isset($row['tree'])) $walk($row['tree'], $part . ' ' . $key);
		}
	}
}

function test_design_template_look_type_own_weights_stay_under_the_own_look()
{
	foreach (_tltype_templates() as $id => $t) {
		$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/' . $id . '.php');
		pg_assert_true(version_compare($tpl['version'], $t[2], '>='), $id . ': the version is raised');
		pg_assert_same($t[1], $tpl['look'], $id . ': its first look');
		$css = _tltype_css($tpl);
		$own = ':is([data-pg-look="' . $t[1] . '"],[data-pg-look=""]) ';
		foreach (array('display', 'brand') as $part) {
			pg_assert_true(strpos($css, $own . '.' . $t[0] . '-' . $part . '{font-weight:') !== false, $id . ': the ' . $part . ' weight under its own look');
		}
		pg_assert_same(0, preg_match('/^\.' . $t[0] . '-(display|brand)\{[^}]*font-weight:\d/m', $css), $id . ': no fixed title or brand weight under every look');
		pg_assert_same(0, preg_match('/^h1,h2[^{]*\{[^}]*font-weight/m', $css), $id . ': no fixed heading weight under every look');
	}
}

function test_design_template_look_type_nodes_leave_the_look_its_part()
{
	foreach (array_keys(_tltype_templates()) as $id) {
		$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/' . $id . '.php');
		$faults = array();
		_tltype_walk($tpl, function ($node, $where) use (&$faults) {
			$class = (isset($node['props']['cssClass']) && is_string($node['props']['cssClass'])) ? $node['props']['cssClass'] : '';
			$list = preg_split('/\s+/', trim($class));
			$has = function ($name) use ($list) { return in_array($name, $list, true); };
			if (array_intersect(array('btn', 'badge'), $list) && ($has('rounded-pill') || $has('rounded-0'))) $faults[] = $where . ': fixed corner: ' . $class;
			if ($has('card') && $has('border-0') && $has('shadow-sm')) $faults[] = $where . ': a card with a fixed line and shadow: ' . $class;
			if (preg_match('/(^|\s)p[a-z]{2}-display(\s|$)/', $class) && ($has('fw-bold') || $has('fw-semibold'))) $faults[] = $where . ': a title with a fixed weight: ' . $class;
			if ($has('psk-hero') && $has('text-bg-primary')) $faults[] = $where . ': white text on the pale sky: ' . $class;
			if ($has('alert-secondary')) $faults[] = $where . ': a note in the second colour: ' . $class;
		});
		pg_assert_same(array(), array_slice($faults, 0, 5), $id . ': nothing fixes what the look or the palette gives');
	}
}

function test_design_template_look_type_blue_runs_are_blue()
{
	$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-skiresort.php');
	pg_assert_true(strpos(_tltype_css($tpl), '.psk-blue{color:var(--bs-blue)}') !== false, 'the blue mark is Bootstrap\'s blue in every palette');
	$marks = 0;
	_tltype_walk($tpl, function ($node, $where) use (&$marks) {
		if (strpos(json_encode(isset($node['props']) ? $node['props'] : array()), 'psk-blue') !== false) $marks++;
	});
	pg_assert_true($marks > 0, 'the slope legend uses it');
}
