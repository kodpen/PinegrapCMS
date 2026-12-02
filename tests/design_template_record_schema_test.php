<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the built-in design templates
 * (includes/design_templates/*.php) preset for the structured data of their
 * record pages: every collection form whose records are not articles sets
 * the Item page schema type, the article forms keep the default, every
 * preset is a word pg_record_schema_types() knows, and the sample records'
 * photo addresses end in .jpg, so a sample record carries a picture in
 * og:image, JSON-LD and its feed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Every page form of every template, as 'template/page key' => form settings.
function _test_tpl_rs_forms()
{
	static $out = null;
	if ($out === null) {
		$out = array();
		foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
			$id  = basename($file, '.php');
			$tpl = _pg_tpl_include($file);
			foreach ((isset($tpl['pages']) && is_array($tpl['pages'])) ? $tpl['pages'] : array() as $p) {
				if (!empty($p['form']) && is_array($p['form'])) $out[$id . '/' . $p['key']] = $p['form'];
			}
		}
	}
	return $out;
}

// Whether the form 'template/page key' holds articles: the blog of every
// template (journal, news, notes, insights), the notices of City Hall and
// Ferry, App Studio's release notes and the social network's posts.
function _test_tpl_rs_is_article($key)
{
	list($tpl, $page) = explode('/', $key, 2);
	if ($page === 'blog_new' || $page === 'notice_new') return true;
	return in_array($key, array('pinegrap-appstudio/release_new', 'pinegrap-social/post_new'), true);
}

// Every string inside $value, nested arrays included.
function _test_tpl_rs_strings($value, &$out)
{
	if (is_string($value)) {
		$out[] = $value;
	} elseif (is_array($value)) {
		foreach ($value as $v) _test_tpl_rs_strings($v, $out);
	}
}

function test_design_template_record_schema_types_are_known_words()
{
	$types = pg_record_schema_types();
	$seen  = 0;
	foreach (_test_tpl_rs_forms() as $key => $form) {
		if (!array_key_exists('schema_type', $form)) continue;
		$seen++;
		pg_assert_true(in_array($form['schema_type'], $types, true), $key . ' presets a known schema type');
	}
	pg_assert_true($seen > 100, 'the templates preset schema types');
}

function test_design_template_item_forms_preset_item_page()
{
	$items = 0;
	foreach (_test_tpl_rs_forms() as $key => $form) {
		if (empty($form['collection'])) continue;
		if (_test_tpl_rs_is_article($key)) {
			pg_assert_true(!isset($form['schema_type']) || $form['schema_type'] !== 'ItemPage', $key . ' keeps an article type');
			continue;
		}
		$items++;
		pg_assert_same('ItemPage', isset($form['schema_type']) ? $form['schema_type'] : '', $key . ' presets ItemPage');
	}
	pg_assert_true($items > 100, 'the item forms are found');
}

function test_design_template_sample_photos_end_in_jpg()
{
	$photos = 0;
	foreach (_test_tpl_rs_forms() as $key => $form) {
		if (empty($form['sample_records']) || !is_array($form['sample_records'])) continue;
		$strings = array();
		_test_tpl_rs_strings($form['sample_records'], $strings);
		foreach ($strings as $s) {
			if (strpos($s, 'picsum.photos') === false) continue;
			$photos++;
			pg_assert_true((bool)preg_match('~^https://picsum\.photos/\S+\.jpg$~', $s), $key . ' sample photo ' . $s . ' ends in .jpg');
		}
	}
	pg_assert_true($photos > 100, 'the sample photos are found');
}

function test_design_template_sample_photo_is_a_share_picture()
{
	// The address a template's sample record carries is one the share picture
	// and the feed enclosure read as a picture.
	pg_assert_same(
		'<enclosure url="https://picsum.photos/seed/pinegrap-hotel-room-superior/1200/900.jpg" length="0" type="image/jpeg"/>',
		pg_sw_feed_url_enclosure_xml('https://picsum.photos/seed/pinegrap-hotel-room-superior/1200/900.jpg'),
		'a .jpg sample photo is an enclosure'
	);
}
