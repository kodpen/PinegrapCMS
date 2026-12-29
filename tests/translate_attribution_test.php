<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Powered by Google Translate" line
 * (includes/translate/attribution.php): drawn while the switch is on on a page
 * holding Google output nobody has reviewed, not while it is off, on a
 * reviewed page, on another engine's or on the source language's; where it
 * stands; and the 2026.11.0 step that turns the switch off once on a running
 * site (upgrade_2026_11_0_translation_attribution(), 11.0.459).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

require_once(PG_FUNCTIONS_DIR . '/includes/translate/render.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/attribution.php');

/**
 * The last pass over a page (pg_tr_render_finalize()) in a PHP process of its
 * own, with the texts counted as the case says.
 *
 * @param array $case switch (0|1, null = not defined), language, own (the
 *                    page's texts, each its engine and status), data (Google
 *                    texts drawn from the database), flag (the cached body's
 *                    mt_google), content
 * @return array|null content, lines, read (whether attribution.php was read);
 *                    null when PHP cannot be started again
 */
function translate_attribution_test_page(array $case)
{
	$case += array('switch' => 1, 'language' => 'tr', 'own' => array(), 'data' => 0, 'flag' => 0, 'content' => translate_attribution_test_html());
	$source = '';

	foreach (array('pg_tr_render_finalize', 'pg_tr_render_text', 'pg_tr_render_google_drawn', 'pg_tr_render_counter', 'pg_tr_render_count_key', 'pg_tr_render_scope', 'pg_tr_render_body_flags', 'pg_tr_render_noindex') as $function) {
		$source .= pg_test_function_source($function) . "\n";
	}

	$run = pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
$case = ' . var_export($case, true) . ';
if ($case["switch"] !== null) { define("TRANSLATION_ATTRIBUTION", $case["switch"]); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, "UTF-8"); }
function lang($text) { global $case; return (($text === "Powered by Google Translate") && ($case["language"] === "tr")) ? "Google Translate tarafından desteklenmektedir" : $text; }
function pg_tr_source_language() { return "en"; }
function pg_tr_languages() { $row = array("index_policy" => "all", "og_locale" => ""); return array("en" => $row, "tr" => $row, "ja" => $row); }
function pg_tr_active() { global $case; return $case["language"] !== "en"; }
function pg_tr_language() { global $case; return $case["language"]; }
function pg_tr_prefix($code) { return $code; }
function pg_tr_dir_attr($code, $attrs = "") { return ""; }
function pg_tr_visitor_scripts() { return array(); }
function pg_tr_mail_links_pass($content, $pass) { return $pass($content); }
function pg_tr_render_db_texts($content) { global $case; for ($i = 0; $i < $case["data"]; $i++) { pg_tr_render_counter("google"); } return $content; }
function pg_tr_rewrite_links($content, $prefix) { return $content; }
function pg_tr_script_links($content, $language, $scripts) { return $content; }
function pg_tr_head_alternates_wanted($content, $canonical) { return false; }
function pg_tr_normalize($text, $format) { return $text; }
function pg_tr_translatable($text) { return true; }
function pg_tr_hash($text, $format) { return $text; }
function pg_tr_same_as_source($source, $text) { return $source === $text; }
function pg_tr_lookup($hash, $language) { global $case; list($engine, $status) = $case["own"][(int) $hash]; return array("text" => "translated " . $hash, "engine" => $engine, "status" => $status); }
function pg_tr_rss_localize($content, $language, $rewrite) { return $content; }
' . $source . '
foreach ($case["own"] as $i => $row) { pg_tr_render_text((string) $i); }
pg_tr_render_body_flags(array("mt_google" => $case["flag"], "reviewed" => 0));
$content = pg_tr_render_finalize($case["content"]);
echo json_encode(array("content" => $content, "lines" => substr_count($content, "class=\"pg-translation-attribution\""), "read" => function_exists("pg_tr_attribution_add")));');

	if ($run !== null) {
		pg_assert_true(isset($run['content']), 'the page is drawn: ' . json_encode(isset($run['error']) ? $run['error'] : ''));
	}

	return $run;
}

function translate_attribution_test_html()
{
	return '<!DOCTYPE html><html lang="en"><head><title>x</title></head><body><header>Top</header><main><p>Text</p></main><footer>Foot</footer></body></html>';
}

