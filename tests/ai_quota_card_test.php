<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the licence card shows beside Pinegrap AI's count of the day
 * (includes/workspace/ai_quota_card.php): the advisor, the campaigns with the
 * licence's own allowance, and the Site keeper's extra allowance.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_quota_card.php');

// A campaign as it is kept.
function ai_quota_card_test_campaign($overrides = array())
{
	return array_merge(array(
		'id'         => 1,
		'multiplier' => 5,
		'applies_to' => 'all',
		'starts_on'  => '2026-12-30',
		'ends_on'    => '2027-01-19',
		'title'      => array('tr' => 'Kampanya', 'en' => 'Campaign'),
		'terms'      => array('tr' => 'Kosullar', 'en' => 'Terms of it'),
	), $overrides);
}

// The view of a kept counter with the given fields beside the day's count.
function ai_quota_card_test_view($more, $now = 1000)
{
	return pg_ai_quota_view(array('enabled' => true, 'limit' => 5000, 'used' => 1200, 'resets_at' => 2000, 'checked' => 900) + $more, $now);
}

function test_ai_quota_card_without_the_fields_is_as_before()
{
	$view = ai_quota_card_test_view(array());

	pg_assert_same(array('used', 'limit', 'percent', 'tone', 'resets_at', 'used_cached'), array_keys($view), 'no part of its own');
	$html = pg_ai_quota_card_html($view);
	pg_assert_same(false, strpos($html, 'pg-lic-campaigns'), 'no campaign');
	pg_assert_same(false, strpos($html, h(lang('Advisor today'))), 'no advisor');

	// No campaign in force: the own allowance is the day's limit itself.
	$view = ai_quota_card_test_view(array('base_daily_tokens' => 5000, 'campaigns' => array()));
	pg_assert_false(isset($view['base_daily_tokens']), 'the own allowance needs a campaign');
	pg_assert_same($html, pg_ai_quota_card_html($view), 'the card with none is the same');
}

function test_ai_quota_card_advisor()
{
	$view = ai_quota_card_test_view(array('advisor_tokens' => 1234));
	pg_assert_same(array('tokens' => 1234, 'limited' => false, 'percent' => 0, 'tone' => 'success'), $view['advisor'], 'no limit named');
	$html = pg_ai_quota_card_html($view);
	pg_assert_contains(h(lang('Advisor today')), $html, 'its name');
	pg_assert_contains(h(pg_ai_quota_advisor_line($view['advisor'])), $html, 'its tokens');
	pg_assert_same(1, substr_count($html, 'role="progressbar"'), 'only the day\'s bar');

	$view = ai_quota_card_test_view(array('advisor_tokens' => 1234, 'advisor_daily' => 20, 'advisor_used' => 17));
	pg_assert_same(array(85, 'warning'), array($view['advisor']['percent'], $view['advisor']['tone']), 'amber from 80%');
	pg_assert_same(2, substr_count(pg_ai_quota_card_html($view), 'role="progressbar"'), 'a bar of its own');

	$view = ai_quota_card_test_view(array('advisor_tokens' => 1234, 'advisor_daily' => 20, 'advisor_used' => 20));
	pg_assert_same('danger', $view['advisor']['tone'], 'red at the limit');

	pg_assert_false(ai_quota_card_test_view(array('advisor_tokens' => 5, 'advisor_daily' => 20))['advisor']['limited'], 'a limit without its use draws no bar');
	pg_assert_false(isset(ai_quota_card_test_view(array('advisor_daily' => 20, 'advisor_used' => 3))['advisor']), 'no tokens, no line');
}

function test_ai_quota_card_day_ended()
{
	$view = ai_quota_card_test_view(array('advisor_tokens' => 9, 'advisor_daily' => 2, 'advisor_used' => 2,
		'site_keeper' => array('extra_tokens' => 700, 'extra_used' => 600)), 2000);

	pg_assert_same(array('tokens' => 0, 'limited' => true, 'percent' => 0, 'tone' => 'success'), $view['advisor'], 'the advisor starts again');
	pg_assert_same(array('extra_tokens' => 700, 'extra_used' => 0), $view['site_keeper'], 'the extra allowance starts again');
}

