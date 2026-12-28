<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the administrators are told of a permission of the Site
 * keeper that stands (includes/workspace/site_keeper_watch.php): who gave the
 * design of pages and may not design them now, a template or a folder that is
 * gone, one mail for each matter.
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
require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_page.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function &site_keeper_watch_test_site()
{
	static $site = array();

	return $site;
}

function site_keeper_watch_test_send($keeper, $now)
{
	static $made = false;

	if (!$made) {
		$made = true;
		eval('namespace PgKeeperWatchTest; ' . preg_replace(array('/^<\?php/', '/^\s*require_once\([^;]*\);$/m'), '', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_watch.php')) . '
			const EMAIL_ADDRESS = "site@example.com";
			const WS_KEEPER_TOLD_ROW = "told";
			const WS_KEEPER_REPORT_RETRY = 3600;
			function site() { return \site_keeper_watch_test_site(); }
			function ws_ai_viewer($id) { return site()["people"][$id] ?? null; }
			function ws_keeper_page_template_why($id) { return site()["page"] ?? ""; }
			function ws_keeper_page_folder_open($id) { return !isset(site()["folder"]); }
			function ws_keeper_told($id) { $text = (string) (site()["told"] ?? ""); return array("text" => $text, "told" => array("keeper" => 1) + (json_decode($text, true) ?: array()) + array("summary" => 5, "retry" => 0)); }
			function pg_config_text_claim($row, $was, $text) { $site = &\site_keeper_watch_test_site(); if (!empty($site["beaten"]) || ((string) ($site["told"] ?? "") !== $was)) { return false; } $site["told"] = $text; return true; }
			function ws_site_keeper_administrators() { return site()["admins"] ?? array(1); }
			function db_values($sql) { return array("one@example.com"); }
			function pg_staff_lang($build) { return $build(); }
			function ws_keeper_report_site() { return "Site"; }
			function ws_keeper_report_html($title, $parts, $trial) { return implode("|", $parts[0]["lines"]); }
			function email($mail) { $site = &\site_keeper_watch_test_site(); $site["mails"][] = $mail["body"]; return empty($site["refuses"]); }
		');
	}

	return \PgKeeperWatchTest\ws_keeper_watch_mail($keeper, $now)['why'];
}

function site_keeper_watch_test_keeper($duties, $given, $rev = 1)
{
	$plan = ws_keeper_plan(array('v' => 1, 'assistant' => 'ai', 'report_to' => array('one@example.com'), 'report_channel' => 5, 'duties' => $duties));

	return array('id' => 1, 'living' => true, 'state' => 'set_up', 'allowed_by' => 1, 'allowed_at' => 5, 'permission' => array('v' => 1, 'rev' => $rev, 'allowed' => $plan, 'given' => $given));
}

function site_keeper_watch_test_duty($key, $areas, $more = array())
{
	return $more + array('key' => $key, 'name' => 'Duty ' . $key, 'text' => 'Do it', 'can' => true, 'areas' => $areas, 'wakes' => array(array('type' => 'at', 'repeat' => 'daily')));
}

function site_keeper_watch_test_pages()
{
	return array(site_keeper_watch_test_duty('a', array('page_new' => 'apply'), array('template' => 10, 'scope' => array('page_new' => array('folder' => 3)))), site_keeper_watch_test_duty('b', array('page_design' => 'apply'), array('ready' => 'mend')));
}

function test_site_keeper_watch_one_mail_when_a_giver_loses_the_right()
{
	$site = &site_keeper_watch_test_site();
	$given = array('a|level|page_new' => 1, 'a|template|10' => 1, 'b|level|page_design' => 1, 'b|text|' => 2);
	$keeper = site_keeper_watch_test_keeper(site_keeper_watch_test_pages(), $given);
	$site = array('people' => array(1 => array('id' => 1, 'role' => 1), 2 => array('id' => 2, 'role' => 2)), 'mails' => array());

	pg_assert_same('not_due', site_keeper_watch_test_send($keeper, 1000), 'who holds the right; a part that takes none is not asked');

	$site['people'][1]['role'] = 2;
	pg_assert_same('', site_keeper_watch_test_send($keeper, 1000));
	pg_assert_same(1, count($site['mails']));
	pg_assert_same(1, substr_count($site['mails'][0] . '|', '|'), 'one person is one sentence, however much they gave');
	pg_assert_same(5, json_decode($site['told'], true)['summary'], 'what else was told stays');
	pg_assert_same('not_due', site_keeper_watch_test_send($keeper, 1000 + 86400 * 40), 'never again for the same permission');

	$site['people'][1] = null;
	pg_assert_same('not_due', site_keeper_watch_test_send($keeper, 5000));
	pg_assert_same('', site_keeper_watch_test_send(array('permission' => array('rev' => 2) + $keeper['permission']) + $keeper, 6000), 'a permission given anew is told of anew, a closed account too');
}

function test_site_keeper_watch_the_words_of_pages_have_a_giver_too()
{
	$site = &site_keeper_watch_test_site();
	$keeper = site_keeper_watch_test_keeper(array(site_keeper_watch_test_duty('c', array('page_text' => 'apply'))), array('c|level|page_text' => 1));
	$site = array('people' => array(1 => array('id' => 1, 'role' => 1)), 'mails' => array());

	pg_assert_same('not_due', site_keeper_watch_test_send($keeper, 1000));
	$site['people'][1]['role'] = 2;
	pg_assert_same('', site_keeper_watch_test_send($keeper, 1000));
	pg_assert_same('not_due', site_keeper_watch_test_send($keeper, 1000 + 86400), 'one mail');
}

function test_site_keeper_watch_a_template_or_folder_that_is_gone()
{
	$site = &site_keeper_watch_test_site();
	$keeper = site_keeper_watch_test_keeper(site_keeper_watch_test_pages(), array('a|level|page_new' => 1, 'a|template|10' => 1));
	$site = array('people' => array(1 => array('id' => 1, 'role' => 1)), 'mails' => array(), 'page' => 'gone');

	pg_assert_same('', site_keeper_watch_test_send($keeper, 1000));
	pg_assert_same('not_due', site_keeper_watch_test_send($keeper, 90000));
	$site['folder'] = 'gone';
	pg_assert_same('', site_keeper_watch_test_send($keeper, 90000));
	pg_assert_same(2, count($site['mails']));
	pg_assert_contains('Duty a', $site['mails'][1]);
	pg_assert_same(0, substr_count($site['mails'][1], '|'), 'what was told is not told with it');

	$site['page'] = 'gone';
	pg_assert_same('not_due', site_keeper_watch_test_send(site_keeper_watch_test_keeper(array(site_keeper_watch_test_duty('c', array('page_text' => 'apply'))), array('c|level|page_text' => 1)), 1000), 'a duty that makes no page');
}

function test_site_keeper_watch_sends_nothing_twice_and_tries_again()
{
	$site = &site_keeper_watch_test_site();
	$keeper = site_keeper_watch_test_keeper(site_keeper_watch_test_pages(), array('a|level|page_new' => 1, 'a|template|10' => 1));
	$start = array('people' => array(), 'mails' => array());

	$site = array('refuses' => true) + $start;
	pg_assert_same('failed', site_keeper_watch_test_send($keeper, 1000));
	$site['refuses'] = false;
	pg_assert_same('not_due', site_keeper_watch_test_send($keeper, 1000 + 3599), 'not before an hour');
	pg_assert_same('', site_keeper_watch_test_send($keeper, 1000 + 3600));
	pg_assert_same('not_due', site_keeper_watch_test_send($keeper, 1000 + 9000));

	$site = array('beaten' => true) + $start;
	pg_assert_same('told', site_keeper_watch_test_send($keeper, 1000), 'another job was first');
	$site = array('admins' => array()) + $start;
	pg_assert_same('no_address', site_keeper_watch_test_send($keeper, 1000));
	pg_assert_same('', (string) ($site['told'] ?? ''), 'and it stays untold');

	foreach (array(array('living' => false), array('state' => 'paused'), array('allowed_at' => 0)) as $change) {
		$site = $start;
		pg_assert_same('not_due', site_keeper_watch_test_send($change + $keeper, 1000));
		pg_assert_same(array(), $site['mails']);
	}
}
