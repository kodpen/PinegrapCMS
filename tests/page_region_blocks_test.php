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
	$r = pg_di_page_region_blocks(array('<h2>First</h2>', '<p>Second</p>'), 2);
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

function test_page_region_blocks_php_stays_text()
{
	$r = pg_di_page_region_blocks(array('<p>x</p>', '<?php echo 1; ?><p>y</p>'), 2);
	$json = json_encode($r['blocks'], JSON_UNESCAPED_SLASHES);
	pg_assert_false(strpos($json, 'custom_php') !== false, 'no Custom PHP element is made: ' . $json);
	pg_assert_same('<!--?php echo 1; ?-->', $r['blocks'][1]['children'][0]['props']['html'], 'the comment a browser reads the tag as');
	pg_assert_same('y', $r['blocks'][1]['children'][1]['props']['text'], 'what stands beside it is still elements');
	pg_assert_same(array(), $r['warnings'], 'nothing changed for the page: no warning');
}

// A page region tag inside a row takes the next row, as the page fills its
// tags from the top: the region after it gets what is left.
function test_page_region_blocks_tag_in_a_row()
{
	$r = pg_di_page_region_blocks(array('<p>A</p><div>x <pregion></pregion></div>', '<p>B</p>', '<p>C</p>'), 2);
	$json = array(json_encode($r['blocks'][0]), json_encode($r['blocks'][1]));
	pg_assert_contains('"B"', $json[0], 'the second row stands in the first');
	pg_assert_same(array(), $r['blocks'][1]['children']);
	pg_assert_false(strpos(implode('', $json), '"region"') !== false, 'no region node is left');
	pg_assert_false(strpos(implode('', $json), '"C"') !== false, 'two tags, two rows');

	$one = pg_di_page_region_blocks(array('<div>x <pregion></pregion> y</div>'), 1);
	pg_assert_false(strpos(json_encode($one['blocks']), 'region') !== false, 'one tag, one row: the inner one stays empty');
}

// The two functions that read the rows ask for no PHP.
function test_region_rows_are_converted_as_content()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_region_import.php');
	foreach (array('pg_common_region_component', 'pg_page_region_blocks') as $name) {
		$at = strpos($src, 'function ' . $name . '(');
		pg_assert_true($at !== false, $name);
		$end = strpos($src, "\n}", $at);
		pg_assert_false(strpos(substr($src, $at, $end - $at), 'PHP_REGIONS') !== false, $name . ' does not ask whether PHP runs');
	}
}

// Page region content is put into a classic page after every region is filled.
function test_page_region_blocks_a_tag_in_content_stays_text()
{
	$text = function ($html) {
		return json_encode(pg_di_page_region_blocks(array($html), 1)['blocks'][0]);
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
