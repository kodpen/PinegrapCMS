<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a newer Pinegrap AI gateway tells beside the day's count, as the
 * licence card and the Pinegrap AI settings row show it: the advisor's tokens
 * of the day, the licence's own allowance with the campaigns in force on top
 * of it, and the Site keeper's extra allowance. Read from the kept counter
 * (includes/fn/ai_quota.php). Loaded only for a counter that holds one of
 * them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The counter without the campaigns that ended since it was read. A campaign
 * runs to the end of its last day on the vendor's calendar, in Istanbul. With
 * the last one for all, the day's limit is the licence's own again; with the
 * last one for the Site keeper, its extra allowance ends. An answer read after
 * that day which still names the campaign is the vendor's word. Pure.
 *
 * @param array $quota pg_ai_quota()
 * @param int   $now
 * @return array the same shape
 */
function pg_ai_quota_campaigns_now($quota, $now)
{
    $day = function ($time) {
        return (new DateTime('@' . (int) $time))->setTimezone(new DateTimeZone('Europe/Istanbul'))->format('Y-m-d');
    };
    $read = $day($quota['checked']);
    $today = $day($now);
    $runs = array();
    $ended = array();

    foreach ($quota['campaigns'] as $campaign) {
        $last = $campaign['ends_on'];

        if (($last !== null) && ($last >= $read) && ($last < $today)) {
            $ended[] = $campaign['applies_to'];
        } else {
            $runs[] = $campaign;
        }
    }

    $left = array_column($runs, 'applies_to');
    $quota['campaigns'] = $runs;

    if (in_array('all', $ended, true) && !in_array('all', $left, true) && isset($quota['base_daily_tokens'])) {
        $quota['limit'] = (int) $quota['base_daily_tokens'];
    }

    if (in_array('site_keeper', $ended, true) && !in_array('site_keeper', $left, true)) {
        unset($quota['site_keeper']);
    }

    return $quota;
}

/**
 * The parts of the view beside the day's count; a part the gateway did not
 * send is left out. The counts of a day that has ended are 0. The advisor's
 * share comes from advisor_used and advisor_daily, which are not in tokens
 * by the gateway's word, so neither is printed. Pure.
 *
 * @param array $quota pg_ai_quota()
 * @param bool  $ended whether the counter's day has ended
 * @return array advisor (tokens, limited, percent, tone), base_daily_tokens
 *               (only with campaigns), campaigns, site_keeper
 */
function pg_ai_quota_view_more($quota, $ended)
{
    $out = array();

    if (isset($quota['advisor_tokens'])) {
        $limit = isset($quota['advisor_used']) ? (int) ($quota['advisor_daily'] ?? 0) : 0;
        $out['advisor'] = array('tokens' => $ended ? 0 : (int) $quota['advisor_tokens'], 'limited' => ($limit > 0))
            + pg_ai_quota_share($ended ? 0 : (int) ($quota['advisor_used'] ?? 0), $limit);
    }

    if (!empty($quota['campaigns'])) {
        $out['campaigns'] = $quota['campaigns'];

        if ((int) ($quota['base_daily_tokens'] ?? 0) > 0) {
            $out['base_daily_tokens'] = (int) $quota['base_daily_tokens'];
        }
    }

    if (isset($quota['site_keeper'])) {
        $out['site_keeper'] = array(
            'extra_tokens' => (int) $quota['site_keeper']['extra_tokens'],
            'extra_used'   => $ended ? 0 : (int) $quota['site_keeper']['extra_used'],
        );
    }

    return $out;
}

/**
 * A campaign's text in the panel's language: Turkish on a Turkish panel,
 * English on every other, the other one where that is empty. Pure.
 *
 * @param array  $text     tr, en
 * @param string $language the panel's language
 * @return string plain text of the gateway, to be escaped
 */
function pg_ai_campaign_said($text, $language)
{
    $first = ($language === 'tr') ? 'tr' : 'en';
    $other = ($first === 'tr') ? 'en' : 'tr';

    return (string) ((($text[$first] ?? '') !== '') ? $text[$first] : ($text[$other] ?? ''));
}

/**
 * A campaign's last day in the site's date order. It is the vendor's calendar
 * day, so it is never moved to the site's time zone. Pure but for lang().
 *
 * @param string|null $day         Y-m-d
 * @param string|null $date_format DATE_FORMAT when null
 * @return string plain text, '' for a campaign with no end
 */
function pg_ai_campaign_until($day, $date_format = null)
{
    $date = is_string($day) ? DateTime::createFromFormat('!Y-m-d', $day) : false;

    return $date ? lang(array('string' => 'until {var:1}', 'vars' => $date->format(pg_short_time_pattern('date', $date_format)))) : '';
}

/**
 * The advisor's tokens of the day in words. Pure but for lang() and the
 * number separators.
 *
 * @param array $advisor the advisor part of the view
 * @return string plain text
 */
function pg_ai_quota_advisor_line($advisor)
{
    return lang(array('string' => '{var:1} tokens', 'vars' => pg_ai_quota_number($advisor['tokens'])));
}

/**
 * The campaigns and the extra allowance under the card's figures, as rows of
 * a list: the licence's own allowance, one row a campaign, the Site keeper's
 * extra allowance. The titles and terms are the vendor's words, printed as
 * plain text. Pure but for lang().
 *
 * @param array  $view     pg_ai_quota_view()
 * @param string $language the panel's language
 * @return string HTML, '' when there is nothing to show
 */
function pg_ai_quota_campaigns_html($view, $language)
{
    $row = function ($title, $side, $pill = '', $text = '') {
        return '
                    <div class="pg-list-row" role="listitem"><div class="pg-list-row-main">
                        <div class="pg-list-row-head pg-list-row-head-wrap"><span class="pg-list-row-title">' . h($title) . '</span>' . $pill
                            . (($side !== '') ? '<span class="pg-list-row-time fg-secondary">' . h($side) . '</span>' : '') . '</div>'
                            . (($text !== '') ? '
                        <div class="small fg-secondary text-break">' . h($text) . '</div>' : '') . '
                    </div></div>';
    };
    $rows = '';

    if (isset($view['base_daily_tokens'])) {
        $rows .= $row(lang('Licence\'s own allowance'), lang(array('string' => '{var:1} tokens', 'vars' => pg_ai_quota_number($view['base_daily_tokens']))));
    }

    foreach ($view['campaigns'] ?? array() as $campaign) {
        $rows .= $row(
            pg_ai_campaign_said($campaign['title'], $language),
            pg_ai_campaign_until($campaign['ends_on']),
            ($campaign['applies_to'] === 'site_keeper') ? '<span class="pg-pill pg-tone-teal">' . h(lang('Site keeper')) . '</span>' : '',
            pg_ai_campaign_said($campaign['terms'], $language)
        );
    }

    if (isset($view['site_keeper'])) {
        $rows .= $row(lang('Site keeper\'s extra allowance'), pg_ai_quota_line(array('used' => $view['site_keeper']['extra_used'], 'limit' => $view['site_keeper']['extra_tokens'])));
    }

    return ($rows !== '') ? '
                <div class="pg-lic-campaigns pg-text-2 fg-body pb-3" role="list">' . $rows . '
                </div>' : '';
}
