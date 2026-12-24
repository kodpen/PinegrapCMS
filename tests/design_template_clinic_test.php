<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Clinic design template (includes/design_templates/
 * pinegrap-clinic.php): its comment threads are drawn by the Comments
 * widget (the post's comments, the messages of an appointment, a
 * conversation's replies, the reply e-mail's card) and its Google Reviews
 * widget stands beside the sample words of the home page; the contact page's
 * Map of places block reads the Practice Places collection. The parts the
 * Clinic shares with the Cafe are tested in design_template_cafe_test.php.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/place_list.php');

// The Clinic's threads: widget key => its page, the record view above it,
// its options, Reply and Share, the follow boxes.
function _test_tpl_clinic_threads()
{
	return array(
		'post_comments' => array('page' => 'blog_post', 'view' => 'blog_post', 'reply' => true, 'watch' => true,
			'options' => array('order' => 'oldest', 'featured' => 'first', 'layout' => 'threaded', 'max_depth' => 2, 'per_page' => 20, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false)),
		'appointment_messages' => array('page' => 'appointment_view', 'view' => 'appointment_detail', 'reply' => false, 'watch' => false,
			'options' => array('order' => 'oldest', 'featured' => 'none', 'layout' => 'flat', 'max_depth' => 1, 'per_page' => 0, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false)),
		'conversation_replies' => array('page' => 'conversation', 'view' => 'conversation', 'reply' => false, 'watch' => false,
			'options' => array('order' => 'oldest', 'featured' => 'none', 'layout' => 'flat', 'max_depth' => 1, 'per_page' => 0, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false)),
	);
}

// No fixed comments block is left; the widget kinds the Clinic ships.
function test_design_template_clinic_comment_widgets()
{
	$tpl = _tpl_threads_tpl('pinegrap-clinic');
	pg_assert_true(version_compare($tpl['version'], '1.3.0', '>='), 'the version moved');
	_tpl_threads_check_no_fixed_block('pinegrap-clinic', array(
		'appointment_messages' => 'comments', 'conversation_replies' => 'comments', 'email_comment' => 'comments', 'email_post_comment' => 'comments', 'post_comments' => 'comments',
	));
	pg_assert_same('google_reviews', pg_sw_widget_kind($tpl['widgets']['google_reviews']['config']), 'and a Google Reviews widget');
	// Each thread keeps its page's comment settings: signed-in writers,
	// published at once, its label and its e-mail.
	$labels = array('blog_post' => lang('Comment'), 'appointment_view' => lang('Message'), 'conversation' => lang('reply'));
	foreach ($labels as $key => $label) {
		$c = _tpl_threads_page($tpl, $key)['comments'];
		pg_assert_same($label, $c['label'], $key . ': its label');
		pg_assert_true($c['login'] && $c['auto_publish'], $key . ': signed in, published at once');
	}
}

function test_design_template_clinic_comment_threads()
{
	foreach (_test_tpl_clinic_threads() as $key => $t) {
		_tpl_threads_check_thread('pinegrap-clinic', $key, $t);
		_tpl_threads_check_draws('pinegrap-clinic', $key, $t);
	}
	// An appointment's messages are as private as the appointment: the view
	// above them shows it to its patient only.
	$tpl = _tpl_threads_tpl('pinegrap-clinic');
	foreach (array('appointment_detail', 'conversation') as $view) {
		pg_assert_same('submitter_only', $tpl['widgets'][$view]['config']['access_control'], $view . ': the patient\'s own');
	}
}

function test_design_template_clinic_comment_email()
{
	_tpl_threads_check_email_card('pinegrap-clinic', 'email_comment', 'email_reply', array('appointment_view', 'conversation'));
	_tpl_threads_check_email_card('pinegrap-clinic', 'email_post_comment', 'email_comment', array('blog_post'));
}

function test_design_template_clinic_google_reviews()
{
	_tpl_threads_check_google_reviews('pinegrap-clinic', 'google_reviews', 'home', lang('Testimonials'));
	// The sample words stay, before the widget.
	$tpl = _tpl_threads_tpl('pinegrap-clinic');
	$home = json_encode(_tpl_threads_page($tpl, 'home')['tree'], JSON_UNESCAPED_UNICODE);
	$sample = strpos($home, lang('“The heart check-up was done in one morning, and the results were in my account the same day.”'));
	$widget = strpos($home, '"templateWidget":"google_reviews"');
	pg_assert_true($sample !== false && $widget !== false && $sample < $widget, 'the sample words stay, the widget after them');
}

