<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the sample ad region and the sample walk-in queue place a design
 * template brings (_pg_tpl_ad_regions(), _pg_tpl_queue_places() in
 * includes/fn/designer.php), their placeholders (_pg_tpl_fill()) and the
 * queue links left out without a place (_pg_tpl_drop_queue_links()).
 *
 * The makers run on a stand-in: their own source, read into a namespace
 * whose reads and savers keep the rows in memory.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_publish.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/ad_region_form.php');

class PgTestTplSamples
{
	public static $on = array();
	public static $available = true;
	public static $regions = array();
	public static $ads = array();
	public static $places = array();
	public static $desks = array();

	public static function reset()
	{
		self::$on = array('ads', 'calendars');
		self::$available = true;
		self::$regions = self::$ads = self::$places = self::$desks = array();
	}

	public static function value($sql)
	{
		if (preg_match("/FROM ad_regions WHERE name = '([^']*)'/", $sql, $m)) {
			return isset(self::$regions[$m[1]]) ? $m[1] : null;
		}
		if (preg_match("/FROM waiting_places WHERE name = '([^']*)'/", $sql, $m)) {
			foreach (self::$places as $id => $place) {
				if ($place['name'] === $m[1]) return $id;
			}
		}
		return null;
	}
}

function design_template_samples_test_load()
{
	static $loaded = false;
	if ($loaded) {
		return;
	}
	$loaded = true;
	eval('namespace PgTestTplSamplesRun; use \PgTestTplSamples as S;'
		. 'function e($text) { return (string) $text; }'
		. 'function db_value($sql) { return S::value($sql); }'
		. 'function pg_design_template_feature_available($name) { return S::$available; }'
		. 'function pg_design_template_feature_on($name) { return in_array($name, S::$on, true); }'
		. 'function pg_waiting_ready() { return S::$available; }'
		. 'function pg_ad_region_save($id, $name, $behavior, $user) { S::$regions[$name] = $behavior; return count(S::$regions); }'
		. 'function pg_ad_name_in_use($table, $name, $except) { return isset(S::$ads[$name]); }'
		. 'function pg_ad_save($id, $values, $user) { S::$ads[$values["name"]] = $values; return count(S::$ads); }'
		. 'function prepare_rich_text_editor_content_for_input($html) { return str_replace(\'href="/\', \'href="{path}\', $html); }'
		. 'function pg_waiting_place_create($name, $service, $user) { $id = 7 + count(S::$places); S::$places[$id] = array("name" => $name, "address" => "", "status" => "closed", "services" => array(), "hours" => array(), "exceptions" => array(), "settings" => \pg_waiting_place_defaults()); return $id; }'
		. 'function pg_waiting_place_get($id) { return S::$places[$id]; }'
		. 'function pg_waiting_place_save($id, $values) { S::$places[$id] = $values + S::$places[$id]; return true; }'
		. 'function pg_waiting_desk_add($place, $name, $services) { S::$desks[] = array("place" => $place, "name" => $name, "services" => $services); return true; }'
		. pg_test_function_source('_pg_tpl_feature_met')
		. pg_test_function_source('_pg_tpl_ad_regions')
		. pg_test_function_source('_pg_tpl_queue_places'));
}

function design_template_samples_test_template($features = array())
{
	return array(
		'id' => 'pinegrap-test',
		'features' => $features,
		'ad_regions' => array('home' => array(
			'name' => 'home-offers',
			'behavior' => array('display_type' => 'dynamic', 'slideshow' => '1', 'slideshow_interval' => '6'),
			'ads' => array(
				array('name' => 'Spring', 'content' => '<p>{{site_name}} <a href="{{page:contact}}">Write</a></p>', 'caption' => 'Now'),
				array('name' => 'Summer', 'content' => '<p>Two</p>'),
				array('name' => ' '),
			),
		)),
		'queue_places' => array('desk' => array(
			'name' => 'Front desk',
			'address' => 'Harbour 1',
			'services' => array(array('name' => 'Advice', 'letter' => 'A'), array('name' => 'Pick-up', 'letter' => 'A', 'minutes' => 5)),
			'hours' => array(1 => array(array('09:00', '17:00'))),
			'desks' => array('Desk 1', ''),
		)),
	);
}

