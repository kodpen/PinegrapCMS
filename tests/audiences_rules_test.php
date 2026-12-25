<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rule model of contact groups filled by rules (2026.11.0,
 * 11.0.155; includes/fn/audiences.php): the catalogue, the one shape a rule
 * set is cleaned to, the SQL builder and the upgrade step.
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

// The source of one top-level function, up to the next one.
function audiences_rules_test_body($source, $name)
{
	$start = strpos($source, "\nfunction " . $name . '(');

	if ($start === false) {
		return '';
	}

	$next = strpos($source, "\nfunction ", $start + 1);

	return ($next === false) ? substr($source, $start) : substr($source, $start, $next - $start);
}

// One valid condition for every key of the catalogue.
function audiences_rules_test_samples()
{
	return array(
		'country' => array('key' => 'country', 'op' => 'eq', 'value' => 'Germany'),
		'city' => array('key' => 'city', 'op' => 'neq', 'value' => 'Ankara'),
		'lead_source' => array('key' => 'lead_source', 'op' => 'contains', 'value' => 'fair'),
		'field' => array('key' => 'field', 'op' => 'eq', 'field' => 'company', 'value' => 'Kodpen'),
		'email_opt_in' => array('key' => 'email_opt_in', 'op' => 'yes'),
		'consent' => array('key' => 'consent', 'op' => 'granted', 'value' => 'sms:marketing'),
		'membership' => array('key' => 'membership', 'op' => 'expiring', 'value' => 30),
		'customer' => array('key' => 'customer', 'op' => 'no'),
		'order_count' => array('key' => 'order_count', 'op' => 'gte', 'value' => 2),
		'order_total' => array('key' => 'order_total', 'op' => 'gte', 'value' => 100000),
		'last_order' => array('key' => 'last_order', 'op' => 'within', 'value' => 90),
		'bought_product' => array('key' => 'bought_product', 'op' => 'yes', 'value' => 12),
		'bought_product_group' => array('key' => 'bought_product_group', 'op' => 'no', 'value' => 3),
		'left_cart' => array('key' => 'left_cart', 'op' => 'within', 'value' => 7),
		'rhythm_stage' => array('key' => 'rhythm_stage', 'op' => 'eq', 'value' => 'due'),
		'returned' => array('key' => 'returned', 'op' => 'within', 'value' => 60),
		'subscription' => array('key' => 'subscription', 'op' => 'eq', 'value' => 'past_due'),
		'submitted_form' => array('key' => 'submitted_form', 'op' => 'yes', 'value' => 44),
		'form_field' => array('key' => 'form_field', 'op' => 'eq', 'field' => 9, 'value' => 'Yes'),
		'visited' => array('key' => 'visited', 'op' => 'not_within', 'value' => 30),
		'landing_page' => array('key' => 'landing_page', 'op' => 'eq', 'value' => 'spring-sale', 'days' => 30),
		'utm_source' => array('key' => 'utm_source', 'op' => 'eq', 'value' => 'newsletter', 'days' => 14),
		'utm_campaign' => array('key' => 'utm_campaign', 'op' => 'eq', 'value' => 'black-friday', 'days' => 14),
		'interest_score' => array('key' => 'interest_score', 'op' => 'gte', 'value' => 60),
		'interest_folder' => array('key' => 'interest_folder', 'op' => 'yes', 'value' => 7),
		'interest_product_group' => array('key' => 'interest_product_group', 'op' => 'no', 'value' => 4),
		'feedback_band' => array('key' => 'feedback_band', 'op' => 'eq', 'value' => 'low'),
		'feedback_answered' => array('key' => 'feedback_answered', 'op' => 'within', 'value' => 30),
		'booking_visited' => array('key' => 'booking_visited', 'op' => 'not_within', 'value' => 180, 'service' => 2),
		'booking_service' => array('key' => 'booking_service', 'op' => 'yes', 'value' => 2),
		'booking_ahead' => array('key' => 'booking_ahead', 'op' => 'no'),
		'booking_missed' => array('key' => 'booking_missed', 'op' => 'within', 'value' => 60),
		'group' => array('key' => 'group', 'op' => 'not_in', 'value' => 5),
	);
}

