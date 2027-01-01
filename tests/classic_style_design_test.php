<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a classic style opened in the visual designer
 * (includes/fn/classic_style_design.php): which rows may open, the style's
 * code read as one frame component, and the page tree placing it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_style_design.php');

function _test_csd_doc($head, $body, $body_attrs = '')
{
	return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Site</title><meta_tags></meta_tags>'
		. $head . '<stylesheet></stylesheet></head><body' . $body_attrs . '>' . $body . '</body></html>';
}

// Every node of a tree, depth first, the root left out.
function _test_csd_nodes($nodes)
{
	$out = array();
	foreach ($nodes as $n) {
		$out[] = $n;
		if (!empty($n['children'])) $out = array_merge($out, _test_csd_nodes($n['children']));
	}
	return $out;
}

function test_classic_style_refusal()
{
	$ok = array('style_type' => 'custom', 'style_layout' => '', 'style_code' => '<html></html>');
	pg_assert_same('', pg_classic_style_refusal($ok));
	pg_assert_true(pg_classic_style_refusal(array_merge($ok, array('style_layout' => 'visual_designer'))) !== '', 'a visual design');
	pg_assert_true(pg_classic_style_refusal(array_merge($ok, array('style_type' => 'system', 'style_layout' => 'one_column'))) !== '', 'an older system style');
	pg_assert_true(pg_classic_style_refusal(array_merge($ok, array('style_code' => "  \n"))) !== '', 'no code');
	pg_assert_true(pg_classic_style_refusal(null) !== '', 'no row');
	// Before the update gives pages a tree column, the editor's save writes
	// the first tab's code over style_code: the classic code would be lost.
	pg_assert_true(pg_classic_style_refusal($ok, false) !== '', 'database not updated');
	pg_assert_same('', pg_classic_style_refusal($ok, true));
}

function test_classic_style_frame_regions_and_root()
{
	$doc = _test_csd_doc('', '<header class="top"><cregion>header</cregion></header><main><pregion></pregion><system></system></main>',
		' class="home" id="top"');
	$f = pg_classic_style_frame($doc, function ($name) {
		return array('regionType' => $name === 'header' ? 'designer' : 'common');
	});

	// Body attributes and the title go to each page's root, not the component.
	pg_assert_same('home', $f['root_props']['cssClass']);
	pg_assert_same('top', $f['root_props']['id']);
	pg_assert_same('Site', $f['root_props']['title']);
	pg_assert_same('root', $f['frame']['type']);
	pg_assert_same(array(), $f['frame']['props']);

	$regions = array();
	foreach (_test_csd_nodes($f['frame']['children']) as $n) {
		pg_assert_true(!empty($n['_id']), 'every node has an id');
		if ($n['type'] === 'region') $regions[] = $n['props']['regionType'] . ':' . $n['props']['regionName'];
	}
	pg_assert_same(array('designer:header', 'page:', 'system:'), $regions);

	// Written back, the frame prints the same placeholders in the same order.
	$code = generate_style_code_from_tree($f['frame'], 'x');
	pg_assert_true(strpos($code, '<cregion>header</cregion>') < strpos($code, '<pregion></pregion>'), 'cregion before pregion');
	pg_assert_true(strpos($code, '<pregion></pregion>') < strpos($code, '<system></system>'), 'pregion before system');
}

function test_classic_style_frame_keeps_theme_framework()
{
	$doc = _test_csd_doc('<link rel="stylesheet" href="{path}bootstrap.css"><script src="{path}jquery.min.js"></script>', '<pregion></pregion>');
	$f = pg_classic_style_frame($doc);
	$css = array_map(function ($a) { return $a['content']; }, $f['css']);
	$js  = array_map(function ($a) { return $a['content']; }, $f['js']);
	pg_assert_same(array('{path}bootstrap.css'), $css);
	pg_assert_same(array('{path}jquery.min.js'), $js);
}

function test_classic_style_page_tree()
{
	$t = pg_classic_style_page_tree(array('cssClass' => 'home', 'title' => 'Site'), 12, 'Main style');
	pg_assert_same('root', $t['type']);
	pg_assert_same('home', $t['props']['cssClass']);
	pg_assert_same(1, count($t['children']));
	$ref = $t['children'][0];
	pg_assert_same('shared_ref', $ref['type']);
	pg_assert_same(12, $ref['props']['sharedId']);
	pg_assert_same('Main style', $ref['props']['sharedName']);
	pg_assert_same(array(), $ref['children']);
}

function test_classic_style_component_category()
{
	pg_assert_same('classic_style:7', pg_classic_style_component_category('7'));
}

