<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the visitor journey's scores (includes/fn/lead_score.php): the
 * settings made safe, the pricing and contact pages, the behaviour events of
 * a journey, the fit score with free mail domains, and the interests from
 * the folders of the pages seen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/lead_score.php');

// 2026-11-20 12:00:00 UTC.
define('LEAD_SCORE_TEST_NOW', 1795176000);

function test_lead_score_settings_defaults_and_bounds()
{
	$defaults = pg_lead_score_settings('');
	pg_assert_same(60, $defaults['threshold'], 'hot from 60 by default');
	pg_assert_same(30, $defaults['half_life'], 'half-life 30 days');
	pg_assert_same(13, $defaults['keep_months'], 'kept 13 months');
	pg_assert_same(25, $defaults['weights']['form'], 'code weights');
	pg_assert_same(array(), $defaults['pricing_pages'], 'no pages chosen');

	$set = pg_lead_score_settings(json_encode(array(
		'threshold' => 500,
		'half_life' => 0,
		'keep_months' => '6',
		'weights' => array('form' => 40, 'unknown' => 9, 'download' => -5),
		'pricing_pages' => array(3, '3', 0, -1, 'x', 7),
	)));
	pg_assert_same(100, $set['threshold'], 'threshold held at 100');
	pg_assert_same(1, $set['half_life'], 'half-life at least a day');
	pg_assert_same(6, $set['keep_months'], 'keep period read');
	pg_assert_same(40, $set['weights']['form'], 'site weight');
	pg_assert_same(0, $set['weights']['download'], 'never below 0');
	pg_assert_true(!isset($set['weights']['unknown']), 'unknown kind dropped');
	pg_assert_same(array(3, 7), $set['pricing_pages'], 'page ids cleaned');
	pg_assert_same(60, pg_lead_score_settings('{broken')['threshold'], 'broken text gives defaults');
}

function test_lead_score_page_kind_guess_and_choice()
{
	pg_assert_same('pricing_page', pg_lead_score_page_kind('Fiyatlar', array(), array()), 'pricing guessed');
	pg_assert_same('contact_page', pg_lead_score_page_kind('iletisim', array(), array()), 'contact guessed');
	pg_assert_same('', pg_lead_score_page_kind('about', array(), array()), 'other page');
	pg_assert_same('', pg_lead_score_page_kind('pricing', array('our-plans'), array()), 'a choice replaces the guess');
	pg_assert_same('pricing_page', pg_lead_score_page_kind('our-plans', array('our-plans'), array()), 'chosen page');
	pg_assert_same('contact_page', pg_lead_score_page_kind('contact', array('our-plans'), array()), 'the other kind still guessed');
}

function test_lead_score_events_of_a_journey()
{
	$day = 86400;
	$now = LEAD_SCORE_TEST_NOW;
	$rows = array(
		array('kind' => 'visit', 'at' => $now - 2 * $day, 'pages' => array(array('home', 30), array('pricing', 40), array('pricing', 5))),
		array('kind' => 'form', 'at' => $now - 2 * $day),
		array('kind' => 'visit', 'at' => $now - 20 * $day, 'pages' => array(array('contact', 10))),
		array('kind' => 'visit', 'at' => $now - 25 * $day, 'pages' => array()),
		array('kind' => 'order', 'at' => $now - $day),
		array('kind' => 'campaign_click', 'at' => $now - 3 * $day),
	);

	$events = pg_lead_score_events($rows);
	$kinds = array_column($events, 'kind');
	sort($kinds);

	pg_assert_same(array('campaign_click', 'contact_page', 'form', 'pricing_page', 'return_7d'), $kinds, 'pricing once a visit, one quick return, no order');

	foreach ($events as $event) {
		if ($event['kind'] === 'return_7d') {
			pg_assert_same($now - 20 * $day, $event['at'], 'the visit 5 days after the one before is the return');
		}
	}
}