// The query with its placeholders filled as db_q() would (addslashes in
// place of the connection's escape), or null when they do not fit.
function audiences_rules_test_bound(array $query)
{
	return pg_db_bind($query['sql'], $query['params'], 'addslashes');
}

function test_audiences_catalogue_has_a_sample_for_every_key()
{
	$samples = audiences_rules_test_samples();

	foreach (pg_audience_conditions() as $key => $entry) {
		pg_assert_true(isset($samples[$key]), 'sample for ' . $key);
		pg_assert_true(is_string($entry['label']) && ($entry['label'] !== ''), 'label of ' . $key);
		pg_assert_true(is_string($entry['table']) && ($entry['table'] !== ''), 'table of ' . $key);

		foreach ($entry['ops'] as $op) {
			pg_assert_true(array_key_exists($op, pg_audience_operators()), $key . ' operator ' . $op);
		}
	}

	pg_assert_same(count(pg_audience_conditions()), count($samples), 'no sample for a removed key');
}

function test_audiences_every_condition_compiles()
{
	foreach (audiences_rules_test_samples() as $key => $condition) {
		$query = pg_audience_sql(array('match' => 'all', 'conditions' => array($condition)), 1800000000);

		pg_assert_true(strpos($query['sql'], 'SELECT contacts.id FROM contacts WHERE (') === 0, $key . ' selects contact ids');
		pg_assert_true(strpos($query['sql'], '1 = 0') === false, $key . ' selects somebody');
		pg_assert_same(substr_count($query['sql'], '?'), count($query['params']), $key . ' placeholders fit');
		pg_assert_true(audiences_rules_test_bound($query) !== null, $key . ' binds');
	}
}

function test_audiences_every_operator_compiles()
{
	$samples = audiences_rules_test_samples();

	foreach (pg_audience_conditions() as $key => $entry) {
		foreach ($entry['ops'] as $op) {
			$condition = $samples[$key];
			$condition['op'] = $op;
			$query = pg_audience_sql(array('conditions' => array($condition)), 1800000000);

			pg_assert_true(strpos($query['sql'], '1 = 0') === false, $key . ' ' . $op . ' kept');
			pg_assert_same(substr_count($query['sql'], '?'), count($query['params']), $key . ' ' . $op . ' placeholders fit');
		}
	}
}

function test_audiences_no_condition_selects_nobody()
{
	$nobody = array('sql' => 'SELECT contacts.id FROM contacts WHERE 1 = 0', 'params' => array());

	pg_assert_same($nobody, pg_audience_sql(array()));
	pg_assert_same($nobody, pg_audience_sql(null));
	pg_assert_same($nobody, pg_audience_sql('not json'));
	pg_assert_same($nobody, pg_audience_sql(array('match' => 'any', 'conditions' => array())));
	pg_assert_same($nobody, pg_audience_sql(array('conditions' => array(array('key' => 'nope', 'op' => 'eq', 'value' => 1)))), 'only unknown keys');
	pg_assert_same($nobody, pg_audience_sql(array('conditions' => array(array('match' => 'any', 'conditions' => array())))), 'only an empty nested set');
}

function test_audiences_all_and_any_nesting()
{
	$rules = array(
		'match' => 'all',
		'conditions' => array(
			array('key' => 'country', 'op' => 'eq', 'value' => 'Germany'),
			array('match' => 'any', 'conditions' => array(
				array('key' => 'customer', 'op' => 'no'),
				array('key' => 'membership', 'op' => 'member'),
			)),
		),
	);

	$query = pg_audience_sql($rules, 1800000000);

	pg_assert_same(
		"SELECT contacts.id FROM contacts WHERE ((COALESCE(contacts.business_country, '') = ? OR COALESCE(contacts.home_country, '') = ?)"
		. " AND (((contacts.id NOT IN (SELECT orders.contact_id FROM orders WHERE orders.status IN ('complete', 'exported') AND orders.contact_id <> 0))"
		. " AND COALESCE(" . pg_email_address_exact_sql('contacts.email_address') . ", '') NOT IN (SELECT " . pg_email_address_exact_sql('same.email_address') . " FROM contacts AS same WHERE same.email_address <> '' AND same.id IN"
		. " (SELECT orders.contact_id FROM orders WHERE orders.status IN ('complete', 'exported') AND orders.contact_id <> 0)))"
		. " OR (COALESCE(contacts.member_id, '') <> '')))",
		$query['sql']
	);
	pg_assert_same(array('Germany', 'Germany'), $query['params']);

	$rules['match'] = 'any';
	$query = pg_audience_sql($rules, 1800000000);
	pg_assert_true(strpos($query['sql'], "= ?) OR (((contacts.id NOT IN") !== false, 'the top level joined by OR');
}

