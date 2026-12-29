<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Studio Assistant's pictures for a page
 * (includes/fn/designer_ai_photo.php): place_photo and draw_illustration
 * check their place, leave the page as it is, hand the Studio what to
 * keep, and show the picture on the card; who may draw, with the setting
 * that allows it. No photo source is asked.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_guide.php');

define('DESIGNER_AI_PHOTO_TEST_ID', '0f1e2d3c-4b5a-6978-8796-a5b4c3d2e1f0');

function _designer_ai_photo_tree()
{
	return pg_design_ai_tree(array('type' => 'root', '_id' => 'sd_1', 'props' => array(), 'children' => array(
		array('type' => 'content', '_id' => 'sd_2', 'props' => array('contentType' => 'image', 'src' => '/a.jpg'), 'children' => array()),
		array('type' => 'content', '_id' => 'sd_3', 'props' => array('contentType' => 'heading', 'text' => 'Home'), 'children' => array()),
		array('type' => 'content', '_id' => 'sd_4', 'props' => array('contentType' => 'image', 'src' => '', '_bindings' => array('src' => 'image')), 'children' => array()),
	)));
}

function _designer_ai_photo_svg()
{
	return '<svg xmlns="http://www.w3.org/2000/svg" width="160" height="90"><rect width="160" height="90" fill="#88aa66"/></svg>';
}

function test_designer_ai_photo_leaves_the_page_and_hands_the_studio()
{
	$tree = _designer_ai_photo_tree();
	$ops = array(
		array('op' => 'place_photo', 'node' => 'sd_2', 'id' => strtoupper(DESIGNER_AI_PHOTO_TEST_ID), 'alt' => 'Olives'),
		array('op' => 'draw_illustration', 'node' => 'sd_2', 'svg' => "```svg\n" . _designer_ai_photo_svg() . "\n```", 'name' => 'Grove'),
	);
	$result = pg_design_ai_apply_ops($tree, $ops);

	pg_assert_true($result['ok'], $result['error']);
	pg_assert_same(pg_design_ai_hash($tree), pg_design_ai_hash($result['tree']), 'the page is as it was');
	pg_assert_same(array('kind' => 'picture', 'node' => 'sd_2', 'alt' => 'Olives', 'photo' => DESIGNER_AI_PHOTO_TEST_ID), $result['place'][0]);
	pg_assert_same(_designer_ai_photo_svg(), $result['place'][1]['svg'], 'the svg alone, without its fence');
	pg_assert_true(pg_design_ai_place_in_studio($ops), 'only the Studio applies it');
	pg_assert_same(1, pg_design_ai_photo_count($ops, 'place_photo'));
	pg_assert_same(2, pg_design_ai_photo_count(json_encode($ops)));
	pg_assert_same(array(), pg_design_ai_pictures_present($ops), 'no drawn file of draw_picture');
}

function test_designer_ai_photo_refusals()
{
	$tree = _designer_ai_photo_tree();
	$run = function ($op) use ($tree) { return pg_design_ai_apply_ops($tree, array($op)); };
	$photo = array('op' => 'place_photo', 'id' => DESIGNER_AI_PHOTO_TEST_ID);

	pg_assert_same('design_node_unknown', $run($photo + array('node' => 'sd_9'))['code']);
	pg_assert_contains('is not a picture', $run($photo + array('node' => 'sd_3'))['error']);
	pg_assert_contains('comes from the data', $run($photo + array('node' => 'sd_4'))['error']);
	pg_assert_contains('find_photos', $run(array('op' => 'place_photo', 'node' => 'sd_2', 'id' => 'abc'))['error']);
	pg_assert_contains('one <svg>', $run(array('op' => 'draw_illustration', 'node' => 'sd_2', 'svg' => 'a tree'))['error']);
	pg_assert_contains('bytes', $run(array('op' => 'draw_illustration', 'node' => 'sd_2', 'svg' => '<svg>' . str_repeat('x', PG_DESIGN_AI_DRAWING_MAX) . '</svg>'))['error']);

	pg_assert_same('pixabay:195893', $run(array('op' => 'place_photo', 'node' => 'sd_2', 'id' => 'pixabay:195893'))['place'][0]['photo'], 'another source\'s photo');

	$six = array_fill(0, PG_DESIGN_AI_PHOTOS, $photo);
	pg_assert_contains('at most 6 photos', pg_design_ai_photo_ready($photo, $six, array())['error'], 'before the source is asked');
}

