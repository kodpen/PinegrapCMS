<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the proposal operation replace_text (includes/designer_ai.php):
 * one match, several, none, a match inside a <pg-keep> part, one element
 * named by node, letter case and whole words, only the words between tags,
 * and the refusal design.proposals.create answers for no match.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_MCP_ENTRY')) {
	define('PG_MCP_ENTRY', true);
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide_hints.php');
require_once(PG_FUNCTIONS_DIR . '/includes/oauth/server.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/dry_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/design.php');

// A page with a heading, two paragraphs (one with a link inside), a kept
// menu region and a paragraph whose words come from the data.
function _designer_ai_replace_text_tree()
{
	return pg_design_ai_tree(array(
		'type'     => 'root',
		'_id'      => 'sd_1',
		'props'    => array(),
		'children' => array(
			array(
				'type'     => 'semantic',
				'_id'      => 'sd_2',
				'props'    => array('tag' => 'section', 'cssClass' => 'about-team'),
				'children' => array(
					array('type' => 'semantic', '_id' => 'sd_3', 'props' => array('tag' => 'h2', 'text' => 'About our team'), 'children' => array()),
					array('type' => 'content', '_id' => 'sd_4', 'props' => array('contentType' => 'paragraph', 'text' => 'Read <a href="/about">about us</a> &amp; our team.'), 'children' => array()),
					array('type' => 'content', '_id' => 'sd_5', 'props' => array('contentType' => 'paragraph', 'text' => 'The teams meet on Monday.'), 'children' => array()),
					array('type' => 'region', '_id' => 'sd_6', 'props' => array('regionType' => 'menu', 'regionName' => 'about'), 'children' => array()),
					array('type' => 'content', '_id' => 'sd_7', 'props' => array('contentType' => 'paragraph', 'text' => 'about', '_bindings' => array('text' => 'page.title')), 'children' => array()),
				),
			),
		),
	));
}

function _designer_ai_replace_text_node($tree, $id)
{
	$node = pg_design_ai_node($tree, $id);

	return (string) $node['props']['text'];
}

function test_designer_ai_replace_text_is_an_operation()
{
	pg_assert_true(in_array('replace_text', pg_design_ai_op_names(), true), 'listed');

	$guide = pg_design_ai_ops_guide();

	pg_assert_true(isset($guide['replace_text']), 'a guide line');
	pg_assert_contains('find', $guide['replace_text'], 'names find');
}

function test_designer_ai_replace_text_one_match()
{
	$result = pg_design_ai_apply_ops(_designer_ai_replace_text_tree(), array(array('op' => 'replace_text', 'find' => 'Monday', 'replace' => 'Friday')));

	pg_assert_same(true, $result['ok'], 'ok: ' . $result['error']);
	pg_assert_same('The teams meet on Friday.', _designer_ai_replace_text_node($result['tree'], 'sd_5'), 'replaced');
	pg_assert_contains('sd_5', $result['lines'][0], 'step names the element');
	pg_assert_contains('"The teams meet on Monday."', $result['lines'][0], 'words before');
	pg_assert_contains('"The teams meet on Friday."', $result['lines'][0], 'words after');
}

function test_designer_ai_replace_text_several_matches_only_between_tags()
{
	$result = pg_design_ai_apply_ops(_designer_ai_replace_text_tree(), array(array('op' => 'replace_text', 'find' => 'about', 'replace' => 'a<b>')));

	pg_assert_same(true, $result['ok'], 'ok: ' . $result['error']);
	pg_assert_same('Read <a href="/about">a&lt;b&gt; us</a> &amp; our team.', _designer_ai_replace_text_node($result['tree'], 'sd_4'), 'address kept, replacement encoded');
	pg_assert_same('About our team', _designer_ai_replace_text_node($result['tree'], 'sd_3'), 'exact letters by default');
	pg_assert_same('about', _designer_ai_replace_text_node($result['tree'], 'sd_7'), 'bound words kept');

	$region = pg_design_ai_node($result['tree'], 'sd_6');

	pg_assert_same('about', $region['props']['regionName'], 'kept part untouched');

	$any = pg_design_ai_apply_ops(_designer_ai_replace_text_tree(), array(array('op' => 'replace_text', 'find' => 'team', 'replace' => 'crew', 'match_case' => false)));

	pg_assert_same(true, $any['ok'], 'any case: ' . $any['error']);
	pg_assert_same('About our crew', _designer_ai_replace_text_node($any['tree'], 'sd_3'), 'heading');
	pg_assert_same('Read <a href="/about">about us</a> &amp; our crew.', _designer_ai_replace_text_node($any['tree'], 'sd_4'), 'entity kept');
	pg_assert_same('The crews meet on Monday.', _designer_ai_replace_text_node($any['tree'], 'sd_5'), 'inside a word');
	pg_assert_contains('sd_3', $any['lines'][0], 'first element named');
	pg_assert_contains('sd_5', $any['lines'][0], 'last element named');

	$word = pg_design_ai_apply_ops(_designer_ai_replace_text_tree(), array(array('op' => 'replace_text', 'find' => 'team', 'replace' => 'crew', 'whole_word' => true)));

	pg_assert_same('The teams meet on Monday.', _designer_ai_replace_text_node($word['tree'], 'sd_5'), 'whole word only');
	pg_assert_same('Read <a href="/about">about us</a> &amp; our crew.', _designer_ai_replace_text_node($word['tree'], 'sd_4'), 'whole word found');

	$amp = pg_design_ai_apply_ops(_designer_ai_replace_text_tree(), array(array('op' => 'replace_text', 'find' => '& our', 'replace' => 'and our')));

	pg_assert_same('Read <a href="/about">about us</a> and our team.', _designer_ai_replace_text_node($amp['tree'], 'sd_4'), 'an entity read as its letter');
}

