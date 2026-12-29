<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests - an article of a Site keeper's duty carries only what its writer
 * may fill (includes/workspace/site_keeper_article_fields.php), and an address
 * is asked for as it is listed (includes/workspace/assist_outside.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_outside.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_article_fields.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php');

/** A collection with every kind of field an article has. */
function site_keeper_article_fields_test_form()
{
	$of = function ($id, $name, $type, $role = '', $rich = 0) {
		return array('id' => $id, 'name' => $name, 'type' => $type, 'role' => $role, 'wysiwyg' => $rich);
	};

	return array(
		$of(1, 'section', 'pick list', 'category'), $of(2, 'headline', 'text box', 'title'), $of(3, 'lead', 'text area', 'summary'),
		$of(4, 'body', 'text area', '', 1), $of(5, 'tags', 'text box'), $of(6, 'cover', 'file upload', 'cover'), $of(7, 'signed', 'text box'),
		$of(8, 'signed_photo', 'file upload'), $of(9, 'state', 'pick list', 'status'), $of(10, 'goes_live', 'date and time'),
		$of(11, 'spot', 'pick list'), $of(12, 'correction', 'text area'), $of(13, 'address', 'text box', 'slug'), $of(14, 'paper', 'file upload'),
	);
}

/** ws_keeper_article_form() of that collection. */
function site_keeper_article_fields_test_of()
{
	$fields = site_keeper_article_fields_test_form();

	return ws_keeper_article_roles($fields, 7) + array('names' => array_column($fields, 'name'));
}

/** What exists of a category. */
function site_keeper_article_fields_test_known()
{
	return function ($name) {
		return ($name === 'section') ? array('Science', 'Sport') : array('Ferry, Harbour', 'harbour');
	};
}

function test_site_keeper_article_fields_the_list_is_closed()
{
	pg_assert_same(array('writes' => array('section' => 'category', 'headline' => 'title', 'lead' => 'summary', 'body' => 'text', 'tags' => 'category', 'cover' => 'picture'), 'byline' => 'signed'),
		ws_keeper_article_roles(site_keeper_article_fields_test_form(), 7), 'a title, a summary, the text, a picture and categories; nothing else');
}

function test_site_keeper_article_fields_known_by_their_names()
{
	$fields = array();

	foreach (array('title' => 'text box', 'summary' => 'text area', 'story' => 'text area', 'notes' => 'text area', 'author' => 'text box', 'author_picture' => 'file upload', 'photo' => 'file upload', 'rank' => 'text box') as $name => $type) {
		$fields[] = array('id' => count($fields) + 1, 'name' => $name, 'type' => $type, 'role' => '', 'wysiwyg' => 0);
	}

	pg_assert_same(array('writes' => array('title' => 'title', 'summary' => 'summary', 'photo' => 'picture', 'story' => 'text'), 'byline' => 'author'), ws_keeper_article_roles($fields, 0));
}

function test_site_keeper_article_fields_a_new_article_takes_the_sites_values()
{
	$starts = array('headline' => '', 'body' => '', 'signed' => '', 'goes_live' => '', 'spot' => 'Standard', 'correction' => '');
	$laid = function ($values) use ($starts) {
		return ws_keeper_article_laid($values, site_keeper_article_fields_test_of(), ws_keeper_article_own_of(site_keeper_article_fields_test_of(), $starts, 'The site'), site_keeper_article_fields_test_known());
	};

	pg_assert_same(array('values' => array('headline' => 'A', 'signed' => 'The site', 'spot' => 'Standard'), 'left' => array('signed', 'goes_live', 'spot', 'correction', 'address')),
		$laid(array('headline' => 'A', 'signed' => 'Someone', 'goes_live' => '2030-01-01 10:00', 'spot' => 'Top', 'correction' => 'C', 'address' => 'a-b')));
	pg_assert_same(array('values' => array('headline' => 'A', 'signed' => 'The site', 'spot' => 'Standard'), 'left' => array()), $laid(array('headline' => 'A')), 'said nothing, so nothing was left out');
	pg_assert_same(array(), $laid(array('spot' => 'Standard', 'signed' => 'The site', 'correction' => ''))['left'], 'the site\'s own value is no other');
	pg_assert_same(array('no_field'), array_keys(array_diff_key($laid(array('no_field' => 'x'))['values'], $starts)), 'an unknown name is refused by the form\'s own check');
}

function test_site_keeper_article_fields_a_changed_article_keeps_what_it_has()
{
	pg_assert_same(array('values' => array('headline' => 'B'), 'left' => array('spot')),
		ws_keeper_article_laid(array('headline' => 'B', 'signed' => 'Ann', 'spot' => 'Top'), site_keeper_article_fields_test_of(), null, site_keeper_article_fields_test_known(),
			array('headline' => 'A', 'signed' => 'Ann', 'spot' => 'Standard')));
}

function test_site_keeper_article_fields_a_category_nobody_changed_stays()
{
	pg_assert_same(array('values' => array('section' => 'Old section', 'headline' => 'B'), 'left' => array()),
		ws_keeper_article_laid(array('section' => 'Old section', 'headline' => 'B'), site_keeper_article_fields_test_of(), null, site_keeper_article_fields_test_known(), array('section' => 'Old section', 'headline' => 'A')),
		'one the form no longer offers is not the run\'s');
}

function test_site_keeper_article_fields_the_sites_own_values()
{
	pg_assert_same(array('signed' => 'The site', 'spot' => 'Standard', 'goes_live' => ''), ws_keeper_article_own_of(site_keeper_article_fields_test_of(), array('headline' => 'x', 'signed' => '', 'spot' => 'Standard', 'goes_live' => ''), 'The site'));
	pg_assert_same(array('signed' => 'The desk'), ws_keeper_article_own_of(site_keeper_article_fields_test_of(), array('signed' => 'The desk'), 'The site'), 'the form\'s own name goes first');
}

function test_site_keeper_article_fields_categories_that_exist()
{
	pg_assert_same(array('kept' => 'Harbour, Ferry', 'left' => array('Lottery')), ws_keeper_article_categories('harbour, Lottery,FERRY , Harbour', array('Ferry, Harbour', 'harbour')));
	pg_assert_same(array('kept' => '', 'left' => array('New')), ws_keeper_article_categories('New', array()), 'a site that has none gets none');

	$laid = ws_keeper_article_laid(array('section' => 'Offers', 'tags' => 'Ferry, New'), site_keeper_article_fields_test_of(), null, site_keeper_article_fields_test_known());
	pg_assert_same(array('values' => array('tags' => 'Ferry'), 'left' => array('section', 'tags')), $laid);
}

function test_site_keeper_article_fields_files_that_are_its_picture()
{
	pg_assert_same(array('files' => array('cover' => 4, 'no_field' => 5), 'left' => array('signed_photo', 'paper')),
		ws_keeper_article_files(array('cover' => 4, 'signed_photo' => 3, 'paper' => 2, 'no_field' => 5), site_keeper_article_fields_test_of()));
}

function test_site_keeper_article_fields_required_that_nobody_fills()
{
	$fields = array_map(function ($field) {
		return $field + array('required' => 1, 'label' => array('correction' => 'Correction:', 'paper' => str_repeat('a', 70))[$field['name']] ?? '');
	}, site_keeper_article_fields_test_form());
	$filters = array(array('field' => 'state', 'operator' => 'is equal to', 'value' => 'Live'), array('field' => 'goes_live', 'operator' => 'is less than or equal to', 'value' => '', 'dynamic_value' => 'current date and time'));

	pg_assert_same(array('“signed_photo”', '“Correction”', '“address”', '“' . str_repeat('a', 60) . '…”'), ws_keeper_article_unfilled($fields, site_keeper_article_fields_test_of(), array('spot' => 'Standard'), $filters),
		'not the writer\'s, no starting value, not the name under it, and not what the publication sets');
	pg_assert_same(array(), ws_keeper_article_unfilled(site_keeper_article_fields_test_form(), site_keeper_article_fields_test_of(), array(), array()), 'nothing is required');
}

function test_site_keeper_article_fields_a_statement_box_stops_no_article()
{
	$box = function ($id, $name) {
		return array('id' => $id, 'name' => $name, 'type' => 'check box', 'role' => '', 'wysiwyg' => 0, 'required' => 1, 'label' => $name);
	};
	$fields = array($box(20, 'rights'), $box(21, 'topics'));
	$states = pg_submitted_form_statements_of($fields, array(20 => 1, 21 => 3));

	pg_assert_same(array('“topics”'), ws_keeper_article_unfilled($fields, site_keeper_article_fields_test_of(), array(), array(), $states), 'one of several choices is still asked for');
	pg_assert_same(array('“rights”', '“topics”'), ws_keeper_article_unfilled($fields, site_keeper_article_fields_test_of(), array(), array()), 'read from the form, not from the names');
}

/** The required check boxes a template's article form draws, by name: how many boxes each has. */
function site_keeper_article_fields_test_boxes($node, $boxes = array())
{
	$attrs = array();

	foreach ((array) ($node['props']['_attrs'] ?? array()) as $attr) {
		$attrs[$attr['name'] ?? ''] = $attr['value'] ?? '';
	}

	if ((($attrs['type'] ?? '') === 'checkbox') && array_key_exists('required', $attrs)) {
		$boxes[$attrs['name']] = ($boxes[$attrs['name']] ?? 0) + 1;
	}

	foreach ((array) ($node['children'] ?? array()) as $child) {
		$boxes = is_array($child) ? site_keeper_article_fields_test_boxes($child, $boxes) : $boxes;
	}

	return $boxes;
}

function test_site_keeper_article_fields_the_templates_statement_boxes()
{
	foreach (array('news' => 'rights', 'magazine' => 'rights', 'social' => 'guidelines') as $template => $name) {
		$found = false;

		foreach (_pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-' . $template . '.php')['widgets'] as $widget) {
			$boxes = site_keeper_article_fields_test_boxes($widget['tree'] ?? array());

			if (isset($boxes[$name])) {
				$fields = array(array('id' => 30, 'name' => $name, 'type' => 'check box', 'required' => 1, 'label' => $name));
				$found = true;
				pg_assert_same(array(), ws_keeper_article_unfilled($fields, site_keeper_article_fields_test_of(), array(), array(), pg_submitted_form_statements_of($fields, array(30 => $boxes[$name]))), $template);
			}
		}

		pg_assert_true($found, $template . ' asks for it');
	}
}

function test_site_keeper_article_fields_what_is_the_sites_stays_in_a_map()
{
	pg_assert_same(array('to' => array(1 => 'Title', 2 => 'Old name'), 'left' => array(2)), ws_keeper_article_back(array(1 => '', 2 => 'Old name'), array(1 => 'Title', 2 => 'Mayor'), array(2, 3), ''));
	pg_assert_same(array('to' => array(), 'left' => array(2)), ws_keeper_article_back(array(1 => 'Title', 2 => ''), array(2 => 'Mayor', 1 => 'Title'), array(2), ''), 'nothing else changes');
	pg_assert_same(array('to' => array(1 => 'T', 2 => ''), 'left' => array()), ws_keeper_article_back(array(1 => '', 2 => ''), array(1 => 'T', 2 => ''), array(2), ''), 'the value it had is no other');
	pg_assert_same(array('to' => array('cover' => 4), 'left' => array('paper')), ws_keeper_article_back(array('cover' => 1), array('cover' => 4, 'paper' => 3), array('paper'), null), 'one that "from" does not hold goes');
}

// A translation is written only while the record's texts are, as a whole, those the change was made against.
function test_site_keeper_article_fields_a_translation_can_still_be_written()
{
	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);' . "\n" . <<<'PHP'
function db_value($sql) { return 7; }
function ws_assist_log($id, $kind, $values) { $GLOBALS['told'][] = $values['names']; }
eval(preg_replace('/^<\?php/', '', preg_replace('/^function (?:ws_keeper_article_form|ws_keeper_article_closed|ws_keeper_article_texts)\(.*?^}/ms', '', (string) file_get_contents($pg_dir . '/includes/workspace/site_keeper_article_fields.php'))));
function ws_keeper_article_form($form, $closed) { return array('writes' => array('title' => 'title'), 'byline' => 'signed', 'names' => array('title', 'signed')); }
function ws_keeper_article_closed($job) { return true; }
function ws_keeper_article_texts($id, $form, $names) { return array(12 => 'signed'); }
$told = array();
$row = function ($to) { return ws_keeper_article_row(array('id' => 1), array('type' => 'record_translation', 'action' => 'update', 'record_id' => 5, 'fields' => array(array('name' => 'en', 'from' => array(11 => '', 12 => ''), 'to' => $to)))); };
echo json_encode(array('both' => $row(array(11 => 'Title', 12 => 'Mayor'))['fields'], 'name alone' => $row(array(11 => '', 12 => 'Mayor')), 'told' => $told));
PHP
	);

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(array('name' => 'en', 'from' => array(11 => '', 12 => ''), 'to' => array(11 => 'Title', 12 => ''))), $ran['both'] ?? $ran, 'what it was made against stays whole');
	pg_assert_same(array(null, array(array('signed'), array('signed'))), array($ran['name alone'], $ran['told']));
}

