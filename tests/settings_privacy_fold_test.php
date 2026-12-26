<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Visitors and privacy as folded rows: each part's line of
 * state, the rows' order, no popover or old switch left, every switch's
 * fields drawn whatever its state, the KVKK fields in a row of their own,
 * and the names that stay (card ids, field names, the save).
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

if (!defined('PG_SETTINGS_ENTRY')) {
	define('PG_SETTINGS_ENTRY', true);
}

if (!defined('PG_SETTINGS_MENU')) {
	define('PG_SETTINGS_MENU', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/search.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_settings_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/google_analytics.php');

function settings_privacy_fold_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

// The part of privacy.php from one card's id to the next row's assignment.
function settings_privacy_fold_test_card($id)
{
	$source = settings_privacy_fold_test_source('includes/settings/privacy.php');
	$start = strpos($source, '<div id="' . $id . '" class="pg-set-card">');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, '$privacy_parts[', $start);

	return substr($source, $start, (($end === false) ? strlen($source) : $end) - $start);
}

function test_settings_privacy_fold_order_and_names()
{
	pg_assert_same(array('analytics', 'retention', 'cookies', 'interest-score', 'location-database', 'legal', 'kvkk', 'a11y-statement', 'privacy-centre'), pg_privacy_fold_order(), 'the rows in the description\'s order');

	$names = array();

	foreach (pg_privacy_fold_order() as $key) {
		$face = pg_privacy_fold_face($key);
		$names[] = $face['name'];
		pg_assert_true(strpos($face['icon'], 'bi-') === 0, $key . ': an icon');
		pg_assert_false(stripos($face['name'], 'Enable') === 0, $key . ': a name never starts with Enable');
	}

	pg_assert_same(array(lang('Visitor tracking'), lang('How long we keep data'), lang('Cookie consent'), lang('Interest score'), lang('Location database'), lang('Legal documents'), lang('KVKK notice'), lang('Accessibility statement'), lang('Privacy centre')), $names, 'the rows\' names');
}

function test_settings_privacy_fold_lines()
{
	$on = pg_privacy_fold_tracking(true, pg_ga_two_part_state(false, 'not_connected'));
	pg_assert_same(lang('Visits are recorded'), $on['line'], 'tracking on');
	pg_assert_same(array(lang('On'), 'pg-tone-teal'), $on['pill'], 'an On pill');
	pg_assert_false($on['attention'], 'no row asks for attention');

	$off = pg_privacy_fold_tracking(false, pg_ga_two_part_state(true, 'not_connected'));
	pg_assert_same(lang('Visits are not recorded') . ' · Google Analytics: ' . lang('Tag on · figures not connected'), $off['line'], 'tracking off, the Google tag on');
	pg_assert_same(lang('Visits are recorded') . ' · Google Analytics: ' . lang('Tag off · figures connected'), pg_privacy_fold_tracking(true, pg_ga_two_part_state(false, 'connected'))['line'], 'the figures alone');
	pg_assert_same(array(lang('Off'), 'pg-tone-gray'), $off['pill'], 'an Off pill');

	pg_assert_same(lang('Visitors choose which cookies are set'), pg_privacy_fold_cookies(true)['line'], 'consent asked');
	pg_assert_same(lang('Every cookie is set without asking'), pg_privacy_fold_cookies(false)['line'], 'consent not asked');
	pg_assert_same(lang('Customers accept both documents at checkout'), pg_privacy_fold_legal(true)['line'], 'legal documents on');
	pg_assert_same(lang('The checkout asks for no document'), pg_privacy_fold_legal(false)['line'], 'legal documents off');

	$legal = pg_privacy_fold_legal(true, 'sample');
	pg_assert_same(lang('The organization\'s address is still the sample one'), $legal['line'], 'on with a sample address');
	pg_assert_true($legal['attention'], 'a contract without a seller\'s address asks for attention');
	pg_assert_same(lang('The organization\'s address is not filled in'), pg_privacy_fold_legal(true, 'empty')['line'], 'on with no address');
	pg_assert_same(lang('Customers accept both documents at checkout'), pg_privacy_fold_legal(true, 'typed')['line'], 'on with a typed address');
	pg_assert_same(lang('The checkout asks for no document'), pg_privacy_fold_legal(false, 'empty')['line'], 'off: no contract names it');

	$kvkk = pg_privacy_fold_kvkk(true, true, 'I agree.');
	pg_assert_same(lang('Notice page chosen') . ' · ' . lang('a consent box'), $kvkk['line'], 'page and box');
	pg_assert_same(array(lang('In use'), 'pg-tone-teal'), $kvkk['pill'], 'in use while its own switch is on');

	$kvkk = pg_privacy_fold_kvkk(false, true, '  ');
	pg_assert_same(lang('Notice page chosen') . ' · ' . lang('no consent box'), $kvkk['line'], 'a blank sentence is no box');
	pg_assert_same(array(lang('Off'), 'pg-tone-gray'), $kvkk['pill'], 'off while its switch is off');

	pg_assert_same(array(lang('Not used'), 'pg-tone-gray'), pg_privacy_fold_kvkk(true, false, '')['pill'], 'nothing filled: not used');
	pg_assert_false(strpos(pg_privacy_fold_kvkk(true, true, '')['line'], lang('used while Legal documents is on')) !== false, 'no longer tied to Legal documents');

	pg_assert_same(lang(array('string' => 'Dated {var:1}', 'vars' => '20.11.2026')), pg_privacy_fold_a11y('20.11.2026')['line'], 'the statement\'s date');
	pg_assert_same(lang('Not filled'), pg_privacy_fold_a11y('')['line'], 'no date');
	pg_assert_same(null, pg_privacy_fold_a11y('')['pill'], 'no pill');

	pg_assert_same(lang(array('string' => 'Visitor records kept {var:1} day{suffix:1}', 'vars' => 90, 'suffix' => array('s'))) . ' · ' . lang(array('string' => 'IP addresses removed after {var:1} day{suffix:1}', 'vars' => 30, 'suffix' => array('s'))), pg_privacy_fold_retention(90, 30)['line'], 'the visitor records\' periods');
	pg_assert_same(lang('Visitor records kept until deleted') . ' · ' . lang('IP addresses kept with the record'), pg_privacy_fold_retention(0, 0)['line'], '0 keeps them');
	pg_assert_same(lang('Visitor records kept until deleted'), pg_privacy_fold_retention(0, null)['line'], 'no IP period before its column');
	pg_assert_same(lang('Every period the site applies, and where each is set'), pg_privacy_fold_retention(null, null)['line'], 'no visitor fields before their columns');
	pg_assert_same(null, pg_privacy_fold_retention(90, 30)['pill'], 'no pill');

	pg_assert_same(lang('Personal data inventory, retention rules and requests'), pg_privacy_fold_centre()['line'], 'the Privacy centre\'s parts, named short');
}

function test_settings_privacy_fold_pane_is_rows()
{
	$pane = settings_privacy_fold_test_source('includes/settings/privacy.php');

	pg_assert_contains('$pg_settings_cards[] = pg_settings_fold($privacy_rows);', $pane, 'the pane is one list of folded rows');
	pg_assert_same(1, substr_count($pane, '$pg_settings_cards[]'), 'no card outside the rows');
	pg_assert_same(0, substr_count($pane, 'popover'), 'no popover is left');
	pg_assert_same(0, substr_count($pane, 'collapse-switcher'), 'no switch hides fields');
	pg_assert_same(0, substr_count($pane, 'class="switch"'), 'no old switch drawing');
	pg_assert_same(6, substr_count($pane, 'class="pg-switch"'), 'Record visits, the daily summary, cookie consent, the held players, legal documents and the KVKK notice are pg-switch');
	pg_assert_same(0, substr_count($pane, '<details><details'), 'nothing more than one fold deep');

	foreach (array('Pay Per Click', 'Tracking Code Duration', 'Enable Visitor Tracking') as $old) {
		pg_assert_false(strpos($pane, "lang('" . $old) !== false, 'no "' . $old . '" label');
	}
}

function test_settings_privacy_fold_cards_and_fields()
{
	$tracking = settings_privacy_fold_test_card('pgset-analytics');
	pg_assert_contains("lang('Record visits')", $tracking, 'the switch is Record visits');
	pg_assert_contains("lang('Remember a tracking code for')", $tracking, 'the tracking code\'s days');
	pg_assert_contains("lang('Paid tracking code mark')", $tracking, 'the paid mark');
	pg_assert_contains('class="pg-card-inner connections-list"', $tracking, 'Google Analytics as a connect row');
	pg_assert_contains("lang('Connect in Connections')", $tracking, 'which leads to Connections');

	foreach (array('visitor_retention_days', 'visitor_ip_days', 'visitor_summary') as $name) {
		pg_assert_false(strpos($tracking, 'name="' . $name . '"') !== false, $name . ' left Visitor tracking');
	}

	$retention = settings_privacy_fold_test_card('pgset-retention');
	pg_assert_true(strpos($retention, 'name="visitor_retention_days"') < strpos($retention, 'name="visitor_ip_days"') && strpos($retention, 'name="visitor_ip_days"') < strpos($retention, 'name="visitor_summary"'), 'the periods, then the daily summary');
	pg_assert_contains('database_engine.php#visitor-records', $retention, 'with its Database Engine link');
	pg_assert_contains('<div class="pg-card-inner">\' . $retention_rows . \'</div>', $retention, 'one inner card of value rows');
	pg_assert_contains("'Erasures and retention rule runs are destruction records", $retention, 'its meta line');

	$pane = settings_privacy_fold_test_source('includes/settings/privacy.php');
	pg_assert_contains('pg_privacy_retention_overview(array(', $pane, 'the rows come from the overview');
	pg_assert_contains('<div class="pg-value-row">', $pane, 'drawn as value rows');
	pg_assert_contains('class="pg-button pg-button-quiet pg-button-sm" href="\' . h($retention_change) . \'"', $pane, 'Change is quiet and small');

	$cookies = settings_privacy_fold_test_card('pgset-cookies');
	$details = substr($cookies, (int) strpos($cookies, '<details>'));
	pg_assert_contains("lang('Your own scripts')", $details, 'the held scripts under Your own scripts');
	pg_assert_contains('data-pg-consent-name="Hotjar"', $details, 'the held script help');
	pg_assert_contains('Google Consent Mode v2', $details, 'the Google tags help');

	$legal = settings_privacy_fold_test_card('pgset-legal');
	pg_assert_contains('$legal_template_fields', $legal, 'the two templates');
	pg_assert_contains("lang('Fields you can use in a template')", $legal, 'the fields table under a details');
	pg_assert_false(strpos($legal, 'ecommerce_kvkk') !== false, 'the KVKK fields left Legal documents');

	$kvkk = settings_privacy_fold_test_card('pgset-kvkk');
	pg_assert_contains("pg_picker_field('page', 'ecommerce_kvkk_page_id'", $kvkk, 'KVKK Notice Page in its own row');
	pg_assert_contains('name="ecommerce_kvkk_consent_text"', $kvkk, 'Explicit Consent Sentence in its own row');
	pg_assert_contains("lang('Show the KVKK notice')", $kvkk, 'the KVKK notice\'s own switch');
	pg_assert_true(strpos($kvkk, 'name="ecommerce_kvkk_enabled"') < strpos($kvkk, 'ecommerce_kvkk_page_id'), 'the switch first, its fields under it');

	$a11y = settings_privacy_fold_test_card('pgset-a11y-statement');
	pg_assert_contains('<a class="pg-button pg-button-quiet pg-button-sm mt-2" href="\' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . \'/view_accessibility.php?statement=1\')', $a11y, 'Print the statement is quiet');

	$centre = settings_privacy_fold_test_card('pgset-privacy-centre');
	pg_assert_contains("lang('Open the Privacy centre')", $centre, 'Open the Privacy centre');
	pg_assert_contains('KVKK or GDPR records.', $centre, 'the opened row says what the centre holds');
	pg_assert_true(strpos($centre, 'KVKK or GDPR records.') < strpos($centre, "lang('Open the Privacy centre')"), 'before the way there');
}

function test_settings_privacy_fold_names_stay()
{
	$pane = settings_privacy_fold_test_source('includes/settings/privacy.php');

	foreach (array('visitor_tracking', 'tracking_code_duration', 'pay_per_click_flag', 'visitor_retention_days', 'visitor_ip_days', 'visitor_summary', 'recycle_retention_days', 'cookie_consent', 'cookie_consent_policy_url', 'ecommerce_legal_documents', 'ecommerce_kvkk_enabled', 'ecommerce_kvkk_consent_text', 'a11y_statement_card') as $name) {
		pg_assert_contains('name="' . $name . '"', $pane, $name . ' posts under its name');
	}

	foreach (array('pgset-analytics', 'pgset-retention', 'pgset-cookies', 'pgset-legal', 'pgset-kvkk', 'pgset-a11y-statement', 'pgset-privacy-centre') as $id) {
		pg_assert_contains('<div id="' . $id . '" class="pg-set-card">', $pane, $id . ' keeps its card inside its row');
	}

	pg_assert_false(strpos(settings_privacy_fold_test_source('includes/settings/privacy.save.php'), 'fold') !== false, 'the save knows nothing of rows');
}

function test_settings_privacy_fold_registry_and_search()
{
	$source = settings_privacy_fold_test_source('includes/settings/registry.php');
	$start = strpos($source, "\n        'privacy' => array(");
	$privacy = substr($source, $start, strpos($source, "\n        ),\n", $start) - $start);

	pg_assert_contains("'pgset-kvkk'      => lang('KVKK notice')", $privacy, 'the KVKK notice is a section');
	pg_assert_true(strpos($privacy, "'pgset-legal'     => lang(") < strpos($privacy, "'pgset-kvkk'      => lang(") && strpos($privacy, "'pgset-kvkk'      => lang(") < strpos($privacy, "'pgset-a11y-statement' => lang("), 'after Legal documents, before the statement');
	pg_assert_contains("lang('kvkk, kvkk notice,", $privacy, 'the search finds KVKK');
	pg_assert_contains('retention, ip address', $privacy, 'the search finds retention and IP address');

	// An old link still lands on the card, which sits in its row.
	$anchors = pg_settings_legacy_anchors();
	pg_assert_same(array('privacy', 'pgset-legal'), $anchors['pgset-legal'], 'an old Legal documents link');

	foreach (array('visitor_retention_days', 'visitor_ip_days', 'visitor_summary', 'recycle_retention_days') as $field) {
		pg_assert_same(array('privacy', 'pgset-retention'), $anchors[$field], 'an old link to ' . $field . ' opens How long we keep data');
	}

	pg_assert_contains("'pgset-retention' => lang('How long we keep data')", $privacy, 'How long we keep data is a section');
	pg_assert_true(strpos($privacy, "'pgset-analytics' => lang(") < strpos($privacy, "'pgset-retention' => lang(") && strpos($privacy, "'pgset-retention' => lang(") < strpos($privacy, "'pgset-cookies'   => lang("), 'after Visitor tracking, before Cookie consent');

	// Inside the rows the search index still reads each card's labels apart.
	$html = pg_settings_fold(array(
		array('key' => 'legal', 'name' => 'Legal documents', 'icon' => 'bi-file-earmark-text', 'tone' => '', 'line' => 'x', 'pill' => null, 'attention' => false,
			'html' => '<div id="pgset-legal" class="pg-set-card"><div class="card"><div class="card-body"><label for="a">Distance sales contract</label><textarea id="a"></textarea></div></div></div>'),
		array('key' => 'kvkk', 'name' => 'KVKK notice', 'icon' => 'bi-shield-lock', 'tone' => '', 'line' => 'y', 'pill' => null, 'attention' => false,
			'html' => '<div id="pgset-kvkk" class="pg-set-card"><div class="card"><div class="card-body"><label for="b">KVKK Notice Page</label><input id="b"></div></div></div>'),
	));
	$labels = pg_settings_card_labels($html, array('pgset-legal', 'pgset-kvkk'));

	pg_assert_same(array('Distance sales contract'), $labels['pgset-legal'], 'Legal documents\' labels, none of the KVKK row');
	pg_assert_same(array('KVKK Notice Page'), $labels['pgset-kvkk'], 'the KVKK row\'s label');
	pg_assert_contains('id="pg-fold-legal"', $html, 'the first row arrives open');
	pg_assert_contains('aria-expanded="true" aria-controls="pg-fold-legal-body"', $html, 'open');
}

function test_settings_privacy_fold_interest_line()
{
	$on = pg_privacy_fold_interest(true, true, 70);
	pg_assert_same(lang(array('string' => 'Hot from a score of {var:1}', 'vars' => array(70))), $on['line'], 'the threshold while the journey is recorded');
	pg_assert_same(lang('On'), $on['pill'][0]);
	pg_assert_same(lang('Off'), pg_privacy_fold_interest(true, false, 70)['pill'][0], 'off without the cookie notice');
	pg_assert_same(lang('Needs visitor tracking and the cookie notice'), pg_privacy_fold_interest(false, true, 70)['line'], 'off without visitor tracking');
}

// An IP period at or past the records' own never removes an address early:
// the record goes first, so the line says the address goes with it.
function test_settings_privacy_fold_retention_ip_past_records()
{
	pg_assert_same(lang(array('string' => 'Visitor records kept {var:1} day{suffix:1}', 'vars' => 30, 'suffix' => array('s'))) . ' · ' . lang('IP addresses kept with the record'), pg_privacy_fold_retention(30, 90)['line'], 'records gone at 30 days take their address with them');
	pg_assert_same(lang(array('string' => 'Visitor records kept {var:1} day{suffix:1}', 'vars' => 30, 'suffix' => array('s'))) . ' · ' . lang('IP addresses kept with the record'), pg_privacy_fold_retention(30, 30)['line'], 'the same day: with the record');
	pg_assert_contains(lang(array('string' => 'IP addresses removed after {var:1} day{suffix:1}', 'vars' => 90, 'suffix' => array('s'))), pg_privacy_fold_retention(0, 90)['line'], 'records kept until deleted: the IP period applies');
	pg_assert_contains(lang(array('string' => 'IP addresses removed after {var:1} day{suffix:1}', 'vars' => 29, 'suffix' => array('s'))), pg_privacy_fold_retention(30, 29)['line'], 'a shorter IP period applies');
}

// A statement with its texts filled and no date is printed with the day it
// is shown (Statement Date: "Empty: today"), so it is not "Not filled".
function test_settings_privacy_fold_a11y_filled_without_date()
{
	pg_assert_same(lang('Filled · dated the day it is shown'), pg_privacy_fold_a11y('', true)['line'], 'texts filled, no date');
	pg_assert_same(lang('Not filled'), pg_privacy_fold_a11y('', false)['line'], 'nothing filled');
	pg_assert_same(lang(array('string' => 'Dated {var:1}', 'vars' => '20.11.2026')), pg_privacy_fold_a11y('20.11.2026', true)['line'], 'a date wins');

	$a11y = settings_privacy_fold_test_card('pgset-a11y-statement');
	pg_assert_contains('pg_privacy_fold_a11y(', settings_privacy_fold_test_source('includes/settings/privacy.php'), 'the row reads the statement');
	pg_assert_contains("array_diff_key(\$a11y_statement, array('date' => ''))", settings_privacy_fold_test_source('includes/settings/privacy.php'), 'whether a text is filled');
	pg_assert_true($a11y !== '', 'the card is there');
}

// A notice page that was deleted gives the checkout no link
// (pg_legal_kvkk_settings()), so the row does not count it as chosen.
function test_settings_privacy_fold_kvkk_deleted_page()
{
	$pane = settings_privacy_fold_test_source('includes/settings/privacy.php');
	pg_assert_contains('pg_privacy_fold_kvkk($ecommerce_kvkk_enabled, ($ecommerce_kvkk_page_id > 0) && ((string) get_page_name($ecommerce_kvkk_page_id) !== \'\'), $ecommerce_kvkk_consent_text)', $pane, 'a page that still exists');
}

// The panel's script adds a required field's star to label[for], else inside
// the field's own line after its unit: each number box of Interest score
// has its star printed on the label.
function test_settings_privacy_fold_interest_stars_on_labels()
{
	$pane = settings_privacy_fold_test_source('includes/settings/privacy.php');

	foreach (array('lead_score_threshold', 'lead_score_half_life', 'lead_score_keep_months') as $id) {
		pg_assert_true((bool) preg_match('/<label for="' . $id . '" class="form-label">[^\n]*\$lead_star \. \'<\/label>/', $pane), $id . ': the star on its label');
	}

	pg_assert_true((bool) preg_match('/<label class="flex-grow-1" for="lead_score_weight_[^\n]*\$lead_star \. \'<\/label>/', $pane), 'each act\'s name is its box\'s label, with the star');
	pg_assert_contains('pg-required-marker', $pane, 'the class the script looks for');
}