/**
 * One run of the step of a site.
 *
 * @param array $site switch (config.translation_attribution), new (a new
 *                    installation), texts (config_text), missing (the column)
 * @return array|null the site after it, with notes
 */
function translate_attribution_test_step(array $site)
{
	$run = pg_test_php_run('
$site = ' . var_export($site + array('texts' => array(), 'missing' => false), true) . ';
$site["notes"] = 0;
function lang($text) { return is_array($text) ? $text["string"] : $text; }
function install_note($text) { global $site; $site["notes"]++; }
function install_skipped($text) {}
function install_table_exists($table) { return true; }
function install_column_exists($table, $column) { global $site; return !$site["missing"]; }
function install_place($name) { global $site; return isset($site["texts"][$name]) ? $site["texts"][$name] : ""; }
function install_place_keep($name, $value) { global $site; $site["texts"][$name] = $value; }
function pg_zone_whole_country_new_site($state) { global $site; return $site["new"]; }
function db($sql) { global $site; if ($sql === "UPDATE config SET translation_attribution = 0") { $site["switch"] = 0; } else { $site["other"] = $sql; } }
' . translate_attribution_test_step_source() . '
upgrade_2026_11_0_translation_attribution();
echo json_encode($site);');

	if ($run !== null) {
		pg_assert_true(isset($run['switch']), 'the step runs: ' . json_encode(isset($run['error']) ? $run['error'] : ''));
	}

	return $run;
}

function translate_attribution_test_step_source()
{
	$file = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php'));
	$at = strpos($file, 'function upgrade_2026_11_0_translation_attribution() {');

	return ($at === false) ? '' : substr($file, $at, strpos($file, "\n}\n", $at) + 3 - $at);
}

function test_translate_attribution_follows_the_switch()
{
	$on = translate_attribution_test_page(array('own' => array(array('google', 'machine'))));

	if ($on === null) {
		return;
	}

	pg_assert_same(1, $on['lines'], 'on: the line once');
	pg_assert_contains('lang="tr-x-mtfrom-en"', $on['content'], 'beside the mark of the document');
	pg_assert_contains('</main><p class="pg-translation-attribution"', $on['content'], 'behind the content');

	foreach (array(0, null) as $switch) {
		$off = translate_attribution_test_page(array('own' => array(array('google', 'machine')), 'switch' => $switch));

		pg_assert_same(0, $off['lines'], 'off: no line');
		pg_assert_same(false, $off['read'], 'off: its file is not read');
		pg_assert_contains('lang="tr-x-mtfrom-en"', $off['content'], 'off: the mark stays');
	}
}

function test_translate_attribution_is_for_unreviewed_google_output_alone()
{
	$reviewed = array('google', 'reviewed');

	foreach (array('reviewed' => array($reviewed, $reviewed), 'another engine' => array(array('claude', 'machine'), $reviewed)) as $name => $texts) {
		$none = translate_attribution_test_page(array('own' => $texts));

		if ($none === null) {
			return;
		}

		pg_assert_same(0, $none['lines'], $name . ': no line');
		pg_assert_same(false, $none['read'], $name . ': its file is not read');
		pg_assert_contains('lang="tr"', $none['content'], $name . ': no mark either');
	}

	$one = translate_attribution_test_page(array('own' => array($reviewed, array('google', 'machine'), $reviewed)));
	pg_assert_same(1, $one['lines'], 'one text nobody has reviewed is enough');

	$source = translate_attribution_test_page(array('language' => 'en', 'own' => array(array('google', 'machine')), 'flag' => 1));
	pg_assert_same(0, $source['lines'], 'the source language');
	pg_assert_same(false, $source['read'], 'the source language reads no file');

	$kept = translate_attribution_test_page(array('flag' => 1));
	pg_assert_same(1, $kept['lines'], 'a kept body with Google texts');

	$data = translate_attribution_test_page(array('data' => 1));
	pg_assert_same(1, $data['lines'], 'an article whose only Google text is in the database');
	pg_assert_contains('lang="tr-x-mtfrom-en"', $data['content'], 'and the document is marked as well');
}

function test_translate_attribution_leaves_a_feed_alone()
{
	$feed = '<?xml version="1.0"?><rss version="2.0"><channel><title>x</title></channel></rss>';
	$run = translate_attribution_test_page(array('own' => array(array('google', 'machine')), 'content' => $feed));

	if ($run === null) {
		return;
	}

	pg_assert_same($feed, $run['content'], 'a feed is no page');
}

function test_translate_attribution_says_the_language_of_its_words()
{
	$turkish = translate_attribution_test_page(array('own' => array(array('google', 'machine'))));

	if ($turkish === null) {
		return;
	}

	pg_assert_contains('>Google Translate tarafından desteklenmektedir</a>', $turkish['content'], 'the words of the page\'s language');
	pg_assert_same(false, strpos($turkish['content'], 'attribution" lang='), 'nothing to say about them');

	$japanese = translate_attribution_test_page(array('own' => array(array('google', 'machine')), 'language' => 'ja'));
	pg_assert_contains('attribution" lang="en" dir="ltr"', $japanese['content'], 'English words on a Japanese page say so');
	pg_assert_contains('>Powered by Google Translate</a>', $japanese['content'], 'the English words');
}

function test_translate_attribution_line_loads_nothing_from_google()
{
	$html = pg_tr_attribution_html('A & "B"');

	pg_assert_contains('<a href="http://translate.google.com"', $html, 'the address the rules name');
	pg_assert_contains('A &amp; &quot;B&quot;', $html, 'escaped');
	pg_assert_same(0, preg_match('~<(script|img|link|iframe)\b|url\(~i', $html), 'a text and a link only');
}

function test_translate_attribution_place()
{
	$place = function ($html) {
		return substr_replace($html, '#', pg_tr_attribution_place($html), 0);
	};

	pg_assert_same('<html><body><div>a</div>#<footer>f</footer></body></html>', $place('<html><body><div>a</div><footer>f</footer></body></html>'), 'no main: before the footer');
	pg_assert_same('<html><body><main>a</main>#<footer>f</footer></body></html>', $place('<html><body><main>a</main><footer>f</footer></body></html>'), 'behind main');
	pg_assert_same('<html><body><div>a</div>#</body></html>', $place('<html><body><div>a</div></body></html>'), 'no footer: the end of the page');
	pg_assert_same('<html><body><!-- <footer> --><div>a</div>#<footer>f</footer></body></html>', $place('<html><body><!-- <footer> --><div>a</div><footer>f</footer></body></html>'), 'a footer in a comment is none');
	pg_assert_same(-1, pg_tr_attribution_place('<rss><channel></channel></rss>'), 'no page');
}

function test_translate_attribution_step_turns_a_running_site_off_once()
{
	$first = translate_attribution_test_step(array('switch' => 1, 'new' => false));

	if ($first === null) {
		return;
	}

	pg_assert_same(0, $first['switch'], 'off on the first run');
	pg_assert_same(1, $first['notes'], 'and the administrator is told');
	pg_assert_true(!isset($first['other']), 'no other statement');

	$again = translate_attribution_test_step($first);
	pg_assert_same(0, $again['switch'], 'off stays off');
	pg_assert_same(0, $again['notes'], 'told once');

	$chosen = translate_attribution_test_step(array('switch' => 1) + $again);
	pg_assert_same(1, $chosen['switch'], 'turned on in between stays on');
}

function test_translate_attribution_step_leaves_a_new_site_on()
{
	$new = translate_attribution_test_step(array('switch' => 1, 'new' => true));

	if ($new === null) {
		return;
	}

	pg_assert_same(1, $new['switch'], 'a new installation keeps the switch on');

	$later = translate_attribution_test_step(array('new' => false) + $new);
	pg_assert_same(1, $later['switch'], 'and a later run, on what is a running site by then, leaves it');

	$missing = translate_attribution_test_step(array('switch' => 1, 'new' => false, 'missing' => true));
	pg_assert_same(array(), $missing['texts'], 'without the column nothing is kept');
}

function test_translate_attribution_step_runs_before_the_version_end()
{
	$file = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	$step = strpos($file, "\tupgrade_2026_11_0_translation_attribution();");

	pg_assert_true($step !== false, 'the step is called');
	pg_assert_true($step < strpos($file, "\tupgrade_2026_11_0_version_end();"), 'before the end, which empties the page cache');
}
