<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Cloudflare Tools says when a Cloudflare read or action fails: the answer
 * helpers of includes/fn/cloudflare_tools.php (a GraphQL error arrives as HTTP
 * 200 with data null), the analytics cards that show a dash instead of zeros,
 * and source pins for the switches, the firewall table and the failure
 * messages of cloudflare.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cloudflare_tools.php');

function cloudflare_failed_reads_source()
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/cloudflare.php');
}

function test_cloudflare_rest_answer_failed()
{
	pg_assert_true(!pg_cloudflare_answer_failed(array('status' => 200, 'json' => array('success' => true, 'result' => array()))), 'a successful REST answer');
	pg_assert_true(pg_cloudflare_answer_failed(array('status' => 403, 'json' => array('success' => false))), 'a 403 fails');
	pg_assert_true(pg_cloudflare_answer_failed(array('status' => 200, 'json' => array('success' => false))), 'success false fails');
	pg_assert_true(pg_cloudflare_answer_failed(array('status' => 0, 'json' => null)), 'no answer fails');
}

function test_cloudflare_graphql_answer_failed()
{
	pg_assert_true(!pg_cloudflare_answer_failed(array('status' => 200, 'json' => array('data' => array('viewer' => array()), 'errors' => null)), true), 'a GraphQL answer with data');
	pg_assert_true(pg_cloudflare_answer_failed(array('status' => 200, 'json' => array('data' => null, 'errors' => array(array('message' => 'not authorized')))), true), 'HTTP 200 with errors fails');
	pg_assert_true(pg_cloudflare_answer_failed(array('status' => 200, 'json' => array('data' => null)), true), 'HTTP 200 with data null fails');
	pg_assert_true(pg_cloudflare_answer_failed(array('status' => 500, 'json' => null), true), 'HTTP 500 fails');
}

function test_cloudflare_answer_reason()
{
	pg_assert_same('Unknown zone setting', pg_cloudflare_answer_reason(array('status' => 400, 'json' => array('errors' => array(array('code' => 1006, 'message' => 'Unknown zone setting'))))), 'Cloudflare\'s own text for an error the screen has no sentence for');
	pg_assert_contains('403', pg_cloudflare_answer_reason(array('status' => 403, 'json' => null)), 'the status without a message');
	pg_assert_true(pg_cloudflare_answer_reason(array('status' => 0, 'json' => null)) !== '', 'a reason when nothing answered');
}

function test_cloudflare_analytics_totals_and_cards()
{
	$ok = array('status' => 200, 'json' => array('data' => array('viewer' => array('zones' => array(array('httpRequests1dGroups' => array(
		array('sum' => array('requests' => 10, 'bytes' => 2000000, 'cachedRequests' => 5, 'cachedBytes' => 1000000)),
	)))))));
	$uniques = array('status' => 200, 'json' => array('data' => array('viewer' => array('zones' => array(array('httpRequestsAdaptiveGroups' => array(
		array('sum' => array('visits' => 7)),
	)))))));
	$refused = array('status' => 200, 'json' => array('data' => null, 'errors' => array(array('message' => 'zone not authorized'))));

	$totals = pg_cloudflare_analytics_totals($ok, $uniques, null);
	pg_assert_same(10, $totals['requests'], 'requests summed');
	pg_assert_same(7, $totals['uniques'], 'visits summed');
	pg_assert_same('', $totals['error'], 'no error');
	pg_assert_same('', $totals['uniques_error'], 'no uniques error');
	pg_assert_contains('50', pg_cloudflare_analytics_card($totals, 'percent_cached'), 'half of the bytes cached');

	$failed = pg_cloudflare_analytics_totals($refused, $refused, $refused);
	pg_assert_same('zone not authorized', $failed['error'], 'the reason is kept');
	pg_assert_same('zone not authorized', $failed['uniques_error'], 'the uniques reason is kept');
	foreach (array('requests', 'uniques', 'bandwidth', 'percent_cached', 'cached_bytes') as $area) {
		pg_assert_same('—', pg_cloudflare_analytics_card($failed, $area), $area . ' shows a dash, not 0');
	}

	// The adaptive read refused but the daily fallback answered: visitors count.
	$fallback = array('status' => 200, 'json' => array('data' => array('viewer' => array('zones' => array(array('httpRequests1dGroups' => array(
		array('uniq' => array('uniques' => 4)),
	)))))));
	$partial = pg_cloudflare_analytics_totals($ok, $refused, $fallback);
	pg_assert_same(4, $partial['uniques'], 'fallback visitors');
	pg_assert_same('', $partial['uniques_error'], 'no uniques error when the fallback answered');
}

