<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the lists on the record pages of the design templates
 * (includes/design_templates/*.php): a list of other records under a
 * record ("More from the magazine", "Other Cars") leaves out the record
 * the page shows, with the filter reference_code "is not equal to" the
 * dynamic value "shown record". A list that may hold the shown record is
 * on a list by name with its reason.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The lists that may hold the record their page shows, as
// "<template>|<page>|<widget>" => why.
function _test_dtorl_allowed()
{
	$ranking = 'the site\'s most read ranking: without the shown article the places would be wrong';
	$strip   = 'the breaking news strip every page of the site carries';
	return array(
		'pinegrap-magazine|blog_post|most_read' => $ranking,
		'pinegrap-news|blog_post|most_read'     => $ranking,
		'pinegrap-news|blog_post|breaking_main' => $strip,
		'pinegrap-news|blog_post|breaking_copy' => $strip,
	);
}

// The keys of the widgets a tree places, those inside its shared parts and
// inside its widgets included.
function _test_dtorl_placed($node, $tpl, &$out, &$shared = array())
{
	if (!is_array($node)) return;
	$props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
	if (isset($props['templateWidget'])) {
		$key = $props['templateWidget'];
		if (!isset($out[$key])) {
			$out[$key] = true;
			_test_dtorl_placed($tpl['widgets'][$key]['tree'] ?? null, $tpl, $out, $shared);
		}
	}
	if (isset($props['templateShared'])) {
		$key = $props['templateShared'];
		if (!isset($shared[$key])) {
			$shared[$key] = true;
			_test_dtorl_placed($tpl['shared'][$key] ?? null, $tpl, $out, $shared);
		}
	}
	foreach ($node as $child) {
		if (is_array($child)) _test_dtorl_placed($child, $tpl, $out, $shared);
	}
}

// Whether a list's filters settle the shown record: it is left out, or it
// is the only one asked for (the ticket line under an event).
function _test_dtorl_settles($config)
{
	foreach ((isset($config['filters']) && is_array($config['filters'])) ? $config['filters'] : array() as $f) {
		if (($f['field'] ?? '') === 'reference_code' && ($f['dynamic_value'] ?? '') === 'shown record'
			&& ($f['value'] ?? '') === ''
			&& in_array($f['operator'] ?? '', array('is equal to', 'is not equal to'), true)) return true;
	}
	return false;
}

// The lists of a template that stand on a page showing a record of the same
// form, as "<page>|<widget>" => whether their filters settle that record.
function _test_dtorl_lists($tpl)
{
	$found = array();
	foreach ($tpl['pages'] as $page) {
		$placed = array();
		_test_dtorl_placed($page, $tpl, $placed);
		$lists = array();
		$forms = array();
		foreach (array_keys($placed) as $key) {
			$config = $tpl['widgets'][$key]['config'] ?? array();
			$type   = $config['regionType'] ?? '';
			$form   = (string)($config['custom_form_page_id'] ?? '');
			if ($type === 'form_item_view') $forms[$form] = true;
			if ($type === 'form_list_view') $lists[$key] = $config;
		}
		foreach ($lists as $key => $config) {
			if (isset($forms[(string)($config['custom_form_page_id'] ?? '')])) {
				$found[$page['key'] . '|' . $key] = _test_dtorl_settles($config);
			}
		}
	}
	return $found;
}

function test_design_template_other_records_reader_finds_a_fault()
{
	$filter = array('field' => 'reference_code', 'operator' => 'is not equal to', 'value' => '', 'dynamic_value' => 'shown record');
	$list   = array('regionType' => 'form_list_view', 'custom_form_page_id' => 'post');
	$put    = function ($key) { return array('props' => array('templateWidget' => $key)); };
	$tpl = array(
		'pages' => array(
			array('key' => 'post', 'tree' => array('children' => array($put('view'), $put('more'), $put('others'), $put('tags'),
				array('props' => array('templateShared' => 'footer'))))),
			array('key' => 'blog', 'tree' => array('children' => array($put('more')))),
		),
		'shared'  => array('footer' => array('tree' => array('children' => array($put('latest'))))),
		'widgets' => array(
			'view'   => array('config' => array('regionType' => 'form_item_view', 'custom_form_page_id' => 'post')),
			'more'   => array('config' => $list),
			'latest' => array('config' => $list + array('filters' => array(array('operator' => 'is less than') + $filter))),
			'others' => array('config' => $list + array('filters' => array($filter))),
			'tags'   => array('config' => array('custom_form_page_id' => 'tag') + $list),
		),
	);
	pg_assert_same(array('post|more' => false, 'post|others' => true, 'post|latest' => false), _test_dtorl_lists($tpl));
}

function test_design_template_other_records_leave_the_shown_one_out()
{
	$allowed = _test_dtorl_allowed();
	$faults  = array();
	$settled = 0;
	$kept    = array();
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$id  = basename($file, '.php');
		$tpl = _pg_tpl_include($file);
		if (!is_array($tpl) || empty($tpl['pages']) || empty($tpl['widgets'])) continue;
		foreach (_test_dtorl_lists($tpl) as $place => $ok) {
			$place = $id . '|' . $place;
			if ($ok) {
				$settled++;
			} elseif (isset($allowed[$place])) {
				$kept[] = $place;
			} else {
				$faults[] = $place;
			}
		}
	}
	pg_assert_same(array(), $faults, 'a list under a record offers the record itself');
	pg_assert_true($settled >= 7, 'the lists are found');
	sort($kept);
	$names = array_keys($allowed);
	sort($names);
	pg_assert_same($names, $kept, 'every allowed list is still there');
}

// The words a reader meets when the shown record is the only one speak of
// others, not of an empty site.
function test_design_template_other_records_magazine_empty_sentence()
{
	$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-magazine.php');
	pg_assert_same(lang('No other stories yet.'), $tpl['widgets']['article_more']['config']['empty_message']);
	pg_assert_same(4, $tpl['widgets']['article_more']['config']['max_results']);
}