function test_ai_quota_card_campaign_rows()
{
	$view = ai_quota_card_test_view(array('base_daily_tokens' => 1000, 'campaigns' => array(
		ai_quota_card_test_campaign(),
		ai_quota_card_test_campaign(array('id' => 2, 'applies_to' => 'site_keeper', 'ends_on' => null, 'title' => array('tr' => '', 'en' => 'For the keeper'), 'terms' => array('tr' => '', 'en' => ''))),
	), 'site_keeper' => array('extra_tokens' => 700, 'extra_used' => 60)));
	$html = pg_ai_quota_campaigns_html($view, 'tr');

	pg_assert_same(4, substr_count($html, 'role="listitem"'), 'own allowance, two campaigns, the extra');
	pg_assert_contains(h(lang('Licence\'s own allowance')), $html, 'the own allowance');
	pg_assert_contains(h(pg_ai_quota_line(array('used' => 60, 'limit' => 700))), $html, 'the extra used of the whole');
	pg_assert_contains('Kosullar', $html, 'Turkish terms');
	pg_assert_contains('For the keeper', $html, 'English where the Turkish is empty');
	pg_assert_same(1, substr_count($html, 'pg-pill'), 'the badge on the keeper\'s alone');
	pg_assert_same(1, substr_count($html, h(pg_ai_campaign_until('2027-01-19'))), 'no end, no day');
	pg_assert_contains('Terms of it', pg_ai_quota_campaigns_html($view, 'de'), 'English on every other panel');
	pg_assert_same('', pg_ai_quota_campaigns_html(ai_quota_card_test_view(array()), 'tr'), 'nothing to show');
}

function test_ai_quota_card_language_falls_back()
{
	pg_assert_same('T', pg_ai_campaign_said(array('tr' => 'T', 'en' => 'E'), 'tr'), 'Turkish');
	pg_assert_same('E', pg_ai_campaign_said(array('tr' => 'T', 'en' => 'E'), 'en'), 'English');
	pg_assert_same('T', pg_ai_campaign_said(array('tr' => 'T', 'en' => ''), 'en'), 'Turkish where the English is empty');
	pg_assert_same('', pg_ai_campaign_said(array(), 'tr'), 'neither');
}

function test_ai_quota_card_until_in_the_site_order()
{
	$said = function ($day) {
		return lang(array('string' => 'until {var:1}', 'vars' => $day));
	};

	pg_assert_same($said(date(pg_short_time_pattern('date', 'day_month'), mktime(12, 0, 0, 1, 19, 2027))), pg_ai_campaign_until('2027-01-19', 'day_month'), 'day first');
	pg_assert_same($said('01/19/2027'), pg_ai_campaign_until('2027-01-19', 'month_day'), 'month first');
	pg_assert_same('', pg_ai_campaign_until(null, 'day_month'), 'no end');
	pg_assert_same('', pg_ai_campaign_until('soon', 'day_month'), 'not a day');
}

function test_ai_quota_card_prints_the_texts_as_letters()
{
	$bad = '<img src=x onerror="alert(1)">';
	$view = ai_quota_card_test_view(array('campaigns' => array(ai_quota_card_test_campaign(array(
		'title' => array('tr' => $bad, 'en' => $bad), 'terms' => array('tr' => $bad . ' https://example.com', 'en' => $bad))))));
	$html = pg_ai_quota_campaigns_html($view, 'tr');

	pg_assert_same(false, strpos($html, '<img'), 'no tag of it');
	pg_assert_same(2, substr_count($html, h($bad)), 'escaped in the title and the terms');
	pg_assert_same(false, strpos($html, '<a '), 'an address is no link');
}

