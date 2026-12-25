<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A picture of a design template that has a height of its own prints it as
 * the height attribute, and a block rule that gives the picture a ratio
 * (aspect-ratio) without height: auto then loses to it: the Theatre home's
 * stage was 900 pixels tall at every width. Every picture of every template
 * whose shape comes from a block rule is checked.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/template_threads.php');

// The block rules that end in a picture or in one class, as array(the
// classes the elements around it carry, 'img' or the class, declarations).
function _test_bpr_rules()
{
	$rules = array();
	$source = _pg_designer_block_css_source();
	foreach ($source['rules'] as $css) {
		preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $m, PREG_SET_ORDER);
		foreach ($m as $rule) {
			foreach (explode(',', $rule[1]) as $selector) {
				$parts = preg_split('/[\s>]+/', trim($selector));
				$last = array_pop($parts);
				if (preg_match('/^(?:img|\.[\w-]+)$/', $last)) $rules[] = array($parts, ltrim($last, '.'), $rule[2]);
			}
		}
	}
	return $rules;
}

function _test_bpr_walk($node, $around, $rules, &$found)
{
	$p = $node['props'] ?? array();
	$classes = preg_split('/\s+/', (string) ($p['cssClass'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
	if (($p['contentType'] ?? '') === 'image' && ctype_digit((string) ($p['height'] ?? ''))) {
		$ratio = false;
		$free = !empty($p['fluid']) || in_array('img-fluid', $classes, true) || in_array('h-auto', $classes, true);
		foreach ($rules as $rule) {
			if ($rule[1] !== 'img' && !in_array($rule[1], $classes, true)) continue;
			foreach ($rule[0] as $part) {
				if (!in_array(ltrim($part, '.'), $around, true)) continue 2;
			}
			if (preg_match('/(^|[;\s])aspect-ratio:\s*\d/', $rule[2])) $ratio = true;
			if (preg_match('/(^|[;\s])height:/', $rule[2])) $free = true;
		}
		if ($ratio) $found[] = array(implode(' ', $classes), $free);
	}
	foreach ($node['children'] ?? array() as $child) {
		_test_bpr_walk($child, array_merge($around, $classes), $rules, $found);
	}
}

function test_template_picture_shaped_by_a_block_rule_lets_its_height_go()
{
	$rules = _test_bpr_rules();
	$count = array();
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-*.php') as $file) {
		$id = basename($file, '.php');
		foreach (_tpl_threads_trees(_tpl_threads_tpl($id)) as $where => $tree) {
			$found = array();
			_test_bpr_walk($tree, array(), $rules, $found);
			foreach ($found as $picture) {
				$count[$id] = ($count[$id] ?? 0) + 1;
				pg_assert_true($picture[1], "$id, $where: the picture \"" . $picture[0] . '" has a ratio and height: auto');
			}
		}
	}
	pg_assert_true(($count['pinegrap-theatre'] ?? 0) >= 5, 'the stage and the space cards of the Theatre template are among them');
}