function test_lead_score_fit_score()
{
	$full = pg_lead_fit_score(array('email' => 'Ayse@Firma.com.tr', 'company' => 'Firma', 'title' => 'Buyer', 'groups' => 2));
	pg_assert_same(100, $full['score'], 'all four');
	pg_assert_same(array('company_domain', 'company', 'title'), array_column($full['reasons'], 'kind'), 'top three reasons');

	pg_assert_same(0, pg_lead_fit_score(array('email' => 'ayse@gmail.com'))['score'], 'free mail is no company');
	pg_assert_same(0, pg_lead_fit_score(array('email' => 'not-an-address'))['score'], 'no domain');
	pg_assert_same(40, pg_lead_fit_score(array('email' => 'a@kodpen.com', 'company' => '  '))['score'], 'blank company');
	pg_assert_same(15, pg_lead_fit_score(array('email' => 'a@HOTMAIL.com', 'groups' => 1))['score'], 'a group');
	pg_assert_true(pg_lead_free_mail_domain('Yandex.com.tr'), 'free list ignores case');
}

function test_lead_score_interest_topics()
{
	$day = 86400;
	$now = LEAD_SCORE_TEST_NOW;
	$folders = array(
		'tractor-a' => array(4, 'Tractors'),
		'tractor-b' => array(4, 'Tractors'),
		'seed' => array(9, 'Seeds'),
	);
	$rows = array(
		array('kind' => 'visit', 'at' => $now, 'pages' => array(array('tractor-a', 100), array('home', 900), array('seed', 2))),
		array('kind' => 'visit', 'at' => $now - 30 * $day, 'pages' => array(array('tractor-b', 40), array('seed', 60))),
		array('kind' => 'form', 'at' => $now),
	);

	$topics = pg_lead_interest_topics($rows, $folders, $now, 30);

	pg_assert_same(array('Tractors', 'Seeds'), array_column($topics, 'name'), 'heaviest first, the root page counts nothing');
	pg_assert_same(120.0, $topics[0]['weight'], '100 now and 40 faded by one half-life');
	pg_assert_same(40.0, $topics[1]['weight'], 'at least 10 seconds a page, 60 halved');

	$many = array();
	for ($i = 1; $i <= 7; $i++) {
		$many['p' . $i] = array($i, 'T' . $i);
	}
	$pages = array();
	foreach (array_keys($many) as $page) {
		$pages[] = array($page, 20);
	}
	pg_assert_same(5, count(pg_lead_interest_topics(array(array('kind' => 'visit', 'at' => $now, 'pages' => $pages)), $many, $now)), 'top five');
}

function test_lead_score_interest_topics_product_category()
{
	$day = 86400;
	$now = LEAD_SCORE_TEST_NOW;
	$folders = array('product-detail' => array(3, 'Shop'), 'tractor-a' => array(4, 'Tractors'));
	$categories = array(
		'product:12' => array(array(20, 'Seeds'), array(21, 'Organic')),
		'product_group:20' => array(array(20, 'Seeds')),
	);
	$rows = array(
		array('kind' => 'visit', 'at' => $now, 'pages' => array(
			array('product-detail', 100, 'product', 12),
			array('catalog', 30, 'product_group', 20),
			array('product-detail', 50, 'product', 99),
			array('tractor-a', 20),
		)),
	);

	$topics = pg_lead_interest_topics($rows, $folders, $now, 30, $categories);
	$by_name = array_column($topics, null, 'name');

	pg_assert_same(80.0, $by_name['Seeds']['weight'], 'half of the product and the whole group page');
	pg_assert_same('category', $by_name['Seeds']['kind'], 'a product group is a category');
	pg_assert_same(50.0, $by_name['Organic']['weight'], 'a product in two groups shares its seconds');
	pg_assert_same(50.0, $by_name['Shop']['weight'], 'a product no longer in the catalogue falls back to the page folder');
	pg_assert_same('folder', $by_name['Tractors']['kind'], 'a plain page keeps its folder');
	pg_assert_same(false, isset($by_name['Shop']) && ($by_name['Shop']['weight'] > 50.0), 'the product page with a category is not counted to its folder too');

	pg_assert_same(array('product' => array(12, 99), 'product_group' => array(20)), pg_lead_interest_items($rows + array(1 => array('kind' => 'form', 'at' => $now))), 'the items of the visits');
	pg_assert_same(array(), pg_lead_interest_items(array(array('kind' => 'visit', 'at' => $now - $day, 'pages' => array(array('home', 5), array('x', 5, 'order', 3))))), 'an unknown item type is not looked up');
}

