<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Pinegrap AI's daily token counter: the licence's tokens of the day as the
 * gateway counts them (every site and key of the licence together), read
 * from its GET /license answer and kept as the config_text row ws_ai_quota,
 * so a panel page shows it without asking anyone. The Workspace AI's calls
 * keep it fresh (ws_ai_quota_refresh(), includes/workspace/ai.php).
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
 * How old the kept figure may grow, in seconds, before a call to Pinegrap AI
 * asks the gateway for it again.
 */
if (!defined('PG_AI_QUOTA_TTL')) {
    define('PG_AI_QUOTA_TTL', 60);
}

/**
 * A time the gateway sent: a unix time or a date strtotime() reads. Pure.
 *
 * @param mixed $value
 * @return int 0 when there is none
 */
function pg_ai_quota_time($value)
{
    if (is_int($value) || (is_string($value) && ctype_digit($value))) {
        return max(0, (int) $value);
    }

    $time = (is_string($value) && ($value !== '')) ? strtotime($value) : false;

    return ($time === false) ? 0 : (int) $time;
}

/**
 * The raw number of the day's tokens read from the cache, as a part to add
 * to a counter. The gateway counts them in `used` at a lower rate, so this
 * number can be above it. Pure.
 *
 * @param array $data the gateway's ai block, or the kept row
 * @return array used_cached; empty when $data holds no whole number from 0 up
 */
function pg_ai_quota_cached_part($data)
{
    $cached = $data['used_cached'] ?? null;

    return (is_int($cached) && ($cached >= 0)) ? array('used_cached' => $cached) : array();
}

/**
 * The names of what a newer gateway tells beside the day's count: campaigns,
 * the licence's own allowance, the Site keeper's extra one, searches and the
 * advisor. Pure.
 *
 * @return string[]
 */
function pg_ai_quota_more_names()
{
    return array('base_daily_tokens', 'campaigns', 'site_keeper', 'searches_daily', 'searches_used', 'advisor_daily', 'advisor_used', 'advisor_tokens', 'strong_daily_cents', 'strong_used_cents');
}

/**
 * The counter a gateway licence answer gives (its ai block: enabled,
 * daily_tokens with 0 for no limit, used, used_cached, resets_at). An answer without the
 * block, with AI off, or without a figure for the limit or the use, gives a
 * counter that is not shown, so the gateway is not asked again before
 * PG_AI_QUOTA_TTL. Pure.
 *
 * @param mixed $json the decoded answer
 * @param int   $now  when it was read
 * @return array enabled, limit, used, resets_at, checked; used_cached and
 *               those of pg_ai_quota_more_names() the answer carries
 */
function pg_ai_quota_from($json, $now)
{
    $ai = (is_array($json) && isset($json['ai']) && is_array($json['ai'])) ? $json['ai'] : array();
    $more = array_intersect_key($ai, array_flip(pg_ai_quota_more_names()));

    if ($more) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_quota_more.php');
        $more = pg_ai_quota_more($more);
    }

    return array(
        // 0 is "no daily limit", so a figure that did not come is not read as 0.
        'enabled'   => !empty($ai['enabled']) && is_numeric($ai['daily_tokens'] ?? null) && is_numeric($ai['used'] ?? null),
        'limit'     => max(0, (int) ($ai['daily_tokens'] ?? 0)),
        'used'      => max(0, (int) ($ai['used'] ?? 0)),
        'resets_at' => pg_ai_quota_time($ai['resets_at'] ?? 0),
        'checked'   => (int) $now,
    ) + pg_ai_quota_cached_part($ai) + $more;
}

/**
 * A kept counter read back; anything else is no counter. Pure.
 *
 * @param string $text the config_text value
 * @return array|null pg_ai_quota_from()'s shape
 */