function test_audiences_placeholders_never_carry_raw_text()
{
	$evil = "x' OR 1=1 -- ?";
	$keys = array('country', 'city', 'lead_source', 'field', 'form_field', 'landing_page', 'utm_source', 'utm_campaign');
	$samples = audiences_rules_test_samples();

	foreach ($keys as $key) {
		$condition = $samples[$key];
		$condition['value'] = $evil;
		$query = pg_audience_sql(array('conditions' => array($condition)), 1800000000);

		pg_assert_true(strpos($query['sql'], 'OR 1=1') === false, $key . ': the value is not in the SQL');
		pg_assert_true(in_array($evil, $query['params'], true) || in_array('%' . $evil . '%', $query['params'], true), $key . ': the value is a parameter');
		pg_assert_contains("\\'", (string) audiences_rules_test_bound($query), $key . ': quoted when bound');
	}

	$query = pg_audience_sql(array('conditions' => array(array('key' => 'field', 'op' => 'eq', 'field' => 'company; DROP TABLE contacts', 'value' => 'a'))));
	pg_assert_same('SELECT contacts.id FROM contacts WHERE 1 = 0', $query['sql'], 'a field outside the list is dropped');
}

function test_audiences_contains_keeps_wildcards_plain()
{
	$query = pg_audience_sql(array('conditions' => array(array('key' => 'lead_source', 'op' => 'contains', 'value' => '50%_off'))));

	pg_assert_same(array('%50\\%\\_off%'), $query['params']);
}

function test_audiences_order_count_and_total()
{
	$at_most = pg_audience_sql(array('conditions' => array(array('key' => 'order_count', 'op' => 'lte', 'value' => 1))));
	pg_assert_contains('contacts.id NOT IN (SELECT orders.contact_id FROM orders', $at_most['sql'], 'at most n counts a contact with no order');
	pg_assert_contains('HAVING COUNT(*) > ?', $at_most['sql']);
	pg_assert_same(array(1), $at_most['params']);

	$none = pg_audience_sql(array('conditions' => array(array('key' => 'order_count', 'op' => 'eq', 'value' => 0))));
	pg_assert_contains('NOT IN', $none['sql'], 'exactly none');
	pg_assert_same(array(0), $none['params']);

	$exact = pg_audience_sql(array('conditions' => array(array('key' => 'order_count', 'op' => 'eq', 'value' => 3))));
	pg_assert_contains('contacts.id IN (', $exact['sql']);
	pg_assert_contains('HAVING COUNT(*) = ?', $exact['sql']);

	$spent = pg_audience_sql(array('conditions' => array(array('key' => 'order_total', 'op' => 'gte', 'value' => '25000'))));
	pg_assert_contains('HAVING SUM(orders.total) >= ?', $spent['sql']);
	pg_assert_same(array(25000), $spent['params'], 'minor units as an integer');

	$anyone = pg_audience_sql(array('conditions' => array(array('key' => 'order_count', 'op' => 'gte', 'value' => 0))));
	pg_assert_same('SELECT contacts.id FROM contacts WHERE ((1 = 1))', $anyone['sql'], 'at least none is everybody');
}