function test_lead_score_list_cell()
{
	pg_assert_same('', pg_lead_score_list_cell(null, 60), 'not scored: empty');
	pg_assert_same('42', pg_lead_score_list_cell('42', 60), 'the figure alone below the threshold');
	pg_assert_true(strpos(pg_lead_score_list_cell(60, 60), 'pg-pill') !== false, 'hot from the threshold on');
	pg_assert_same('0', pg_lead_score_list_cell(0, 60), 'a scored contact with no interest shows 0');
}

function test_lead_score_settings_input()
{
	$post = array(
		'lead_score_threshold' => '70',
		'lead_score_pricing_pages' => array('4', '4', 'x', '9'),
		'lead_score_half_life' => '14',
		'lead_score_keep_months' => '6',
	);
	foreach (pg_lead_score_weights() as $kind => $points) {
		$post['lead_score_weight_' . $kind] = (string) $points;
	}
	$post['lead_score_weight_form'] = '40';

	$input = pg_lead_score_settings_input($post);
	pg_assert_same(array(), $input['errors'], 'all in bounds');
	pg_assert_same(70, $input['settings']['threshold']);
	pg_assert_same(40, $input['settings']['weights']['form']);
	pg_assert_same(array(4, 9), $input['settings']['pricing_pages'], 'page ids once, nothing else');
	pg_assert_same(array(), $input['settings']['contact_pages'], 'no page chosen');
	pg_assert_same(14, $input['settings']['half_life']);
	pg_assert_same(6, $input['settings']['keep_months']);

	$bad = pg_lead_score_settings_input(array('lead_score_threshold' => '0', 'lead_score_weight_form' => '101', 'lead_score_half_life' => 'abc', 'lead_score_keep_months' => '37') + $post);
	pg_assert_same(array('lead_score_weight_form', 'lead_score_threshold', 'lead_score_half_life', 'lead_score_keep_months'), array_keys($bad['errors']), 'each field out of bounds is named');
}

function test_lead_score_settings_text()
{
	pg_assert_same('', pg_lead_score_settings_text(pg_lead_score_settings(array())), 'the defaults store nothing');
	$text = pg_lead_score_settings_text(array('threshold' => 80));
	pg_assert_same(80, pg_lead_score_settings($text)['threshold'], 'read back as written');
}

function test_lead_score_interest_points_by_kind()
{
	$score = pg_lead_interest_score(array(array('kind' => 'form', 'at' => LEAD_SCORE_TEST_NOW), array('kind' => 'download', 'at' => LEAD_SCORE_TEST_NOW)), LEAD_SCORE_TEST_NOW);
	pg_assert_same(array('form' => 25.0, 'download' => 15.0), $score['points'], 'each kind with its points, most first');
}

// The contact screen's Interest card stands in the side column: its two
// figures share the card's width, never a quarter each ("96 / …").
function test_lead_score_card_figures_fill_the_side_card()
{
	$html = pg_lead_score_figures_html(96, 40);

	pg_assert_contains('class="pg-figures pg-figures-sm mb-5" style="--pg-figures: 2;"', $html, 'two figures a row');
	pg_assert_contains('96 <small>/ 100</small>', $html, 'the interest');
	pg_assert_contains('40 <small>/ 100</small>', $html, 'the fit');

	$css = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	pg_assert_contains("  grid-template-columns: repeat(var(--pg-figures, 4), minmax(0, 1fr));\n  gap: 10px;", $css, 'the compact grid reads the count');
}

// The kinds a function's source names as reasons or events.
function lead_score_test_kinds_in_source($function)
{
	$source = pg_test_function_source($function);
	$kinds = array();

	if (preg_match_all("/'kind' => '([^']*)'/", $source, $found)) {
		$kinds = $found[1];
	}

	if (preg_match('/in_array\(\$kind, array\(([^)]*)\)/', $source, $list) && preg_match_all("/'([^']+)'/", $list[1], $found)) {
		$kinds = array_merge($kinds, $found[1]);
	}

	return $kinds;
}