// The contact page's Map of places block over the Practice Places list, the
// form that fills it with number coordinates, the links to it, the features
// Publish switches on and the block's rules in the look.
function test_design_template_clinic_places_map()
{
	$tpl = _tpl_threads_tpl('pinegrap-clinic');
	pg_assert_true(version_compare($tpl['version'], '1.4.0', '>='), 'the version moved');
	pg_assert_same(array('forms', 'maps'), $tpl['features'], 'Publish switches on the forms and the map');
	pg_assert_same(array(), pg_design_template_features_unknown($tpl), 'every feature name is known');

	$pages = array();
	foreach ($tpl['pages'] as $p) $pages[$p['key']] = $p;
	$json = json_encode($pages['contact']['tree']);
	foreach (array('data-pg-map', 'data-pg-map-search', 'data-pg-map-picture', 'data-pg-map-status', 'data-pg-map-list', 'data-pg-map-sample') as $a) {
		pg_assert_true(strpos($json, '"' . $a . '"') !== false, "the block carries $a");
	}
	pg_assert_true(pg_place_list_tree_holds_block($json, function () { return ''; }), 'places.php finds the block on the page');
	pg_assert_true(strpos($json, '"templateWidget":"practice_places"') !== false, 'the page places the places list');
	pg_assert_contains('"id":"getting-here"', $json, 'the map section is the anchor "How to get here" links');
	pg_assert_contains('"href":"#getting-here"', $json, 'the contact box links the map');
	pg_assert_contains('"_fx":{"effect":"fade","trigger":"view"}', $json, 'the block fades in');

	$w = $tpl['widgets']['practice_places'];
	pg_assert_same('form_list_view', $w['config']['regionType']);
	pg_assert_same('contact', $w['page']);
	pg_assert_same('{{tab:place_entry}}', $w['config']['custom_form_page_id']);
	pg_assert_true(pg_sw_form_widget_public($w['config']), 'the list is public');

	$entry = $pages['place_entry'];
	pg_assert_same('private', $entry['folder'], 'the form is the staff\'s');
	pg_assert_same(1, $entry['form']['collection']);
	$form = json_encode($tpl['widgets']['place_form']['tree']);
	foreach (array('name', 'address', 'hours', 'phone', 'latitude', 'longitude', 'getting_here') as $name) {
		pg_assert_true(strpos($form, '{"name":"name","value":"' . $name . '"}') !== false, "the form has $name");
	}
	pg_assert_same(2, substr_count($form, '"kind":"number"'), 'the coordinates are number fields');
	$sample = $entry['form']['sample_records'][0];
	pg_assert_true(is_numeric($sample['latitude']) && is_numeric($sample['longitude']), 'the sample place has coordinates');

	pg_assert_contains('{{page:contact}}#getting-here', json_encode($tpl['shared']['footer']['tree']), 'the footer links the map');
	pg_assert_contains('{{page:place_entry}}', json_encode($tpl['shared']['staff_bar']['tree']), 'the staff bar links the form');
	pg_assert_contains('{{page:place_entry}}', json_encode($pages['staff']['tree']), 'the staff area links the form');

	$styles = json_decode($tpl['assets']['css'], true);
	pg_assert_contains('.pg-map-list', $styles[0]['content'], 'the cards\' grid rule');
	pg_assert_contains('.pg-map-picture', $styles[0]['content'], 'the picture rule');
}

// Every node of a tree, depth first.
function _test_tpl_clinic_nodes($node, &$out)
{
	if (!is_array($node)) return;
	if (isset($node['props'])) $out[] = $node;
	if (!empty($node['children'])) foreach ($node['children'] as $child) _test_tpl_clinic_nodes($child, $out);
}