function design_template_samples_test_vars()
{
	return array('site_name' => 'Salt & Sea', 'pages' => array('contact' => '/contact'));
}

function test_design_template_samples_ad_region_made_once()
{
	design_template_samples_test_load();
	PgTestTplSamples::reset();
	$tpl = design_template_samples_test_template();
	$user = array('id' => 3, 'role' => 1);
	$out = \PgTestTplSamplesRun\_pg_tpl_ad_regions($tpl, $user, design_template_samples_test_vars());
	pg_assert_same(array('home' => 'home-offers'), $out, 'the region by its name');
	pg_assert_same(array('dynamic', 'slide', '0', '1', '6', '1'), PgTestTplSamples::$regions['home-offers'], 'its behaviour on the screen\'s defaults');
	pg_assert_same(array('Spring', 'Summer'), array_keys(PgTestTplSamples::$ads), 'its ads; one without a name is left out');
	pg_assert_same('<p>Salt &amp; Sea <a href="{path}contact">Write</a></p>', PgTestTplSamples::$ads['Spring']['content'], 'the placeholders filled for HTML, the site path as the screen stores it');
	pg_assert_same(array(1, 2), array_values(array_map(function ($ad) { return $ad['sort_order']; }, PgTestTplSamples::$ads)), 'in the template\'s order');

	PgTestTplSamples::$ads = array();
	PgTestTplSamples::$regions['home-offers'] = 'changed';
	pg_assert_same($out, \PgTestTplSamplesRun\_pg_tpl_ad_regions($tpl, $user, array()), 'a second opening finds it');
	pg_assert_same(array(array(), 'changed'), array(PgTestTplSamples::$ads, PgTestTplSamples::$regions['home-offers']), 'and leaves it and its ads alone');
}

function test_design_template_samples_ad_region_refused()
{
	design_template_samples_test_load();
	foreach (array('home offers', 'ana_sayfa', '', str_repeat('a', 101)) as $name) {
		PgTestTplSamples::reset();
		$tpl = design_template_samples_test_template();
		$tpl['ad_regions']['home']['name'] = $name;
		pg_assert_same(array(), \PgTestTplSamplesRun\_pg_tpl_ad_regions($tpl, array('id' => 1, 'role' => 0), array()), 'a name the screen refuses: ' . $name);
		pg_assert_same(array(), PgTestTplSamples::$ads, 'and no ads');
	}
	PgTestTplSamples::reset();
	$tpl = design_template_samples_test_template();
	$tpl['ad_regions']['home']['behavior']['display_type'] = 'spinning';
	pg_assert_same(array(), \PgTestTplSamplesRun\_pg_tpl_ad_regions($tpl, array('id' => 1, 'role' => 0), array()), 'a behaviour the screen refuses');
}

function test_design_template_samples_queue_place_made_once_and_closed()
{
	design_template_samples_test_load();
	PgTestTplSamples::reset();
	$tpl = design_template_samples_test_template();
	$out = \PgTestTplSamplesRun\_pg_tpl_queue_places($tpl, array('id' => 3, 'role' => 2));
	pg_assert_same(array('desk' => 7), $out, 'the place\'s number');
	$place = PgTestTplSamples::$places[7];
	pg_assert_same(array('Front desk', 'Harbour 1', 'closed'), array($place['name'], $place['address'], $place['status']), 'closed');
	pg_assert_same(array(
		array('key' => 's1', 'name' => 'Advice', 'letter' => 'A', 'minutes' => 10),
		array('key' => 's2', 'name' => 'Pick-up', 'letter' => 'B', 'minutes' => 5),
	), $place['services'], 'each service with a letter of its own');
	pg_assert_same(2, $place['settings']['key_top']['s'], 'the highest service key is kept');
	pg_assert_same(array(array('place' => 7, 'name' => 'Desk 1', 'services' => array('s1', 's2'))), PgTestTplSamples::$desks, 'a desk for every service');
	pg_assert_same(array(), pg_waiting_place_missing($place, PgTestTplSamples::$desks), '"Open the queue" lacks nothing');

	PgTestTplSamples::$places[7]['status'] = 'open';
	pg_assert_same($out, \PgTestTplSamplesRun\_pg_tpl_queue_places($tpl, array('id' => 3, 'role' => 2)), 'a second opening finds it');
	pg_assert_same(array(1, 'open', 1), array(count(PgTestTplSamples::$places), PgTestTplSamples::$places[7]['status'], count(PgTestTplSamples::$desks)), 'and leaves it alone');
}

