<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ready instructions of the box "Complete with an assistant"
 * and the eight flow templates built on it
 * (includes/workspace/flow_templates_assist.php): each template passes the
 * flow's own check once its settings are filled, starts at "Proposes", and
 * is offered only while its area and its records are there on the site.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates.php');
require_once(__DIR__ . '/helpers/language_map.php');

// What a site with every area ready gives: Pinegrap AI, a blog collection
// with review dates and translations, pages, the upkeep sources, products.
function ws_flow_assist_ready_test_assist($overrides = array())
{
	return $overrides + array(
		'assistant' => 'ai',
		'areas'     => array_keys(array_filter(ws_assist_area_rows(), function ($row) { return $row['ready']; })),
		'sources'   => array(
			'form:4'    => array('collection' => false, 'review' => false, 'translation' => true),
			'form:12'   => array('collection' => true, 'review' => true, 'translation' => true),
			'page'      => array('collection' => false, 'review' => true, 'translation' => true),
			'comments'  => array('collection' => false, 'review' => false, 'translation' => false),
			'seo'       => array('collection' => false, 'review' => false, 'translation' => false),
			'not_found' => array('collection' => false, 'review' => false, 'translation' => false),
		),
		'products'  => true,
	);
}

function ws_flow_assist_ready_test_fill($assist = array(), $overrides = array())
{
	return $overrides + array(
		'me'      => 5,
		'channel' => 0,
		'site'    => 'https://example.com/',
		'email'   => 'owner@example.com',
		'today'   => '2026-12-07',
		'metrics' => array(),
		'join'    => false,
		'events'  => array('content.review_due'),
		'assist'  => ($assist === null) ? null : ws_flow_assist_ready_test_assist($assist),
	);
}

function ws_flow_assist_ready_test_templates($assist = array(), $overrides = array())
{
	return array_values(array_filter(ws_flow_templates(ws_flow_assist_ready_test_fill($assist, $overrides)), function ($template) {
		return $template['category'] === 'assist';
	}));
}

// The graph with each setting given a value, as the setup panel gives it.
function ws_flow_assist_ready_test_filled($template)
{
	$values = array('channel' => 7, 'person' => array(9), 'time' => '08:15', 'address' => 'team@example.org');
	$graph = $template['graph'];

	foreach ($template['settings'] as $setting) {
		foreach ($setting['targets'] as $target) {
			foreach ($graph['nodes'] as $n => $node) {
				if ($node['id'] === $target[0]) {
					$graph['nodes'][$n]['config'][$target[1]] = $values[$setting['type']];
				}
			}
		}
	}

	return $graph;
}

function ws_flow_assist_ready_test_box($template)
{
	foreach ($template['graph']['nodes'] as $node) {
		if ($node['kind'] === 'assist') {
			return $node;
		}
	}

	return null;
}

// The nine templates, in the gallery's group of their own.
function test_workspace_flow_assist_ready_templates_offered()
{
	$keys = array_column(ws_flow_assist_ready_test_templates(), 'key');

	pg_assert_same(array('assist_blog_upkeep', 'assist_translations', 'assist_translate_announce', 'assist_seo_weekly',
		'assist_comment_replies', 'assist_not_found', 'assist_event_page', 'assist_product_texts', 'assist_page_review'), $keys);
	pg_assert_true(isset(ws_flow_template_categories()['assist']), 'its group');
	pg_assert_same(array(), ws_flow_assist_ready_test_templates(null), 'none without the box');
	pg_assert_same(array(), ws_flow_assist_ready_test_templates(array('assistant' => '')), 'none without an assistant to do it');
}

// Filled in, each passes the flow's own check, and its graph is kept as
// the store keeps it.
function test_workspace_flow_assist_ready_templates_pass_the_check()
{
	foreach (array(0, 3) as $channel) {
		foreach (ws_flow_assist_ready_test_templates(array(), array('channel' => $channel)) as $template) {
			$problems = ws_flow_graph_check(ws_flow_assist_ready_test_filled($template));

			pg_assert_same(array(), array_column($problems, 'text'), $template['key'] . ' with channel ' . $channel);
			pg_assert_same(ws_flow_graph_normalize($template['graph']), $template['graph'], $template['key'] . ' normalized');
			pg_assert_true(in_array('channel', array_column($template['settings'], 'type'), true), $template['key'] . ' asks the report channel');
		}
	}

	// Without an e-mail address the summary goes to the person.
	foreach (ws_flow_assist_ready_test_templates(array(), array('email' => '')) as $template) {
		pg_assert_same(array(), array_column(ws_flow_graph_check(ws_flow_assist_ready_test_filled($template)), 'text'), $template['key'] . ' without an address');
	}
}