// The home and the practice's own pages (1.5.0) place the Clinic blocks and
// general ones, move, ship the rules of what they place, have one h1 and no
// fixed colour class.
function test_design_template_clinic_pages_on_clinic_blocks()
{
	$tpl = _tpl_threads_tpl('pinegrap-clinic');
	pg_assert_true(version_compare($tpl['version'], '1.5.0', '>='), 'version raised for the pages');
	$styles = json_decode($tpl['assets']['css'], true);
	$css = $styles[0]['content'];
	$pages = array();
	foreach ($tpl['pages'] as $p) $pages[$p['key']] = $p;

	foreach (array('home', 'services', 'doctors', 'checkups', 'patient_guide', 'appointment') as $key) {
		$nodes = array();
		_test_tpl_clinic_nodes($pages[$key]['tree'], $nodes);
		$classes = '';
		$h1 = 0;
		$moves = 0;
		foreach ($nodes as $n) {
			$classes .= ' ' . (isset($n['props']['cssClass']) && is_string($n['props']['cssClass']) ? $n['props']['cssClass'] : '');
			if ((isset($n['props']['tag']) ? $n['props']['tag'] : '') === 'h1') $h1++;
			if (!isset($n['props']['_fx'])) continue;
			$moves++;
			$kept = pg_fx_normalize($n['props']['_fx']);
			foreach ($n['props']['_fx'] as $field => $value) {
				pg_assert_true(is_array($kept) && isset($kept[$field]) && $kept[$field] === $value, "$key: $field is kept as written");
			}
		}
		preg_match_all('/(?<![\w-])pg-clinic-[a-z-]+/', $classes, $m);
		foreach (array_unique($m[0]) as $class) pg_assert_contains('.' . $class, $css, "$key: the rule of $class ships");
		pg_assert_same(1, $h1, "$key: one h1");
		pg_assert_true($moves >= 2, "$key: the page moves");
		pg_assert_false((bool)preg_match('/(?<![\w-])(text-white|text-dark|bg-dark|bg-white|bg-light|btn-light|btn-dark|alert-light|alert-info)(?![\w-])/', $classes), "$key: no fixed colour class");
	}

	// The Doctors' Week on the home and the doctors page: a column per day
	// and the doctor's, a row per doctor whose name opens their profile, a
	// cell per day, in a named region.
	foreach (array('home' => '{{page:doctors}}#doctor-', 'doctors' => '"href":"#doctor-') as $key => $href) {
		$json = json_encode($pages[$key]['tree'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		pg_assert_contains('pg-clinic-rota', $json, "$key: the Doctors' Week");
		pg_assert_same(7, substr_count($json, '{"name":"scope","value":"col"}'), "$key: seven column heads");
		pg_assert_same(4, substr_count($json, '{"name":"scope","value":"row"}'), "$key: a row per doctor");
		pg_assert_same(24, substr_count($json, '{"tag":"td","cssClass":"","_label":"' . lang('Day') . '"'), "$key: a cell per day");
		pg_assert_same(4, substr_count($json, $href), "$key: each name opens its profile");
		pg_assert_contains('{"name":"role","value":"region"}', $json, "$key: the table is a named region");
	}
	pg_assert_contains('"id":"doctors-week"', json_encode($pages['doctors']['tree']), 'the week is a search section');

	// The Care Guide on the home and in the patient guide: three levels,
	// the emergency number and the practice's phone.
	foreach (array('home', 'patient_guide') as $key) {
		$json = json_encode($pages[$key]['tree'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		pg_assert_same(3, preg_match_all('/"cssClass":"pg-clinic-care[ "]/', $json), "$key: three levels");
		pg_assert_contains('"href":"tel:112"', $json, "$key: the emergency number");
		pg_assert_contains('"href":"tel:+905550000000"', $json, "$key: the practice's phone");
	}
	pg_assert_contains('"effect":"sticky"', json_encode($pages['patient_guide']['tree']), 'the guide\'s contents stay in view');

	// The fees on the structure of Services: Price List, the check-up's
	// preparation and the home's booking on Steps: Numbered.
	pg_assert_same(6, substr_count(json_encode($pages['services']['tree']), 'list-group-item d-flex'), 'services: a fee per service');
	pg_assert_same(3, substr_count(json_encode($pages['checkups']['tree']), '"_label":"' . lang('Step Card') . '"'), 'check-ups: three steps');
	pg_assert_same(3, substr_count(json_encode($pages['home']['tree']), '"_label":"' . lang('Step Card') . '"'), 'home: three steps');
	pg_assert_false(strpos(json_encode($pages['home']['tree']), '"_label":"' . lang('Numbers') . '"'), 'home: the figures band left');

	// The theme check's contrast: a day off reads in the secondary text
	// colour (the tertiary one fell under 4.5:1 in every palette), the
	// breadcrumb's link in the emphasis colour on the tinted page header.
	pg_assert_contains('.pg-clinic-off { font-size: .8125em; color: var(--bs-secondary-color); }', $css, 'a day off is readable');
	pg_assert_false(strpos($css, 'tertiary-color'), 'no text in the tertiary colour');
	pg_assert_contains('link-body-emphasis text-decoration-none', json_encode($pages['doctors']['tree']), 'the breadcrumb link is readable');
}