function test_designer_ai_photo_who_may_draw()
{
	$may = array('ai' => '', 'ready' => true, 'reason' => '', 'assistants' => true, 'versions' => true, 'draws' => true);

	pg_assert_same('', pg_design_ai_photo_refusal($may));
	pg_assert_contains('Site Settings › Assistants and agents › Pinegrap AI', pg_design_ai_photo_refusal(array('ai' => 'No model.') + $may));
	pg_assert_contains('"May use assistants"', pg_design_ai_photo_refusal(array('assistants' => false) + $may));
	pg_assert_same('This server cannot draw a canvas picture.', pg_design_ai_photo_refusal(array('draws' => false) + $may), 'no setting does');
}

function test_designer_ai_photo_card()
{
	$lines = pg_design_ai_photo_present(array(
		array('op' => 'css', 'css' => ''),
		array('op' => 'place_photo', 'node' => 'sd_2', 'id' => DESIGNER_AI_PHOTO_TEST_ID, 'title' => 'Olive grove', 'credit' => 'Photo by A', 'alt' => 'Olives'),
		array('op' => 'draw_illustration', 'node' => 'sd_2', 'svg' => str_replace('<rect', '<script>x()</script><rect', _designer_ai_photo_svg())),
	));

	pg_assert_same(2, count($lines));
	pg_assert_same('Free photo “Olive grove”', $lines[0]['line']);
	pg_assert_same('https://api.openverse.org/v1/images/' . DESIGNER_AI_PHOTO_TEST_ID . '/thumb/', $lines[0]['preview'], 'built from the id, never taken from the proposal');
	pg_assert_same('Photo by A', $lines[0]['values'][0]['value']);

	$preview = function ($url) {
		return pg_design_ai_photo_present(array(array('op' => 'place_photo', 'node' => 'sd_2', 'id' => 'pixabay:195893', 'preview' => $url)))[0]['preview'];
	};
	pg_assert_same('https://cdn.pixabay.com/a_150.jpg', $preview('https://cdn.pixabay.com/a_150.jpg'), 'the small copy its source named');

	foreach (array('https://elsewhere.example/a.jpg', 'http://cdn.pixabay.com/a.jpg', 'https://cdn.pixabay.com:8443/a.jpg', 'javascript:x()', null) as $url) {
		pg_assert_same('', $preview($url), 'an address a proposal could bring: ' . json_encode($url));
	}

	pg_assert_contains('Photos folder', $lines[0]['values'][2]['value']);
	$svg = base64_decode(substr($lines[1]['preview'], strlen('data:image/svg+xml;base64,')));
	pg_assert_contains('#88aa66', $svg);
	pg_assert_false(strpos($svg, 'script') !== false, 'the drawing is cleaned');
}

// What a photo read again adds to the operation, and the one a page may not show.
function test_designer_ai_photo_read_again()
{
	$record = array('id' => 'pixabay:1', 'source' => 'pixabay', 'sourceName' => 'Pixabay', 'title' => 'Olive grove', 'creator' => 'Ada', 'creatorUrl' => '', 'license' => 'pixabay',
		'licenseName' => 'Pixabay Content License', 'licenseUrl' => '', 'page' => '', 'thumb' => 'https://cdn.pixabay.com/a_150.jpg', 'full' => 'https://cdn.pixabay.com/a.jpg', 'width' => 40, 'height' => 30, 'creditRequired' => false);
	$op = pg_design_ai_photo_filled(array('op' => 'place_photo', 'node' => 'sd_2', 'id' => 'pixabay:1'), $record);

	pg_assert_same(array('Olive grove', 'Photo by Ada on Pixabay · Pixabay Content License', array(40, 30), 'https://cdn.pixabay.com/a_150.jpg', 'Olive grove'),
		array($op['title'], $op['credit'], $op['size'], $op['preview'], $op['alt']));
	pg_assert_contains('credit', pg_design_ai_photo_filled($op, array('creditRequired' => true) + $record)['error'], 'a page has no place for it');
	pg_assert_contains("!empty(\$found['record']['creditRequired'])", pg_test_function_source('pg_site_photos_keep'));
}