function test_cloudflare_page_reports_failures()
{
	$source = cloudflare_failed_reads_source();

	foreach (array('Delete record failed', 'Development Mode toggle failed', 'Under Attack Mode toggle failed', 'Always Use HTTPS toggle failed', 'Brotli toggle failed', 'Cache purge failed') as $text) {
		pg_assert_true((bool) preg_match("/lang\\('" . preg_quote($text, '/') . "'\\) \\. ': ' \\. h\\(pg_cloudflare_answer_reason\\(\\\$resp\\)\\)/", $source), $text . ' carries Cloudflare\'s reason');
	}

	// A setting that could not be read is drawn disabled, never as Off.
	foreach (array('cf_dev', 'cf_uam', 'cf_https', 'cf_brotli', 'cf_rocket') as $id) {
		pg_assert_true((bool) preg_match('/id="' . $id . '" onchange="this\.form\.submit\(\)"\'\.\$switch_focus\(\'' . $id . '\'\)\.\' \'\.\([^)]*\)\.\$switch_unread\(\'' . $id . '\'\)\.\'>/', $source), $id . ' is disabled when unread');
		pg_assert_contains("\$switch_unread_note('" . $id . "')", $source, $id . ' says it could not be read');
	}
	pg_assert_contains('pg_cloudflare_answer_failed($resp_fw, true)', $source, 'a GraphQL error is a failed firewall read');
	pg_assert_contains('$firewall_error', $source, 'the firewall row shows the reason');
	pg_assert_true(strpos($source, 'getCloudflareAnalytics(') === false, 'the analytics are read once, before the print');
	pg_assert_contains("\$audit_error .= ': ' . h(", $source, 'the audit log reason is escaped');
}

// The Audit Logs API returns logs older than "before": the end date itself
// is asked as the next day, so today's changes are in the default list.
function test_cloudflare_audit_log_includes_its_end_date()
{
	pg_assert_same('2026-12-06', pg_cloudflare_audit_before('2026-12-05'), 'the day after');
	pg_assert_same('2027-01-01', pg_cloudflare_audit_before('2026-12-31'), 'over a year end');
	pg_assert_same('2026-03-30', pg_cloudflare_audit_before('2026-03-29'), 'over a clock change');
	pg_assert_contains('&before=" . pg_cloudflare_audit_before($audit_before)', cloudflare_failed_reads_source(), 'the audit read asks the day after');
}

// Bandwidth and cached bandwidth sit side by side in MB: the same bytes read
// the same, so the cached share never looks larger or smaller than it is.
function test_cloudflare_analytics_cards_use_one_megabyte()
{
	$totals = array('requests' => 0, 'bandwidth' => 2000000, 'uniques' => 0, 'cached_requests' => 0, 'cached_bytes' => 2000000, 'error' => '', 'uniques_error' => '');

	pg_assert_same(pg_cloudflare_analytics_card($totals, 'bandwidth'), pg_cloudflare_analytics_card($totals, 'cached_bytes'), 'same bytes, same text');
	pg_assert_contains('2', pg_cloudflare_analytics_card($totals, 'cached_bytes'), 'two million bytes are 2 MB');
}