// Every area a template opens is at "Proposes", every other one reads;
// none applies.
function test_workspace_flow_assist_ready_templates_propose()
{
	$opens = array(
		'assist_blog_upkeep'        => array('records', 'makes'),
		'assist_translations'       => array('translations'),
		'assist_translate_announce' => array('translations'),
		'assist_seo_weekly'         => array('page_info'),
		'assist_comment_replies'    => array('comments'),
		'assist_not_found'          => array('redirects'),
		'assist_event_page'         => array('page_new', 'form_new', 'makes'),
		'assist_product_texts'      => array('products'),
		'assist_page_review'        => array('page_text', 'records', 'review_dates'),
	);

	foreach (ws_flow_assist_ready_test_templates() as $template) {
		$box = ws_flow_assist_ready_test_box($template);
		$proposes = array_keys(array_filter($box['config']['areas'], function ($level) { return $level === 'propose'; }));

		pg_assert_same($opens[$template['key']], $proposes, $template['key'] . ' proposes');
		pg_assert_false(in_array('apply', $box['config']['areas'], true), $template['key'] . ' applies nothing');
		pg_assert_same('ai', $box['config']['assistant'], $template['key'] . ' assistant');
	}
}

// A list goes through the source its area needs: the blog is a
// collection with review dates, never the first form.
function test_workspace_flow_assist_ready_templates_sources()
{
	$by_key = array_column(ws_flow_assist_ready_test_templates(), null, 'key');
	$source = function ($key) use ($by_key) {
		$config = ws_flow_assist_ready_test_box($by_key[$key])['config'];

		return array($config['mode'], $config['source'], array_column($config['filters'], 'kind'));
	};

	pg_assert_same(array('list', 'form:12', array('review_due')), $source('assist_blog_upkeep'));
	pg_assert_same(array('list', 'page', array('translation_missing')), $source('assist_translations'));
	pg_assert_same(array('list', 'form:12', array('changed', 'translation_missing')), $source('assist_translate_announce'));
	pg_assert_same(array('list', 'seo', array()), $source('assist_seo_weekly'));
	pg_assert_same(array('list', 'comments', array('unanswered')), $source('assist_comment_replies'));
	pg_assert_same(array('list', 'not_found', array('asked')), $source('assist_not_found'));
	pg_assert_same(array('single', '', array()), $source('assist_product_texts'));
	pg_assert_same(array('single', '', array()), $source('assist_page_review'));
	pg_assert_same('event', $by_key['assist_page_review']['start']);
	pg_assert_same(array('single', '', array()), $source('assist_event_page'));
	pg_assert_same('manual', $by_key['assist_event_page']['start']);
}

// A template whose area or records are not there on the site is not
// offered; the others stay.
function test_workspace_flow_assist_ready_templates_need_their_area()
{
	$keys = function ($assist, $overrides = array()) {
		return array_column(ws_flow_assist_ready_test_templates($assist, $overrides), 'key');
	};
	$all = ws_flow_assist_ready_test_assist();
	$without = function ($source) use ($all) {
		$sources = $all['sources'];
		unset($sources[$source]);

		return $sources;
	};

	pg_assert_false(in_array('assist_not_found', $keys(array('areas' => array_values(array_diff($all['areas'], array('redirects'))))), true), 'redirects not ready');
	pg_assert_false(in_array('assist_not_found', $keys(array('sources' => $without('not_found'))), true), 'no log of addresses not found');
	pg_assert_false(in_array('assist_seo_weekly', $keys(array('sources' => $without('seo'))), true), 'no SEO columns');
	pg_assert_false(in_array('assist_comment_replies', $keys(array('sources' => $without('comments'))), true), 'no comments');
	pg_assert_false(in_array('assist_product_texts', $keys(array('products' => false)), true), 'no products');
	pg_assert_false(in_array('assist_page_review', $keys(array(), array('events' => array())), true), 'no review event');
	pg_assert_false(in_array('assist_event_page', $keys(array('areas' => array_values(array_diff($all['areas'], array('page_new'))))), true), 'new pages not ready');

	$no_blog = $keys(array('sources' => $without('form:12')));
	pg_assert_false(in_array('assist_blog_upkeep', $no_blog, true), 'no collection with review dates');
	pg_assert_false(in_array('assist_translate_announce', $no_blog, true), 'no collection');
	pg_assert_true(in_array('assist_translations', $no_blog, true), 'pages are still translated');

	$untranslated = $all['sources'];

	foreach ($untranslated as $key => $source) {
		$untranslated[$key]['translation'] = false;
	}

	$no_languages = $keys(array('sources' => $untranslated));
	pg_assert_false(in_array('assist_translations', $no_languages, true), 'no target language');
	pg_assert_false(in_array('assist_translate_announce', $no_languages, true), 'nothing to translate into');
	pg_assert_true(in_array('assist_blog_upkeep', $no_languages, true), 'the blog upkeep stays');
}