function test_designer_ai_photo_tools()
{
	$names = function ($row) { return array_map(function ($t) { return $t['function']['name']; }, pg_design_ai_tools($row)); };
	$studio = $names(array('page_id' => 4, 'message_id' => 0, 'note_id' => 0, 'node_id' => ''));

	foreach (pg_design_ai_photo_op_names() as $name) {
		pg_assert_true(in_array($name, pg_design_ai_tool_names(), true) && in_array($name, $studio, true), $name . ' is a tool');
	}

	pg_assert_true(in_array('find_photos', $studio, true), 'photos are searched in the Studio');
	pg_assert_false(in_array('find_photos', $names(null), true), 'elsewhere the canvas tools bring it');
	pg_assert_same(array('op' => 'place_photo', 'node' => 'sd_2', 'id' => 'x'), pg_design_ai_tool_op('place_photo', array('page_id' => 4, 'node' => 'sd_2', 'id' => 'x', 'svg' => 'y')));

	pg_assert_contains('has to match every word', pg_design_ai_photo_find_tool()['function']['parameters']['properties']->q['description'], 'the search is asked with few words');

	pg_assert_contains('free photos (' . pg_photo_route_source_names() . ')', pg_design_ai_photo_find_tool()['function']['description'], 'the sources are named, not Openverse alone');

	$line = pg_design_ai_work_line_of('find_photos', array('q' => 'olive  grove'), array('photos' => array(1, 2)));
	pg_assert_same(array('photos', 'olive grove', 2), array($line['kind'], $line['q'], $line['n']));
}

