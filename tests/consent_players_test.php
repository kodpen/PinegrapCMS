<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tags the cookie notice holds on the finished page and for
 * the players of known services that wait by themselves
 * (includes/fn/consent_players.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function consent_players_test_frame($src, $more = '')
{
	return '<iframe' . $more . ' src="' . h($src) . '"></iframe>';
}

// A page region is filled in after the notice took its place: a marked
// script in it ran before any answer and the notice did not name it.
function test_consent_players_region_filled_in_later_is_held_and_listed()
{
	$page = pg_consent_place('<html><head></head><body><main><pregion></pregion></main><script src="/a.js"></script></body></html>', array());
	$page = str_replace('<pregion></pregion>', '<script data-pg-consent="marketing" data-pg-consent-name="RegionPixel" src="https://pixel.test/p.js"></script>', $page);
	$result = pg_consent_finish($page, array());

	pg_assert_contains('type="text/plain" data-pg-consent="marketing" data-pg-consent-name="RegionPixel" data-pg-src=', $result, 'held');
	pg_assert_contains('<strong>RegionPixel</strong>', $result, 'listed');
	pg_assert_true(strpos($result, '/a.js') < strpos($result, 'id="pg-cc"'), 'the notice keeps its place');
	pg_assert_false(strpos($result, pg_consent_marker()) !== false, 'the marker is gone');
	pg_assert_same($result, pg_consent_finish($result, array()), 'a second time changes nothing');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');
	pg_assert_same(1, preg_match('/\$content = pg_consent_finish\(\$content\);\s+return \$content;\s+\}\s*$/', $source), 'the last thing done to the page');
}

function test_consent_players_page_without_a_notice_is_left_alone()
{
	$page = '<body>' . consent_players_test_frame('https://www.youtube.com/embed/x') . '<!--pg-consent-notice--></body>';

	pg_assert_same($page, pg_consent_finish($page, array()));
	pg_assert_same(1, preg_match('/^<!--pg-consent-[0-9a-f]{32}-->$/', pg_consent_marker()), 'no text can stand for the marker');
}

function test_consent_players_walk_leaves_text_as_written()
{
	$frame = consent_players_test_frame('https://www.youtube.com/embed/x', ' data-pg-consent="marketing"');
	$plain = consent_players_test_frame('https://www.youtube.com/embed/x');

	foreach (array('<!-- %s -->', '<script>var a = \'%s\';</script>', '<script type="application/ld+json">{"embed":"%s"}</script>', '<textarea rows="2">%s</textarea>', '<noscript>%s</noscript>', '<template><p>%s</p></template>', '<template><template>a</template>%s</template>', '<style>/* %s */</style>') as $around) {
		foreach (array($frame, $plain) as $tag) {
			$html = '<p>a</p>' . sprintf($around, $tag) . '<p>b</p>';
			pg_assert_same($html, pg_consent_hold_players(pg_consent_hold_marked($html), array()), $around);
		}

		pg_assert_contains('data-pg-player="youtube"', pg_consent_hold_players(sprintf($around, 'x') . $plain, array()), 'the player after it waits: ' . $around);
	}
}

function test_consent_players_known_services()
{
	$cases = array(
		'https://www.youtube.com/embed/abc' => 'youtube', '//www.youtube.com/embed/abc' => 'youtube', 'https://www.youtube-nocookie.com/embed/abc' => 'youtube',
		' HTTPS://YouTube.com/embed/abc' => 'youtube', 'https://player.vimeo.com/video/12?h=ab' => 'vimeo',
		'https://notyoutube.com/embed/abc' => '', 'https://youtube.com.evil.test/x' => '', 'https://maps.google.com/?q=youtube.com' => '', '/video/youtube.com' => '', '' => '',
	);

	foreach ($cases as $url => $service) {
		pg_assert_same($service, pg_consent_player_service($url), $url);
	}

	pg_assert_same('https://www.youtube.com/watch?v=abc-1_', pg_consent_player_page('youtube', '//www.youtube-nocookie.com/embed/abc-1_?rel=0'));
	pg_assert_same('https://www.youtube.com/playlist?list=PL1', pg_consent_player_page('youtube', 'https://www.youtube.com/embed/videoseries?list=PL1'));
	pg_assert_same('https://vimeo.com/12/ab', pg_consent_player_page('vimeo', 'https://player.vimeo.com/video/12?h=ab'));
	pg_assert_same('https://vimeo.com/', pg_consent_player_page('vimeo', 'https://player.vimeo.com/'));
}

function test_consent_players_wait_with_a_box()
{
	$held = pg_consent_hold_players(consent_players_test_frame('https://www.youtube.com/embed/abc?a=1&b=2', ' class="v" width="560" sandbox="allow-scripts" allow="fullscreen"'), array('analytics' => true));

	pg_assert_false((bool) preg_match('/\ssrc=/', $held), 'no address the browser opens');
	pg_assert_contains(' data-pg-src="https://www.youtube.com/embed/abc?a=1&amp;b=2"', $held, 'kept for later');
	pg_assert_contains(' class="v" width="560" data-pg-sandbox="allow-scripts" allow="fullscreen"', $held, 'the rest stays');
	pg_assert_contains('data-pg-consent="marketing"', $held);
	pg_assert_same(1, preg_match('/ srcdoc="([^"]*)"/', $held, $match));

	$box = html_entity_decode($match[1], ENT_QUOTES, 'UTF-8');

	pg_assert_contains(lang('This video is loaded from YouTube.'), $box);
	pg_assert_contains('<button type="button" hidden>' . lang('Play the video') . '</button>', $box);
	pg_assert_contains('href="https://www.youtube.com/watch?v=abc" target="_blank" rel="noopener noreferrer"', $box, 'without scripts');
	pg_assert_false((bool) preg_match('~(?:src|<link[^>]*href)="(?:https?:)?//~', $box), 'nothing is asked of the service');
	pg_assert_same($held, pg_consent_hold_players(pg_consent_hold_marked($held), array()), 'a second time changes nothing');
}

function test_consent_players_allowed_marked_and_other_frames_stay()
{
	$youtube = consent_players_test_frame('https://www.youtube.com/embed/abc');
	$vimeo = consent_players_test_frame('https://player.vimeo.com/video/1');

	pg_assert_same($youtube, pg_consent_hold_players($youtube, array('marketing' => true)));
	pg_assert_same($vimeo, pg_consent_hold_players($vimeo, array('analytics' => true)), 'Vimeo measures views');
	pg_assert_contains('data-pg-player="vimeo"', pg_consent_hold_players($vimeo, array('marketing' => true)));

	$other = consent_players_test_frame('https://maps.example.com/x');
	pg_assert_same($other, pg_consent_hold_players($other, array()));

	$marked = pg_consent_hold_marked(consent_players_test_frame('https://www.youtube.com/embed/abc', ' data-pg-consent="analytics"'));
	pg_assert_same($marked, pg_consent_hold_players($marked, array()), 'its author\'s mark decides');
	pg_assert_false(strpos($marked, 'srcdoc') !== false, 'and it gets no box');
}

function test_consent_players_background_gets_no_box()
{
	foreach (array('https://player.vimeo.com/video/1?background=1', 'https://www.youtube.com/embed/a?autoplay=1&mute=1&controls=0', 'https://player.vimeo.com/video/1?autoplay=1&muted=1&controls=0') as $url) {
		$held = pg_consent_hold_players(consent_players_test_frame($url), array());
		pg_assert_contains('data-pg-src=', $held, $url);
		pg_assert_false(strpos($held, 'srcdoc') !== false, $url);
	}

	pg_assert_false(pg_consent_player_background('https://www.youtube.com/embed/a?autoplay=1&mute=1'), 'one with controls has its box');
	pg_assert_false(pg_consent_player_background('https://www.youtube.com/embed/a?background[]=1'), 'a list is no value');
}

function test_consent_players_are_listed_once_by_service()
{
	$page = consent_players_test_frame('https://player.vimeo.com/video/1') . consent_players_test_frame('https://www.youtube.com/embed/a') . consent_players_test_frame('https://www.youtube.com/embed/b');

	pg_assert_same(array('youtube', 'vimeo'), pg_consent_page_players($page), 'allowed ones too');
	pg_assert_same(array('youtube', 'vimeo'), pg_consent_page_players(pg_consent_hold_players($page, array())), 'held');
	pg_assert_same(array('analytics' => array(), 'marketing' => array()), pg_consent_page_services(pg_consent_hold_players($page, array())), 'not as a service the site added');
	pg_assert_false(pg_consent_players_on(), 'off without the notice');
}

function test_consent_players_setting_is_written()
{
	$read = function ($file) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	};

	pg_assert_contains("pg_config_text_save(pg_consent_players_setting_name(), (post_value('cookie_consent_players') == '1') ? '1' : '')", $read('includes/settings/privacy.save.php'));
	pg_assert_same(1, preg_match("/case 'new_site_mark':\s+pg_install_players_wait_write\(\);/", $read('includes/fn/install_owed.php')), 'a new site starts with it on');
	pg_assert_contains(h(lang('It is off now: players load, and set their cookies, before the visitor answers.')), pg_privacy_cookie_players_help(true, false));
	pg_assert_same(pg_privacy_cookie_players_help(true, true), pg_privacy_cookie_players_help(false, false), 'nothing to warn of without the notice');
}
