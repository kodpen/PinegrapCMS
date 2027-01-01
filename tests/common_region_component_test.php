<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a common region made a shared component: its content converted
 * into one block marked editable (includes/designer_region_import.php), and
 * the per-request read of which regions a component draws
 * (includes/fn/content.php).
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

function test_common_region_tree_one_editable_block()
{
	$r = pg_di_common_region_tree('<h2>Hello</h2><p>World</p>', null, array('php' => true));
	pg_assert_same('root', $r['tree']['type']);
	pg_assert_same(1, count($r['tree']['children']), 'one block');

	$block = $r['tree']['children'][0];
	pg_assert_same('semantic', $block['type']);
	pg_assert_same('div', $block['props']['tag']);
	pg_assert_same(1, $block['props']['_editable'], 'the block is an editable area');
	pg_assert_same(2, count($block['children']), 'the content inside it');
	pg_assert_same('Hello', $block['children'][0]['props']['text']);
}

function test_common_region_tree_empty_and_text()
{
	$empty = pg_di_common_region_tree('', null);
	pg_assert_same(1, count($empty['tree']['children']), 'an empty region is still one block to write into');
	pg_assert_same(array(), $empty['tree']['children'][0]['children']);

	$t = pg_di_common_region_tree('<p><?php echo 1; ?></p>', null, array('php' => false));
	pg_assert_same('text', $t['php'], 'PHP that does not run stays text');
}

// The component drawn: what the page's later passes get to read.
function common_region_drawn($content)
{
	$r = pg_di_common_region_tree($content, null, array('php' => true));
	return array($r, generate_style_code_from_tree($r['tree'], 'x', ''));
}

function test_common_region_tree_php_stays_text()
{
	$cases = array(
		'between elements'   => '<p>x</p><?php echo "PHP" . "RAN"; ?><p>y</p>',
		'short echo'         => '<p>a <?= "PHP" . "RAN" ?> b</p>',
		'not closed'         => '<p>x</p><?php echo "PHP" . "RAN";',
		'a block over two'   => '<?php if (1) { ?><p>x</p><?php } ?>',
		'in an attribute'    => '<p>x <a href="/a" title="<?php echo 1 ?>">l</a></p><div title="<?= 2 ?>">d</div>',
		'written as entity'  => '<p>x <b title="&lt;?php echo 1 ?&gt;">b</b> &lt;?php echo 2 ?&gt;</p><div>&lt;?= 3 ?&gt;</div>',
		'in an opaque block' => '<table><tr><td title="&lt;?php echo 1 ?&gt;">&lt;?= 2 ?&gt;</td></tr></table><video title="&lt;?= 3 ?&gt;"></video>',
		'in an svg'          => '<svg viewBox="0 0 1 1"><title>&lt;?= 1 ?&gt;</title><path d="M0 0" data-a="&lt;?= 2 ?&gt;"/></svg>',
		'in raw blocks'      => '<script>var a = "<?php echo 1 ?>";</script><style>a{content:"<?= 2 ?>"}</style><textarea><?= 3 ?></textarea><!-- <?= 4 ?> --><pre><?= 5 ?></pre>',
		'an address'         => '<p><a href="/a?b=<?= 1 ?>">l</a></p><img src="<?= 2 ?>" alt="<?= 3 ?>">',
	);
	foreach ($cases as $name => $content) {
		list($r, $html) = common_region_drawn($content);
		pg_assert_false(strpos($html, '<?') !== false, $name . ': no open tag is drawn: ' . $html);
		pg_assert_false(strpos($html, '<!--pg-custom-php:') !== false, $name . ': no code element is drawn: ' . $html);
		pg_assert_same(array(), $r['warnings'], $name);
	}
}

function test_common_region_tree_text_about_php_reads_the_same()
{
	list(, $html) = common_region_drawn('<p>Write &lt;?php first</p><div>Then &lt;?= x ?&gt;</div>');
	pg_assert_contains('Write &lt;?php first', $html);
	pg_assert_contains('Then &lt;?= x ?&gt;', $html, 'escaped once');
}

function test_common_region_tree_page_markers_stay_comments()
{
	$marker = '<!--pg-custom-php:' . base64_encode('echo 1;') . '-->';
	$cases = array($marker, '<p>x ' . $marker . '</p>', '<pre>' . $marker . '</pre>', '<!--PG-shared-ref:3-->',
		'<p>x <b title="' . h($marker) . '">b</b></p>');
	foreach ($cases as $content) {
		list(, $html) = common_region_drawn($content);
		pg_assert_false(stripos($html, '<!--pg-') !== false, 'inert: ' . $html);
	}
	list(, $html) = common_region_drawn('<!--pg-comments-block-->');
	pg_assert_false(strpos($html, '<!--pg-') !== false, 'the comments block is not drawn from the content');
}

