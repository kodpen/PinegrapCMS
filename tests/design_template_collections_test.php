<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the collections the design templates ship
 * (includes/design_templates/*.php): which page forms carry the collection
 * flag, and the field kinds (_cf.kind) on their controls, which must be a
 * kind of pg_coll_kinds() that the control's field type can have.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The templates as the loader reads them, by id, read once per run.
function _test_tpl_coll_templates()
{
	static $out = null;
	if ($out === null) {
		$out = array();
		foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
			$out[basename($file, '.php')] = _pg_tpl_include($file);
		}
	}
	return $out;
}

// An attribute of a node's _attrs, or null.
function _test_tpl_coll_attr($node, $name)
{
	$attrs = (isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) ? $node['props']['_attrs'] : array();
	foreach ($attrs as $a) {
		if (is_array($a) && isset($a['name']) && $a['name'] === $name) return isset($a['value']) ? (string)$a['value'] : '';
	}
	return null;
}

// The keys of a template's pages whose form is a collection.
function _test_tpl_coll_form_keys($tpl)
{
	$keys = array();
	foreach ((isset($tpl['pages']) && is_array($tpl['pages'])) ? $tpl['pages'] : array() as $p) {
		if (!empty($p['form']['collection'])) $keys[] = (string)$p['key'];
	}
	return $keys;
}

// The form field type a control node becomes, as pg_coll_kinds() names it.
function _test_tpl_coll_field_type($node)
{
	$tag = isset($node['props']['tag']) ? (string)$node['props']['tag'] : '';
	if ($tag === 'select') return 'pick list';
	if ($tag === 'textarea') return 'text area';
	if ($tag !== 'input') return '';
	$type = (string)_test_tpl_coll_attr($node, 'type');
	if ($type === 'file') return 'file upload';
	if ($type === 'radio') return 'radio button';
	if ($type === 'checkbox') return 'check box';
	return 'text box';
}

// Every node of the trees in $value (pages, widgets, shared parts).
function _test_tpl_coll_nodes($value, &$out)
{
	if (!is_array($value)) return;
	if (isset($value['type']) && isset($value['props']) && is_array($value['props'])) $out[] = $value;
	foreach ($value as $child) {
		if (is_array($child)) _test_tpl_coll_nodes($child, $out);
	}
}

// The page forms that are collections, by template: blog, staff, menu,
// events, articles and stories, and the blog categories of hello-pinegrap.
function test_design_template_collection_forms()
{
	$expected = array(
		'hello-pinegrap'      => array('blog_category_new', 'blog_new', 'staff_entry'),
		'pinegrap-appstudio'  => array('app_new', 'blog_new', 'release_new', 'staff_entry'),
		'pinegrap-bookshop'   => array('blog_new', 'event_new', 'staff_entry'),
		'pinegrap-boutique'   => array('blog_new', 'staff_entry'),
		'pinegrap-cafe'       => array('blog_new', 'event_new', 'menu_new', 'place_entry', 'staff_entry'),
		'pinegrap-clinic'     => array('blog_new', 'place_entry', 'staff_entry'),
		'pinegrap-courses'    => array('blog_new', 'staff_entry'),
		'pinegrap-events'     => array('blog_new', 'event_new', 'place_entry', 'staff_entry'),
		'pinegrap-forum'      => array('blog_new', 'staff_entry'),
		'pinegrap-law'        => array('blog_new', 'place_entry', 'staff_entry'),
		'pinegrap-magazine'   => array('blog_new', 'staff_entry'),
		'pinegrap-news'       => array('blog_new', 'staff_entry'),
		'pinegrap-playground' => array('blog_new', 'staff_entry'),
		'pinegrap-portfolio'  => array('blog_new', 'project_new', 'staff_entry'),
		'pinegrap-realestate' => array('blog_new', 'listing_new', 'place_entry', 'staff_entry'),
		'pinegrap-salon'      => array('blog_new', 'place_entry', 'staff_entry'),
		'pinegrap-store'      => array('blog_new', 'staff_entry'),
		'pinegrap-launch'     => array('blog_new', 'staff_entry'),
		'pinegrap-dealership' => array('blog_new', 'place_entry', 'staff_entry', 'vehicle_new'),
		'pinegrap-hotel'      => array('blog_new', 'place_entry', 'room_new', 'staff_entry'),
		'pinegrap-market'     => array('blog_new', 'seller_new', 'staff_entry'),
		'pinegrap-photo'      => array('blog_new', 'gallery_new', 'place_entry', 'staff_entry'),
		'pinegrap-charity'    => array('blog_new', 'campaign_new', 'event_new', 'place_entry', 'report_new', 'staff_entry'),
		'pinegrap-social'     => array('blog_new', 'my_profile', 'post_new', 'staff_entry'),
		'pinegrap-travel'     => array('blog_new', 'destination_new', 'staff_entry', 'tour_new'),
		'pinegrap-wedding'    => array('blog_new', 'place_entry', 'staff_entry', 'wedding_new'),
		'pinegrap-construction' => array('blog_new', 'job_new', 'project_new', 'staff_entry'),
		'pinegrap-school'     => array('blog_new', 'event_new', 'place_entry', 'staff_entry'),
		'pinegrap-gym'        => array('blog_new', 'place_entry', 'staff_entry', 'trainer_new'),
		'pinegrap-museum'     => array('blog_new', 'event_new', 'exhibition_new', 'object_new', 'place_entry', 'staff_entry'),
		'pinegrap-music'      => array('blog_new', 'press_file_new', 'release_new', 'show_new', 'staff_entry'),
		'pinegrap-architecture' => array('blog_new', 'job_new', 'project_new', 'staff_entry'),
		'pinegrap-campsite'   => array('blog_new', 'place_entry', 'staff_entry', 'unit_new'),
		'pinegrap-cityhall'   => array('blog_new', 'event_new', 'notice_new', 'place_entry', 'staff_entry'),
		'pinegrap-library'    => array('blog_new', 'event_new', 'item_new', 'place_entry', 'staff_entry'),
		'pinegrap-marina'     => array('blog_new', 'boat_new', 'event_new', 'place_entry', 'staff_entry'),
		'pinegrap-theatre'    => array('blog_new', 'performance_new', 'place_entry', 'production_new', 'staff_entry'),
		'pinegrap-restaurant' => array('blog_new', 'dish_new', 'event_new', 'place_entry', 'staff_entry'),
		'pinegrap-drivingschool' => array('blog_new', 'course_new', 'place_entry', 'staff_entry', 'story_new'),
		'pinegrap-sportsclub' => array('blog_new', 'event_new', 'match_new', 'place_entry', 'player_new', 'staff_entry'),
		'pinegrap-pharmacy'   => array('blog_new', 'pharmacist_new', 'place_entry', 'staff_entry'),
		'pinegrap-ferry'      => array('blog_new', 'notice_new', 'place_entry', 'staff_entry'),
		'pinegrap-coworking'  => array('blog_new', 'event_new', 'place_entry', 'space_new', 'staff_entry'),
		'pinegrap-carrental'  => array('blog_new', 'car_new', 'place_entry', 'staff_entry'),
		'pinegrap-recruitment' => array('blog_new', 'job_new', 'staff_entry'),
		'pinegrap-florist'    => array('blog_new', 'staff_entry', 'work_new'),
		'pinegrap-homeservices' => array('blog_new', 'service_new', 'staff_entry', 'team_new'),
		'pinegrap-veterinary' => array('blog_new', 'place_entry', 'staff_entry', 'vet_new'),
		'pinegrap-filmstudio' => array('blog_new', 'job_new', 'place_entry', 'project_new', 'staff_entry'),
		'pinegrap-gallery'   => array('artist_new', 'blog_new', 'exhibition_new', 'place_entry', 'staff_entry', 'work_new'),
		'pinegrap-brewery'    => array('beer_new', 'blog_new', 'event_new', 'place_entry', 'staff_entry'),
		'pinegrap-skiresort' => array('blog_new', 'event_new', 'lift_new', 'place_entry', 'slope_new', 'staff_entry'),
		'pinegrap-bakery'     => array('blog_new', 'class_new', 'place_entry', 'staff_entry'),
		'pinegrap-podcast'    => array('blog_new', 'episode_new', 'podcast_new', 'staff_entry'),
		'pinegrap-planetarium' => array('blog_new', 'night_new', 'place_entry', 'show_new', 'staff_entry'),
		'pinegrap-zoo'        => array('animal_new', 'blog_new', 'event_new', 'place_entry', 'staff_entry'),
		'pinegrap-bikeshop'   => array('blog_new', 'ride_new', 'staff_entry'),
	);
	$templates = _test_tpl_coll_templates();
	foreach ($expected as $id => $keys) {
		pg_assert_true(isset($templates[$id]), $id . ' is a template');
	}
	foreach ($templates as $id => $tpl) {
		$found = array();
		foreach ((isset($tpl['pages']) && is_array($tpl['pages'])) ? $tpl['pages'] : array() as $p) {
			if (!isset($p['form']) || !is_array($p['form']) || !array_key_exists('collection', $p['form'])) continue;
			pg_assert_same(1, $p['form']['collection'], $id . '/' . $p['key'] . ': the flag is 1');
			$found[] = (string)$p['key'];
		}
		sort($found);
		pg_assert_same(isset($expected[$id]) ? $expected[$id] : array(), $found, $id . ': collection forms');
	}
}

// A kind is one the control's field type can have; a file field that takes
// only pictures is an image, and every image field takes only pictures.
function test_design_template_collection_kinds()
{
	$kinds = pg_coll_kinds();
	$images = 0;
	foreach (_test_tpl_coll_templates() as $id => $tpl) {
		$nodes = array();
		_test_tpl_coll_nodes($tpl, $nodes);
		foreach ($nodes as $node) {
			$cf = (isset($node['props']['_cf']) && is_array($node['props']['_cf'])) ? $node['props']['_cf'] : array();
			$type = _test_tpl_coll_field_type($node);
			$label = $id . '/' . (isset($node['props']['id']) ? $node['props']['id'] : '?');
			if (isset($cf['kind'])) {
				pg_assert_true(isset($kinds[$cf['kind']]), $label . ': a known kind');
				pg_assert_true(in_array($type, $kinds[$cf['kind']], true), $label . ': the field type can have the kind');
				// A reference names a page of the template holding a
				// collection form; Publish resolves the key.
				if (isset($cf['ref'])) {
					pg_assert_same('reference', $cf['kind'], $label . ': only a reference names a form');
					pg_assert_true((bool)preg_match('~^\{\{tab:([a-z0-9_]+)\}\}$~', (string)$cf['ref'], $m), $label . ': a tab key');
					pg_assert_true(in_array($m[1], _test_tpl_coll_form_keys($tpl), true), $label . ': the key is a collection form of the template');
				}
			}
			if ($type === 'file upload') {
				$picture = _test_tpl_coll_attr($node, 'accept') === 'image/*';
				pg_assert_same($picture, isset($cf['kind']) && $cf['kind'] === 'image', $label . ': image kind follows accept');
				if ($picture) $images++;
			}
		}
	}
	pg_assert_true($images >= 20, 'covers and photos carry the kind');
}

// The blog's categories: the post form's category field points into the
// categories form, the sample posts name their category by a sample
// category's name, and the post page prints it; the version was raised.
function test_design_template_blog_categories()
{
	$templates = _test_tpl_coll_templates();
	$tpl = $templates['hello-pinegrap'];
	pg_assert_true(version_compare($tpl['version'], '2.5.0', '>='), 'the version raised');

	$pages = array();
	foreach ($tpl['pages'] as $p) $pages[$p['key']] = $p;
	$names = array();
	foreach ($pages['blog_category_new']['form']['sample_records'] as $r) $names[] = $r['name'];
	pg_assert_true(count($names) >= 3, 'sample categories');
	foreach ($pages['blog_new']['form']['sample_records'] as $r) {
		pg_assert_true(in_array($r['category'], $names, true), $r['title'] . ': a sample category');
	}

	$nodes = array();
	_test_tpl_coll_nodes($tpl['widgets']['blog_form'], $nodes);
	$ref = null;
	foreach ($nodes as $n) {
		if (_test_tpl_coll_attr($n, 'name') === 'category') $ref = $n['props']['_cf'];
	}
	pg_assert_same('{{tab:blog_category_new}}', $ref['ref']);
	pg_assert_same('category', $ref['rss_field'], 'the feed category');

	$nodes = array();
	_test_tpl_coll_nodes($tpl['widgets']['blog_post'], $nodes);
	$spec = null;
	foreach ($nodes as $n) {
		if (isset($n['props']['_bindings']['text']) && $n['props']['_bindings']['text'] === '__ref') $spec = $n['props']['_bindParams']['text'];
	}
	pg_assert_same(array('field' => 'category', 'page_id' => '{{tab:blog_category_new}}', 'show' => 'name'), $spec);
}

// Every collection visitors see has one list that comes to all of its records:
// a list cut at a number of them, with no other beside it, never shows the
// ones past it (the widget pages a list that is not cut).
function test_design_template_collections_reach_every_record()
{
	foreach (_test_tpl_coll_templates() as $id => $tpl) {
		$public = array();
		foreach ($tpl['pages'] as $p) {
			if (isset($p['folder']) && $p['folder'] === 'public') $public[] = (string)$p['key'];
		}
		$cut = array();
		foreach ($tpl['widgets'] as $key => $w) {
			$c = isset($w['config']) && is_array($w['config']) ? $w['config'] : array();
			if (!isset($c['regionType']) || $c['regionType'] !== 'form_list_view' || !in_array((string)$w['page'], $public, true) || !empty($c['viewer_filter'])) continue;
			$form = (string)$c['custom_form_page_id'];
			if (!isset($cut[$form])) $cut[$form] = array();
			$cut[$form][$key] = !empty($c['max_results']);
		}
		foreach (_test_tpl_coll_form_keys($tpl) as $key) {
			if (!isset($cut['{{tab:' . $key . '}}'])) continue;
			pg_assert_true(in_array(false, $cut['{{tab:' . $key . '}}'], true), $id . '/' . $key . ': a list that is not cut');
		}
	}
}
