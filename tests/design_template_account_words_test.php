<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the words of signing in and signing up in the shipped design
 * templates: the page titles, the account bar and the buttons to the sign-in
 * and sign-up pages say what the account widgets on those pages say.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/template_threads.php');

// The words of a node and of what it holds, joined.
function _test_tpl_account_words_text($node)
{
	$out = array();
	foreach (_tpl_threads_nodes($node) as $n) {
		$text = isset($n['props']['text']) ? trim((string)$n['props']['text']) : '';
		if ($text !== '') $out[] = $text;
	}
	return implode(' ', $out);
}

// What a template says for signing in and signing up: rows of array(place,
// 'login_form' or 'registration', the words), the page titles in 'titles',
// the links of the account bar in 'bar', every other link in 'links'.
function _test_tpl_account_words($tpl)
{
	$out = array('titles' => array(), 'bar' => array(), 'links' => array());
	$holds = array();
	foreach ($tpl['widgets'] as $w) {
		$kind = isset($w['config']['regionType']) ? $w['config']['regionType'] : '';
		if (($kind === 'login_form' || $kind === 'registration') && !empty($w['page'])) $holds[$w['page']] = $kind;
	}
	$trees = array();
	foreach ($tpl['pages'] as $page) {
		if (isset($holds[$page['key']])) $out['titles'][] = array($page['key'], $holds[$page['key']], $page['title']);
		$trees[] = array('links', $page['key'], $page['tree']);
	}
	foreach (isset($tpl['shared']) ? $tpl['shared'] : array() as $key => $part) $trees[] = array('links', $key, $part['tree']);
	foreach ($tpl['widgets'] as $key => $w) {
		$bar = isset($w['config']['regionType']) && $w['config']['regionType'] === 'login_region';
		if (isset($w['tree']) && is_array($w['tree'])) $trees[] = array($bar ? 'bar' : 'links', $key, $w['tree']);
	}
	$bound = array('__login_url' => 'login_form', '__register_url' => 'registration');
	foreach ($trees as $row) {
		foreach (_tpl_threads_nodes($row[2]) as $node) {
			$props = isset($node['props']) ? $node['props'] : array();
			$token = isset($props['_bindings']['href']) ? $props['_bindings']['href'] : '';
			$kind = isset($bound[$token]) ? $bound[$token] : '';
			if ($kind === '' && isset($props['href']) && preg_match('/^\{\{page:([a-z0-9_]+)\}\}$/', (string)$props['href'], $m) && isset($holds[$m[1]])) $kind = $holds[$m[1]];
			if ($kind !== '') $out[$row[0]][] = array($row[1], $kind, _test_tpl_account_words_text($node));
		}
	}
	return $out;
}

function test_design_template_account_words_follow_the_account_widgets()
{
	$word = array('login_form' => lang('Log In'), 'registration' => lang('Sign Up'));
	// Words that mean the same action as the widgets' and are not theirs.
	$other = array(lang('Sign In'), lang('Register'), lang('Login'), lang('Sign up'), lang('Log in'));
	$faults = array();
	$titles = 0;
	$bars = 0;
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$id = basename($file, '.php');
		$found = _test_tpl_account_words(_tpl_threads_tpl($id));
		$titles += count($found['titles']);
		$bars += count($found['bar']);
		foreach (array('titles', 'bar') as $part) {
			foreach ($found[$part] as $row) {
				if ($row[2] !== $word[$row[1]]) $faults[] = $id . ' ' . $row[0] . ' (' . $part . '): "' . $row[2] . '", its widget says "' . $word[$row[1]] . '"';
			}
		}
		// Elsewhere an invitation in the template's own words may lead there.
		foreach ($found['links'] as $row) {
			if (in_array($row[2], $other, true)) $faults[] = $id . ' ' . $row[0] . ': "' . $row[2] . '", its widget says "' . $word[$row[1]] . '"';
		}
	}
	pg_assert_same(array(), $faults, 'one word for one action');
	pg_assert_true($titles > 100 && $bars > 100, 'the titles and the account bars were found: ' . $titles . ', ' . $bars);
}