function test_designer_ai_photo_wiring()
{
	$panel = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/designer.php');
	pg_assert_true(strpos($panel, "case 'ai_photo_keep':") !== false && strpos($panel, 'pg_design_ai_photo_keep(') !== false, 'the action keeps it');
	pg_assert_true(in_array('ai_photo_keep', pg_page_cache_panel_sub_actions()['designer']['clean'], true), 'it writes no page');
	pg_assert_contains("_pgApiPost('ai_photo_keep'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'), 'the Studio asks at Apply');
}

/**
 * draw_illustration is given the drawing guide's Illustration part alone.
 */
function test_designer_ai_photo_illustration_guide()
{
	$tools = array();

	foreach (pg_design_ai_photo_tools() as $tool) {
		$tools[$tool['function']['name']] = $tool['function'];
	}

	$draw = $tools['draw_illustration'];
	$svg = ((array) $draw['parameters']['properties'])['svg']['description'];

	pg_assert_contains(ws_canvas_guide_illustration_text(), $draw['description']);
	pg_assert_false(strpos($draw['description'], 'Chart kinds') !== false, 'the part alone');
	pg_assert_contains('at most 120 elements', $svg);
	pg_assert_contains('no filter, mask or blend mode', $svg, 'the server draws it alone');
	pg_assert_false(strpos($tools['place_photo']['description'], 'Illustration:') !== false, 'a photo needs none of it');
}

/** What pg_site_banner_state() answers on a server that draws, for a person who may. */
function _designer_ai_photo_state($changes = array())
{
	return $changes + array('ai' => '', 'ready' => true, 'reason' => '', 'assistants' => true, 'versions' => true, 'draws' => true);
}

/**
 * A server that cannot draw says so whatever place the call names, and the
 * request's first message says it before a tool is called.
 */
function test_designer_ai_photo_cannot_draw_said_first()
{
	$tree = _designer_ai_photo_tree();
	$cannot = _designer_ai_photo_state(array('draws' => false));
	$places = array(
		'a heading'        => array('node' => 'sd_3'),
		'no such element'  => array('node' => 'sd_9'),
		'beside a heading' => array('after' => 'sd_3'),
		'a picture'        => array('node' => 'sd_2'),
	);

	foreach ($places as $label => $place) {
		$answer = pg_design_ai_photo_call($tree, $place + array('op' => 'draw_illustration', 'svg' => _designer_ai_photo_svg()), array(), array(), $cannot);
		pg_assert_contains('This server cannot draw a canvas picture.', $answer['error'], $label);
		pg_assert_contains('find_photos', $answer['error'], $label . ': the free photo is offered');
	}

	$line = pg_design_ai_photo_start_line(array(), $cannot);
	pg_assert_contains('This server cannot draw a canvas picture.', $line);
	pg_assert_contains('find_photos', $line);
	pg_assert_contains('propose nothing', $line);
	pg_assert_same('', pg_design_ai_photo_start_line(array(), _designer_ai_photo_state()), 'a server that draws has nothing to say');
	pg_assert_same(2, substr_count(pg_test_function_source('pg_design_ai_start'), '$page) . $drawing'), 'both first messages carry it');
}

/**
 * One call adds the picture and fills it: the new image stands in the tree
 * empty, and the Studio is given its id.
 */
function test_designer_ai_photo_adds_its_own_place()
{
	$tree = _designer_ai_photo_tree();
	$op = pg_design_ai_tool_op('draw_illustration', array('page_id' => 4, 'node' => 'sd_3', 'where' => 'after', 'svg' => _designer_ai_photo_svg(), 'alt' => 'A <b>bike</b> & "bell"'));

	pg_assert_same('sd_3', $op['after'] ?? '', 'the element it goes beside');
	pg_assert_false(isset($op['node']), 'not the element it fills');

	$result = pg_design_ai_apply_ops($tree, array($op));
	pg_assert_true($result['ok'], $result['error']);
	pg_assert_same(4, count($result['tree']['children']));
	$new = $result['tree']['children'][2];
	pg_assert_same(array('image', '', 'A bike & "bell"'), array($new['props']['contentType'], $new['props']['src'], $new['props']['alt']));
	pg_assert_same((string) $new['_id'], $result['place'][0]['node'], 'the Studio fills the new image');
	pg_assert_same('sd_3', $result['tree']['children'][1]['_id'], 'right under the heading');

	$checked = pg_design_ai_photo_filled_tree($result['tree'], $result['place']);
	pg_assert_true($checked['children'][2]['props']['src'] !== '', 'the check sees no picture without a file');
	pg_assert_same('/a.jpg', $checked['children'][0]['props']['src'], 'the others as they are');
	pg_assert_same($tree, pg_design_ai_photo_filled_tree($tree, array(array('kind' => 'site'))), 'nothing to fill');

	$photo = pg_design_ai_tool_op('place_photo', array('node' => 'sd_1', 'where' => 'last_inside', 'id' => DESIGNER_AI_PHOTO_TEST_ID));
	$inside = pg_design_ai_apply_ops($tree, array($photo, $op));
	pg_assert_true($inside['ok'], $inside['error']);
	pg_assert_true($inside['place'][0]['node'] !== $inside['place'][1]['node'], 'two pictures, two places');
	pg_assert_same(5, count($inside['tree']['children']));

	pg_assert_same('design_node_unknown', pg_design_ai_apply_ops($tree, array(array('after' => 'sd_9') + $op))['code']);
	pg_assert_same('sd_2', pg_design_ai_tool_op('place_photo', array('node' => 'sd_2', 'id' => 'x', 'where' => ''))['node'], 'without where the picture named is filled');
}

/** A picture an earlier call of the proposal added is a place too. */
function test_designer_ai_photo_fills_what_the_proposal_added()
{
	$tree = _designer_ai_photo_tree();
	$earlier = array(array('op' => 'insert', 'after' => 'sd_3', 'html' => '<section><h2>Bikes</h2><img alt="Bike"></section>'));
	$result = pg_design_ai_apply_ops($tree, $earlier);
	$new = pg_design_ai_photo_new($tree, $result['tree']);

	pg_assert_same(1, count($new));
	$op = array('op' => 'draw_illustration', 'node' => $new[0], 'svg' => _designer_ai_photo_svg());
	pg_assert_same($op, pg_design_ai_photo_call($tree, $op, $earlier, array(), _designer_ai_photo_state()));
	pg_assert_contains('no node ' . $new[0], pg_design_ai_photo_call($tree, $op, array(), array(), _designer_ai_photo_state())['error'], 'only with the call that added it');
	pg_assert_same(array(), pg_design_ai_photo_new($tree, $tree));
}

/** A sample picture on its own is no answer; a section's stays. */
function test_designer_ai_photo_sample_alone()
{
	$sample = '<img src="https://picsum.photos/seed/a/1200/600" alt="Bike">';

	foreach (array($sample, '<div class="text-center">' . $sample . '</div>', '<figure><img src="https://placehold.co/600x400"></figure>') as $html) {
		pg_assert_true(pg_design_ai_photo_sample_alone($html), $html);
	}

	foreach (array('<section><h2>Bikes</h2>' . $sample . '</section>', $sample . $sample, '<img src="/files/bike.jpg">', '<p>picsum.photos</p>', '<img alt="Bike">', '') as $html) {
		pg_assert_false(pg_design_ai_photo_sample_alone($html), $html);
	}

	pg_assert_contains('pg_design_ai_photo_sample_alone(', pg_test_function_source('pg_design_ai_tool_run'));
}