// Five ready instructions, each with its words and sign; the same text is
// the instruction of the template that does the job.
function test_workspace_flow_assist_ready_instructions()
{
	$ready = ws_assist_ready_instructions();
	$map = pg_test_language_map('tr');

	pg_assert_same(array('post', 'translation', 'seo', 'reply', 'redirect'), array_column($ready, 'key'));

	foreach ($ready as $item) {
		pg_assert_true(($item['label'] !== '') && ($item['text'] !== '') && (strpos($item['icon'], 'bi-') === 0), $item['key'] . ' parts');
		pg_assert_true(mb_strlen($item['text']) <= WS_ASSIST_INSTRUCTION_MAX, $item['key'] . ' fits the field');
		pg_assert_false(stripos($item['text'], 'example.com') !== false, $item['key'] . ' names no site');
	}

	$by_key = array_column(ws_flow_assist_ready_test_templates(), null, 'key');
	$text = array_column($ready, 'text', 'key');

	pg_assert_same($text['seo'], ws_flow_assist_ready_test_box($by_key['assist_seo_weekly'])['config']['instruction']);
	pg_assert_same($text['redirect'], ws_flow_assist_ready_test_box($by_key['assist_not_found'])['config']['instruction']);

	// Every text of the file is in the language shards.
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates_assist.php');
	preg_match_all("/lang\\('((?:[^'\\\\]|\\\\.)*)'\\)/", $source, $matches);
	pg_assert_true(count($matches[1]) > 20, 'texts found');

	foreach ($matches[1] as $text) {
		pg_assert_true(isset($map[stripslashes($text)]), 'translated: ' . stripslashes($text));
	}
}

// The four texts that speak of one record need a list and name the source
// that suits them; the translation works over the chosen languages.
function test_workspace_flow_assist_ready_instructions_needs()
{
	$ready = array_column(ws_assist_ready_instructions(), null, 'key');

	pg_assert_same(array('post' => true, 'translation' => false, 'seo' => true, 'reply' => true, 'redirect' => true), array_map(function ($item) {
		return $item['records'];
	}, $ready));
	pg_assert_same('', $ready['translation']['suits']);

	foreach (array('post', 'seo', 'reply', 'redirect') as $key) {
		pg_assert_true($ready[$key]['suits'] !== '', $key . ' names its source');
	}

	$list = array_values($ready);

	pg_assert_true(ws_assist_ready_needs_records($ready['post']['text'], $list), 'the post text as written');
	pg_assert_true(ws_assist_ready_needs_records("  " . $ready['reply']['text'] . "\n", $list), 'spaces around it');
	pg_assert_false(ws_assist_ready_needs_records($ready['translation']['text'], $list), 'the translation needs no list');
	pg_assert_false(ws_assist_ready_needs_records($ready['post']['text'] . ' The post: Spring news.', $list), 'a text changed by hand');
	pg_assert_false(ws_assist_ready_needs_records('', $list), 'empty');
}

// The canvas is handed the ready instructions with the box's offer.
function test_workspace_flow_assist_ready_instructions_reach_the_canvas()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/flow_assist_box.php');

	pg_assert_true(strpos($source, "'ready'       => ws_assist_ready_instructions()") !== false, 'served with the box');
	pg_assert_true(strpos(file_get_contents(PG_FUNCTIONS_DIR . '/includes/asset_lists/js/workspace_flow.txt'), 'assets/js/workspace_flow_assist_ready.js') !== false, 'script bundled');
}

// Two flows put a photo on what they write: the words bring the job its photo
// tools at once, in English and in Turkish, and stay out where the site has no
// such area.
function test_workspace_flow_assist_ready_templates_photo()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_reading.php');
	$groups = ws_assist_reading_groups();
	$words = array('assist_blog_upkeep' => 'Where the post has no picture, choose a free photo that fits it and put it on the post.',
		'assist_event_page' => 'Where the template page has a picture, choose a free photo that fits the event and put it there.');
	$turkish = (array) json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/tr/w.json'), true);

	foreach (ws_flow_assist_ready_test_templates() as $template) {
		$instruction = ws_flow_assist_ready_test_box($template)['config']['instruction'];
		$called = in_array('make', ws_ai_tool_groups_called($instruction, false, array(), $groups), true);
		pg_assert_same(isset($words[$template['key']]), $called, $template['key']);
	}

	foreach ($words as $key => $sentence) {
		pg_assert_true(in_array('make', ws_ai_tool_groups_called((string) ($turkish[$sentence] ?? ''), false, array(), $groups), true), $key . ' in Turkish');
	}
}
