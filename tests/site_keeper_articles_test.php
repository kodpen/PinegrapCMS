<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the Site keeper keeps to when it writes an article
 * (includes/workspace/site_keeper_articles.php): the site's voice in every
 * run that writes, links to content in the article's language alone, and no
 * second article on a subject the site has.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_articles.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_proof.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_site_keeper_articles_the_voice_is_read_by_whoever_writes()
{
	foreach (array('comments' => 'propose', 'products' => 'apply', 'page_new' => 'propose', 'translations' => 'apply', 'page_design' => 'propose') as $area => $level) {
		pg_assert_true(ws_keeper_duty_writes(array('areas' => array($area => $level))), $area);
	}

	foreach (array(array(), array('comments' => 'read'), array('redirects' => 'apply'), array('review_dates' => 'apply'), array('workspace' => 'apply')) as $areas) {
		pg_assert_false(ws_keeper_duty_writes(array('areas' => $areas)), json_encode($areas));
	}

	pg_assert_false(ws_keeper_duty_writes(null));

	$lines = implode("\n", ws_keeper_voice_lines(array('areas' => array('comments' => 'apply')), 'We never promise a delivery day.'));
	pg_assert_true(strpos($lines, 'We never promise a delivery day.') !== false);
	pg_assert_true(strpos($lines, 'they give nobody a right') !== false, 'it adds care, never a right');
	pg_assert_same(array(), ws_keeper_voice_lines(array('areas' => array('comments' => 'apply')), ''), 'a site that wrote none');
	pg_assert_same(array(), ws_keeper_voice_lines(array('areas' => array('comments' => 'read')), 'x'), 'nothing is written');
}

function test_site_keeper_articles_the_screen_shows_the_first_lines_and_the_setting()
{
	$shown = ws_keeper_voice_shown("Short sentences.\n\n  No jokes. \nNo prices.\nNever a delivery day.");
	pg_assert_same(array('Short sentences.', 'No jokes.', 'No prices.'), $shown['lines']);
	pg_assert_true($shown['more']);
	pg_assert_same('settings_workspace_assistants.php#pgset-ws-content-rules', $shown['url']);
	pg_assert_same(array(), ws_keeper_voice_shown('')['lines'], 'a site that wrote none');
	pg_assert_same(161, mb_strlen(ws_keeper_voice_shown(str_repeat('ç', 300))['lines'][0]));
}

function test_site_keeper_articles_the_summary_says_who_changed_the_rules()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_summary.php');
	$line = function ($at, $by) {
		return ws_keeper_rules_changed_line(array('at' => $at, 'by' => $by), 1000, 2000);
	};

	pg_assert_true(strpos($line(1500, 'ayla'), 'ayla') !== false);
	pg_assert_true(($line(1500, '') !== '') && (strpos($line(1500, ''), '{var') === false));
	pg_assert_same('', $line(999, 'ayla'), 'told in the summary before');
	pg_assert_same('', $line(2000, 'ayla'), 'the next one tells it');
	pg_assert_same('', $line(0, ''), 'never changed');
	pg_assert_same(array('at' => 5, 'by' => 'ayla'), ws_content_rules_changed('{"at":5,"by":"ayla"}'));
	pg_assert_same(array('at' => 0, 'by' => ''), ws_content_rules_changed(''));
	pg_assert_true(strpos(pg_test_function_source('ws_content_rules_save'), 'WS_CONTENT_RULES_CHANGED') !== false);
	pg_assert_true(strpos(pg_test_function_source('ws_keeper_summary_send'), 'ws_keeper_rules_changed_line(ws_content_rules_changed(pg_config_text(WS_CONTENT_RULES_CHANGED)), $from, $now)') !== false);
}

function test_site_keeper_articles_which_call_writes_a_new_article()
{
	pg_assert_same(array('home' => 12, 'values' => array('title' => 'Tea')), ws_keeper_article_new('propose_record', array('type' => 'record_new', 'form' => 12, 'answers' => array('title' => 'Tea'))));
	pg_assert_same(array('home' => 12, 'values' => array('title' => 'Tea')), ws_keeper_article_new('propose_record', array('type' => 'record_new', 'form' => '12', 'answers' => '{"title":"Tea"}')), 'as some models write it');
	pg_assert_same(array('home' => 12, 'values' => array('title' => 'Tea')), ws_keeper_article_new('propose_change', array('type' => 'record_new', 'action' => 'create', 'fields' => '{"form":12,"answers":{"title":"Tea"}}')));
	pg_assert_same(array('home' => 0, 'values' => array('title' => 'Tea', 'text' => 'Long ago')), ws_keeper_article_new('propose_page', array('title' => 'Tea', 'words' => array('a' => 'Long', 'b' => 'ago'))));
	pg_assert_same(null, ws_keeper_article_new('propose_record', array('type' => 'product_new', 'fields' => array('name' => 'Tea'))));
	pg_assert_same(null, ws_keeper_article_new('propose_change', array('type' => 'form', 'action' => 'update', 'id' => 3, 'fields' => '{"answers":{"title":"Tea"}}')), 'renewing the old one');
	pg_assert_same(null, ws_keeper_article_new('propose_record', array('type' => 'record_new', 'form' => 12, 'answers' => array())));
}