function test_designer_ai_replace_text_with_node()
{
	$result = pg_design_ai_apply_ops(_designer_ai_replace_text_tree(), array(array('op' => 'replace_text', 'find' => 'team', 'replace' => 'crew', 'node' => 'sd_5')));

	pg_assert_same(true, $result['ok'], 'ok: ' . $result['error']);
	pg_assert_same('The crews meet on Monday.', _designer_ai_replace_text_node($result['tree'], 'sd_5'), 'inside node');
	pg_assert_same('Read <a href="/about">about us</a> &amp; our team.', _designer_ai_replace_text_node($result['tree'], 'sd_4'), 'outside node kept');

	$section = pg_design_ai_apply_ops(_designer_ai_replace_text_tree(), array(array('op' => 'replace_text', 'find' => 'team', 'replace' => 'crew', 'node' => 'sd_2')));

	pg_assert_same(true, $section['ok'], 'a node holding others');

	$unknown = pg_design_ai_apply_ops(_designer_ai_replace_text_tree(), array(array('op' => 'replace_text', 'find' => 'team', 'replace' => 'crew', 'node' => 'sd_99')));

	pg_assert_same('design_node_unknown', $unknown['code'], 'unknown node');

	$kept = pg_design_ai_apply_ops(_designer_ai_replace_text_tree(), array(array('op' => 'replace_text', 'find' => 'about', 'replace' => 'x', 'node' => 'sd_6')));

	pg_assert_same('design_keep_inside', $kept['code'], 'a kept part named');
}

function test_designer_ai_replace_text_none_and_wrong_fields()
{
	$tree = _designer_ai_replace_text_tree();
	$none = pg_design_ai_apply_ops($tree, array(array('op' => 'replace_text', 'find' => 'Tuesday', 'replace' => 'Friday')));

	pg_assert_same(false, $none['ok'], 'no match refused');
	pg_assert_same('design_text_not_found', $none['code'], 'its code');
	pg_assert_same(0, $none['op'], 'its index');
	pg_assert_same('design_text_not_found', api_design_proposal_code($none['code']), 'answered as is');

	// The address and the class hold the word, the words do not.
	$address = pg_design_ai_apply_ops($tree, array(array('op' => 'replace_text', 'find' => '/about', 'replace' => '/us')));

	pg_assert_same('design_text_not_found', $address['code'], 'an address is no match');

	$class = pg_design_ai_apply_ops($tree, array(array('op' => 'replace_text', 'find' => 'about-team', 'replace' => 'x')));

	pg_assert_same('design_text_not_found', $class['code'], 'a class is no match');

	$bound = pg_design_ai_apply_ops($tree, array(array('op' => 'replace_text', 'find' => 'Tuesday', 'replace' => 'x', 'node' => 'sd_7')));

	pg_assert_same('design_text_not_found', $bound['code'], 'bound words are no match');

	$empty = pg_design_ai_apply_ops($tree, array(array('op' => 'replace_text', 'find' => '', 'replace' => 'x')));

	pg_assert_same('design_op_invalid', $empty['code'], 'empty find');

	$list = pg_design_ai_apply_ops($tree, array(array('op' => 'replace_text', 'find' => array('a'), 'replace' => 'x')));

	pg_assert_same('design_op_invalid', $list['code'], 'find as a list');

	$same = pg_design_ai_apply_ops($tree, array(array('op' => 'replace_text', 'find' => 'Monday', 'replace' => 'Monday')));

	pg_assert_same('design_op_invalid', $same['code'], 'nothing would change');
}