function test_audiences_day_windows()
{
	$now = 1800000000;
	$query = pg_audience_sql(array('conditions' => array(array('key' => 'last_order', 'op' => 'within', 'value' => 90))), $now);
	pg_assert_same(array($now - 90 * 86400), $query['params']);
	pg_assert_contains('orders.order_date >= ?', $query['sql']);

	$query = pg_audience_sql(array('conditions' => array(array('key' => 'utm_source', 'op' => 'eq', 'value' => 'mail', 'days' => 7))), $now);
	pg_assert_same(array($now - 7 * 86400, 'mail'), $query['params']);
	pg_assert_contains('visitors.start_timestamp >= ?', $query['sql'], 'a visit is read within its window');
	pg_assert_contains('INNER JOIN orders ON orders.id = visitors.order_id', $query['sql'], 'through the order the visit made');

	$query = pg_audience_sql(array('conditions' => array(array('key' => 'membership', 'op' => 'expiring', 'value' => 10))), $now);
	pg_assert_same(array(date('Y-m-d', $now), date('Y-m-d', strtotime(date('Y-m-d', $now) . ' +10 days'))), $query['params']);
}

// expiration_date is a day in the site's zone (init.php sets PHP's zone to
// it), so the membership conditions compare it with the site's today, not
// UTC's, and count "ends within n days" in calendar days.
function test_audiences_membership_reads_the_site_day()
{
	$zone = date_default_timezone_get();

	// 2024-03-10 22:30 UTC is already the 11th in Auckland.
	date_default_timezone_set('Pacific/Auckland');
	$now = gmmktime(22, 30, 0, 3, 10, 2024);

	foreach (array('active', 'expired') as $op) {
		$query = pg_audience_sql(array('conditions' => array(array('key' => 'membership', 'op' => $op))), $now);
		pg_assert_same(array('2024-03-11'), $query['params'], $op . ' compares with the site day');
	}

	// 2024-10-20 00:30 in Berlin is still the 19th in UTC; thirty days on
	// crosses the 25-hour day of the autumn change.
	date_default_timezone_set('Europe/Berlin');
	$now = mktime(0, 30, 0, 10, 20, 2024);
	$query = pg_audience_sql(array('conditions' => array(array('key' => 'membership', 'op' => 'expiring', 'value' => 30))), $now);
	pg_assert_same(array('2024-10-20', '2024-11-19'), $query['params'], 'ends within thirty site days');

	date_default_timezone_set($zone);
}

function test_audiences_consent_reads_the_latest_answer()
{
	$query = pg_audience_sql(array('conditions' => array(array('key' => 'consent', 'op' => 'not_granted', 'value' => 'email:marketing'))));

	pg_assert_same(array('email', 'marketing'), $query['params']);
	pg_assert_contains('contacts.id NOT IN (SELECT consent_log.contact_id', $query['sql']);
	pg_assert_contains("later.status <> 'pending'", $query['sql'], 'a pending row is no answer');
}

function test_audiences_clean_shape_and_bounds()
{
	$clean = pg_audience_rules_clean(json_encode(array(
		'match' => 'whatever',
		'extra' => 'dropped',
		'conditions' => array(
			array('key' => 'order_count', 'op' => 'gte', 'value' => '3', 'junk' => 1),
			array('key' => 'order_count', 'op' => 'gte', 'value' => -1),
			array('key' => 'order_count', 'op' => 'gte', 'value' => 1.5),
			array('key' => 'last_order', 'op' => 'within', 'value' => 0),
			array('key' => 'last_order', 'op' => 'within', 'value' => 99999),
			array('key' => 'country', 'op' => 'contains', 'value' => 'x'),
			array('key' => 'country', 'op' => 'eq', 'value' => '   '),
			array('key' => 'consent', 'op' => 'granted', 'value' => 'cookie:a'),
			array('key' => 'subscription', 'op' => 'eq', 'value' => 'gone'),
			array('key' => 'landing_page', 'op' => 'eq', 'value' => 'home'),
			array('key' => 'membership', 'op' => 'active', 'value' => 'ignored'),
			'not a condition',
		),
	)));

	pg_assert_same(array(
		'match' => 'all',
		'conditions' => array(
			array('key' => 'order_count', 'op' => 'gte', 'value' => 3),
			array('key' => 'membership', 'op' => 'active'),
		),
	), $clean);

	$long = pg_audience_rules_clean(array('conditions' => array(array('key' => 'city', 'op' => 'eq', 'value' => str_repeat('ş', 150)))));
	pg_assert_same(PG_AUDIENCE_MAX_TEXT, mb_strlen($long['conditions'][0]['value'], 'UTF-8'), 'text cut to its bound');

	$many = array();
	for ($i = 0; $i < 30; $i++) {
		$many[] = array('key' => 'customer', 'op' => 'yes');
	}
	pg_assert_same(PG_AUDIENCE_MAX_CONDITIONS, count(pg_audience_rules_clean(array('conditions' => $many))['conditions']));

	$deep = pg_audience_rules_clean(array('conditions' => array(
		array('match' => 'any', 'conditions' => array(
			array('key' => 'customer', 'op' => 'yes'),
			array('match' => 'all', 'conditions' => array(array('key' => 'customer', 'op' => 'no'))),
		)),
	)));
	pg_assert_same(array(
		'match' => 'all',
		'conditions' => array(
			array('match' => 'any', 'conditions' => array(array('key' => 'customer', 'op' => 'yes'))),
		),
	), $deep, 'one nesting level only');

	pg_assert_same($clean, pg_audience_rules_clean($clean), 'cleaning a clean set changes nothing');
}

