<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a mail of the Site keeper says of an article or a page it
 * published (includes/workspace/site_keeper_report_made.php): what happened
 * in the subject, the address on the site, where to undo it, the sources of
 * the permission's list alone, and no word of the run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

foreach (array('URL_SCHEME' => 'https://', 'HOSTNAME_SETTING' => 'example.test', 'PATH' => '/', 'SOFTWARE_DIRECTORY' => 'pinegrap', 'TIME_FORMAT' => 'twenty_four_hours', 'DATE_FORMAT' => 'day_month') as $pg_test_name => $pg_test_value) {
	if (!defined($pg_test_name)) {
		define($pg_test_name, $pg_test_value);
	}
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report_made.php');

function site_keeper_report_made_test_item($more = array())
{
	return $more + array('type' => 'form', 'id' => 5, 'where' => 'Blog', 'url' => 'https://a.test/blog/first', 'run' => 41, 'at' => 1767225600, 'sources' => array('news.example.org', 'example.com/feed'));
}

function test_site_keeper_report_made_sources_are_the_lists_own()
{
	$listed = array('https://news.example.org/', 'https://example.com/feed', 'https://quiet.example/');
	$read = array('https://news.example.org/2026/a?x=1', 'https://news.example.org/b', 'https://example.com/feed', 'https://stranger.example/order-now', array('x'), '');

	pg_assert_same(array('news.example.org', 'example.com/feed'), ws_keeper_made_sources($read, $listed), 'as a person listed them, once, and only those that were read');
	pg_assert_same(array(), ws_keeper_made_sources($read, array()));
	pg_assert_same(array(), ws_keeper_made_sources(null, $listed));
}

function test_site_keeper_report_made_says_what_happened()
{
	$parts = ws_keeper_made_parts(array(site_keeper_report_made_test_item()));

	pg_assert_same(1, count($parts));
	pg_assert_contains('Blog', $parts[0]['title']);
	pg_assert_contains('news.example.org, example.com/feed', implode("\n", $parts[0]['lines']));
	pg_assert_same(array('https://a.test/blog/first', ws_keeper_made_run_url(41)), array_column($parts[0]['links'], 'url'));
	pg_assert_contains('/site_keeper.php?run=41', $parts[0]['links'][1]['url']);

	// Not on the site any more, or with no run known: no link to nowhere.
	$parts = ws_keeper_made_parts(array(site_keeper_report_made_test_item(array('url' => '', 'run' => 0, 'sources' => array()))));
	pg_assert_same(array(), $parts[0]['links']);
	pg_assert_same(1, count($parts[0]['lines']), 'the time alone');

	pg_assert_same(ws_keeper_made_parts(array(site_keeper_report_made_test_item()))[0]['title'], ws_keeper_made_subject(array(site_keeper_report_made_test_item())));
	pg_assert_contains('2', ws_keeper_made_subject(array(site_keeper_report_made_test_item(), site_keeper_report_made_test_item(array('id' => 6)))));
	pg_assert_same('', ws_keeper_made_subject(array()));
}

function test_site_keeper_report_made_takes_publications_alone()
{
	$line = function ($code, $type, $id) { return array('code' => $code, 'type' => $type, 'id' => $id, 'count' => 1, 'about' => ''); };
	list($made, $rest) = ws_keeper_made_split(array($line('published', 'form', 5), $line('changed', 'form', 6), $line('published', 'page', 7), $line('published', 'product', 8), $line('published', 'form', 0), $line('published', 'form', 5)));

	pg_assert_same(array('form:5', 'page:7'), array_map(function ($one) { return $one['type'] . ':' . $one['id']; }, $made), 'each once');
	pg_assert_same(array(6, 8, 0), array_column($rest, 'id'));
}

// The words come from the record's address, the collection's name and the
// permission; a run's own answer, title and texts are asked nowhere.
function test_site_keeper_report_made_holds_no_word_of_the_run()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report_made.php');

	foreach (array('form_data', 'page_title', 'answer', 'summary', "'said'") as $word) {
		pg_assert_same(false, strpos(preg_replace('~/\*.*?\*/|//[^\n]*~s', '', $source), $word), $word);
	}

	$html = ws_keeper_report_html('T', ws_keeper_made_parts(array(site_keeper_report_made_test_item(array('where' => '<b>Blog</b>', 'url' => 'https://a.test/x"y')))), false);
	pg_assert_same(false, strpos($html, '<b>Blog'));
	pg_assert_same(false, strpos($html, 'x"y'));
}