function test_classic_style_frame_places_converted_common_region()
{
	$doc = _test_csd_doc('', '<div><cregion>footer</cregion><cregion>note</cregion></div>');
	$f = pg_classic_style_frame($doc, function ($name) {
		return $name === 'footer' ? array('sharedId' => 9, 'sharedName' => 'Footer') : array('regionType' => 'common');
	});
	$kinds = array();
	foreach (_test_csd_nodes($f['frame']['children']) as $n) {
		if ($n['type'] === 'shared_ref') $kinds[] = 'ref:' . $n['props']['sharedId'] . ':' . $n['props']['sharedName'];
		if ($n['type'] === 'region') $kinds[] = $n['props']['regionType'] . ':' . $n['props']['regionName'];
	}
	pg_assert_same(array('ref:9:Footer', 'common:note'), $kinds);
}

function test_classic_style_site_file_name()
{
	pg_assert_same('custom.css', pg_classic_style_site_file_name('{path}custom.css', '/'));
	pg_assert_same('custom.css', pg_classic_style_site_file_name('{PATH}custom.css?v=3', '/'));
	pg_assert_same('my file.js', pg_classic_style_site_file_name('{path}my%20file.js#x', '/'));
	pg_assert_same('custom.css', pg_classic_style_site_file_name('/custom.css', '/'));
	pg_assert_same('custom.css', pg_classic_style_site_file_name('/site/custom.css', '/site/'));
	pg_assert_same('', pg_classic_style_site_file_name('{path}{software_directory}/livesite.src.css', '/'));
	pg_assert_same('', pg_classic_style_site_file_name('//cdnjs.cloudflare.com/a/flexslider.css', '/'));
	pg_assert_same('', pg_classic_style_site_file_name('https://example.com/custom.css', '/'));
	pg_assert_same('', pg_classic_style_site_file_name('{path}css/custom.css', '/'));
	pg_assert_same('', pg_classic_style_site_file_name('custom.css', '/'));
	pg_assert_same('', pg_classic_style_site_file_name('{path}', '/'));
}

function test_classic_style_managed_files()
{
	$doc = _test_csd_doc(
		'<link rel="stylesheet" href="{path}theme.css"><link rel="stylesheet" href="{path}custom.css?v=2">'
		. '<link rel="stylesheet" href="//cdn.example.com/x.css"><link rel="stylesheet" href="{path}{software_directory}/livesite.src.css">'
		. '<script src="{path}scripts.js"></script><script src="{path}missing.js"></script>',
		'<pregion></pregion>'
	);
	$f = pg_classic_style_frame($doc);
	$own = function ($name) { return in_array($name, array('custom.css', 'scripts.js'), true); };
	$css = pg_classic_style_managed_files($f['css'], $own, '/');
	$js  = pg_classic_style_managed_files($f['js'], $own, '/');

	$row = function ($list) {
		return array_map(function ($a) { return array($a['type'], $a['name'], $a['content'], $a['_file']); }, $list);
	};
	pg_assert_same(array(
		array('external-css', '{path}theme.css', '{path}theme.css', false),
		array('external-css', 'custom.css', '/custom.css', true),
		array('external-css', 'x.css', '//cdn.example.com/x.css', false),
		array('external-css', 'livesite.src.css', '{path}{software_directory}/livesite.src.css', false),
	), $row($css));
	pg_assert_same(array(
		array('external-js', 'scripts.js', '/scripts.js', true),
		array('external-js', '{path}missing.js', '{path}missing.js', false),
	), $row($js));
}

function test_classic_style_managed_files_dedupes_and_keeps_module()
{
	$list = array(
		pg_di_asset_entry('external-js', 'a.js', '{path}a.js', false),
		pg_di_asset_entry('external-js', 'a.js', '{path}a.js?v=2', false),
		pg_di_asset_entry('css', 'inline.css', 'body{}', false),
	);
	$list[0]['module'] = true;
	$out = pg_classic_style_managed_files($list, function () { return true; }, '/');
	pg_assert_same(2, count($out));
	pg_assert_same('/a.js', $out[0]['content']);
	pg_assert_true(!empty($out[0]['module']));
	pg_assert_same('css', $out[1]['type']);
}

function test_classic_style_folder_styles()
{
	$folders = array(
		array('folder_id' => 1, 'folder_parent' => 0, 'folder_style' => 7, 'folder_level' => 0),
		array('folder_id' => 2, 'folder_parent' => 1, 'folder_style' => 0, 'folder_level' => 1),
		array('folder_id' => 3, 'folder_parent' => 2, 'folder_style' => 0, 'folder_level' => 2),
		array('folder_id' => 4, 'folder_parent' => 1, 'folder_style' => 9, 'folder_level' => 1),
		array('folder_id' => 5, 'folder_parent' => 4, 'folder_style' => 0, 'folder_level' => 2),
		// A parent that is not there, and two folders naming each other.
		array('folder_id' => 6, 'folder_parent' => 99, 'folder_style' => 0, 'folder_level' => 1),
		array('folder_id' => 7, 'folder_parent' => 8, 'folder_style' => 0, 'folder_level' => 1),
		array('folder_id' => 8, 'folder_parent' => 7, 'folder_style' => 0, 'folder_level' => 1),
	);
	$styles = pg_classic_style_folder_styles($folders);
	pg_assert_same(7, $styles[1], 'the root folder\'s own style');
	pg_assert_same(7, $styles[2], 'from the parent');
	pg_assert_same(7, $styles[3], 'from the grandparent');
	pg_assert_same(9, $styles[4], 'a folder\'s own style wins');
	pg_assert_same(9, $styles[5], 'from the nearest folder with one');
	pg_assert_same(0, $styles[6], 'a missing parent');
	pg_assert_same(0, $styles[7], 'a loop');
	pg_assert_same(0, $styles[8], 'a loop');

	$bare = pg_classic_style_folder_styles(array(array('folder_id' => '1', 'folder_parent' => '0', 'folder_style' => '0', 'folder_level' => '0')));
	pg_assert_same(array(1 => 0), $bare, 'a root folder with no style');
}