// Bytes that are not UTF-8 (a Latin-1 "é") are no text: '' without the
// PHP 8.1 deprecation of trim(null), which the runner turns into an error.
function test_audiences_text_that_is_not_utf8_is_empty()
{
	pg_assert_same('', pg_audience_text("Mus\xE9e"), 'Latin-1 byte');
	pg_assert_same(array(), pg_audience_rules_clean(array('conditions' => array(array('key' => 'city', 'op' => 'eq', 'value' => "Mus\xE9e"))))['conditions'], 'condition dropped');
	pg_assert_same(array(), pg_audience_picker_search('product', "\xE9"), 'picker search finds nothing');
	pg_assert_same('Müze a b', pg_audience_text(" Müze\ta\x00b "), 'UTF-8 text kept, control characters spaced');
}

function test_audiences_upgrade_step()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	$entry = audiences_rules_test_body($source, 'upgrade_to_2026_11_0');
	$step = audiences_rules_test_body($source, 'upgrade_2026_11_0_contact_group_rules');

	pg_assert_true(preg_match('/upgrade_2026_11_0_contact_group_rules\(\);\s+\/\/ 11\.0\.155\b/', $entry) === 1, 'called with its label');
	pg_assert_same(1, preg_match_all('/\/\/ 11\.0\.155\b/', $entry), 'the label is used once');
	pg_assert_contains("install_add_column('contact_groups', 'kind', \"ENUM('static','dynamic') NOT NULL DEFAULT 'static'\")", $step);
	pg_assert_contains("install_add_column('contact_groups', 'rules', \"TEXT NULL\")", $step);
	pg_assert_contains("install_add_column('contact_groups', 'computed_at', \"INT UNSIGNED NOT NULL DEFAULT 0\")", $step);
	pg_assert_contains("install_add_column('contact_groups', 'compute_cursor', \"INT UNSIGNED NOT NULL DEFAULT 0\")", $step);
	pg_assert_contains("'source' => \"ENUM('hand','form','product','rule') NOT NULL DEFAULT 'hand'\"", $step);
	pg_assert_contains("install_add_index('contacts_contact_groups_xref', 'idx_group_source', \"INDEX idx_group_source (contact_group_id, source)\")", $step);
	pg_assert_contains('install_note(', $step);
	pg_assert_false(strpos($step, 'db(') !== false, 'no raw statement');

	pg_assert_false(pg_audience_ready(), 'no database in the test run');
	pg_assert_same(null, pg_audience_count(array('conditions' => array(array('key' => 'customer', 'op' => 'yes')))), 'nothing counted before the upgrade');
}

