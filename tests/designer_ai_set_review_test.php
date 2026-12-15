<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the review of a set in the designer's Assistant panel
 * (includes/designer_ai.php, assets/js/designer_ai.js): the words before and
 * after a proposal keeps for its card, the panel's door that applies one
 * card to its saved page, and the words the panel draws a set with.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

function _designer_ai_review_tree($title, $lead, $extra = null)
{
	$children = array(
		array('_id' => 'sd_2', 'type' => 'semantic', 'tag' => 'h2', 'props' => array('text' => $title), 'children' => array()),
		array('_id' => 'sd_3', 'type' => 'semantic', 'tag' => 'p', 'props' => array('text' => $lead), 'children' => array()),
	);

	if ($extra !== null) {
		$children[] = array('_id' => 'sd_4', 'type' => 'semantic', 'tag' => 'p', 'props' => array('text' => $extra), 'children' => array());
	}

	return array('_id' => 'root', 'type' => 'root', 'props' => array(), 'children' => $children);
}

function test_designer_ai_review_word_changes_before_and_after()
{
	$before = _designer_ai_review_tree('About us', 'We bake bread.', 'Old note');
	$after = _designer_ai_review_tree('About us', 'We bake bread since 1990.', null);
	$after['children'][] = array('_id' => 'sd_9', 'type' => 'semantic', 'tag' => 'p', 'props' => array('text' => 'Call us'), 'children' => array());

	$words = pg_design_ai_word_changes($before, $after);

	pg_assert_same(array(
		array('id' => 'sd_3', 'before' => 'We bake bread.', 'after' => 'We bake bread since 1990.'),
		array('id' => 'sd_9', 'before' => '', 'after' => 'Call us'),
		array('id' => 'sd_4', 'before' => 'Old note', 'after' => ''),
	), $words, 'changed, added in page order, then taken away; the unchanged title is left out');
}

function test_designer_ai_review_word_changes_keep_at_most_the_limit()
{
	$before = _designer_ai_review_tree('A', 'B');
	$after = _designer_ai_review_tree('A2', 'B2');

	pg_assert_same(1, count(pg_design_ai_word_changes($before, $after, 1)), 'cut at the limit');
	pg_assert_same(array(), pg_design_ai_word_changes($before, $before), 'no change, no words');
	pg_assert_same(30, PG_DESIGN_AI_WORDS_KEPT);
}

function test_designer_ai_review_sentence_places_are_not_words()
{
	$before = _designer_ai_review_tree('Hello', 'x');
	$after = _designer_ai_review_tree('Hello {var:1} world', 'x');
	$words = pg_design_ai_word_changes($before, $after);

	pg_assert_same('Hello world', $words[0]['after'], 'a child element\'s place is not a word');
}

// The panel's door applies one card of a set to its saved page, and the tab
// lists the person's talk with the chosen assistant.
function test_designer_ai_review_panel_door()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

	pg_assert_contains("case 'ai_apply_page':", $src);
	pg_assert_contains("pg_design_ai_tab_state(\$user, pg_design_ai_tab_agent(\$agents, (string) (\$request['agent'] ?? '')), \$page_id)", $src);
	pg_assert_contains("'words'       => isset(\$steps['words'])", $src, 'a proposal presents its words');
}

function test_designer_ai_review_panel_words_are_given()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js');
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

	preg_match_all("~\\bt\\('([a-z_]+)'~", $js, $m);

	foreach (array_unique($m[1]) as $key) {
		pg_assert_contains("'" . $key . "'", $src, 'the panel word ' . $key . ' is given by pg_design_ai_editor_config()');
	}
}
