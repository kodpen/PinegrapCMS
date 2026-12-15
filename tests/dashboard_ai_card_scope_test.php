<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source test for assets/css/pg_dash.src.css: the Assistant card's rules
 * (every selector naming a .pg-dash-ai-* class) and the card note's rules
 * stand under the card's own root. The top bar's drawer #ask_assistant draws
 * its talk with the same class names (assets/js/pg_ask_talk.js) and the
 * dashboard and the Workspace home load this stylesheet, so a rule left
 * outside the card would reach the drawer there as well.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Every selector of the stylesheet, comments and declarations left out.
function dashboard_ai_scope_selectors($css)
{
	$css = preg_replace('~/\*.*?\*/~s', '', $css);
	$selectors = array();
	if (!preg_match_all('/([^{};]+)\{/', $css, $m)) {
		return $selectors;
	}
	foreach ($m[1] as $prelude) {
		$prelude = trim(preg_replace('/\s+/', ' ', $prelude));
		if ($prelude === '' || $prelude[0] === '@') {
			continue;
		}
		// No selector of this file has a comma inside brackets or quotes.
		foreach (explode(',', $prelude) as $one) {
			$one = trim($one);
			if ($one !== '') {
				$selectors[] = $one;
			}
		}
	}

	return $selectors;
}

// The selectors naming $class (a class name pattern) whose $root does not
// come before the first compound that names it.
function dashboard_ai_scope_loose($selectors, $class, $root)
{
	$loose = array();
	foreach ($selectors as $selector) {
		if (!preg_match('/\.' . $class . '(?![\w-])/', $selector, $m, PREG_OFFSET_CAPTURE)) {
			continue;
		}
		$at = strpos($selector, $root);
		if ($at === false || $at >= $m[0][1]) {
			$loose[] = $selector;
		}
	}

	return $loose;
}

function test_dashboard_ai_scope_detector()
{
	$root = ':where(.pg-dash-cardbox[data-card="ai"])';
	$selectors = array(
		'.pg-dash-ai-pick',
		'.pg-dash .pg-dash-ai-send',
		$root . ' .pg-dash-ai-pick',
		'.pg-dash ' . $root . ' .pg-dash-ai-send',
		'.pg-dash-ai-job + ' . $root . ' .pg-dash-ai-status',
		'.pg-dash-card-chip',
	);
	pg_assert_same(
		array('.pg-dash-ai-pick', '.pg-dash .pg-dash-ai-send', '.pg-dash-ai-job + ' . $root . ' .pg-dash-ai-status'),
		dashboard_ai_scope_loose($selectors, 'pg-dash-ai-[\w-]+', $root),
		'a selector is loose unless the root comes before its first card class'
	);
}

function test_dashboard_ai_card_rules_stay_in_the_card()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_dash.src.css');
	pg_assert_true($css !== '', 'pg_dash.src.css is read');
	$selectors = dashboard_ai_scope_selectors($css);

	pg_assert_true(count(preg_grep('/\.pg-dash-ai-pick-select(?![\w-])/', $selectors)) > 0, 'the picker has a rule to check');
	pg_assert_same(
		array(),
		dashboard_ai_scope_loose($selectors, 'pg-dash-ai-[\w-]+', ':where(.pg-dash-cardbox[data-card="ai"])'),
		'every Assistant card rule stands under the card'
	);
	pg_assert_same(
		array(),
		dashboard_ai_scope_loose($selectors, 'pg-dash-card-note', ':where(.pg-dash-cardbox)'),
		'the card note rules stand under a card'
	);
}

function test_drawer_talk_uses_the_card_class_names()
{
	// The drawer shares the card's class names; if it ever draws its own,
	// this test and the scoping above can be revisited together.
	$talk = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_ask_talk.js');
	pg_assert_contains('pg-dash-ai-pick-select"', $talk, 'the talk draws the card picker class');
	pg_assert_contains('"pg-dash-card-note', $talk, 'the talk draws the card note class');
}