function test_audiences_survey_conditions()
{
	$last = pg_audience_sql(array('conditions' => array(array('key' => 'feedback_band', 'op' => 'eq', 'value' => 'high'))), 1800000000);
	pg_assert_same(array(PG_FEEDBACK_BAND_HIGH), $last['params'], 'the band goes as its number');
	pg_assert_contains('MAX(later.answered_at)', $last['sql'], 'only the latest answer counts');
	pg_assert_contains('contacts.id IN (', $last['sql'], 'is selects the contacts with it');

	$not = pg_audience_sql(array('conditions' => array(array('key' => 'feedback_band', 'op' => 'neq', 'value' => 'low'))), 1800000000);
	pg_assert_contains('contacts.id NOT IN (', $not['sql'], 'is not takes the rest');

	pg_assert_same(null, pg_audience_condition_clean(array('key' => 'feedback_band', 'op' => 'eq', 'value' => 'worst')), 'an unknown band is dropped');
	pg_assert_same(null, pg_audience_condition_clean(array('key' => 'feedback_band', 'op' => 'eq', 'value' => 1)), 'a band number is dropped');

	$answered = pg_audience_sql(array('conditions' => array(array('key' => 'feedback_answered', 'op' => 'within', 'value' => 30))), 1800000000);
	pg_assert_same(array(1800000000 - 30 * 86400), $answered['params'], 'answered since 30 days ago');
	pg_assert_contains('feedback_responses.answered_at >= ?', $answered['sql'], 'by the answer time');
}

function test_audiences_interest_score_range()
{
	$range = pg_audience_sql(array('match' => 'all', 'conditions' => array(
		array('key' => 'interest_score', 'op' => 'gte', 'value' => 30),
		array('key' => 'interest_score', 'op' => 'lte', 'value' => 60),
	)), 1800000000);
	pg_assert_same(array(30, 60), $range['params'], 'both ends of the range');
	pg_assert_contains('contacts.id IN (SELECT contact_scores.contact_id FROM contact_scores WHERE contact_scores.interest >= ?)', $range['sql'], 'at least reads the score');
	pg_assert_contains('contacts.id NOT IN (SELECT contact_scores.contact_id FROM contact_scores WHERE contact_scores.interest > ?)', $range['sql'], 'at most also takes the unscored');

	pg_assert_same(100, pg_audience_condition_clean(array('key' => 'interest_score', 'op' => 'gte', 'value' => '100'))['value'], 'a score of 100 is kept');
	pg_assert_same(null, pg_audience_condition_clean(array('key' => 'interest_score', 'op' => 'gte', 'value' => 101)), 'a score over 100 is dropped');
	pg_assert_same(null, pg_audience_condition_clean(array('key' => 'interest_score', 'op' => 'eq', 'value' => 50)), 'only at least and at most');
	pg_assert_same(500, pg_audience_condition_clean(array('key' => 'order_count', 'op' => 'gte', 'value' => 500))['value'], 'other numbers keep their bound');
}

function test_audiences_interest_topic_matches_the_stored_topic()
{
	$folder = pg_audience_sql(array('conditions' => array(array('key' => 'interest_folder', 'op' => 'yes', 'value' => 12))), 1800000000);
	pg_assert_same(array('%{"id":12,"kind":"folder",%'), $folder['params'], 'the folder by id and kind');
	pg_assert_contains('contacts.id IN (SELECT contact_scores.contact_id FROM contact_scores WHERE contact_scores.topics LIKE ?)', $folder['sql'], 'yes reads the topics');

	$group = pg_audience_sql(array('conditions' => array(array('key' => 'interest_product_group', 'op' => 'no', 'value' => 3))), 1800000000);
	pg_assert_same(array('%{"id":3,"kind":"category",%'), $group['params'], 'a product group is a category topic');
	pg_assert_contains('contacts.id NOT IN (', $group['sql'], 'no takes the rest');

	// The pattern finds the topic as the scoring pass stores it, whatever
	// its name holds, and not another kind's or another id's.
	$stored = json_encode(pg_lead_interest_topics(
		array(array('kind' => 'visit', 'at' => 1800000000, 'pages' => array(array('tr/fiyat', 60)))),
		array('tr/fiyat' => array(12, 'Ürünler / "Yeni"')),
		1800000000
	));
	$like = function ($pattern, $text) {
		return preg_match('/^' . implode('.*', array_map(function ($part) {
			return preg_quote($part, '/');
		}, explode('%', $pattern))) . '$/s', $text) === 1;
	};
	pg_assert_contains('"id":12', $stored, 'the pass stored the folder');
	pg_assert_true($like(pg_audience_topic_pattern('folder', 12), $stored), 'the folder matches');
	pg_assert_false($like(pg_audience_topic_pattern('category', 12), $stored), 'a category of the same id does not');
	pg_assert_false($like(pg_audience_topic_pattern('folder', 1), $stored), 'folder 1 does not match folder 12');
}