function pg_ai_quota_decode($text)
{
    $data = json_decode((string) $text, true);

    if (!is_array($data) || !isset($data['checked'])) {
        return null;
    }

    return array(
        'enabled'   => !empty($data['enabled']),
        'limit'     => max(0, (int) ($data['limit'] ?? 0)),
        'used'      => max(0, (int) ($data['used'] ?? 0)),
        'resets_at' => max(0, (int) ($data['resets_at'] ?? 0)),
        'checked'   => max(0, (int) $data['checked']),
        // The rest was read through pg_ai_quota_more() before it was kept.
    ) + pg_ai_quota_cached_part($data) + array_intersect_key($data, array_flip(pg_ai_quota_more_names()));
}

/**
 * The counter this request kept last. pg_config_text() reads a row once a
 * request and a write does not refresh it, so without this a figure kept
 * after a call (ws_ai_quota_refresh()) would not be read back until the next
 * request: a job refused for the day's limit would still see the old count.
 *
 * @param array|null $quota with an argument, the counter just kept
 * @return array|null|false false while this request has kept none
 */
function pg_ai_quota_kept($quota = null)
{
    static $kept = false;

    if (func_num_args() > 0) {
        $kept = is_array($quota) ? $quota : null;
    }

    return $kept;
}

/**
 * The kept counter.
 *
 * @return array|null
 */
function pg_ai_quota()
{
    $kept = pg_ai_quota_kept();

    if ($kept !== false) {
        return $kept;
    }

    return pg_ai_quota_decode(pg_config_text('ws_ai_quota'));
}

/**
 * Keeps a counter.
 *
 * @param array $quota pg_ai_quota_from()
 * @return bool
 */
function pg_ai_quota_save($quota)
{
    $text = json_encode($quota);

    if (!pg_config_text_save('ws_ai_quota', $text)) {
        return false;
    }

    pg_ai_quota_kept(pg_ai_quota_decode($text));

    return true;
}

/**
 * Forgets the kept counter and what was kept of the day's hold
 * (ws_ai_allowance_hold_keep()): a replaced subscription key is another
 * licence, whose count the gateway gives at its first answer.
 *
 * @return bool
 */
function pg_ai_quota_forget()
{
    pg_ai_quota_kept(null);
    pg_config_text_save('ws_ai_allowance_hold', '');

    return pg_config_text_save('ws_ai_quota', '');
}

/**
 * Whether the gateway should be asked again: nothing kept, a figure older
 * than PG_AI_QUOTA_TTL, or a day that has ended since. Pure.
 *
 * @param array|null $quota
 * @param int        $now
 * @return bool
 */
function pg_ai_quota_due($quota, $now)
{
    if (!is_array($quota)) {
        return true;
    }

    if (($now - (int) $quota['checked']) >= PG_AI_QUOTA_TTL) {
        return true;
    }

    return ((int) $quota['resets_at'] > 0) && ($now >= (int) $quota['resets_at']);
}

/**
 * Whether a call to Pinegrap AI that the gateway answered should ask it for
 * the count again. An answer: when the figure is due (pg_ai_quota_due()) and
 * this request has not asked within PG_AI_QUOTA_TTL. A refusal for the day's
 * limit (429): whenever the kept figure is not already at the limit, so the
 * counter and a job's check of it see the limit at once. Pure.
 *
 * @param array|null $quota       pg_ai_quota()
 * @param int        $now
 * @param int        $since_asked seconds since this request last asked
 * @param bool       $refused     the call was answered 429
 * @return bool
 */
function pg_ai_quota_ask($quota, $now, $since_asked, $refused)
{
    if ($refused) {
        $view = pg_ai_quota_view($quota, $now);

        return !is_array($view) || ((int) $view['limit'] <= 0) || ((int) $view['used'] < (int) $view['limit']);
    }

    return ((int) $since_asked >= PG_AI_QUOTA_TTL) && pg_ai_quota_due($quota, $now);
}

/**
 * How much of a limit is used and the tone that says it. Pure.
 *
 * @param int $used
 * @param int $limit 0 = no limit
 * @return array percent (0-100), tone (success | warning | danger)
 */
function pg_ai_quota_share($used, $limit)
{
    $percent = ($limit > 0) ? min(100, (int) floor($used * 100 / $limit)) : 0;
    $tone = 'success';

    if (($limit > 0) && ($used >= $limit)) {
        $tone = 'danger';
    } elseif ($percent >= 80) {
        $tone = 'warning';
    }

    return array('percent' => $percent, 'tone' => $tone);
}

