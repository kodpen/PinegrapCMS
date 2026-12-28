<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the language of what a flow's ready setups and gallery templates
 * write (includes/workspace/flow_site_words.php): the texts of a box that
 * writes to somebody outside the shop are in the site's own language, every
 * other text in the panel language of the person who presses it. Every
 * recipe of the quick setup and every template of the gallery is walked, so
 * one added later is held to it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_flow_quick_test.php');
require_once(__DIR__ . '/workspace_flow_templates_usable_test.php');

// The boxes that write to somebody outside the shop, held ones included,
// each with the texts it sends: read from the boxes themselves, not from
// the rule the code keeps.
function flow_site_words_test_outside($steps)
{
	$keys = array(
		'email'    => array('subject', 'body'),
		'sms'      => array('text'),
		'whatsapp' => array('var1', 'var2', 'var3', 'var4', 'var5', 'fallback_subject', 'fallback_body'),
	);
	$out = array();

	foreach ($steps as $id => $step) {
		$config = $step['config'];

		if (isset($keys[$step['kind']]) && in_array($config['recipient'] ?? '', array('record_person', 'group'), true)) {
			$out[$id . ':' . $step['kind']] = array_filter(array_intersect_key($config, array_flip($keys[$step['kind']])), 'strlen');
		}

		foreach (flow_site_words_test_outside($step['steps'] ?? array()) as $inner => $texts) {
			$out[$id . '/' . $inner] = $texts;
		}
	}

	return $out;
}

// The panel in English, the site in Turkish.
function flow_site_words_test_recipes($language)
{
	return array_column(ws_flow_quick_recipes(array('me' => 5, 'site_language' => $language)), null, 'key');
}

function test_flow_site_words_order_thanks_in_the_sites_language()
{
	$recipe = flow_site_words_test_recipes('tr')['thank_order'];
	$mail = $recipe['steps'][0]['config'];

	pg_assert_same('Siparişiniz için teşekkürler', $mail['subject'], 'the customer reads the site\'s language');
	pg_assert_contains('Merhaba {{customer}},', $mail['body']);
	pg_assert_contains('{{trigger.order_number}}', $mail['body'], 'the record\'s values stay');
	pg_assert_same('Thank for the order', $recipe['title'], 'the card in the person\'s language');

	$catalogue = ws_flow_quick_test_catalogue(array('site_language' => 'tr'));
	$built = ws_flow_quick_graph($catalogue, array('start' => 'event:order.created', 'steps' => $recipe['steps']));

	pg_assert_same('When order.created', $built['name'], 'the flow\'s name in the person\'s language');
	pg_assert_same('Siparişiniz için teşekkürler', $built['graph']['nodes'][1]['config']['subject']);
}

// Each recipe: what goes outside is what the same recipe says when the whole
// request speaks Turkish; everything else is what it says in English.
function test_flow_site_words_every_recipe()
{
	$english = flow_site_words_test_recipes('en');
	$mixed = flow_site_words_test_recipes('tr');
	$turkish = pg_tr_hold_language('tr', function () {
		return flow_site_words_test_recipes('tr');
	});
	$walked = 0;

	foreach ($mixed as $key => $recipe) {
		$outside = flow_site_words_test_outside($recipe['steps']);

		pg_assert_same(flow_site_words_test_outside($turkish[$key]['steps']), $outside, $key . ' writes outside in Turkish');

		foreach (flow_site_words_test_outside($english[$key]['steps']) as $box => $texts) {
			foreach ($texts as $setting => $text) {
				$walked++;
				pg_assert_false($text === $outside[$box][$setting], $key . ' ' . $box . ' ' . $setting . ' is translated');
			}
		}

		// With the outside texts put back, nothing else has moved.
		pg_assert_same($english[$key], flow_site_words_test_put_back($recipe, $english[$key]), $key . ' keeps the person\'s language elsewhere');
	}

	pg_assert_true($walked >= 12, 'the recipes with an e-mail were walked');
}

// $mixed with the texts of its outside boxes taken from $english.
function flow_site_words_test_put_back($mixed, $english)
{
	foreach ($mixed as $key => $value) {
		if (is_array($value)) {
			$mixed[$key] = flow_site_words_test_put_back($value, $english[$key]);
		}
	}

	if (isset($mixed['kind'], $mixed['config']) && in_array($mixed['config']['recipient'] ?? '', array('record_person', 'group'), true)) {
		$mixed['config'] = $english['config'];
	}

	return $mixed;
}

function flow_site_words_test_boxes($template)
{
	return array_column($template['graph']['nodes'], null, 'id');
}

function test_flow_site_words_every_template()
{
	$fill = ws_flow_templates_usable_test_fill();
	$english = array_column(ws_flow_templates(array('site_language' => 'en') + $fill), null, 'key');
	$mixed = array_column(ws_flow_templates(array('site_language' => 'tr') + $fill), null, 'key');
	$written = array();

	pg_assert_same(array_keys($english), array_keys($mixed));

	foreach ($mixed as $key => $template) {
		$outside = flow_site_words_test_outside(flow_site_words_test_boxes($template));

		foreach (flow_site_words_test_outside(flow_site_words_test_boxes($english[$key])) as $box => $texts) {
			foreach ($texts as $setting => $text) {
				pg_assert_false($text === $outside[$box][$setting], $key . ' ' . $box . ' ' . $setting . ' is in Turkish');
				$written[$key] = true;
			}
		}

		pg_assert_same($english[$key], flow_site_words_test_put_back($template, $english[$key]), $key . ' keeps the person\'s language elsewhere');
	}

	pg_assert_same(array('booking_reminder', 'form_triage', 'post_digest', 'win_back_steps', 'return_two_ways', 'quote_two_ways', 'application_scored', 'before_event', 'credit_ending', 'after_course'), array_keys($written), 'the templates that write to a customer');
	pg_assert_contains('Merhaba', flow_site_words_test_boxes($mixed['booking_reminder'])['guest']['config']['body']);

	// The mail to the person's own address stays in their language.
	pg_assert_contains('The site does not answer', flow_site_words_test_boxes($mixed['uptime'])['mail']['config']['subject']);
}

// The Turkish of the bare word is the Dashboard's title: a greeting has a
// key of its own, the bare word where a language has none.
function test_flow_site_words_greeting_is_no_screen_title()
{
	foreach (array('en' => 'Welcome', 'tr' => 'Hoş geldiniz', 'de' => 'Willkommen', 'fr' => 'Bienvenue') as $language => $greeting) {
		pg_assert_same($greeting, flow_site_words_test_recipes($language)['welcome_contact']['steps'][0]['config']['subject'], $language);
	}

	$setup = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_programme_setup.php');

	pg_assert_false(strpos($setup, "'welcome' => lang('Welcome')") !== false, 'the volunteer programme\'s welcome message');
}