function test_content_region_text()
{
	pg_assert_same('<p>a</p>', pg_di_content_region_text('<p>a</p>'));
	pg_assert_same('a <!--?php if ($a -->1) ?> b', pg_di_content_region_text('a <?php if ($a >1) ?> b'), 'it ends where the browser ends it');
	pg_assert_same('<script>"\u003C?php"</script>', pg_di_content_region_text('<script>"<?php"</script>'), 'a script reads the same characters');
	pg_assert_same('<ul>a</ul><span>b</span>', pg_di_content_region_text('<menu>a</menu><cregion>b</cregion>'), 'drawn as the browser draws the tag');
	pg_assert_same('<adx>a</adx><system-x>b</system-x>', pg_di_content_region_text('<adx>a</adx><system-x>b</system-x>'), 'only the page\'s own tags');
	pg_assert_same('<a title="&lt;?= 1 > 0 ?>">', pg_di_content_region_text('<a title="<?= 1 > 0 ?>">'));
}

// The classic page fills no placeholder written in the content but a page
// region's: the others show their name.
function test_common_region_tree_placeholders_stay_text()
{
	$tags = array(
		'<cregion>N1</cregion>', '<dregion "x">N1</dregion>', '<menu>N1</menu><div style="clear: both"></div>', '<menu_sequence>N1</menu_sequence>',
		'<system>N1</system>', '<login>N1</login>', '<ad>N1</ad>', '<tcloud>N1</tcloud>', '<cart></cart>', '<system></system>',
		'<mobile_switch></mobile_switch>', '<pdf></pdf>', '<if view>N1</if><else>N2</else>',
	);
	$live = '~<(dregion|(cregion|menu|menu_sequence|system|login|ad|tcloud|cart|mobile_switch|pdf|if|else)[\s>])~i';
	foreach ($tags as $tag) {
		$around = array('<div>a ' . $tag . ' z</div>', '<p>a ' . $tag . ' z</p>', '<pre>' . $tag . '</pre>', '<!-- ' . $tag . ' -->',
			'<table><tr><td>' . $tag . '</td></tr></table>', '<script>var a = \'' . $tag . '\';</script>',
			'<p>x <b title="' . h($tag) . '">b</b></p>');
		foreach ($around as $content) {
			list($r, $html) = common_region_drawn($content);
			pg_assert_false((bool) preg_match($live, $html), 'no live tag: ' . $html);
			pg_assert_false(strpos(json_encode($r['tree']), '"type":"region"') !== false, 'no region node: ' . $content);
		}
		if (strpos($tag, 'N1') !== false) {
			pg_assert_contains('N1', common_region_drawn($around[0])[1], 'its name stays on the page');
		}
	}
}

function test_common_region_tree_page_region_stays_a_region()
{
	$r = pg_di_common_region_tree('<div><pregion></pregion></div>', null);
	$node = $r['tree']['children'][0]['children'][0]['children'][0];
	pg_assert_same('page', $node['props']['regionType'], 'the classic page fills this one');
}

function test_common_region_component_category()
{
	pg_assert_same('common_region:12', pg_common_region_component_category('12'));
}

function test_common_region_components_read()
{
	$queries = array();
	$fetch = function ($sql) use (&$queries) {
		$queries[] = $sql;
		return array(
			array('id' => '7', 'category' => 'common_region:3'),
			array('id' => '9', 'category' => 'common_region:3'),
			array('id' => '8', 'category' => 'common_region:5'),
		);
	};

	$read = array();
	$out = pg_common_region_components_read($read, array(3, 5, 4), $fetch);
	pg_assert_same(array(3 => 7, 5 => 8, 4 => 0), $out, 'lowest id wins, 0 when not converted');
	pg_assert_same(1, count($queries));
	pg_assert_contains("'common_region:3', 'common_region:5', 'common_region:4'", $queries[0]);

	$out = pg_common_region_components_read($read, array(4, 3), $fetch);
	pg_assert_same(array(4 => 0, 3 => 7), $out);
	pg_assert_same(1, count($queries), 'ids read before are not asked again');

	pg_assert_same(array(0 => 0), pg_common_region_components_read($read, array(0), $fetch), 'no query for an empty id');
	pg_assert_same(1, count($queries));
}

function test_designer_component_style_choice()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');
	$designs = array(9, 4, 7);
	$placed = array(
		array('style_id' => 7, 'binned' => true),
		array('style_id' => 3, 'binned' => false),
		array('style_id' => 9, 'binned' => false),
	);
	pg_assert_same(4, pg_designer_component_style(4, $placed, $designs), 'the design asked for');
	pg_assert_same(9, pg_designer_component_style(0, $placed, $designs), 'a design placing it, outside the bin, that is a visual design');
	pg_assert_same(9, pg_designer_component_style(3, $placed, $designs), 'a classic style asked for is passed over');
	pg_assert_same(4, pg_designer_component_style(0, array(), $designs), 'else the first visual design');
	pg_assert_same(0, pg_designer_component_style(5, $placed, array()), 'none without a visual design');
}

function test_common_region_ids_from_categories()
{
	pg_assert_same(array(3, 12), pg_common_region_ids_from_categories(array(
		'common_region:12', 'cregion:5', 'common_region:3', 'common_region:3', 'common_region:0',
		'common_region:x', 'template:a', '', 'common_region:7 ',
	)), 'only well-formed common region categories, each once, in order');
	pg_assert_same(array(), pg_common_region_ids_from_categories(array()));
}