function test_design_template_samples_need_the_right_and_the_module()
{
	design_template_samples_test_load();
	$make = function ($role, $features = array()) {
		$tpl = design_template_samples_test_template($features);
		$user = array('id' => 3, 'role' => $role);
		return array(count(\PgTestTplSamplesRun\_pg_tpl_ad_regions($tpl, $user, array())), count(\PgTestTplSamplesRun\_pg_tpl_queue_places($tpl, $user)));
	};
	PgTestTplSamples::reset();
	pg_assert_same(array(0, 0), $make(3), 'a user role opens neither screen');
	pg_assert_same(array(0, 1), $make(2), 'a manager adds a queue place, not an ad region');
	pg_assert_same(array(1, 1), $make(1), 'a designer both');

	PgTestTplSamples::reset();
	PgTestTplSamples::$on = array();
	pg_assert_same(array(0, 0), $make(0), 'nothing while the modules are off');
	pg_assert_same(array(1, 1), $make(0, array('ads', 'calendars')), 'both when Publish switches them on');

	PgTestTplSamples::reset();
	PgTestTplSamples::$available = false;
	pg_assert_same(array(0, 0), $make(0, array('ads', 'calendars')), 'nothing on an install without them');
	pg_assert_same(array(array(), array()), array(
		\PgTestTplSamplesRun\_pg_tpl_ad_regions(array('id' => 'x'), array('id' => 1, 'role' => 0), array()),
		\PgTestTplSamplesRun\_pg_tpl_queue_places(array('id' => 'x'), array('id' => 1, 'role' => 0)),
	), 'a template that names none');
}

function test_design_template_samples_placeholders()
{
	$vars = array('ad_regions' => array('home' => 'home-offers'), 'queue_places' => array('desk' => 7));
	pg_assert_same('home-offers', _pg_tpl_fill('{{ad_region:home}}', $vars), 'the region\'s name, as the ad widget stores it');
	pg_assert_same('', _pg_tpl_fill('{{ad_region:home}}', array()), 'no region names none');
	pg_assert_same(7, _pg_tpl_fill('{{queue_place:desk}}', $vars), 'only the placeholder: a number');
	pg_assert_same(0, _pg_tpl_fill('{{queue_place:desk}}', array()), 'no place is 0');
	pg_assert_same('/queue.php?place=7', _pg_tpl_fill('/queue.php?place={{queue_place:desk}}', $vars), 'inside an address');
}

function test_design_template_samples_queue_link_left_out()
{
	$link = array('type' => 'node', 'props' => array('tag' => 'a', 'href' => '/pinegrap/queue.php?place={{queue_place:desk}}'));
	$text = array('type' => 'node', 'props' => array('tag' => 'p', 'text' => 'Welcome'));
	$tree = array('type' => 'root', 'props' => array(), 'children' => array($link, array('type' => 'node', 'props' => array(), 'children' => array($text, $link))));
	pg_assert_same($tree, _pg_tpl_drop_queue_links($tree, array('desk' => 7)), 'with the place the tree stays as it is');
	$left = array('type' => 'root', 'props' => array(), 'children' => array(array('type' => 'node', 'props' => array(), 'children' => array($text))));
	pg_assert_same($left, _pg_tpl_drop_queue_links($tree, array()), 'without it every link to it goes');
}

// Opening makes both once the pages have their addresses and before a tree
// is filled.
function test_design_template_samples_made_on_opening()
{
	$src = pg_test_function_source('pg_design_template_prepare_from');
	$pages = strpos($src, "\$vars['pages'][\$key] =");
	$places = strpos($src, "\$vars['queue_places'] = _pg_tpl_queue_places(\$tpl, \$user);");
	$regions = strpos($src, "\$vars['ad_regions'] = _pg_tpl_ad_regions(\$tpl, \$user, \$vars);");
	$filled = strpos($src, '_pg_tpl_fill(');
	pg_assert_true($pages !== false && $places !== false && $regions !== false && $filled !== false, 'both are made');
	pg_assert_true($pages < $places && $places < $regions && $regions < $filled, 'in that order');
}
