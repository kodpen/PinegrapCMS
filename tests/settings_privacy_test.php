<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Visitors and privacy category of Site Settings: the Visitor Tracking and
 * Cookie Consent cards left SEO for it and the Legal Documents card left
 * Ecommerce, with the fields they post and the columns their save writes
 * unchanged, and the old links to the three cards land on it.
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

if (!defined('PG_SETTINGS_MENU')) {
	define('PG_SETTINGS_MENU', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_settings_fold.php');

function settings_privacy_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

// One category's entry in pg_settings_categories(), cut out of the source:
// the list asks the database, so it is read rather than called.
function settings_privacy_test_category($key)
{
	$source = settings_privacy_test_source('includes/settings/registry.php');
	$start = strpos($source, "\n        '" . $key . "' => array(");

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\n        ),\n", $start);

	return substr($source, $start, $end - $start);
}

// The field names a card file posts.
function settings_privacy_test_names($source)
{
	preg_match_all('/\bname="([a-z0-9_]+)(?:\[\])?"/', $source, $match);
	// A picker field writes its hidden input's name itself.
	preg_match_all("/pg_picker_field\('[a-z_]+', '([a-z0-9_]+)'/", $source, $fields);
	$names = array_values(array_unique(array_merge($match[1], $fields[1])));
	sort($names);

	return $names;
}

function test_settings_privacy_category_follows_seo()
{
	$source = settings_privacy_test_source('includes/settings/registry.php');
	$seo = strpos($source, "\n        'seo' => array(");
	$privacy = strpos($source, "\n        'privacy' => array(");
	$languages = strpos($source, "\n        'languages' => array(");

	pg_assert_true($privacy !== false, 'a privacy category');
	pg_assert_true(($seo < $privacy) && ($privacy < $languages), 'read after SEO, before Languages');
}

function test_settings_privacy_category_holds_its_three_cards()
{
	$privacy = settings_privacy_test_category('privacy');
	$seo = settings_privacy_test_category('seo');
	$commerce = settings_privacy_test_category('commerce');

	pg_assert_contains("'label' => lang('Visitors and privacy')", $privacy, 'its label');
	pg_assert_contains("'pgset-analytics' => lang('Visitor tracking')", $privacy, 'the Visitor tracking card');
	pg_assert_contains("'pgset-cookies'   => lang('Cookie consent')", $privacy, 'the Cookie consent card');
	pg_assert_contains("'pgset-legal'     => lang('Legal documents')", $privacy, 'the Legal documents card');
	pg_assert_true(strpos($privacy, "'pgset-analytics'") < strpos($privacy, "'pgset-cookies'"), 'visitor tracking first');
	pg_assert_true(strpos($privacy, "'pgset-cookies'") < strpos($privacy, "'pgset-legal'"), 'legal documents last');

	foreach (array('pgset-analytics', 'pgset-cookies') as $section) {
		pg_assert_same(false, strpos($seo, $section), $section . ' no longer in SEO');
	}

	pg_assert_same(false, strpos($commerce, 'pgset-legal'), 'no Legal Documents card in Ecommerce');
}

function test_settings_privacy_old_links_land_on_the_cards()
{
	$anchors = pg_settings_legacy_anchors();

	pg_assert_same(array('privacy', 'pgset-analytics'), $anchors['pgset-analytics'], 'settings_seo.php#pgset-analytics');
	pg_assert_same(array('privacy', 'pgset-cookies'), $anchors['pgset-cookies'], 'settings_seo.php#pgset-cookies');
	pg_assert_same(array('privacy', 'pgset-legal'), $anchors['pgset-legal'], 'settings_commerce.php#pgset-legal');
}

function test_settings_privacy_cards_moved_out_of_seo_and_ecommerce()
{
	$seo = settings_privacy_test_source('includes/settings/seo.php');
	$commerce = settings_privacy_test_source('includes/settings/commerce.php');
	$privacy = settings_privacy_test_source('includes/settings/privacy.php');

	foreach (array('pgset-analytics', 'pgset-cookies') as $card) {
		pg_assert_same(false, strpos($seo, 'id="' . $card . '"'), $card . ' no longer drawn by SEO');
		pg_assert_contains('<div id="' . $card . '" class="pg-set-card">', $privacy, $card . ' drawn here');
	}

	pg_assert_same(false, strpos($commerce, 'id="pgset-legal"'), 'no Legal Documents card drawn by Ecommerce');
	pg_assert_contains('<div id="pgset-legal" class="pg-set-card">', $privacy, 'the Legal Documents card');
	pg_assert_contains('if ($legal_documents_ready) {', $privacy, 'drawn once the schema has its fields, as before');
	pg_assert_contains('<div id="pgsub-google-analytics" class="col-12">', $privacy, 'the card shows the Google Analytics connection');
	pg_assert_same(false, strpos($seo, '_analytics.php'), 'not required by SEO');
	pg_assert_contains("if (!defined('PG_SETTINGS_ENTRY')) {", $privacy, 'the gate constant');
	pg_assert_contains('Pinegrap - Enterprise Website Platform', $privacy, 'the header block');

	$moved = settings_privacy_test_names($privacy);

	foreach (array('visitor_tracking', 'tracking_code_duration', 'pay_per_click_flag', 'visitor_retention_days', 'visitor_ip_days', 'visitor_summary', 'recycle_retention_days', 'cookie_consent', 'cookie_consent_policy_url', 'ecommerce_legal_documents', 'ecommerce_kvkk_page_id', 'ecommerce_kvkk_consent_text') as $field) {
		pg_assert_true(in_array($field, $moved, true), $field . ' drawn by Visitors and privacy');
	}

	pg_assert_same(array(), array_values(array_intersect($moved, settings_privacy_test_names($seo))), 'no field drawn by both it and SEO');
	pg_assert_same(array(), array_values(array_intersect($moved, settings_privacy_test_names($commerce))), 'no field drawn by both it and Ecommerce');
}

function test_settings_privacy_save_writes_what_the_cards_post()
{
	$seo = settings_privacy_test_source('includes/settings/seo.save.php');
	$commerce = settings_privacy_test_source('includes/settings/commerce.save.php');
	$privacy = settings_privacy_test_source('includes/settings/privacy.save.php');

	foreach (array('visitor_tracking', 'tracking_code_duration', 'pay_per_click_flag', 'visitor_retention_days', 'visitor_summary', 'visitor_ip_days', 'recycle_retention_days', 'cookie_consent', 'cookie_consent_policy_url') as $column) {
		pg_assert_contains($column . ' = ', $privacy, $column . ' written by Visitors and privacy');
		pg_assert_same(false, strpos($seo, $column . ' = '), $column . ' no longer written by SEO');
	}

	foreach (array('ecommerce_legal_documents', 'ecommerce_kvkk_page_id', 'ecommerce_kvkk_consent_text', 'pg_legal_document_unknown_placeholders(') as $piece) {
		pg_assert_contains($piece, $privacy, $piece . ' in Visitors and privacy');
		pg_assert_same(false, strpos($commerce, $piece), $piece . ' no longer in Ecommerce');
	}

	// The same checks, still before anything is written.
	$update = strpos($privacy, 'db("UPDATE config');

	foreach (array("mark_error('cookie_consent_policy_url'", "mark_error('visitor_retention_days'", "mark_error('visitor_ip_days'", 'mark_error($legal_field', 'pg_visitor_cleanup_reset();') as $check) {
		$at = strpos($privacy, $check);
		pg_assert_true(($at !== false) && ($at < $update), $check . ' before the write');
	}

	pg_assert_true(strpos($privacy, 'mark_error($legal_field') < strpos($privacy, 'pg_visitor_cleanup_reset();'), 'every check before the cleanup reset');
	pg_assert_same(false, strpos($privacy, 'ga_card'), 'the Google Analytics figures are saved on Connections');
	pg_assert_contains('last_modified_user_id', $privacy, 'the save stamps who changed it');
	pg_assert_contains("if (!defined('PG_SETTINGS_ENTRY')) {", $privacy, 'the gate constant');
}

function test_settings_privacy_has_a_page()
{
	$page = settings_privacy_test_source('settings_privacy.php');

	pg_assert_contains("define('PG_SETTINGS_KEY', 'privacy');", $page, 'the page path of the category');
	pg_assert_contains("include('includes/settings/screen.php');", $page, 'drawn by the shared screen');
}

function test_settings_privacy_links_name_the_new_place()
{
	pg_assert_contains('settings_privacy.php#pgset-retention', settings_privacy_test_source('database_engine.php'), 'the Database Engine link opens How long we keep data');
	pg_assert_contains('connections.php?service=google_analytics', settings_privacy_test_source('includes/dashboard/widgets/widget_32.php'), 'the dashboard widget leads to Google Analytics\' page');
}

// The help under "Ask visitors for cookie consent" while Google Analytics
// does not measure refusing visitors: today's text, no link.
function test_settings_privacy_cookie_consent_help_without_cookieless()
{
	$help = pg_privacy_cookie_consent_help(false, 'connections.php?service=google_analytics');

	pg_assert_same(lang('A small notice in the bottom-left corner lists the cookies the site uses. Necessary cookies are always on; Google Analytics, the visitor statistics cookies and the referral cookie start only after the visitor allows them. Turned off, every cookie is set as before.'), $help, 'today\'s text');
	pg_assert_same(false, strpos($help, '<a '), 'no link');
}

// While cookieless measurement acts, the help says refusing visitors reach
// Google and leads to Google Analytics' page of Connections.
function test_settings_privacy_cookie_consent_help_with_cookieless()
{
	$help = pg_privacy_cookie_consent_help(true, 'connections.php?service=google_analytics&from=privacy%2Fpgset-cookies');

	pg_assert_contains(h(lang('A small notice in the bottom-left corner lists the cookies the site uses. Necessary cookies are always on; the Google Analytics cookies, the visitor statistics cookies and the referral cookie are set only after the visitor allows them. Turned off, every cookie is set as before.')), $help, 'the cookie sentence speaks of cookies only');
	pg_assert_contains(h(lang('Google Analytics also measures visitors who refuse, without cookies: their IP address and browser details reach Google.')), $help, 'refusing visitors reach Google');
	pg_assert_contains('<a href="connections.php?service=google_analytics&amp;from=privacy%2Fpgset-cookies">' . h(lang('Manage in Connections')) . '</a>', $help, 'the link to Google Analytics\' page, escaped');
	pg_assert_same(false, strpos($help, 'start only after the visitor allows them'), 'not today\'s promise');
}

function test_settings_privacy_cookie_consent_help_reads_the_switch()
{
	$privacy = settings_privacy_test_source('includes/settings/privacy.php');

	pg_assert_contains("pg_privacy_cookie_consent_help(pg_ga_cookieless_active(), OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_connections_lead_url('google_analytics', 'privacy', 'pgset-cookies'))", $privacy, 'the card asks the switch');
}

// Cookie-notice filter lists (AdGuard's) hide whatever carries the id
// cookie_consent: the switch left the card without a word. The id stays; the
// card says why the switch is missing while the browser hides it.
function test_settings_privacy_says_when_the_browser_hides_the_cookie_switch()
{
	$html = pg_privacy_cookie_switch_hidden_note();
	pg_assert_contains('id="cookie_switch_hidden" role="status" hidden>', $html, 'nothing is said until it is looked at');

	$privacy = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/privacy.php');
	pg_assert_contains('pg_privacy_cookie_switch_hidden_note()', $privacy, 'the card draws it');

	@exec('node --version 2>&1', $out, $code);

	if (($code !== 0) || !preg_match('#<script>(.*)</script>#s', $html, $found)) {
		pg_assert_true($code !== 0, 'the note has its script');
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pg_switch') . '.js';
	file_put_contents($file, "var look = null, shown = 'block', note = {hidden: true}, box = {parentNode: {}};\n"
		. "var document = {getElementById: function (id) { return id === 'cookie_consent' ? box : (id === 'cookie_switch_hidden' ? note : null); }};\n"
		. "var window = {getComputedStyle: function () { return {display: shown}; }, ResizeObserver: function (call) { look = call; this.observe = function () {}; }};\n"
		. $found[1] . "\nvar seen = [note.hidden];\nshown = 'none'; look(); seen.push(note.hidden);\nshown = 'block'; look(); seen.push(note.hidden);\nconsole.log(seen.join(','));\n");
	exec('node ' . escapeshellarg($file) . ' 2>&1', $lines);
	unlink($file);
	pg_assert_same('true,false,true', implode("\n", $lines), 'drawn, hidden by the browser, drawn again');
}