// The errors a site meets most get a sentence in the panel language instead
// of Cloudflare's English (the first live beta site showed "Authentication
// error", "Invalid access token" and "Rate limited..." raw).
function test_cloudflare_answer_reason_known_errors()
{
	$answer = function ($status, $code, $message) {
		return array('status' => $status, 'json' => array('success' => false, 'errors' => array(array('code' => $code, 'message' => $message))));
	};

	$refused = pg_cloudflare_answer_reason($answer(403, 10000, 'Authentication error'));
	$unknown = pg_cloudflare_answer_reason($answer(401, 9109, 'Invalid access token'));
	$limited = pg_cloudflare_answer_reason($answer(429, 971, 'Rate limited. Please wait and consider throttling your request speed'));
	$zone = pg_cloudflare_answer_reason($answer(400, 7003, 'Could not route to /zones/x/dns_records, perhaps your object identifier is invalid?'));

	pg_assert_same('Cloudflare refused the API token: it has no permission for this, or it was revoked.', $refused);
	pg_assert_same('Cloudflare does not know the API token. Check CLOUDFLARE_API_TOKEN in the site\'s config file (data/config.php).', $unknown);
	pg_assert_same('Cloudflare is limiting requests from this site for now. Wait a few minutes, then open the screen again.', $limited);
	pg_assert_same('Cloudflare does not know this zone or account ID. Check CLOUDFLARE_ZONE_ID and CLOUDFLARE_ACCOUNT_ID in the site\'s config file (data/config.php).', $zone);

	pg_assert_same($limited, pg_cloudflare_answer_reason(array('status' => 429, 'json' => null)), 'HTTP 429 without a body');
	pg_assert_same($limited, pg_cloudflare_answer_reason(array('status' => 200, 'json' => array('errors' => array(array('message' => 'rate limiter budget exceeded'))))), 'a GraphQL error has no numeric code');
	pg_assert_same($refused, pg_cloudflare_known_reason(0, 'Authentication error', 403), 'matched on the message alone');
	pg_assert_same($unknown, pg_cloudflare_answer_reason($answer(401, 10000, 'Authentication error')), 'a 401 is the token itself, whatever its code');
	pg_assert_same('', pg_cloudflare_known_reason(1006, 'Unknown zone setting', 400), 'any other error keeps its own text');

	$tr = pg_lang_map('tr');

	foreach (array($refused, $unknown, $limited, $zone) as $text) {
		pg_assert_true(isset($tr[$text]), 'Turkish for: ' . $text);
	}

	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/cloudflare.php');
	pg_assert_false(strpos($source, "h(\$resp['json']['errors'][0]['message'])") !== false, 'no action prints Cloudflare\'s message raw');
	pg_assert_false(strpos($source, "h(\$resp_audit['json']['errors'][0]['message'])") !== false, 'nor the audit log');
	pg_assert_contains("h(pg_cloudflare_answer_reason(\$resp_dns))", $source, 'nor the DNS read');
}

// A token Cloudflare refuses itself (HTTP 401, or a "token unknown" code)
// stops the screen's other calls; a 403 is a missing permission and does
// not (the first live beta site sent about ten refused calls per view and
// ran into the rate limit).
function test_cloudflare_token_rejected_stops_the_reads()
{
	$answer = function ($status, $code, $message) {
		return array('status' => $status, 'json' => array('success' => false, 'errors' => array(array('code' => $code, 'message' => $message))));
	};

	pg_assert_true(pg_cloudflare_token_rejected($answer(401, 1000, 'Invalid API Token')), 'HTTP 401');
	pg_assert_true(pg_cloudflare_token_rejected($answer(401, 10000, 'Authentication error')), 'HTTP 401 with any code');
	pg_assert_true(pg_cloudflare_token_rejected($answer(400, 6003, 'Invalid request headers')), 'a malformed token');
	pg_assert_true(pg_cloudflare_token_rejected(array('status' => 200, 'json' => array('errors' => array(array('message' => 'Invalid access token'))))), 'a GraphQL error has no code');
	pg_assert_false(pg_cloudflare_token_rejected($answer(403, 10000, 'Authentication error')), 'a missing permission still lets the other reads run');
	pg_assert_false(pg_cloudflare_token_rejected($answer(429, 971, 'Rate limited')), 'a rate limit');
	// 9109 is also Cloudflare's code for a valid token without one permission
	// (an audit log read with a zone-only token): it must not stop the reads.
	pg_assert_true(pg_cloudflare_token_rejected($answer(403, 9109, 'Invalid access token')), '9109 for an unknown token');
	pg_assert_false(pg_cloudflare_token_rejected($answer(403, 9109, 'Unauthorized to access requested resource')), '9109 for a missing permission');
	pg_assert_same('Cloudflare refused the API token: it has no permission for this, or it was revoked.', pg_cloudflare_known_reason(9109, 'Unauthorized to access requested resource', 403), 'said as a missing permission');
	pg_assert_false(pg_cloudflare_token_rejected(array('status' => 0, 'json' => null)), 'no answer');
	pg_assert_false(pg_cloudflare_token_rejected(array('status' => 200, 'json' => array('success' => true))), 'a good answer');

	$source = cloudflare_failed_reads_source();
	pg_assert_contains("\$refusal = cf_token_refusal();\n    if (\$refusal !== null) {\n        return \$refusal;", $source, 'cf_request() and cf_graphql() send nothing after a refusal');
	pg_assert_same(2, substr_count($source, 'return cf_token_refusal(['), 'both keep the first refusal');
	pg_assert_contains('https://dash.cloudflare.com/profile/api-tokens', $source, 'the one reason links to the token page');

	$tr = pg_lang_map('tr');
	pg_assert_true(isset($tr['Open API Tokens on Cloudflare']), 'Turkish for the link');
}