// A converted common region (and a designed pop-up) is drawn after the page's
// own passes for page conditions and page links have run: the component's
// drawing decides its own conditions and points its links itself.
function test_common_region_component_finish_decides_page_conditions()
{
	$signed_in = array('join' => 'all', 'conds' => array(array('token' => '__visit_signed_in', 'op' => '', 'operand' => '')));
	$signed_out = array('join' => 'all', 'conds' => array(array('token' => '__visit_signed_in', 'op' => 'empty', 'operand' => '')));
	$html = '<div>' . pg_page_fact_wrap('<p>Members only</p>', $signed_in)
		. pg_page_fact_wrap('<p>Sign in</p>', $signed_out) . '</div>';

	// An e-mail belongs to no visit: signed out.
	$out = pg_common_region_component_finish($html, true);
	pg_assert_false(strpos($out, 'Members only') !== false, 'a signed-in band is not shown to a signed-out visit: ' . $out);
	pg_assert_contains('<p>Sign in</p>', $out);
	pg_assert_false(strpos($out, '<!--pg-pf:') !== false, 'no condition marker is left');
}

function test_common_region_component_finish_page_link_marker_goes()
{
	$out = pg_common_region_component_finish('<p><span data-pg-page-link="0">x</span></p>', true);
	pg_assert_same('<p><span>x</span></p>', $out, 'the page-link marker never reaches the visitor');
}

function test_common_region_component_usage_read()
{
	$queries = array();
	$fetch = function ($sql) use (&$queries) {
		$queries[] = $sql;
		if (strpos($sql, 'FROM shared_components') !== false && strpos($sql, 'id IN') !== false) {
			// 7 draws region 3; 9 is a second row made from it and draws nothing.
			return array(
				array('id' => '7', 'category' => 'common_region:3'),
				array('id' => '9', 'category' => 'common_region:3'),
			);
		}
		if (strpos($sql, 'FROM shared_components') !== false) {
			return array(array('id' => '7', 'category' => 'common_region:3'), array('id' => '9', 'category' => 'common_region:3'));
		}
		if (strpos($sql, 'cregion_id IN') !== false) {
			return array(array('cregion_id' => '3', 'cregion_name' => 'Footer'));
		}
		if (strpos($sql, 'FROM cregion') !== false) {
			// A designer region printing the footer's tag: its own tag counts too.
			return (strpos($sql, 'Outer') === false)
				? array(array('cregion_name' => 'Outer', 'cregion_content' => '<p><cregion>Footer</cregion></p>'), array('cregion_name' => 'Plain', 'cregion_content' => '<p>Footer</p>'))
				: array();
		}
		if (strpos($sql, 'FROM style') !== false) {
			return array(
				array('style_id' => '2', 'style_code' => '<body><cregion>Footer</cregion></body>'),
				array('style_id' => '4', 'style_code' => '<body><cregion>Footer2</cregion></body>'),
			);
		}
		if (strpos($sql, 'FROM pregion') !== false) {
			return array(array('pregion_page' => '30', 'pregion_content' => '<div><cregion>Outer</cregion></div>'));
		}
		if (strpos($sql, 'FROM page') !== false) {
			return array(
				array('page_id' => '10', 'page_name' => 'home', 'page_folder' => '1', 'style_id' => '2', 'style_name' => 'Classic'),
				array('page_id' => '30', 'page_name' => 'about', 'page_folder' => '1', 'style_id' => '5', 'style_name' => 'Other'),
				array('page_id' => '40', 'page_name' => 'shop', 'page_folder' => '1', 'style_id' => '6', 'style_name' => 'Visual'),
			);
		}
		return array();
	};
	$trees = array(
		array('page_id' => '40', 'tree_json' => '{"type":"root","children":[{"type":"region","props":{"regionType":"common","regionName":"Footer"}}]}'),
		array('page_id' => '41', 'tree_json' => '{"type":"root","children":[{"type":"region","props":{"regionType":"page","regionName":"Footer"}}]}'),
	);

	$out = pg_shared_component_region_usage_read(array(7, 9, 8), $trees, $fetch);
	pg_assert_same(array(7), array_keys($out), 'only the row that draws the region');
	$pages = array();
	foreach ($out[7] as $u) {
		$pages[] = $u['page_id'];
		pg_assert_same('Footer', $u['common_region']);
	}
	sort($pages);
	pg_assert_same(array(10, 30, 40), $pages, 'style tag (not Footer2), page region through Outer, designer tree node');

	$queries = array();
	$none = function ($sql) use (&$queries) {
		$queries[] = $sql;
		return array();
	};
	pg_assert_same(array(), pg_shared_component_region_usage_read(array(5), $trees, $none));
	pg_assert_same(1, count($queries), 'one query when no row is a converted region');
	pg_assert_same(array(), pg_shared_component_region_usage_read(array(), $trees, $none));
	pg_assert_same(1, count($queries), 'no query for no ids');
}
