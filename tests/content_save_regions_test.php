<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the dynamic regions of a page on a content editor's save
 * (pg_designer_merge_restricted_tree() in includes/designer_access.php): the
 * ones the page has stay where they stand, and a new, moved or changed one
 * refuses the save with a message; and for the copy Duplicate Folder makes
 * with Find & Replace (duplicate_page_f.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');
require_once(PG_FUNCTIONS_DIR . '/duplicate_page_f.php');

function _test_csr_node($id, $type, $props, $children = array())
{
	$node = array('type' => $type, 'props' => $props, 'children' => $children);

	return ($id === '') ? $node : array('_id' => $id) + $node;
}

function _test_csr_text($id, $text)
{
	return _test_csr_node($id, 'content', array('contentType' => 'paragraph', 'text' => $text));
}

function _test_csr_region($id, $name, $attr = '')
{
	return _test_csr_node($id, 'region', array('regionType' => 'dynamic', 'regionName' => $name) + (($attr === '') ? array() : array('regionAttr' => $attr)));
}

// A page with a heading outside the marked area and $inside in it.
function _test_csr_page($inside, $outside = 'Title')
{
	return _test_csr_node('r', 'root', array(), array(
		_test_csr_text('h', $outside),
		_test_csr_node('e', 'semantic', array('tag' => 'div', '_editable' => 1), $inside),
	));
}

// The save of $sent over $stored: '' when taken, else the message. A refused
// one leaves the stored tree.
function _test_csr_save($stored, $sent)
{
	$tree = pg_designer_merge_restricted_tree($stored, $sent, $refusal);

	if ($refusal !== '') {
		pg_assert_same($stored, $tree, 'a refused save leaves the page as it was');
	}

	return $refusal;
}

function test_content_save_regions_new_one_is_refused()
{
	$stored = _test_csr_page(array(_test_csr_text('p', 'Words')));
	$said = pg_designer_region_refusal();
	pg_assert_contains('dynamic region', $said);

	pg_assert_same($said, _test_csr_save($stored, _test_csr_page(array(_test_csr_text('p', 'Words'), _test_csr_region('n', 'News')))), 'a region');
	pg_assert_same($said, _test_csr_save($stored, _test_csr_page(array(_test_csr_region('p', 'News')))), 'a text made a region');
	pg_assert_same($said, _test_csr_save($stored, _test_csr_page(array(
		_test_csr_text('p', 'Words'),
		_test_csr_node('c', 'semantic', array('tag' => 'div'), array(_test_csr_region('n', 'News'))),
	))), 'a region in a new block');

	foreach (array(
		'<dregion>News</dregion>',
		'a <DRegion "x">News</DREGION> b',
		'<dregion x>News</dregion>',
		'<dregionx>News</dregion>',
		'<dregion "x" ',
		'</dregion>',
		'<dre{pg-rv:__record__name}gion>News</dregion>',
		'<dre<cregion>Empty</cregion>gion>News</dregion>',
		'<dre<cre{pg-ru:__record__x}gion>Empty</cregion>gion>News</dregion>',
	) as $text) {
		pg_assert_same($said, _test_csr_save($stored, _test_csr_page(array(_test_csr_text('p', $text)))), $text);
		pg_assert_same($said, _test_csr_save($stored, _test_csr_page(array(_test_csr_text('p', 'Words')), $text)), 'outside the area: ' . $text);
	}
}

function test_content_save_regions_other_words_are_taken()
{
	$stored = _test_csr_page(array(_test_csr_text('p', 'Words')));

	foreach (array('New words', 'a < b > c', 'the dregion tag', '&lt;dregion&gt;News&lt;/dregion&gt;', '{pg-rv:__record__name}') as $text) {
		pg_assert_same('', _test_csr_save($stored, _test_csr_page(array(_test_csr_text('p', $text)))), $text);
	}

	$sent = $stored;
	$sent['children'][0]['props']['_notes'] = 'Ask about <dregion>News</dregion>';
	pg_assert_same('', _test_csr_save($stored, $sent), 'a note is never drawn');
}

function test_content_save_regions_one_that_is_there_stays()
{
	$stored = _test_csr_page(array(_test_csr_text('p', 'Words'), _test_csr_region('d', 'News', 'sports'), _test_csr_text('q', 'After')));

	$sent = _test_csr_page(array(_test_csr_text('n', 'Added'), _test_csr_text('p', 'Changed'), _test_csr_region('d', 'News', 'sports'), _test_csr_text('q', 'Too')), 'New title');
	$tree = pg_designer_merge_restricted_tree($stored, $sent, $refusal);
	pg_assert_same('', $refusal);
	pg_assert_same($sent['children'][1]['children'][2], $tree['children'][1]['children'][2], 'the region');
	pg_assert_same('Changed', $tree['children'][1]['children'][1]['props']['text'], 'the words beside it');

	// The blocks beside it may go, and the block it is in with it.
	pg_assert_same('', _test_csr_save($stored, _test_csr_page(array(_test_csr_region('d', 'News', 'sports')))));
	pg_assert_same('', _test_csr_save($stored, _test_csr_page(array(_test_csr_text('p', 'Words')))));
}

function test_content_save_regions_one_that_is_there_is_not_changed_or_moved()
{
	$region = _test_csr_region('d', 'News', 'sports');
	$box = _test_csr_node('b', 'semantic', array('tag' => 'div'), array(_test_csr_text('i', 'In')));
	$stored = _test_csr_page(array(_test_csr_text('p', 'Words'), $region, $box));
	$words = _test_csr_text('p', 'Words');
	$held = $box;
	$held['children'][] = $region;

	foreach (array(
		'another name' => array($words, _test_csr_region('d', 'Other', 'sports'), $box),
		'another attribute' => array($words, _test_csr_region('d', 'News', 'music'), $box),
		'no attribute' => array($words, _test_csr_region('d', 'News'), $box),
		'above the words' => array($region, $words, $box),
		'into a block' => array($words, $held),
		'twice' => array($words, $region, $region, $box),
		'under another id' => array($words, _test_csr_region('n', 'News', 'sports'), $box),
	) as $what => $inside) {
		pg_assert_same(pg_designer_region_refusal(), _test_csr_save($stored, _test_csr_page($inside)), $what);
	}
}

// The block a region stands in moves it too.
function test_content_save_regions_stay_when_their_block_is_moved()
{
	$box = _test_csr_node('b', 'semantic', array('tag' => 'div'), array(_test_csr_region('d', 'News')));
	$other = _test_csr_node('o', 'semantic', array('tag' => 'div'), array());
	$stored = _test_csr_page(array($box, $other));
	$filled = $other;
	$filled['children'] = array($box);

	pg_assert_same(pg_designer_region_refusal(), _test_csr_save($stored, _test_csr_page(array($other, $box))));
	pg_assert_same(pg_designer_region_refusal(), _test_csr_save($stored, _test_csr_page(array($filled))));
	pg_assert_same('', _test_csr_save($stored, _test_csr_page(array($box))));
}

function test_content_save_regions_a_stored_tag_still_saves()
{
	$tag = '<dregion "a">News</dregion>';
	$stored = _test_csr_page(array(_test_csr_text('p', 'Before ' . $tag), _test_csr_text('q', 'Words')), 'Top ' . $tag);

	pg_assert_same('', _test_csr_save($stored, _test_csr_page(array(_test_csr_text('p', 'Other words ' . $tag . ' and more'), _test_csr_text('q', 'New')), $tag . ' New top')));
	pg_assert_same('', _test_csr_save($stored, _test_csr_page(array(_test_csr_text('p', 'No tag'), _test_csr_text('q', 'New')), 'Top')));

	$said = pg_designer_region_refusal();
	pg_assert_same($said, _test_csr_save($stored, _test_csr_page(array(_test_csr_text('p', $tag . $tag), _test_csr_text('q', 'Words')))), 'a second one');
	pg_assert_same($said, _test_csr_save($stored, _test_csr_page(array(_test_csr_text('p', '<dregion "b">News</dregion>'), _test_csr_text('q', 'Words')))), 'another attribute');
	pg_assert_same($said, _test_csr_save($stored, _test_csr_page(array(_test_csr_text('p', 'Before'), _test_csr_text('q', $tag)))), 'in another text');
}

// A tree from before ids were stored: the editor gives ids when it opens it.
function test_content_save_regions_a_tree_without_ids_saves()
{
	$strip = function ($node) use (&$strip) {
		unset($node['_id']);
		$node['children'] = array_map($strip, $node['children']);

		return $node;
	};
	$sent = _test_csr_page(array(_test_csr_text('p', 'Words'), _test_csr_region('d', 'News'), _test_csr_region('k', 'Other')));
	$stored = $strip($sent);

	$more = _test_csr_page(array(_test_csr_text('n', 'Added'), _test_csr_text('p', 'Words'), _test_csr_region('d', 'News'), _test_csr_region('k', 'Other')));
	// Children outside the marked area are matched by position, so the area
	// itself is sent without an id of its own.
	unset($more['children'][1]['_id']);
	pg_assert_same('', _test_csr_save($stored, $more));

	$more['children'][1]['children'][] = _test_csr_region('z', 'News');
	pg_assert_same(pg_designer_region_refusal(), _test_csr_save($stored, $more));
}

// The values a page gives the open fields of a shared component it places.
function test_content_save_regions_in_the_values_of_a_placed_component()
{
	$place = function ($text) {
		$ref = _test_csr_node('s', 'shared_ref', array('sharedId' => 3, '_place' => array('f1' => $text)));

		return _test_csr_node('r', 'root', array(), array($ref));
	};
	$tag = '<dregion>News</dregion>';

	if (!function_exists('pg_co_clean_place')) {
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/component_overrides.php');
	}

	pg_assert_same(pg_designer_region_refusal(), _test_csr_save($place('Words'), $place($tag)));
	pg_assert_same('', _test_csr_save($place($tag), $place('More ' . $tag)));
	pg_assert_same('', _test_csr_save($place('Words'), $place('New words')));
}

// A page with no stored tree has no region to keep.
function test_content_save_regions_without_a_stored_tree()
{
	pg_assert_same(array(), pg_designer_merge_restricted_tree(null, _test_csr_page(array(_test_csr_region('d', 'News'))), $refusal));
	pg_assert_same(pg_designer_region_refusal(), $refusal);

	$plain = _test_csr_page(array(_test_csr_text('p', 'Words')));
	pg_assert_same($plain, pg_designer_merge_restricted_tree(null, $plain, $refusal));
	pg_assert_same('', $refusal);
}

// Every caller passes the message on; a designer never comes this way.
function test_content_save_regions_callers_say_why()
{
	$read = function ($file) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	};

	pg_assert_contains('pg_designer_merge_restricted_tree($stored_tree, $tree, $refusal)', $read('includes/designer_access.php'));
	pg_assert_contains('pg_duplicate_page_restricted_tree(', $read('duplicate_page_f.php'));
	pg_assert_contains("'message' => \$sc_refusal", $read('includes/panel/shared_component.php'));
	pg_assert_contains("'error' => \$refusal", $read('includes/fn/content_proposals.php'));

	$save = $read('includes/fn/designer.php');
	$gate = strpos($save, '$gate = pg_designer_gate_tree($tree, $page_id, $user);');
	pg_assert_true(($gate !== false) && ($gate < strpos($save, '    if ($dry_run) {', $gate - 200)), 'the dry run asks too, so no page of the save is written');

	$gated = pg_designer_gate_tree(_test_csr_page(array(_test_csr_region('d', 'News'))), 0, array('role' => 1));
	pg_assert_true($gated['ok'], 'a designer places one');
}

