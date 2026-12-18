<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the faults a bug hunt of the Studio Assistant's find and replace
 * and "Place a component" found: empty matches of a regular expression,
 * pairs that change each other's words, a search that gives up on a text,
 * an escaped ~ in a regular expression, and a place inside a part the page
 * runs.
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

function _dai_hunt_tree()
{
	return pg_design_ai_tree(array(
		'type' => 'root', '_id' => 'sd_1', 'props' => array(),
		'children' => array(
			array('type' => 'semantic', '_id' => 'sd_2', 'props' => array('tag' => 'section'), 'children' => array(
				array('type' => 'semantic', '_id' => 'sd_3', 'props' => array('tag' => 'h1', 'text' => 'Write us an email'), 'children' => array()),
				array('type' => 'content', '_id' => 'sd_4', 'props' => array('contentType' => 'paragraph', 'text' => 'Send an email to <a href="/email">our email desk</a>.'), 'children' => array()),
			)),
			array('type' => 'semantic', '_id' => 'sd_5', 'props' => array('tag' => 'footer', 'text' => 'Email us'), 'children' => array()),
		),
	));
}

function _dai_hunt_text($tree, $id)
{
	$node = pg_design_ai_node($tree, $id);

	return (string) $node['props']['text'];
}

// A regular expression that also matches empty text between words (\b, a
// lookahead) changes only real matches and counts them, as the Find and
// Replace window does; before, "|" went in at every word's edge.
function test_designer_ai_replace_hunt_empty_matches_are_not_replaced()
{
	$tree = _dai_hunt_tree();
	$r = pg_design_ai_replace_many($tree, pg_design_ai_index($tree), array('pairs' => array(array('find' => '\bus\b|\b', 'replace' => 'you')), 'regex' => true));

	pg_assert_true($r['ok'], $r['error']);
	pg_assert_same('Write you an email', _dai_hunt_text($r['tree'], 'sd_3'));
	pg_assert_same('Email you', _dai_hunt_text($r['tree'], 'sd_5'));
	pg_assert_same(2, $r['hits'][0]['count']);

	$only = pg_design_ai_replace_many($tree, pg_design_ai_index($tree), array('pairs' => array(array('find' => '\b', 'replace' => '|')), 'regex' => true));
	pg_assert_false($only['ok']);
}

// A later pair that would change what an earlier one wrote (a swap) is
// refused: before, "email" -> "Email" then "Email" -> "mail" left "mail"
// everywhere and the card counted the first pair's words twice.
function test_designer_ai_replace_hunt_pairs_that_undo_each_other()
{
	$tree = _dai_hunt_tree();
	$r = pg_design_ai_replace_many($tree, pg_design_ai_index($tree), array('pairs' => array(
		array('find' => 'email', 'replace' => 'Email'),
		array('find' => 'Email', 'replace' => 'mail'),
	), 'match_case' => true));

	pg_assert_false($r['ok']);
	pg_assert_contains('pairs[1] find', $r['error']);
	pg_assert_contains('pairs[0]', $r['error']);

	// Pairs that leave each other's words alone still run.
	$ok = pg_design_ai_replace_many($tree, pg_design_ai_index($tree), array('pairs' => array(
		array('find' => 'email', 'replace' => 'e-mail'),
		array('find' => 'desk', 'replace' => 'office'),
	)));
	pg_assert_true($ok['ok'], $ok['error']);
}

// A regular expression the search gives up on in one text (backtracking
// past PCRE's limit) refuses the operation; before, that text stayed as it
// was while the others were replaced and counted.
function test_designer_ai_replace_hunt_search_that_gives_up()
{
	$tree = _dai_hunt_tree();
	$tree['children'][1]['props']['text'] = str_repeat('a', 40) . 'X email';
	$tree = pg_design_ai_tree($tree);
	$limit = ini_get('pcre.backtrack_limit');
	ini_set('pcre.backtrack_limit', '10000');
	$r = pg_design_ai_replace_many($tree, pg_design_ai_index($tree), array('pairs' => array(array('find' => '(a+)+$|email', 'replace' => 'Z')), 'regex' => true));
	ini_set('pcre.backtrack_limit', $limit);

	pg_assert_false($r['ok']);
	pg_assert_contains('gives up', $r['error']);

	// The flag does not stay set for the next operation.
	$next = pg_design_ai_replace_many($tree, pg_design_ai_index($tree), array('pairs' => array(array('find' => 'Write', 'replace' => 'Mail')), 'regex' => true));
	pg_assert_true($next['ok'], $next['error']);
}

// An escaped ~ reads as the window reads it; before, it closed the
// pattern and the expression was refused as not compiling.
function test_designer_ai_replace_hunt_escaped_tilde()
{
	pg_assert_true(pg_design_ai_regex_pattern('Write\~? us', false, false) !== null);
	pg_assert_same(1, preg_match(pg_design_ai_regex_pattern('a\~b', true, false), 'a~b'));
	pg_assert_same(1, preg_match(pg_design_ai_regex_pattern('a~b', true, false), 'a~b'));
	// An escaped backslash before ~ leaves the ~ to be escaped.
	pg_assert_same(1, preg_match(pg_design_ai_regex_pattern('a\\\\~b', true, false), 'a\\~b'));
}

// A place before or after a node inside a part the page runs (a locked
// element, a widget) is refused, as a parent that is one; before, the
// component went inside the locked part.
function test_designer_ai_replace_hunt_place_inside_a_kept_part()
{
	$tree = pg_design_ai_tree(array('type' => 'root', '_id' => 'sd_1', 'props' => array(), 'children' => array(
		array('type' => 'semantic', '_id' => 'sd_2', 'props' => array('tag' => 'div', '_locked' => true), 'children' => array(
			array('type' => 'semantic', '_id' => 'sd_3', 'props' => array('tag' => 'div'), 'children' => array(
				array('type' => 'semantic', '_id' => 'sd_6', 'props' => array('tag' => 'p', 'text' => 'Kept'), 'children' => array()),
			)),
		)),
		array('type' => 'semantic', '_id' => 'sd_4', 'props' => array('tag' => 'p', 'text' => 'Free'), 'children' => array()),
	)));
	$index = pg_design_ai_index($tree);
	$found = array('name' => 'Card', 'tree' => array('type' => 'root', 'props' => array(), 'children' => array()));

	foreach (array(array('after' => 'sd_6'), array('before' => 'sd_3'), array('parent' => 'sd_3')) as $where) {
		$r = pg_design_ai_place_op($tree, $index, array('op' => 'place_component', 'component' => '7') + $where, $found);
		pg_assert_false($r['ok'], json_encode($where));
		pg_assert_same('design_keep_inside', $r['code']);

		$block = pg_design_ai_place_op($tree, $index, array('op' => 'place_component', 'block' => 'features-grid') + $where, array('name' => 'Features', 'tree' => null));
		pg_assert_false($block['ok'], json_encode($where));
	}

	$ok = pg_design_ai_place_op($tree, $index, array('op' => 'place_component', 'component' => '7', 'after' => 'sd_4'), $found);
	pg_assert_true($ok['ok'], $ok['error']);
	pg_assert_same('shared_ref', $ok['tree']['children'][2]['type']);
}