function test_designer_ai_replace_text_steps_are_cut()
{
	$long = str_repeat('word ', 80) . 'Monday';
	$tree = pg_design_ai_tree(array(
		'type'     => 'root',
		'_id'      => 'sd_1',
		'props'    => array(),
		'children' => array(
			array('type' => 'content', '_id' => 'sd_2', 'props' => array('contentType' => 'paragraph', 'text' => $long), 'children' => array()),
		),
	));
	$result = pg_design_ai_apply_ops($tree, array(array('op' => 'replace_text', 'find' => 'Monday', 'replace' => 'Friday')));

	pg_assert_same(true, $result['ok'], 'ok');
	pg_assert_true(mb_strlen($result['lines'][0]) < 600, 'cut line (' . mb_strlen($result['lines'][0]) . ')');
}

// The route answers the refusal with its own code, catalogued and hinted.
function test_designer_ai_replace_text_route_refusal()
{
	$catalogue = api_error_catalogue();

	pg_assert_true(isset($catalogue['design_text_not_found']), 'in api_error_catalogue()');

	$hint = pg_agent_guide_hint('design_text_not_found');

	pg_assert_true(is_array($hint), 'a hint');
	pg_assert_contains('design_pages_get', $hint['hint'], 'names the page read');
}

// A sentence with values ({var:N} where each child element is drawn) keeps
// its markers: they are the places of the elements, not words.
function test_designer_ai_replace_text_keeps_sentence_markers()
{
	$tree = pg_design_ai_tree(array(
		'type'     => 'root',
		'_id'      => 'sd_1',
		'props'    => array(),
		'children' => array(
			array(
				'type'     => 'semantic',
				'_id'      => 'sd_2',
				'props'    => array('tag' => 'p', 'text' => 'Pay {var:1} in 1 go'),
				'children' => array(
					array('type' => 'semantic', '_id' => 'sd_3', 'props' => array('tag' => 'b', 'text' => '10 TL'), 'children' => array()),
				),
			),
		),
	));

	$one = pg_design_ai_apply_ops($tree, array(array('op' => 'replace_text', 'find' => '1', 'replace' => 'one')));

	pg_assert_same(true, $one['ok'], 'ok');
	pg_assert_same('Pay {var:1} in one go', _designer_ai_replace_text_node($one['tree'], 'sd_2'), 'the marker kept');
	pg_assert_same('one0 TL', _designer_ai_replace_text_node($one['tree'], 'sd_3'), 'the value\'s own words');

	$var = pg_design_ai_apply_ops($tree, array(array('op' => 'replace_text', 'find' => 'var', 'replace' => 'v', 'node' => 'sd_2')));

	pg_assert_same(false, $var['ok'], 'a marker is no match');
	pg_assert_same('design_text_not_found', $var['code'], 'not found');
}

// Words broken over lines or with two spaces read as one space on the page:
// a typed space finds them, as it finds a no-break space.
function test_designer_ai_replace_text_space_finds_any_white_space()
{
	$tree = pg_design_ai_tree(array(
		'type'     => 'root',
		'_id'      => 'sd_1',
		'props'    => array(),
		'children' => array(
			array('type' => 'content', '_id' => 'sd_2', 'props' => array('contentType' => 'paragraph', 'text' => "Our team\n  meets&nbsp; on Monday."), 'children' => array()),
		),
	));

	$result = pg_design_ai_apply_ops($tree, array(array('op' => 'replace_text', 'find' => 'team meets on', 'replace' => 'crew meets on')));

	pg_assert_same(true, $result['ok'], 'found');
	pg_assert_same('Our crew meets on Monday.', _designer_ai_replace_text_node($result['tree'], 'sd_2'), 'replaced');

	$double = pg_design_ai_apply_ops($tree, array(array('op' => 'replace_text', 'find' => 'team  meets', 'replace' => 'crew meets', 'match_case' => false)));

	pg_assert_same(true, $double['ok'], 'two typed spaces, any case');
}

// Words found that already read as asked change nothing: that is said, not
// "not on the page", which would send the agent to read the page again.
function test_designer_ai_replace_text_words_already_so()
{
	$result = pg_design_ai_apply_ops(_designer_ai_replace_text_tree(), array(array('op' => 'replace_text', 'find' => 'monday', 'replace' => 'Monday', 'match_case' => false)));

	pg_assert_same(false, $result['ok'], 'nothing to change');
	pg_assert_same('design_op_invalid', $result['code'], 'not design_text_not_found');
	pg_assert_contains('already', $result['error'], 'says the words already read so');
}