function test_site_keeper_articles_a_link_goes_to_content_in_the_articles_language()
{
	$at = function ($link) {
		return array(
			'/teas'     => array('language' => 'en', 'title' => 'Teas'),
			'/caylar'   => array('language' => 'tr', 'title' => 'Çaylar'),
			'/en/teas'  => array('language' => 'en', 'title' => 'Teas'),
			'/klein'    => array('language' => '', 'title' => 'K'),
			'/shop/tea' => array('language' => null, 'title' => ''),
		)[$link] ?? null;
	};
	$why = function ($link, $language) use ($at) {
		return ws_keeper_article_link($link, $language, $at);
	};

	pg_assert_same('', $why('/teas', 'en'));
	pg_assert_same('language', $why('/caylar', 'en'));
	pg_assert_same('language', $why('/teas', 'tr'));
	pg_assert_same('', $why('/en/teas', 'en'));
	pg_assert_same('', $why('/klein', 'en'), 'a page whose language is not told');
	pg_assert_same('', $why('/caylar', ''), 'an article whose language is not told');
	pg_assert_same('', $why('/shop/tea', 'en'), 'a product has one address for every language');
	pg_assert_same('unlisted', $why('/thank-you', 'en'), 'a page no visitor finds by itself');
}

// A post of the default design has its record in the query of its address.
function test_site_keeper_articles_a_post_named_by_its_code()
{
	pg_assert_same(array('blog-post?r=7E2A', 'blog-post'), ws_keeper_content_addresses('blog-post', 'r=7E2A'));
	pg_assert_same(array('blog-post?r=7E2A', 'blog-post'), ws_keeper_content_addresses('blog-post', 'utm_source=x&amp;r=7E2A'), 'as a text writes it');
	pg_assert_same(array('blog-post?r=7E2A%26b', 'blog-post'), ws_keeper_content_addresses('blog-post', 'r=7E2A%26b'));

	foreach (array('', 'page=2', 'r=', 'r[]=7E2A') as $query) {
		pg_assert_same(array('blog'), ws_keeper_content_addresses('blog', $query), $query);
	}

	$source = pg_test_function_source('ws_keeper_article_links_wrong');
	pg_assert_true(strpos($source, "ws_keeper_content_at(\$item, (string) parse_url(\$link, PHP_URL_QUERY))") !== false, 'the query is handed over');
}

function test_site_keeper_articles_stand_in_the_gates_place()
{
	$source = pg_test_function_source('ws_keeper_call_refused');
	pg_assert_true(strpos($source, 'ws_keeper_twin_refused($job, $name, $args)') !== false);
	pg_assert_true(strpos($source, 'ws_keeper_job_stop(') < strpos($source, 'ws_keeper_twin_refused('), 'a stopped run asks nothing more');
}

// The refusal of a second article names the first by its address; one of
// another hand by its number, while the run may still write by itself.
function test_site_keeper_articles_a_twin_is_named_without_another_hands_words()
{
	$named = pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir); define("PATH", "/shop/");
$clean = true;
function ws_keeper_run_clean($job) { return $GLOBALS["clean"]; }
function ws_keeper_texts_foreign($ids) { return array_intersect($ids, array(7)); }
function ws_keeper_words_foreign($kind, $ids) { return array_intersect($ids, array(9)); }
function ws_keeper_content_at($item, $query) { return array("blog/lamps" => array("form" => 7, "page" => 3), "blog/ours" => array("form" => 8, "page" => 9), "lamps" => array("form" => 0, "page" => 9))[$item . $query] ?? null; }
$source = substr(file_get_contents(PG_FUNCTIONS_DIR . "/includes/workspace/site_keeper_articles.php"), 5);
$at = strpos($source, "function ws_keeper_twin_named(");
eval(preg_replace("~require_once\\([^;]*\\);~", "", substr($source, $at, strpos($source, "\n}\n", $at) - $at) . "\n}"));
$site = "https://example.com/shop/";
$out = array(ws_keeper_twin_named(array(), $site . "blog/lamps"), ws_keeper_twin_named(array(), $site . "blog/ours"), ws_keeper_twin_named(array(), $site . "lamps"), ws_keeper_twin_named(array(), $site . "gone"));
$clean = false;
$out[] = ws_keeper_twin_named(array(), $site . "blog/lamps");
echo json_encode($out);
');
	pg_assert_same(array('<#form:7>', 'at https://example.com/shop/blog/ours', '<#page:9>', 'at https://example.com/shop/gone', 'at https://example.com/shop/blog/lamps'), $named);
}