// A group whose rule names itself, directly or through another group filled
// by rules, flips every pass: "not in this group" adds every contact, the
// next pass removes them all, and each add starts the "joined" triggers.
function test_audiences_group_loops()
{
	$in = function ($id, $op = 'in') {
		return array('match' => 'all', 'conditions' => array(array('key' => 'group', 'op' => $op, 'value' => $id)));
	};
	$bought = array('match' => 'all', 'conditions' => array(array('key' => 'customer', 'op' => 'yes')));

	pg_assert_true(pg_audience_group_loops(5, $in(5, 'not_in'), array()), 'a rule on the group itself');
	pg_assert_true(pg_audience_group_loops(5, $in(6), array(6 => json_encode($in(5)))), 'through another group filled by rules');
	pg_assert_true(pg_audience_group_loops(5, array('match' => 'any', 'conditions' => array(
		array('key' => 'customer', 'op' => 'no'),
		array('match' => 'all', 'conditions' => array(array('key' => 'group', 'op' => 'in', 'value' => 7))),
	)), array(7 => $in(8), 8 => $in(5))), 'nested and two steps away');
	pg_assert_true(!pg_audience_group_loops(5, $in(6), array(6 => $bought)), 'another group that reads orders is no loop');
	pg_assert_true(!pg_audience_group_loops(5, $in(6), array()), 'a hand group is no loop');
	pg_assert_true(!pg_audience_group_loops(5, $in(6), array(6 => $in(7), 7 => $in(6))), 'a loop that does not reach this group is not this group\'s');
	pg_assert_true(!pg_audience_group_loops(5, $bought, array(5 => $in(5))), 'the rule being saved replaces the stored one');
}

// A cancelled order is no purchase: "Has bought", the order count, the total
// spent, the last order and a bought product read only complete and
// exported orders, as customer value and customer rhythm do.
function test_audiences_order_conditions_leave_cancelled_orders_out()
{
	foreach (array(
		array('key' => 'customer', 'op' => 'yes'),
		array('key' => 'order_count', 'op' => 'gte', 'value' => 2),
		array('key' => 'order_count', 'op' => 'lte', 'value' => 1),
		array('key' => 'order_total', 'op' => 'gte', 'value' => 5000),
		array('key' => 'last_order', 'op' => 'within', 'value' => 30),
		array('key' => 'bought_product', 'op' => 'yes', 'value' => 3),
		array('key' => 'bought_product_group', 'op' => 'no', 'value' => 4),
	) as $condition) {
		$query = pg_audience_sql(array('match' => 'all', 'conditions' => array($condition)), 1800000000);

		pg_assert_contains("orders.status IN ('complete', 'exported')", $query['sql'], $condition['key'] . ' reads finished orders');
		pg_assert_true(strpos($query['sql'], "orders.status <> 'incomplete'") === false, $condition['key'] . ' does not take a cancelled order');
	}
}

// A group that is deleted leaves its id in other groups' rules. "Is not in"
// it would then select every contact and mail them all; it selects nobody,
// as an offer naming a deleted group applies to nobody.
function test_audiences_not_in_a_deleted_group_selects_nobody()
{
	$params = array();
	$sql = pg_audience_sql_condition(array('key' => 'group', 'op' => 'not_in', 'value' => 9), 1800000000, $params);

	pg_assert_contains('NOT IN (SELECT contacts_contact_groups_xref.contact_id', $sql, 'still the contacts outside the group');
	pg_assert_contains('EXISTS (SELECT 1 FROM contact_groups WHERE contact_groups.id = ?)', $sql, 'only while the group is there');
	pg_assert_same(array(9, 9), $params, 'the group id bound for both');

	$params = array();
	$sql = pg_audience_sql_condition(array('key' => 'group', 'op' => 'in', 'value' => 9), 1800000000, $params);

	pg_assert_true(strpos($sql, 'EXISTS') === false, '"is in" a deleted group already selects nobody');
	pg_assert_same(array(9), $params, 'one id for "is in"');
}