function test_content_save_regions_a_copy_with_find_and_replace()
{
	if (!function_exists('find_replace')) {
		require_once(PG_FUNCTIONS_DIR . '/find_replace.php');
	}

	$tree = _test_csr_page(array(
		_test_csr_text('p', 'Words'),
		_test_csr_region('d', 'News'),
		_test_csr_node('c', 'content', array('contentType' => 'custom_php', 'source' => 'echo "Words";')),
	));
	$stored_json = json_encode($tree);

	// The replaced tree through the content save's rules, as the copy does
	// (pg_duplicate_page_restricted_tree() then calls the same merge). A copy
	// of a classic page with no tree is left as the replacement made it.
	$merge = function ($find, $replace) use ($stored_json, &$out) {
		$keywords = array(array('find' => $find, 'replace' => $replace));
		$replaced = json_decode(duplicate_page_tree_find_replace($stored_json, $keywords), true);
		$out = pg_designer_merge_restricted_tree(json_decode($stored_json, true), $replaced, $refusal);

		return $refusal;
	};

	pg_assert_same('', $merge('Words', 'Other words'), 'plain text is replaced');
	pg_assert_same('Other words', $out['children'][1]['children'][0]['props']['text'], 'the replacement is kept');
	pg_assert_same('echo "Words";', $out['children'][1]['children'][2]['props']['source'], 'code is restored from the original, not replaced');

	$said = pg_designer_region_refusal();
	pg_assert_same($said, $merge('Words', '<dregion>Other</dregion>'), 'a replacement that makes a region');
	pg_assert_same($said, $merge('News', 'Other'), 'a replacement that renames the region');

	pg_assert_same('', $merge('Words', '<?php echo 1; ?>'), 'a PHP tag is taken as text');
	pg_assert_same('&lt;?php echo 1; ?>', $out['children'][1]['children'][0]['props']['text'], 'and defused');

	// A classic page has no tree to merge onto: the copy keeps the replacement.
	$kept = pg_duplicate_page_restricted_tree(array('page_tree_json' => '', 'page_tree_code' => '<p>x</p>'), '', 'copy', 0, $refusal);
	pg_assert_same('', $refusal, 'no tree, nothing to refuse');
	pg_assert_same('<p>x</p>', $kept['code']);
}