// The score is one figure for everybody who may read the contact, and its
// reasons are kinds of act from the list of pg_lead_score_reason_text(),
// never a record: no service, day, count, form name, link or id.
function test_lead_score_reasons_name_only_the_kind()
{
	$now = LEAD_SCORE_TEST_NOW;
	$more = array('id' => 731, 'name' => 'Knee massage', 'service' => 'Knee massage', 'url' => 'view_booking.php?id=731', 'count' => 4);
	$events = pg_lead_score_events(array(
		array('kind' => 'visit', 'at' => $now - 86400, 'pages' => array(array('pricing', 40, 'product', 731), array('contact', 5))) + $more,
		array('kind' => 'visit', 'at' => $now - 2 * 86400, 'pages' => array()) + $more,
		array('kind' => 'form', 'at' => $now) + $more,
		array('kind' => 'booking', 'at' => $now) + $more,
		array('kind' => 'campaign_click', 'at' => $now) + $more,
		array('kind' => 'download', 'at' => $now) + $more,
	));

	$weighted = array_keys(pg_lead_score_weights());
	$given = array_values(array_unique(array_column($events, 'kind')));
	sort($weighted);
	sort($given);
	pg_assert_same($weighted, $given, 'the journey gives every kind that has points');

	// Each kind alone and all together, as only the top three are given.
	$lists = array(pg_lead_interest_score($events, $now)['reasons']);

	foreach ($events as $event) {
		pg_assert_same(array('kind', 'at'), array_keys($event), 'an act carries its kind and its time');
		$lists[] = pg_lead_interest_score(array($event + $more), $now)['reasons'];
	}

	$facts = array('email' => 'ayse@firma.com.tr', 'company' => 'Firma', 'title' => 'Buyer', 'groups' => 2);
	$lists[] = pg_lead_fit_score($facts)['reasons'];

	foreach ($facts as $key => $value) {
		$lists[] = pg_lead_fit_score(array($key => $value))['reasons'];
	}

	foreach ($lists as $reasons) {
		pg_assert_true(count($reasons) > 0, 'a reason is given');

		foreach ($reasons as $reason) {
			pg_assert_same(array('kind', 'points'), array_keys($reason), 'a reason carries its kind and its points');
			pg_assert_true(pg_lead_score_reason_text($reason['kind']) !== '', $reason['kind'] . ' has its line in the list');
			pg_assert_true(is_int($reason['points']) || is_float($reason['points']), 'points are a number');
		}
	}

	// A kind given only for facts this test does not know is found in the source.
	$named = array_merge($weighted, lead_score_test_kinds_in_source('pg_lead_score_events'), lead_score_test_kinds_in_source('pg_lead_fit_score'));
	pg_assert_true(in_array('booking', $named, true) && in_array('return_7d', $named, true) && in_array('group', $named, true), 'the source is read');

	foreach ($named as $kind) {
		pg_assert_true(pg_lead_score_reason_text($kind) !== '', $kind . ' has its line in the list');
	}
}

// Every place that shows or sends a reason gives its kind alone, also from a
// row that holds more.
function test_lead_score_reasons_are_shown_and_sent_as_kinds()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_list.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/lead_tell.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/leads.php');

	$more = array('id' => 731, 'name' => 'Knee massage', 'url' => 'view_booking.php?id=731', 'count' => 4);
	$stored = array(
		'interest' => array(array('kind' => 'Knee massage', 'points' => 50) + $more, array('kind' => 'booking', 'points' => 30) + $more, array('kind' => array('form'), 'points' => 9), 'form'),
		'fit' => array(array('kind' => 'Firma', 'points' => 60), array('kind' => 'company', 'points' => 25) + $more),
	);
	$row = array(
		'id' => 7, 'first_name' => '', 'last_name' => '', 'company' => '', 'email_address' => '', 'interest' => 80, 'fit' => 25,
		'hot_at' => 0, 'last_visit_at' => 0, 'scored_at' => 0, 'reasons' => json_encode($stored), 'topics' => '[]',
	);

	pg_assert_same(array(
		array('score' => 'interest', 'kind' => 'booking', 'points' => 30.0),
		array('score' => 'fit', 'kind' => 'company', 'points' => 25.0),
	), api_lead_score_present(7, $row, 60)['reasons'], 'the score answer gives kinds and points');
	pg_assert_same(array('booking'), api_lead_hot_present($row, 60, null)['reasons'], 'the hot contacts answer gives kinds');
	pg_assert_same(array('booking'), pg_lead_event_payload(array('contact_id' => 7, 'reasons' => $stored['interest']), 60)['reasons'], 'the event gives kinds');
	pg_assert_same(lang('Made a booking'), pg_contact_list_hot_reason($row['reasons']), 'Hot Contacts says the kind');
}