// What a rule set that did not come from the editor would lose in the
// cleaning is named by its place, so a writer refuses it instead of saving a
// rule that selects other contacts.
function test_audience_rules_lost_names_what_the_cleaning_would_drop()
{
	$country = array('key' => 'country', 'op' => 'eq', 'value' => 'JP');
	$rules = function () {
		return array('match' => 'all', 'conditions' => func_get_args());
	};
	$any = array('match' => 'any', 'conditions' => array($country, array('key' => 'country', 'op' => 'eq', 'value' => 'CA')));

	pg_assert_same('', pg_audience_rules_lost($rules($country, $any, array('key' => 'membership', 'op' => 'expiring', 'value' => 30))), 'all kept');
	pg_assert_same('', pg_audience_rules_lost($rules()), 'no condition loses none');
	pg_assert_same('', pg_audience_rules_lost(array('conditions' => array($country))), 'match left out is all');
	pg_assert_same('', pg_audience_rules_lost($rules(array('key' => 'order_count', 'op' => 'gte', 'value' => '2'))), 'a number as text');
	pg_assert_same('conditions', pg_audience_rules_lost(array('match' => 'all')), 'no conditions list');
	pg_assert_same('match', pg_audience_rules_lost(array('match' => 'none', 'conditions' => array($country))), 'an unknown match');
	pg_assert_same('conditions[1]', pg_audience_rules_lost($rules($country, array('key' => 'postcode', 'op' => 'eq', 'value' => '1'))), 'an unknown key');
	pg_assert_same('conditions[0]', pg_audience_rules_lost($rules(array('key' => 'country', 'op' => 'gte', 'value' => 'JP'))), 'an operator it does not take');
	pg_assert_same('conditions[0]', pg_audience_rules_lost($rules('country')), 'not an object');
	pg_assert_same('conditions[0]', pg_audience_rules_lost($rules(array('key' => 'city', 'op' => 'contains', 'value' => str_repeat('x', PG_AUDIENCE_MAX_TEXT + 1)))), 'a text that would be cut');
	pg_assert_same('conditions[1].conditions[0]', pg_audience_rules_lost($rules($country, array('match' => 'any', 'conditions' => array(array('key' => 'country', 'op' => 'eq'))))), 'inside a nested set');
	pg_assert_same('conditions[0].conditions[0]', pg_audience_rules_lost($rules(array('match' => 'any', 'conditions' => array($any)))), 'a second level');
	pg_assert_same('conditions[0]', pg_audience_rules_lost($rules(array('match' => 'any', 'conditions' => array()))), 'an empty nested set');
	pg_assert_same('conditions[' . PG_AUDIENCE_MAX_CONDITIONS . ']', pg_audience_rules_lost(array('match' => 'all', 'conditions' => array_fill(0, PG_AUDIENCE_MAX_CONDITIONS + 1, $country))), 'one too many');
}

function test_audience_save_refusals_are_the_screens()
{
	$dynamic = function ($conditions) {
		return pg_audience_editor_posted(array('kind' => 'dynamic', 'rules' => json_encode(array('match' => 'all', 'conditions' => $conditions))));
	};
	$city = array('key' => 'city', 'op' => 'eq', 'value' => 'Osaka');
	$bought = array('key' => 'customer', 'op' => 'yes');

	pg_assert_same(array(), pg_audience_save_refusals(5, $dynamic(array($city, $bought)), '', array(), true), 'may be saved');
	pg_assert_same(1, count(pg_audience_save_refusals(5, $dynamic(array()), '', array(), true)), 'no condition');
	pg_assert_same(array(), pg_audience_save_refusals(5, pg_audience_editor_posted(array('kind' => 'static')), '', array(), true), 'a hand group needs none');
	pg_assert_same(array(lang('E-commerce is not enabled on this site.')), pg_audience_save_refusals(5, $dynamic(array($bought)), '', array(), false), 'shop off');
	pg_assert_same(array(), pg_audience_save_refusals(5, $dynamic(array($bought)), json_encode(array('conditions' => array($bought))), array(), false), 'shop off, the condition was there');
	pg_assert_same(1, count(pg_audience_save_refusals(5, $dynamic(array(array('key' => 'group', 'op' => 'in', 'value' => 5))), '', array(), true)), 'the group itself');
}
