<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Unit tests for whether a classic menu is drawn on any page and for the
 * shared components whose links stand in its place (includes/fn/menu_use.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(PG_FUNCTIONS_DIR . '/functions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/menu_use.php');

function mu_run($case)
{
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/menu_use_run.php') . ' ' . escapeshellarg($case) . ' 2>&1');
	$parts = explode('@@RESULT@@', $output);

	if ((count($parts) !== 2) || ($parts[0] !== '')) {
		throw new Exception('menu_use_run.php printed: ' . substr($output, 0, 2000));
	}

	return json_decode($parts[1], true);
}

function test_menu_use_a_menu_is_drawn_where_something_in_use_names_it()
{
	$expected = array(
		// case => array(site-menu, footer)
		'studio' => array(false, false),
		'classic' => array(true, false),
		'both' => array(false, true),
		'design_unused' => array(false, false),
		'page_binned' => array(false, false),
		'page_code' => array(true, false),
		'widget' => array(true, false),
		'widget_unplaced' => array(false, false),
		'placement' => array(true, true),
		'popup' => array(true, false),
		'region' => array(true, false),
		'region_component' => array(true, false),
	);

	foreach ($expected as $case => $drawn) {
		$run = mu_run($case);
		pg_assert_same(array(12 => $drawn[0], 13 => $drawn[1]), $run['drawn'], $case);
		pg_assert_true($run['queries'] <= 9, $case . ' asks ' . $run['queries'] . ' queries');
	}
}

function test_menu_use_components_with_a_word_as_a_link_are_named()
{
	$run = mu_run('studio');

	pg_assert_same(array(array('id' => 5, 'name' => 'Site header', 'pages' => 2, 'words' => array('Hizmetlerimiz'))), $run['word']);
	pg_assert_same(array(), $run['text'], 'a word outside a link is not a link');
	pg_assert_same(array(array('id' => 5, 'name' => 'Site header', 'pages' => 2, 'words' => array())), $run['links']);
	pg_assert_same(array(), mu_run('classic')['word']);
}

function test_menu_use_a_link_is_read_in_its_element_and_in_a_text()
{
	$node = function ($type, $props, $children = array()) {
		return array('type' => $type, 'props' => $props, 'children' => $children);
	};
	$tree = $node('root', array(), array(
		$node('semantic', array('tag' => 'a'), array($node('content', array('contentType' => 'span', 'text' => 'Mağaza')))),
		$node('content', array('contentType' => 'paragraph', 'text' => 'Go to <a href="/x">R&amp;D</a> now')),
		$node('component', array('componentType' => 'btn', 'text' => 'Teklif al')),
		$node('content', array('contentType' => 'heading', 'text' => 'Biz')),
	));

	pg_assert_same(array('Mağaza', 'R&D', 'Teklif al'), pg_menu_use_link_texts($tree));
}

function test_menu_use_two_spellings_of_a_name_are_one()
{
	pg_assert_same(pg_menu_use_fold('ANA MENÜ'), pg_menu_use_fold('Ana menu'));
	pg_assert_same(pg_menu_use_fold('İletişim'), pg_menu_use_fold('iletisim'));
	pg_assert_true(pg_menu_use_fold('site-menu') !== pg_menu_use_fold('site menu'));
}
