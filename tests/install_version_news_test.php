<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The upgrade screen's line for each version and the zone its times are
 * written in (includes/fn/install_version_news.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once PG_FUNCTIONS_DIR . '/includes/fn/install_version_news.php';

function test_install_version_news_names_every_version_that_added_something()
{
	$texts = pg_install_version_news_texts();
	$missing = array();
	$seen = 0;

	foreach (pg_changelog_sections() as $section) {
		$tags = array_map(function ($entry) {
			return strtoupper((string) reset($entry['tags']));
		}, $section['entries']);

		if (!in_array('NEW', $tags, true)) {
			continue;
		}

		$seen++;

		if (!isset($texts[trim(explode('/', $section['version'])[0])])) {
			$missing[] = $section['version'];
		}
	}

	pg_assert_true($seen > 20, 'the changelog was read');
	pg_assert_same(array(), $missing, 'versions with a [NEW] line and no sentence in pg_install_version_news_texts()');
}

function test_install_version_news_is_translated()
{
	foreach (array('tr', 'de', 'es', 'fr') as $language) {
		$words = array();

		foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/' . $language . '/*.json') as $file) {
			$words += (array) json_decode((string) file_get_contents($file), true);
		}

		foreach (pg_install_version_news_texts() + array('' => pg_install_version_news('0')) as $version => $text) {
			pg_assert_true(isset($words[$text]) && ($words[$text] !== $text), $language . ' ' . $version);
		}
	}
}

function test_install_version_news_reads_a_shared_heading()
{
	$texts = pg_install_version_news_texts();

	pg_assert_same($texts['2026.4.9'], pg_install_version_news('2026.4.9'));
	pg_assert_same($texts['2026.1.21'], pg_install_version_news('2026.1.21 / 2026.1.22'));
	pg_assert_same('Miscellaneous bug fixes and improvements.', pg_install_version_news('2026.3.8'));
}

function test_install_version_news_screen_prints_no_changelog_text()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_contains('h(pg_install_version_news($changelog_section[\'version\']))', $page);
	pg_assert_true(strpos($page, 'get_install_short_text($changelog_section') === false, 'the English lines stay in the file');
}

function test_install_version_news_zone_is_the_persons_then_the_sites()
{
	pg_assert_same('Europe/Istanbul', pg_install_zone_pick('Europe/Istanbul', 'America/New_York'));
	pg_assert_same('America/New_York', pg_install_zone_pick('', 'America/New_York'));
	pg_assert_same('America/New_York', pg_install_zone_pick(false, 'America/New_York'), 'a database without the person\'s column');
	pg_assert_same('America/New_York', pg_install_zone_pick('Nowhere/Land', 'America/New_York'), 'a name this PHP does not know');
	pg_assert_same('', pg_install_zone_pick(false, false), 'the server\'s zone');
	pg_assert_same('', pg_install_zone(), 'no connection, no question to the database');
}

function test_install_version_news_running_upgrade_time_follows_the_zone()
{
	$runner = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/runner.php');

	pg_assert_contains('pg_install_short_time_text((int) $marker[\'started\'])', $runner);
}