function test_ai_quota_campaign_name_and_the_others()
{
	pg_assert_same(null, pg_ai_quota_campaign(null, 'tr'), 'nothing known');
	pg_assert_same(null, pg_ai_quota_campaign(ai_quota_card_test_view(array()), 'tr'), 'an answer without the fields');
	pg_assert_same(null, pg_ai_quota_campaign(ai_quota_card_test_view(array('campaigns' => array())), 'tr'), 'no campaign in force');

	$one = ai_quota_card_test_campaign();
	$view = ai_quota_card_test_view(array('campaigns' => array($one)));
	pg_assert_same(array('name' => 'Kampanya', 'more' => 0, 'label' => 'Kampanya', 'ids' => array('1')), pg_ai_quota_campaign($view, 'tr'), 'one, Turkish');
	pg_assert_same('Campaign', pg_ai_quota_campaign($view, 'de')['name'], 'English on every other panel');
	pg_assert_same(false, strpos(pg_ai_quota_campaign_pill_html(pg_ai_quota_campaign($view, 'tr')), 'pg-lic-more'), 'one alone has no "+N"');

	$first = ai_quota_card_test_campaign(array('id' => 'a-7', 'title' => array('tr' => '', 'en' => 'First')));
	$three = pg_ai_quota_campaign(ai_quota_card_test_view(array('campaigns' => array($first, $one, $one))), 'tr');
	pg_assert_same(array('First', 2, 'First +2', array('a-7', '1', '1')), array_values($three), 'the first one, English where the Turkish is empty, and two more');
	pg_assert_contains('>+2<', pg_ai_quota_campaign_pill_html($three), '"+N" on the row');
}

function test_ai_quota_campaign_pill_prints_letters()
{
	$bad = '"><img src=x onerror=\'alert(1)\'>';
	$html = pg_ai_quota_campaign_pill_html(array('name' => $bad, 'more' => 0));

	pg_assert_same(false, strpos($html, '<img'), 'no tag of it');
	pg_assert_contains(h($bad), $html, 'its letters');
}

// The kept answer names the campaign's last day: from the day after, by the
// vendor's calendar, an old answer shows neither it nor its allowance.
function test_ai_quota_card_ended_campaign_is_gone()
{
	$last = strtotime('2027-01-19T20:59:59Z');
	$kept = array(
		'enabled' => true, 'limit' => 5000, 'used' => 1200, 'resets_at' => $last + 1, 'checked' => $last - 3600,
		'base_daily_tokens' => 1000, 'site_keeper' => array('extra_tokens' => 700, 'extra_used' => 60),
		'campaigns' => array(ai_quota_card_test_campaign(), ai_quota_card_test_campaign(array('id' => 2, 'applies_to' => 'site_keeper', 'ends_on' => null))),
	);

	$view = pg_ai_quota_view($kept, $last);
	pg_assert_same(array(2, 5000), array(count($view['campaigns']), $view['limit']), 'its last day is in it');

	$view = pg_ai_quota_view($kept, $last + 1);
	pg_assert_same(array(2), array_column($view['campaigns'], 'id'), 'the one with no end stays, first in the list');
	pg_assert_same(1000, $view['limit'], 'the day is the licence\'s own again');
	pg_assert_same(700, $view['site_keeper']['extra_tokens'], 'the keeper\'s own campaign goes on');

	$kept['campaigns'][1]['ends_on'] = '2027-01-18';
	$kept['checked'] -= 86400;
	$view = pg_ai_quota_view($kept, $last);
	pg_assert_same(array(1), array_column($view['campaigns'], 'id'), 'the keeper\'s ended first');
	pg_assert_same(array(5000, false), array($view['limit'], isset($view['site_keeper'])), 'its extra allowance goes with it, the day stays');

	$view = pg_ai_quota_view($kept, $last + 1);
	pg_assert_same(null, pg_ai_quota_campaign($view, 'tr'), 'none left: the gem is a gem again');
	pg_assert_same('', pg_ai_quota_campaigns_html($view, 'tr'), 'and the card has no rows of it');

	// An answer read after the last day that still names it is the vendor's word.
	$kept['checked'] = $last + 60;
	pg_assert_same(array(2, 5000), array(count(pg_ai_quota_view($kept, $last + 120)['campaigns']), pg_ai_quota_view($kept, $last + 120)['limit']), 'an extended campaign');

	unset($kept['base_daily_tokens']);
	$kept['checked'] = $last - 3600;
	pg_assert_same(5000, pg_ai_quota_view($kept, $last + 1)['limit'], 'the own allowance not known: the figure stays');
}
