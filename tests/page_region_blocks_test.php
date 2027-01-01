<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a page's own regions moved into its tree: one block marked
 * editable per page region node, in the order the page fills them
 * (includes/designer_region_import.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_region_import.php');

function test_page_region_blocks_one_per_node_in_order()
{
	$r = pg_di_page_region_blocks(array('<h2>First</h2>', '<p>Second</p>'), 2, array('php' => true));
	pg_assert_same(2, count($r['blocks']));
	foreach ($r['blocks'] as $b) {
		pg_assert_same('semantic', $b['type']);
		pg_assert_same(1, $b['props']['_editable'], 'each block is an editable area');
	}
	pg_assert_same('First', $r['blocks'][0]['children'][0]['props']['text']);
	pg_assert_same('Second', $r['blocks'][1]['children'][0]['props']['text']);
}

function test_page_region_blocks_missing_and_extra_rows()
{
	$r = pg_di_page_region_blocks(array('<p>Only</p>'), 3);
	pg_assert_same(3, count($r['blocks']), 'a node without a row still gets a block');
	pg_assert_same(array(), $r['blocks'][1]['children']);
	pg_assert_same(array(), $r['blocks'][2]['children']);

	$extra = pg_di_page_region_blocks(array('<p>A</p>', '<p>B</p>'), 1);
	pg_assert_same(1, count($extra['blocks']), 'a row no node draws is left out, as the page left it out');

	$none = pg_di_page_region_blocks(array(), 0);
	pg_assert_same(array(), $none['blocks']);
}

function test_page_region_blocks_php_warnings_numbered()
{
	$r = pg_di_page_region_blocks(array('<p>x</p>', '<?php echo 1; ?>'), 2, array('php' => true, 'hosted' => true));
	pg_assert_same('custom_php', $r['blocks'][1]['children'][0]['props']['contentType'], 'PHP is a code node inside the block');
	pg_assert_same(1, count($r['warnings']), 'only the region with PHP is warned about');
	pg_assert_true(strpos($r['warnings'][0], '2') !== false, 'the warning names the region');

	$off = pg_di_page_region_blocks(array('<?php echo 1; ?>'), 1, array('php' => false, 'hosted' => true));
	pg_assert_same(array(), $off['warnings'], 'PHP that does not run stays text, no warning');
}

// Page region content is put into a classic page after every region is filled.
function test_page_region_blocks_a_tag_in_content_stays_text()
{
	$text = function ($html) {
		return json_encode(pg_di_page_region_blocks(array($html), 1, array('php' => true))['blocks'][0]);
	};
	foreach (array('system', 'cregion', 'dregion', 'menu', 'menu_sequence', 'login', 'ad', 'cart', 'tcloud', 'mobile_switch', 'pdf', 'pregion') as $tag) {
		foreach (array('<p>Add <b><' . $tag . '>my-page</' . $tag . '></b> here</p>', '<div><' . $tag . '>my-page</' . $tag . '></div>',
			'<div><' . $tag . '><i>my-page</i></' . $tag . '></div>', '<pre><' . $tag . '>my-page</' . $tag . '></pre>') as $html) {
			$tree = $text($html);
			pg_assert_false(strpos($tree, '"region"') !== false, $tag . ': no region is drawn: ' . $tree);
			pg_assert_contains('my-page', $tree, $tag . ': its words stay');
			pg_assert_false(strpos(stripslashes($tree), '<' . $tag . '>') !== false, $tag . ': nothing the page would fill: ' . $tree);
		}
		pg_assert_false(strpos($text('<div>a<' . $tag . '></' . $tag . '></div>'), '"region"') !== false, $tag . ': an empty one draws nothing');
	}
	pg_assert_false(strpos($text('<p>a</p><!--pg-comments-block-->'), 'comments') !== false, 'the comments marker is a comment there');
}

function test_content_tags_as_text_where_they_stand()
{
	pg_assert_same('<b><bdi> a </bdi></b>', pg_di_content_tags_as_text('<b><system> a </system></b>'));
	pg_assert_same('<bdi>a</bdi>', pg_di_content_tags_as_text('<dregion "x=1">a</dregion>'));
	pg_assert_same('<menu role="list"><li>a</li></menu><menu class="m"></menu>', pg_di_content_tags_as_text('<menu><li>a</li></menu><menu class="m"></menu>'));
	pg_assert_same('<a title="&lt;system>a&lt;/system>">x</a>', pg_di_content_tags_as_text('<a title="<system>a</system>">x</a>'));
	pg_assert_same('<textarea>&lt;ad>a&lt;/ad></textarea>', pg_di_content_tags_as_text('<textarea><ad>a</ad></textarea>'));
	pg_assert_same('<script>var a = "<menu>b<\\/menu>";</script>', pg_di_content_tags_as_text('<script>var a = "<menu>b</menu>";</script>'));
	pg_assert_same('<!-- system>a/system> -->', pg_di_content_tags_as_text('<!-- <system>a</system> -->'));
	$plain = '<address>a</address><p>&lt;system&gt;a&lt;/system&gt;</p><menuitem>b</menuitem><video src="a.mp4"></video>';
	pg_assert_same($plain, pg_di_content_tags_as_text($plain), 'nothing else is touched');
}