function test_site_keeper_article_fields_every_way_an_article_is_written()
{
	$read = function ($file) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
	};

	pg_assert_true(strpos($read('site_keeper_waiting.php'), '$rows = ws_keeper_article_rows($job, $rows);') !== false, 'the last look before a change is kept');
	pg_assert_true(strpos($read('assist_jobs.php'), 'ws_keeper_article_call($job, (string) $name, (array) $args)') !== false, 'the calls of the site\'s own assistant');
	pg_assert_true(strpos($read('api_assist_jobs.php'), '$sent = ws_keeper_article_sent($job, $sent);') !== false, 'an outside agent\'s changes');
	pg_assert_true(substr_count($read('api_assist_jobs.php') . $read('assist_jobs.php'), 'ws_keeper_rows_kept($job, ') === 2, 'both ways end at that look');
}

function test_site_keeper_article_fields_the_record_says_what_was_left()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_record.php');
	$line = ws_assist_record_sentence(array('kind' => 'not_done', 'item' => 0, 'values' => array('why' => 'site_fields', 'names' => array('spot'))), array('place' => 'strval', 'title' => 'strval'));

	pg_assert_same(array(lang('Left out: these fields of an article are the site\'s to set'), array('spot')), array($line['text'], $line['detail']));
}

function test_site_keeper_article_fields_an_address_is_asked_as_listed()
{
	$list = array('https://a.example/feed.xml', 'http://b.example/', 'https://c.example/p?id=4');

	foreach (array('https://a.example/feed.xml', 'a.example/feed.xml#top', 'http://b.example', 'https://b.example/', 'https://c.example/p?id=4') as $url) {
		pg_assert_true(ws_assist_outside_asked($url, $list), $url);
	}

	foreach (array('https://a.example/feed.xml?q=1', 'https://a.example/feed.xml/x', 'http://a.example/feed.xml', 'https://b.example/x', 'https://c.example/p?id=4&x=1', 'https://c.example/p', '') as $url) {
		pg_assert_true(!ws_assist_outside_asked($url, $list), 'something was added: ' . $url);
	}
}

function test_site_keeper_article_fields_an_address_a_source_names()
{
	$html = '<a class="x" href="/news/1?a=1&amp;b=2">1</a> <a href=\'https://d.example/2\'>2</a> <a href=#top>t</a> <a href="mailto:x@d.example">m</a> <area href="/no">';
	pg_assert_same(array('https://a.example/news/1?a=1&b=2', 'https://d.example/2'), ws_assist_outside_links($html, 'text/html; charset=utf-8', 'https://a.example/news'));

	$feed = '<rss><channel><item><title>T</title><link>https://a.example/news/3</link></item></channel></rss>';
	pg_assert_same(array('https://a.example/news/3'), ws_assist_outside_links($feed, 'application/rss+xml', 'https://a.example/feed.xml'));
	pg_assert_same(array(), ws_assist_outside_links('https://a.example/news/4', 'text/plain', 'https://a.example/'));

	$named = array(ws_assist_outside_link_mark('https://a.example/news/1?a=1&b=2'));
	pg_assert_true(ws_assist_outside_asked('https://a.example/news/1?a=1&b=2', array(), $named));
	pg_assert_true(!ws_assist_outside_asked('https://a.example/news/1?a=1&b=3', array(), $named));
}