function test_classic_style_folder_page_tree()
{
	$t = pg_classic_style_folder_page_tree(pg_classic_style_page_tree(array('cssClass' => 'home  dark', 'title' => 'Site'), 12, 'Frame'), 'wide home');
	pg_assert_same('wide home dark', $t['props']['cssClass'], 'the design classes first, each once');
	pg_assert_same('Site', $t['props']['title']);
	pg_assert_same('shared_ref', $t['children'][0]['type']);
	pg_assert_same(12, $t['children'][0]['props']['sharedId']);

	$plain = pg_classic_style_folder_page_tree(pg_classic_style_page_tree(array(), 3, 'Frame'), '');
	pg_assert_same(pg_classic_style_page_tree(array(), 3, 'Frame'), $plain, 'no classes: the style\'s own page tree');
	pg_assert_same(array('cssClass' => 'x'), pg_classic_style_folder_page_tree(pg_di_root(array()), 'x')['props'], 'a root with no class');
}

// A classic style listed on the designer home (a page of it has a tree) opens
// without ?classic=1 and its editor posts the row's framework key, Bootstrap 5
// for a classic row. The converting save marks it 'legacy' whatever is posted:
// a Bootstrap 5 design drops the activated theme its pages printed and loads
// Bootstrap 5 over the pages that still draw the style's code.
function test_classic_style_converting_save_marks_legacy()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	pg_assert_true(strpos($src, "pg_classic_style_mark_design(\$style_id, 'legacy', ") !== false, 'the converting save marks the design legacy');
	pg_assert_true(strpos($src, "pg_classic_style_mark_design(\$style_id, \$style_data['framework']") === false, 'not the posted framework');
}

// get_page_content.php prints style_head only for a 'system' style, so a
// classic custom style never printed it; flipping the row must not start.
function test_classic_style_design_columns()
{
	pg_assert_same(array('style_type' => 'system', 'style_layout' => 'visual_designer', 'style_head' => '', 'style_framework' => 'legacy'),
		pg_classic_style_design_columns('custom', 'legacy'));
	// The editor's save wrote the row (and the Head code typed there) first.
	pg_assert_same(array('style_type' => 'system', 'style_layout' => 'visual_designer', 'style_framework' => 'legacy'),
		pg_classic_style_design_columns('system', 'legacy'));
	// No framework column yet.
	pg_assert_same(array('style_type' => 'system', 'style_layout' => 'visual_designer', 'style_head' => ''),
		pg_classic_style_design_columns('custom', null));
}

// The editor opened on a classic style starts its Head code field empty:
// what the field holds is printed once the style is a design.
function test_classic_style_editor_starts_without_dormant_head()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_system_style.php');
	pg_assert_true(strpos($src, "(string)\$row['style_type'] !== 'custom') ? \$row['style_head'] : ''") !== false, 'the head field starts empty');
}

// A page holding a region element without a name is refused, and with it the
// page whose style asks for the site's own tag cloud (<tcloud></tcloud>).
function test_classic_style_frame_nameless_regions()
{
	$read = function ($search_page) {
		$f = pg_classic_style_frame('<html><body><div><tcloud></tcloud><menu></menu><ad></ad><login></login><cregion></cregion></div>'
			. '<system></system><cart></cart><menu>main</menu><pregion></pregion></body></html>', null, $search_page);
		$found = array();
		$walk = function ($n) use (&$walk, &$found) {
			if ($n['type'] === 'region') $found[] = $n['props']['regionType'] . ':' . $n['props']['regionName'];
			foreach ((array)($n['children'] ?? array()) as $c) $walk($c);
		};
		$walk($f['frame']);
		return $found;
	};
	pg_assert_same(array('tag_cloud:find', 'system:', 'cart:', 'menu:main', 'page:'), $read('find'), 'the cloud reads the search page, the rest draw nothing');
	pg_assert_same(array('system:', 'cart:', 'menu:main', 'page:'), $read(''), 'no search page, no cloud');
}
