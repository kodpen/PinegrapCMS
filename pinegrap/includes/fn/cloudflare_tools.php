<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Answer helpers for Cloudflare Tools (cloudflare.php): whether a REST or
 * GraphQL answer failed, the reason to show for it, and the analytics cards
 * built from the GraphQL reads. A GraphQL error arrives as HTTP 200 with an
 * "errors" list and data null, so a 200 alone does not mean the read worked.
 * Also the Cache Rule that keeps a copy of a picture per format (WebP at a
 * picture's own address); the check that confirms it needs no token and is
 * in includes/fn/image_vary_check.php.
 * Loaded by cloudflare.php only.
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
 * Whether a cf_request() / cf_graphql() answer ({status, json}) failed.
 *
 * @param array $answer
 * @param bool  $graphql true for a GraphQL answer
 * @return bool
 */
function pg_cloudflare_answer_failed($answer, $graphql = false)
{
    if (!is_array($answer) || ($answer['status'] ?? 0) !== 200) {
        return true;
    }

    $json = $answer['json'] ?? null;

    if (!is_array($json)) {
        return true;
    }

    if ($graphql) {
        return !empty($json['errors']) || !isset($json['data']) || !is_array($json['data']);
    }

    return empty($json['success']);
}

/**
 * The reason to show for a failed answer: a sentence in the panel language
 * for the errors a site meets most (token refused, token not valid, rate
 * limit, unknown zone or account), else Cloudflare's own first error message,
 * else the HTTP status, else that nothing answered (a timeout or no
 * connection). Not escaped: the caller escapes it for HTML.
 *
 * @param array $answer
 * @return string
 */
function pg_cloudflare_answer_reason($answer)
{
    $error = $answer['json']['errors'][0] ?? null;
    $message = is_array($error) && is_string($error['message'] ?? null) ? trim($error['message']) : '';
    $code = is_array($error) && is_numeric($error['code'] ?? null) ? (int) $error['code'] : 0;
    $status = (int) ($answer['status'] ?? 0);
    $known = pg_cloudflare_known_reason($code, $message, $status);

    if ($known !== '') {
        return $known;
    }

    if ($message !== '') {
        return $message;
    }

    if ($status > 0) {
        return lang(array('string' => 'Cloudflare answered with HTTP {var:1}.', 'vars' => $status));
    }

    return lang('Cloudflare did not answer.');
}

/**
 * A translated sentence for a Cloudflare error a site meets often, matched
 * on its numeric code, its English message or the HTTP status; '' for any
 * other error, whose own message is then shown. Pure.
 *
 * @param int    $code    errors[0].code (0 when absent, as on GraphQL)
 * @param string $message errors[0].message
 * @param int    $status  the HTTP status
 * @return string
 */
function pg_cloudflare_known_reason($code, $message, $status)
{
    $message = strtolower((string) $message);

    // 971 and 10429 are the API's rate limit codes; HTTP 429 says the same.
    if (in_array($code, array(971, 10429), true) || ((int) $status === 429) || (strpos($message, 'rate limit') !== false)) {
        return lang('Cloudflare is limiting requests from this site for now. Wait a few minutes, then open the screen again.');
    }

    // 1000, 6003, 6111 and 9109: the token is not one Cloudflare knows. A
    // 401 says the same whatever its code: a made-up token gets 10000 there.
    if (pg_cloudflare_token_unknown($code, $message) || ((int) $status === 401)) {
        return lang('Cloudflare does not know the API token. Save a new one on Connections › Cloudflare.');
    }

    // 10000, and 9109 when it is not the token unknown: the token was read
    // but may not do this, or was revoked.
    if (($code === 10000) || ($code === 9109) || ($message === 'authentication error')) {
        return lang('Cloudflare refused the API token: it has no permission for this, or it was revoked.');
    }

    // 7003: the zone or account ID in the path is not one the token sees.
    if (($code === 7003) || (strpos($message, 'perhaps your object identifier is invalid') !== false)) {
        return lang('Cloudflare does not know this zone or account. Choose the zone again on Connections › Cloudflare.');
    }

    return '';
}

/**
 * Whether Cloudflare refused the API token itself (HTTP 401, or one of the
 * "token unknown" codes), so every later call on the page would be refused
 * the same way. A 403 is not one: a valid token without one permission is
 * still answered elsewhere. Pure.
 *
 * @param array $answer a cf_request() / cf_graphql() answer
 * @return bool
 */
function pg_cloudflare_token_rejected($answer)
{
    if (!is_array($answer)) {
        return false;
    }

    if ((int) ($answer['status'] ?? 0) === 401) {
        return true;
    }

    $error = $answer['json']['errors'][0] ?? null;
    $code = is_array($error) && is_numeric($error['code'] ?? null) ? (int) $error['code'] : 0;

    return pg_cloudflare_token_unknown($code, is_array($error) && is_string($error['message'] ?? null) ? $error['message'] : '');
}

/**
 * Whether an error code or message says Cloudflare does not know the token:
 * codes 1000, 6003, 6111 and 9109 (unless its message names a missing
 * permission), or "Invalid access token" / "Invalid API Token" (a GraphQL
 * error has no code). Pure.
 *
 * @param int    $code
 * @param string $message
 * @return bool
 */
function pg_cloudflare_token_unknown($code, $message)
{
    $message = strtolower((string) $message);
    $invalid = (strpos($message, 'invalid access token') !== false)
        || (strpos($message, 'invalid api token') !== false);

    // 9109 also comes with "Unauthorized to access requested resource" for
    // a valid token without one permission: only its invalid-token message
    // (or none) means the token itself.
    if ((int) $code === 9109) {
        return $invalid || ($message === '');
    }

    return in_array((int) $code, array(1000, 6003, 6111), true) || $invalid;
}

/**
 * A Cloudflare setting value (development_mode, security_level, ...) as a word
 * in the panel language, for the notice and the Site Log line after a
 * toggle. A value this list does not know is returned as it came, so a new
 * Cloudflare value still reads; anything but a string gives ''. Not escaped.
 *
 * @param mixed $value the value sent to Cloudflare, such as 'on' or 'under_attack'
 * @return string
 */
function pg_cloudflare_setting_value_label($value)
{
    if (!is_string($value)) {
        return '';
    }

    switch ($value) {
        case 'on':
            return lang('on');
        case 'off':
            return lang('off');
        case 'under_attack':
            return lang('under attack');
        case 'essentially_off':
            return lang('essentially off');
        case 'low':
            return lang('low');
        case 'medium':
            return lang('medium');
        case 'high':
            return lang('high');
    }

    return $value;
}

/**
 * The page of the DNS record list to read after this answer, 0 when it was
 * the last one, failed or carried no page count. Cloudflare sends at most
 * per_page records a page; the read stops at 50 pages (5,000 records at 100
 * a page) so one view sends a bounded number of calls. Pure.
 *
 * @param array $answer a cf_request() answer of zones/<id>/dns_records
 * @return int
 */
function pg_cloudflare_dns_next_page($answer)
{
    if (pg_cloudflare_answer_failed($answer)) {
        return 0;
    }

    $info = $answer['json']['result_info'] ?? null;
    $page = is_array($info) ? (int) ($info['page'] ?? 0) : 0;
    $total = is_array($info) ? (int) ($info['total_pages'] ?? 0) : 0;

    return (($page >= 1) && ($page < $total) && ($page < 50)) ? $page + 1 : 0;
}

/**
 * The record payload of Edit Record with what the dialog does not show taken
 * from the record Cloudflare holds: its comment, its tags and, while the type
 * stays the same, its settings (flatten_cname, ipv4_only, ...). Cloudflare's
 * PUT overwrites the whole record, so a field left out is cleared. Pure.
 *
 * @param array      $payload  the fields posted by the dialog
 * @param array|null $existing the record as Cloudflare returned it, or null
 * @return array
 */
function pg_cloudflare_record_kept_fields($payload, $existing)
{
    if (!is_array($existing)) {
        return $payload;
    }

    if (is_string($existing['comment'] ?? null) && ($existing['comment'] !== '')) {
        $payload['comment'] = $existing['comment'];
    }

    if (is_array($existing['tags'] ?? null) && ($existing['tags'] !== array())) {
        $payload['tags'] = array_values($existing['tags']);
    }

    // A setting belongs to its type: a CNAME's flatten_cname is refused on an
    // A record, so a changed type starts without settings.
    if (is_array($existing['settings'] ?? null) && ($existing['settings'] !== array())
        && (($existing['type'] ?? null) === ($payload['type'] ?? null))) {
        $payload['settings'] = $existing['settings'];
    }

    return $payload;
}

/**
 * Totals of the three analytics reads: the daily request groups, the
 * adaptive visit groups and the daily uniques fallback (null when it was not
 * sent). 'error' is the reason the request totals could not be read,
 * 'uniques_error' the reason no visitor read answered; both '' on success.
 *
 * @param array      $main
 * @param array      $uniques
 * @param array|null $uniques_fallback
 * @return array
 */
function pg_cloudflare_analytics_totals($main, $uniques, $uniques_fallback)
{
    $totals = array(
        'requests'        => 0,
        'bandwidth'       => 0,
        'uniques'         => 0,
        'cached_requests' => 0,
        'cached_bytes'    => 0,
        'error'           => '',
        'uniques_error'   => '',
    );

    if (pg_cloudflare_answer_failed($main, true)) {
        $totals['error'] = pg_cloudflare_answer_reason($main);
    } else {
        $groups = $main['json']['data']['viewer']['zones'][0]['httpRequests1dGroups'] ?? array();
        foreach ((is_array($groups) ? $groups : array()) as $day) {
            $totals['requests']        += (int) ($day['sum']['requests'] ?? 0);
            $totals['bandwidth']       += (int) ($day['sum']['bytes'] ?? 0);
            $totals['cached_requests'] += (int) ($day['sum']['cachedRequests'] ?? 0);
            $totals['cached_bytes']    += (int) ($day['sum']['cachedBytes'] ?? 0);
        }
    }

    $uniques_failed = pg_cloudflare_answer_failed($uniques, true);

    if (!$uniques_failed) {
        $groups = $uniques['json']['data']['viewer']['zones'][0]['httpRequestsAdaptiveGroups'] ?? array();
        foreach ((is_array($groups) ? $groups : array()) as $row) {
            $totals['uniques'] += (int) ($row['sum']['visits'] ?? 0);
        }
    }

    if ($uniques_fallback !== null) {
        if (pg_cloudflare_answer_failed($uniques_fallback, true)) {
            if ($uniques_failed) {
                $totals['uniques_error'] = pg_cloudflare_answer_reason($uniques_fallback);
            }
        } else {
            $groups = $uniques_fallback['json']['data']['viewer']['zones'][0]['httpRequests1dGroups'] ?? array();
            foreach ((is_array($groups) ? $groups : array()) as $row) {
                $totals['uniques'] += (int) ($row['uniq']['uniques'] ?? 0);
            }
        }
    } elseif ($uniques_failed) {
        $totals['uniques_error'] = pg_cloudflare_answer_reason($uniques);
    }

    return $totals;
}

/**
 * One analytics card's value, or a dash when its read failed, so a refused
 * read is never shown as 0.
 *
 * @param array  $totals pg_cloudflare_analytics_totals()
 * @param string $area   requests, uniques, bandwidth, percent_cached or cached_bytes
 * @return string
 */
function pg_cloudflare_analytics_card($totals, $area)
{
    $failed = ($area === 'uniques') ? ($totals['uniques_error'] !== '') : ($totals['error'] !== '');

    if ($failed) {
        return '—';
    }

    switch ($area) {
        case 'requests':
            return pg_format_number($totals['requests'], 0);
        case 'uniques':
            return pg_format_number($totals['uniques'], 0);
        case 'bandwidth':
            return pg_format_number($totals['bandwidth'] / 1000 / 1000, 2) . ' MB';
        case 'percent_cached':
            return ($totals['bandwidth'] > 0)
                ? pg_format_number(($totals['cached_bytes'] / $totals['bandwidth']) * 100, 2) . ' %'
                : '0 %';
        case 'cached_bytes':
            return pg_format_number($totals['cached_bytes'] / 1000 / 1000, 2) . ' MB';
        default:
            return '';
    }
}

/**
 * The length in days of an analytics period of the "Traffic" card: 24 hours,
 * 7 days or 30 days. Any other value (the periods "All Time" and "Custom"
 * kept in an older session, an array) is 30 days. Pure.
 *
 * @param mixed $period '24h', '7d' or '30d'
 * @return array period (one of the three) and days
 */
function pg_cloudflare_period($period)
{
    $periods = array('24h' => 1, '7d' => 7, '30d' => 30);
    $period = (is_string($period) && isset($periods[$period])) ? $period : '30d';

    return array('period' => $period, 'days' => $periods[$period]);
}

/**
 * The dates and group limit of an analytics day read. A period runs from N
 * days ago to today, which is N + 1 dates; the limit counts them all, so
 * Cloudflare does not leave one date out (it returns the groups in no set
 * order). The dates are UTC dates, as Cloudflare counts its days. Pure.
 *
 * @param int $days the period's length
 * @param int $now  the current time
 * @return array start, end (Y-m-d) and limit (the number of dates)
 */
function pg_cloudflare_analytics_range($days, $now)
{
    // Cloudflare's day groups are UTC dates; the site's time zone would
    // end the range on yesterday's UTC date for hours each evening.
    $days = max(0, (int) $days);

    return array(
        'start' => gmdate('Y-m-d', (int) $now - ($days * 86400)),
        'end'   => gmdate('Y-m-d', (int) $now),
        'limit' => $days + 1);
}

/**
 * The head line of Cloudflare Tools: the zone's name, its plan and its
 * state, as the zone read (zones/<id>) gives them. A failed read keeps the
 * name saved with the connection and leaves the plan and state out. Pure.
 *
 * @param array  $answer     a cf_request() answer of zones/<id>
 * @param string $saved_name the zone name saved on Connections
 * @return string not escaped
 */
function pg_cloudflare_zone_line($answer, $saved_name)
{
    $zone = (is_array($answer) && !pg_cloudflare_answer_failed($answer) && is_array($answer['json']['result'] ?? null))
        ? $answer['json']['result']
        : array();
    $name = (isset($zone['name']) && is_string($zone['name']) && ($zone['name'] !== '')) ? $zone['name'] : (string) $saved_name;
    $parts = array($name);

    if (isset($zone['plan']['name']) && is_string($zone['plan']['name']) && ($zone['plan']['name'] !== '')) {
        $parts[] = $zone['plan']['name'];
    }

    if (isset($zone['status']) && is_string($zone['status']) && ($zone['status'] !== '')) {
        $parts[] = pg_cloudflare_zone_status_label($zone['status']);
    }

    return implode(' · ', array_filter($parts, 'strlen'));
}

/**
 * A zone's state as Cloudflare names it (active, pending, ...) in the panel
 * language; a state this list does not know is returned as it came. Not
 * escaped.
 *
 * @param string $status
 * @return string
 */
function pg_cloudflare_zone_status_label($status)
{
    switch ((string) $status) {
        case 'active':
            return lang('Active');
        case 'pending':
            return lang('Pending');
        case 'initializing':
            return lang('Initializing');
        case 'moved':
            return lang('Moved');
        case 'deactivated':
            return lang('Deactivated');
    }

    return (string) $status;
}

/**
 * The key in user.tours_seen that keeps the "DNS Records" card folded or
 * open for a person. The number after the dot is the state, 1 folded, 0
 * open: writing one drops the other (pg_tour_list_marked()), so the list
 * holds one key for the card. Pure.
 *
 * @param bool $folded
 * @return string
 */
function pg_cloudflare_dns_fold_key($folded)
{
    return 'cloudflare_dns_fold.' . ($folded ? '1' : '0');
}

/**
 * Whether the "DNS Records" card is folded for this person: only when they
 * folded it; it is open at first. Pure.
 *
 * @param array $user validate_user(), its tours_seen read
 * @return bool
 */
function pg_cloudflare_dns_folded($user)
{
    return in_array(pg_cloudflare_dns_fold_key(true), pg_tour_list($user), true);
}

/**
 * The ref that marks the Cache Rule Pinegrap writes for WebP at a picture's
 * own address, so the rule is found again among the zone's other rules.
 *
 * @return string
 */
function pg_cloudflare_image_vary_ref()
{
    return 'pinegrap_webp_same_address';
}

/**
 * The Cache Rule (phase http_request_cache_settings) that makes Cloudflare
 * keep one copy of a JPEG or PNG per format: Accept is normalised to
 * image/webp or nothing, so a browser that reads WebP and one that does not
 * each get their own cached copy (get_file.php answers with Vary: Accept).
 * Other headers named in Vary pass through as Cloudflare treats them.
 * The extensions are the ones get_file.php negotiates.
 *
 * @return array
 */
function pg_cloudflare_image_vary_rule()
{
    return array(
        'ref'         => pg_cloudflare_image_vary_ref(),
        'description' => 'Pinegrap: WebP at the picture\'s own address',
        'expression'  => '(http.request.uri.path.extension in {"jpg" "jpeg" "jpe" "png"})',
        'action'      => 'set_cache_settings',
        'action_parameters' => array(
            'cache' => true,
            'vary'  => array(
                'default' => array('action' => 'passthrough'),
                'headers' => array(
                    'accept' => array('action' => 'normalize', 'media_types' => array('image/webp'))))),
        'enabled'     => true);
}

/**
 * Whether a rule Cloudflare holds does what pg_cloudflare_image_vary_rule()
 * asks: same expression and action, enabled, eligible for cache (a rule
 * switched to Bypass cache keeps no copy), Accept normalised with
 * image/webp among its media types.
 *
 * @param mixed $rule a rule of the entrypoint ruleset
 * @return bool
 */
function pg_cloudflare_image_vary_rule_current($rule)
{
    $wanted = pg_cloudflare_image_vary_rule();

    if (!is_array($rule)
        || (($rule['expression'] ?? '') !== $wanted['expression'])
        || (($rule['action'] ?? '') !== $wanted['action'])
        || (isset($rule['enabled']) && ($rule['enabled'] !== true))
        || (($rule['action_parameters']['cache'] ?? null) !== true)) {
        return false;
    }

    $accept = $rule['action_parameters']['vary']['headers']['accept'] ?? null;

    return is_array($accept)
        && (($accept['action'] ?? '') === 'normalize')
        && is_array($accept['media_types'] ?? null)
        && in_array('image/webp', $accept['media_types'], true);
}

/**
 * What writing the rule takes, from the read of the zone's
 * http_request_cache_settings entrypoint ({status, json} of cf_request()):
 * create (no entrypoint yet, HTTP 404: PUT it with the rule), add (POST the
 * rule to the ruleset), update (PATCH the rule found by its ref), none (it is
 * in place, written here or by hand with the same expression and action) or
 * failed (the read failed: no permission, no answer).
 *
 * @param array $answer
 * @return array do, ruleset_id, rule_id
 */
function pg_cloudflare_image_vary_plan($answer)
{
    $plan = array('do' => 'failed', 'ruleset_id' => '', 'rule_id' => '');

    if (is_array($answer) && (($answer['status'] ?? 0) === 404)) {
        $plan['do'] = 'create';
        return $plan;
    }

    if (pg_cloudflare_answer_failed($answer)) {
        return $plan;
    }

    $ruleset = $answer['json']['result'] ?? null;
    $ruleset_id = is_array($ruleset) ? ($ruleset['id'] ?? '') : '';

    // A ruleset id is hex; anything else is refused before it can become
    // part of an API path.
    if (!is_string($ruleset_id) || !preg_match('/^[a-f0-9]{32}$/', $ruleset_id)) {
        return $plan;
    }

    $plan['ruleset_id'] = $ruleset_id;
    $plan['do'] = 'add';
    $by_hand = false;

    foreach ((is_array($ruleset['rules'] ?? null) ? $ruleset['rules'] : array()) as $rule) {

        if (!is_array($rule)) {
            continue;
        }

        // A rule made with the card's "Add the rule by hand" steps carries
        // the ref the dashboard gave it; one that does the same is in place.
        if (($rule['ref'] ?? '') !== pg_cloudflare_image_vary_ref()) {
            $by_hand = $by_hand || pg_cloudflare_image_vary_rule_current($rule);
            continue;
        }

        if (pg_cloudflare_image_vary_rule_current($rule)) {
            $plan['do'] = 'none';
            return $plan;
        }

        $rule_id = $rule['id'] ?? '';

        if (is_string($rule_id) && preg_match('/^[a-f0-9]{32}$/', $rule_id)) {
            $plan['do'] = 'update';
            $plan['rule_id'] = $rule_id;
        }

        return $plan;
    }

    if ($by_hand) {
        $plan['do'] = 'none';
    }

    return $plan;
}

/**
 * The last value of a header in a raw header block (pg_curl_run() with
 * response_headers), '' when it is not there. After a redirect or a 100
 * Continue the block holds several answers; the last one counts.
 *
 * @param string $headers
 * @param string $name
 * @return string
 */
function pg_cloudflare_header_value($headers, $name)
{
    $value = '';
    $name = strtolower((string) $name);

    foreach (preg_split('/\r?\n/', (string) $headers) as $line) {

        $colon = strpos($line, ':');

        if (($colon !== false) && (strtolower(trim(substr($line, 0, $colon))) === $name)) {
            $value = trim(substr($line, $colon + 1));
        }
    }

    return $value;
}
