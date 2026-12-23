<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The home page's banner of a "Describe it" run (includes/fn/site_banner.php):
 * who Pinegrap AI may draw it for, what a request may ask, the messages
 * and the SVG taken from the answer. No network and no database: Pinegrap
 * AI is not asked and nothing is kept.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/site_banner.php';

/**
 * Pinegrap AI draws only when it is set up with its application's
 * permissions, the asker may use the assistants, it can be asked now and
 * the server draws a canvas; each refusal says why.
 */
function test_site_banner_refusal()
{
	$may = array('ai' => '', 'ready' => true, 'reason' => '', 'assistants' => true, 'versions' => true, 'draws' => true);

	pg_assert_same('', pg_site_banner_refusal($may), 'everything in place: it may draw');
	pg_assert_contains("pg_image_draw_can()['svg']", pg_test_function_source('pg_site_banner_state'), 'the drawing is one SVG layer');
	pg_assert_same('Pinegrap AI is off. The application is missing these permissions: workspace:write', pg_site_banner_refusal(array('ai' => 'The application is missing these permissions: workspace:write') + $may), 'the application\'s scope');
	pg_assert_same('You may not use the assistants.', pg_site_banner_refusal(array('assistants' => false) + $may), 'the asker\'s right');
	pg_assert_same('Pinegrap AI is paused until 10:00.', pg_site_banner_refusal(array('ready' => false, 'reason' => 'Pinegrap AI is paused until 10:00.') + $may), 'not now');
	pg_assert_same('This server cannot draw a canvas picture.', pg_site_banner_refusal(array('draws' => false) + $may), 'no server drawing');
	pg_assert_same('This server cannot draw a canvas picture.', pg_site_banner_refusal(array('versions' => false) + $may), 'no versions table');
	pg_assert_same('Pinegrap AI is off.', pg_site_banner_refusal(array()), 'nothing known: off');
	pg_assert_same('Pinegrap AI is off.', pg_site_banner_refusal('x'), 'not a list: off');
}

/**
 * A request's words are cut and cleaned as a photo's; the business's name
 * and line are plain text.
 */
function test_site_banner_input()
{
	pg_assert_same(array('q' => 'olive grove', 'name' => 'Olive Farm', 'about' => 'Oil from our grove.'), pg_site_banner_input(array('q' => '<b>olive</b> grove!', 'name' => " Olive\n Farm ", 'about' => '<p>Oil from our grove.</p>')), 'cleaned');
	pg_assert_same(array('q' => '', 'name' => '', 'about' => ''), pg_site_banner_input('x'), 'not a list');
	pg_assert_same(80, mb_strlen(pg_site_banner_input(array('name' => str_repeat('ş', 200)))['name']), 'the name cut');
	pg_assert_same(300, mb_strlen(pg_site_banner_input(array('about' => str_repeat('a', 400)))['about']), 'the line cut');
}

/**
 * The messages give the canvas guide, the board's size and the subject;
 * the business's name stands in for missing words.
 */
function test_site_banner_messages()
{
	$m = pg_site_banner_messages(array('q' => 'olive grove', 'name' => 'Olive Farm', 'about' => ''), 'GUIDE');

	pg_assert_same('system', $m[0]['role'], 'a system message');
	pg_assert_true(strpos($m[0]['content'], 'width="1600" height="900"') !== false, 'the board\'s size');
	pg_assert_true(substr($m[0]['content'], -5) === 'GUIDE', 'the canvas guide last');
	pg_assert_same("Subject: olive grove\nBusiness: Olive Farm\n", $m[1]['content'], 'the subject and the business');
	pg_assert_same("Subject: Olive Farm\nBusiness: Olive Farm\nAbout it: Oil.\n", pg_site_banner_messages(array('q' => '', 'name' => 'Olive Farm', 'about' => 'Oil.'), '')[1]['content'], 'the name as the subject');
}

/**
 * The <svg> element is taken out of the answer, a fence and words around
 * it left out; an answer without one gives ''.
 */
function test_site_banner_svg()
{
	$svg = '<svg xmlns="http://www.w3.org/2000/svg" width="1600" height="900"><rect width="1600" height="900" fill="#cde"/></svg>';

	pg_assert_same($svg, pg_site_banner_svg("Here it is:\n```svg\n" . $svg . "\n```"), 'out of a fence');
	pg_assert_same($svg, pg_site_banner_svg($svg), 'alone');
	pg_assert_same($svg, pg_site_banner_svg("The <svg> element you asked for:\n" . $svg), 'past the words that name it');
	pg_assert_same('<svg><rect/></svg>', pg_site_banner_svg('<svg><rect/></svg>'), 'one with no attributes');
	pg_assert_same('', pg_site_banner_svg('No drawing.'), 'none');
	pg_assert_same('', pg_site_banner_svg(array($svg)), 'not a string');
}

/**
 * The drawing fills the banner's board whatever size the model wrote on it;
 * what it drew keeps its place.
 */
function test_site_banner_board()
{
	$root = function ($attributes) {
		preg_match('~^<svg\b[^>]*>~', pg_site_banner_board('<svg xmlns="http://www.w3.org/2000/svg"' . $attributes . '><g/></svg>'), $m);
		return $m[0];
	};
	$size = ' width="1600" height="900" preserveAspectRatio="xMidYMid slice">';

	pg_assert_same('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 450"' . $size, $root(' viewBox="0 0 800 450"'), 'a small board');
	pg_assert_same('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1600 900"' . $size, $root(' width="100%" height="100%" viewBox="0 0 1600 900" preserveAspectRatio="none"'), 'a size in percent');
	pg_assert_same('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 400"' . $size, $root(" width='800px' height='400'"), 'no viewBox: its own size');
	pg_assert_same('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1600 900"' . $size, $root(''), 'no size at all: the one asked for');
	pg_assert_same('<svg xmlns="http://www.w3.org/2000/svg" stroke-width="2" viewBox="0 0 1600 900"' . $size, $root(' stroke-width="2"'), 'another attribute stays');
	pg_assert_same('', pg_site_banner_board(''), 'no drawing');
	pg_assert_contains('pg_site_banner_keep(pg_site_banner_board(pg_site_banner_svg(', pg_test_function_source('pg_site_banner_request'));
}

/**
 * The banner is drawn by the whole guide, its Illustration part with it, in
 * at most 120 elements the server can draw alone.
 */
function test_site_banner_illustration()
{
	require_once PG_FUNCTIONS_DIR . '/includes/workspace/canvas_guide.php';

	$system = pg_site_banner_messages(array('q' => 'olive grove', 'name' => '', 'about' => ''), ws_canvas_guide_text())[0]['content'];

	pg_assert_contains(ws_canvas_guide_illustration_text(), $system, 'the part');
	pg_assert_contains('at most 120 elements', $system);
	pg_assert_contains('no filter, mask or blend mode', $system, 'the server draws it alone');
	pg_assert_contains('ws_canvas_guide_text()', pg_test_function_source('pg_site_banner_request'), 'the request gives the guide');
}