/**
 * What the counter shows at a time. A figure from a day that has ended counts
 * 0 until the gateway is asked again, and its reset moves on by days; a
 * campaign whose last day has passed since is gone with what it gave. Pure.
 *
 * @param array|null $quota pg_ai_quota()
 * @param int        $now
 * @return array|null used, limit (0 = no limit), percent (0-100), tone
 *                    (success | warning | danger), resets_at (0 when not
 *                    known), used_cached (0 when not known) and the parts
 *                    of pg_ai_quota_view_more() the gateway sent; null when
 *                    AI is not part of the licence or nothing is known
 */
function pg_ai_quota_view($quota, $now)
{
    if (!is_array($quota) || empty($quota['enabled'])) {
        return null;
    }

    if (!empty($quota['campaigns'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_quota_card.php');
        $quota = pg_ai_quota_campaigns_now($quota, $now);
    }

    $used = (int) $quota['used'];
    $cached = (int) ($quota['used_cached'] ?? 0);
    $limit = (int) $quota['limit'];
    $resets = (int) $quota['resets_at'];
    $ended = ($resets > 0) && ($now >= $resets);
    $more = array();

    if ($ended) {
        $used = 0;
        $cached = 0;
        $resets += (intdiv($now - $resets, 86400) + 1) * 86400;
    }

    if (array_intersect_key($quota, array_flip(pg_ai_quota_more_names()))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_quota_card.php');
        $more = pg_ai_quota_view_more($quota, $ended);
    }

    return array('used' => $used, 'limit' => $limit) + pg_ai_quota_share($used, $limit) + array('resets_at' => $resets, 'used_cached' => $cached) + $more;
}

/**
 * The campaigns in force as the licence's gem tells them: the first one's
 * name, how many others there are and the ids, by which a browser knows what
 * it has shown (pg_licence_campaign_init(), backend.src.js). Pure.
 *
 * @param array|null $view     pg_ai_quota_view()
 * @param string     $language the panel's language
 * @return array|null name, more, label (the name with "+N"), ids (strings);
 *                    plain text of the gateway, to be escaped. null when the
 *                    view holds no campaign
 */
function pg_ai_quota_campaign($view, $language)
{
    if (!is_array($view) || empty($view['campaigns'])) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_quota_card.php');

    $campaigns = array_values($view['campaigns']);
    $name = pg_ai_campaign_said($campaigns[0]['title'], $language);
    $more = count($campaigns) - 1;

    return array(
        'name'  => $name,
        'more'  => $more,
        'label' => $name . (($more > 0) ? ' +' . $more : ''),
        'ids'   => array_map('strval', array_column($campaigns, 'id')),
    );
}

/**
 * The campaign's name on the licence row, a pill of the first one and "+N"
 * for the others. Pure.
 *
 * @param array $campaign pg_ai_quota_campaign()
 * @return string HTML
 */
function pg_ai_quota_campaign_pill_html($campaign)
{
    return '<span class="pg-lic-gift"><span class="pg-pill pg-tone-teal"><span class="text-truncate">' . h($campaign['name']) . '</span></span>'
        . (($campaign['more'] > 0) ? '<span class="pg-lic-more">+' . (int) $campaign['more'] . '</span>' : '') . '</span>';
}

/**
 * A token count with the site's number separators.
 *
 * @param int $n
 * @return string
 */
function pg_ai_quota_number($n)
{
    return function_exists('pg_format_number') ? pg_format_number((int) $n, 0) : number_format((int) $n);
}

/**
 * The counter in one line: "1,234 / 5,000 tokens" or "1,234 tokens, no
 * daily limit". Pure but for lang() and the number separators.
 *
 * @param array $view pg_ai_quota_view()
 * @return string plain text
 */
function pg_ai_quota_line($view)
{
    if ((int) $view['limit'] > 0) {
        return lang(array('string' => '{var:1} / {var:2} tokens', 'vars' => array(pg_ai_quota_number($view['used']), pg_ai_quota_number($view['limit']))));
    }

    return lang(array('string' => '{var:1} tokens, no daily limit', 'vars' => pg_ai_quota_number($view['used'])));
}

/**
 * The day's tokens read from the cache in one line. Pure but for lang() and
 * the number separators.
 *
 * @param array $view pg_ai_quota_view()
 * @return string plain text, '' when there are none
 */
function pg_ai_quota_cached_line($view)
{
    $cached = (int) ($view['used_cached'] ?? 0);

    return ($cached > 0) ? lang(array('string' => 'Read from the cache: {var:1}', 'vars' => pg_ai_quota_number($cached))) : '';
}

/**
 * When the day's count starts again, in the site's clock. Pure but for lang().
 *
 * @param array $view pg_ai_quota_view()
 * @return string plain text, '' when not known
 */
function pg_ai_quota_reset_text($view)
{
    if ((int) $view['resets_at'] <= 0) {
        return '';
    }

    return lang(array('string' => 'Starts again at {var:1}', 'vars' => pg_short_time_text((int) $view['resets_at'], 'time')));
}

/**
 * One figure of the licence card: its name, the figure in its tone and a thin
 * bar while there is a limit. Pure.
 *
 * @param string $title
 * @param string $line    the figure in words
 * @param array  $share   pg_ai_quota_share()
 * @param bool   $limited whether there is a limit
 * @return string HTML
 */
function pg_ai_quota_figure_html($title, $line, $share, $limited)
{
    $fills = array('success' => 'bg-success', 'warning' => 'bg-warning', 'danger' => 'bg-danger');

    return '
                    <div class="fg-secondary small">' . h($title) . '</div>
                    <div class="small fw-bold fg-' . h($share['tone']) . '">' . h($line) . '</div>' . ($limited ? '
                    <div class="progress rounded-pill overflow-hidden mt-1" style="height:3px">
                        <div class="progress-bar ' . ($fills[$share['tone']] ?? 'bg-success') . '" role="progressbar" aria-label="' . h($title) . '"
                             style="width:' . (int) $share['percent'] . '%"
                             aria-valuenow="' . (int) $share['percent'] . '" aria-valuemin="0" aria-valuemax="100"></div>
                    </div>' : '');
}

/**
 * The counter under the licence card's days: today's Pinegrap AI tokens of
 * the licence, a thin bar while there is a limit, those read from the cache,
 * and when it starts again; then what the gateway sent of the advisor, the
 * campaigns and the Site keeper's extra allowance.
 * Pure but for lang().
 *
 * @param array|null $view pg_ai_quota_view()
 * @return string HTML, '' when there is nothing to show
 */
function pg_ai_quota_card_html($view)
{
    if (!is_array($view)) {
        return '';
    }

    $cached = pg_ai_quota_cached_line($view);
    $reset = pg_ai_quota_reset_text($view);
    $advisor = '';
    $campaigns = '';

    if (array_intersect_key($view, array('advisor' => 1, 'campaigns' => 1, 'site_keeper' => 1))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_quota_card.php');
        $campaigns = pg_ai_quota_campaigns_html($view, lang(array('info' => true)));
        $advisor = isset($view['advisor']) ? '
                    <div class="mt-2">' . pg_ai_quota_figure_html(lang('Advisor today'), pg_ai_quota_advisor_line($view['advisor']), $view['advisor'], $view['advisor']['limited']) . '
                    </div>' : '';
    }

    return '
                <div class="px-5 pb-3 text-center pg-lic-ai">' . pg_ai_quota_figure_html(lang('Pinegrap AI today'), pg_ai_quota_line($view), $view, (int) $view['limit'] > 0)
                    . (($cached !== '') ? '
                    <div class="fg-secondary mt-1" style="font-size:.7rem;letter-spacing:.02em">' . h($cached) . '</div>' : '')
                    . $advisor
                    . (($reset !== '') ? '
                    <div class="fg-secondary mt-1" style="font-size:.7rem;letter-spacing:.02em">' . h($reset) . '</div>' : '') . '
                </div>' . $campaigns;
}
