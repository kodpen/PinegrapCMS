<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Visitor traffic, added up: visits and page views by day or hour, the most
// viewed content, and visits broken down by where they came from.
//
// Only totals leave the site. A visit's own row carries an IP address and a
// city, and nothing here hands out a single visit: the visitor screens open
// that to the people who may see it, and a machine counting traffic does not
// need it.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

// The window a report covers, from the from and to parameters: the last thirty
// days when neither is sent, and never longer than $max_days.
function api_visitors_window($params, $max_days) {

	$to = isset($params['to']) ? (int)$params['to'] : time();

	// Counted in calendar days from noon: a clock change in between makes 29
	// times 86400 seconds land on the day before or after.
	$from = isset($params['from']) ? (int)$params['from'] : strtotime(date('Y-m-d', $to) . ' 12:00:00 -29 days');

	if ($from > $to) {

		api_fail_validation(lang('from is after to.'), 'from');

	}

	$first = date('Y-m-d', $from);

	$last = date('Y-m-d', $to);

	$days = (int)round((strtotime($last . ' 12:00:00') - strtotime($first . ' 12:00:00')) / 86400) + 1;

	if ($days > $max_days) {

		api_fail_validation(lang(array(
			'string' => 'The window is longer than {var:1} days. Ask for a shorter one.',
			'vars'   => $max_days
		)), 'from');

	}

	return array('from' => $from, 'to' => $to, 'first' => $first, 'last' => $last, 'days' => $days);

}

// Visits and page views from the hourly rollup, one entry per day or hour of
// the window, empty ones included so a chart needs no gap filling.
function api_reports_traffic($params) {

	$interval = (isset($params['interval']) && ($params['interval'] === 'hour')) ? 'hour' : 'day';

	$window = api_visitors_window($params, ($interval === 'hour') ? 31 : 400);

	$stats = pg_visitor_stats_range($window['first'], $window['last']);

	$periods = array();

	$totals = array('visits' => 0, 'page_views' => 0);

	for ($day = 0; $day < $window['days']; $day++) {

		$date = date('Y-m-d', strtotime($window['first'] . ' 12:00:00') + ($day * 86400));

		$hours = isset($stats[$date]) ? $stats[$date] : array();

		$day_visits = 0;

		$day_views = 0;

		for ($hour = 0; $hour < 24; $hour++) {

			$visits = isset($hours[$hour]) ? (int)$hours[$hour]['visitors'] : 0;

			$views = isset($hours[$hour]) ? (int)$hours[$hour]['page_views'] : 0;

			$day_visits += $visits;

			$day_views += $views;

			if ($interval === 'hour') {

				$periods[] = array('period' => $date . ' ' . sprintf('%02d', $hour) . ':00', 'visits' => $visits, 'page_views' => $views);

			}

		}

		if ($interval === 'day') {

			$periods[] = array('period' => $date, 'visits' => $day_visits, 'page_views' => $day_views);

		}

		$totals['visits'] += $day_visits;

		$totals['page_views'] += $day_views;

	}

	api_ok(array(
		'from'             => $window['first'],
		'to'               => $window['last'],
		'interval'         => $interval,
		'visitor_tracking' => (defined('VISITOR_TRACKING') && VISITOR_TRACKING == true),
		'totals'           => $totals,
		'periods'          => $periods
	));

}

function api_traffic_report_schema() {

	return array(
		'from'             => 'string',
		'to'               => 'string',
		'interval'         => 'string',
		'visitor_tracking' => 'boolean',
		'totals'           => array('visits' => 'integer', 'page_views' => 'integer'),
		'periods'          => array(array('period' => 'string', 'visits' => 'integer', 'page_views' => 'integer'))
	);

}

// One page, product, product group or form record, with its views. A
// record is named by its title, with its form's name; a product by its code,
// which integrations match on, by its name when it has none.
function api_top_content_present($row) {

	return array(
		'label'     => (string)(isset($row['product_code']) ? $row['product_code'] : $row['label']),
		'url'       => (string)$row['url'],
		'views'     => (int)$row['views'],
		'page_id'   => ((int)$row['page_id'] > 0) ? (int)$row['page_id'] : null,
		'page_name' => (string)$row['page_name'],
		// product, product_group or form when one item on the page was viewed;
		// null for the page itself.
		'item_type' => ((string)$row['item_type'] !== '') ? (string)$row['item_type'] : null,
		'item_id'   => ((int)$row['item_id'] > 0) ? (int)$row['item_id'] : null,
		'title'     => (isset($row['title']) && ((string)$row['title'] !== '')) ? (string)$row['title'] : null,
		'record_id' => (isset($row['record_id']) && ((int)$row['record_id'] > 0)) ? (int)$row['record_id'] : null,
		'form_name' => (isset($row['form_name']) && ((string)$row['form_name'] !== '')) ? (string)$row['form_name'] : null
	);

}

function api_top_content_schema() {

	return array(
		'label'     => 'string',
		'url'       => 'string',
		'views'     => 'integer',
		'page_id'   => 'integer?',
		'page_name' => 'string',
		'item_type' => 'string?',
		'item_id'   => 'integer?',
		'title'     => 'string?',
		'record_id' => 'integer?',
		'form_name' => 'string?'
	);

}

function api_reports_top_content($params) {

	api_reports_top_content_for(api_reads_for(), $params);

}

// The same for the person whose rights it is read with: the owner is told a
// record by name as the panel tells them (pg_visitor_records_told_sql()).
function api_reports_top_content_for($owner, $params) {

	$window = api_visitors_window($params, 400);

	$limit = isset($params['limit']) ? (int)$params['limit'] : 10;

	$out = array();

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_records.php');

	// Records rank among the pages; the page drawing them is left out.
	$told = pg_visitor_records_told_sql($window['first'], $window['last'], $owner);

	$rows = pg_visitor_record_top_content($window['first'], $window['last'], $limit + 1, $told);

	foreach (array_slice($rows, 0, $limit) as $row) {

		$out[] = api_top_content_present($row);

	}

	api_ok_list($out, $limit, null, null, array(), count($rows) > $limit);

}

// What a visit can be counted by, and the visitors column (or expression) it is.
function api_visitors_dimensions() {

	// The channel is the rule the daily summary keeps (pg_visitor_channel_sql()):
	// paid, email, ai, organic, social, referral or direct.
	$channel = pg_visitor_channel_sql();

	return array(
		'referrer_host'     => 'referring_host_name',
		'search_engine'     => 'referring_search_engine',
		'search_terms'      => 'referring_search_terms',
		'channel'           => $channel,
		'landing_page'      => 'landing_page_name',
		'tracking_code'     => 'tracking_code',
		'utm_source'        => 'utm_source',
		'utm_medium'        => 'utm_medium',
		'utm_campaign'      => 'utm_campaign',
		'utm_term'          => 'utm_term',
		'utm_content'       => 'utm_content',
		'country'           => 'country',
		'state'             => 'state',
		'city'              => 'city',
		'form'              => 'custom_form_name',
		'site_search_terms' => 'site_search_terms',
		'device'            => pg_schema_has('visitors', 'user_agent') ? pg_visitor_device_sql(pg_visitor_text_sql('user_agent')) : "''"
	);

}

// The dimension of the daily summary (includes/fn/visitor_retention.php) each
// one is kept under once the rows of its day are gone.
function api_visitors_summary_dimensions() {

	return array(
		'referrer_host'     => 'referring_host_name',
		'search_engine'     => 'referring_search_engine',
		'search_terms'      => 'referring_search_terms',
		'channel'           => 'channel',
		'landing_page'      => 'landing_page_name',
		'tracking_code'     => 'tracking_code',
		'utm_source'        => 'utm_source',
		'utm_medium'        => 'utm_medium',
		'utm_campaign'      => 'utm_campaign',
		'utm_term'          => 'utm_term',
		'utm_content'       => 'utm_content',
		'country'           => 'country',
		'state'             => 'state',
		'city'              => 'city',
		'form'              => 'custom_form_name',
		'site_search_terms' => 'site_search_terms',
		'device'            => 'device'
	);

}

function api_visitors_figures($row) {

	return array(
		'visits'             => (int)$row['visits'],
		'page_views'         => (int)$row['page_views'],
		'forms_submitted'    => (int)$row['forms_submitted'],
		'orders_created'     => (int)$row['orders_created'],
		'orders_checked_out' => (int)$row['orders_checked_out'],
		'orders_completed'   => (int)$row['orders_completed'],
		'order_total'        => api_money($row['order_total'])
	);

}

function api_visitors_figures_schema() {

	return array(
		'visits'             => 'integer',
		'page_views'         => 'integer',
		'forms_submitted'    => 'integer',
		'orders_created'     => 'integer',
		'orders_checked_out' => 'integer',
		'orders_completed'   => 'integer',
		'order_total'        => 'integer'
	);

}

// Visits in the window counted by one dimension, largest first, as the visitor
// report screen summarises them (includes/fn/visitor_figures.php): the daily
// summary for the days it holds, the rows for the rest. summary_days and
// raw_days say how many days each answered.
function api_reports_visitors($params) {

	$window = api_visitors_window($params, 400);

	$by = (string)$params['by'];

	$summary_dimensions = api_visitors_summary_dimensions();

	$limit = isset($params['limit']) ? (int)$params['limit'] : 50;

	// by is one of the route's values, each kept in the summary.
	$figures = pg_visitor_breakdown($summary_dimensions[$by], $window['first'], $window['last'], $limit, isset($params['sort']) ? (string)$params['sort'] : 'visits');

	$out = array();

	foreach ($figures['rows'] as $row) {

		$value = (string)$row['value'];

		$out[] = array_merge(
			// An empty value is a visit that had none: no referrer is a direct
			// visit, no campaign is traffic that did not come from one.
			array('value' => ($value !== '') ? $value : null),
			api_visitors_figures($row)
		);

	}

	api_ok(array(
		'from'         => $window['first'],
		'to'           => $window['last'],
		'by'           => $by,
		'totals'       => api_visitors_figures($figures['totals']),
		'rows'         => $out,
		'summary_to'   => $figures['summary_to'],
		'summary_days' => $figures['summary_days']
	));

}

function api_visitor_breakdown_schema() {

	return array(
		'from'   => 'string',
		'to'     => 'string',
		'by'     => 'string',
		'totals'     => api_visitors_figures_schema(),
		'rows'       => array(array_merge(array('value' => 'string?'), api_visitors_figures_schema())),
		'summary_to'   => 'date?',
		'summary_days' => 'integer'
	);

}

// What AI assistants and AI search indexers fetched, what the site tells
// them, and the visits their answers sent (includes/fn/ai_visibility.php).
function api_reports_ai_visibility($params) {

	if (!function_exists('pg_ai_visibility_ready') || !pg_ai_visibility_ready()) {

		api_fail(503, 'service_unavailable', lang('The database has not been upgraded yet. Run the software update first.'));

	}

	$window = api_visitors_window($params, 400);

	$limit = isset($params['limit']) ? (int)$params['limit'] : 10;

	$settings = pg_ai_crawler_settings();

	$days = pg_ai_fetches_by_day($window['first'], $window['last']);

	$bots = array();

	foreach (pg_ai_fetch_bot_totals($days, pg_ai_bot_policy($settings)) as $bot) {

		$bots[] = array(
			'bot'              => $bot['bot'],
			'kind'             => $bot['kind'],
			'fetches'          => (int)$bot['fetches'],
			'firewall_allowed' => (bool)$bot['firewall_allowed']
		);

	}

	$top_pages = array();

	foreach (pg_ai_top_pages($window['first'], $window['last'], $limit) as $row) {

		$top_pages[] = array(
			'bot'       => $row['bot'],
			'page_id'   => (int)$row['page_id'],
			'page_name' => (string)$row['page_name'],
			'label'     => (string)$row['label'],
			'url'       => (string)$row['url'],
			'fetches'   => (int)$row['fetches']
		);

	}

	$unfetched = pg_ai_unfetched_pages($window['first'], $window['last'], 50);

	$referrals = pg_ai_referrals($window['first'], $window['last']);

	$assistants = array();

	foreach ($referrals['assistants'] as $row) {

		$assistants[] = array_merge(array('assistant' => $row['assistant']), api_ai_referral_figures($row));

	}

	api_ok(array(
		'from'            => $window['first'],
		'to'              => $window['last'],
		'bots'            => $bots,
		'days'            => $days,
		'top_pages'       => $top_pages,
		'unfetched_pages' => array('total' => (int)$unfetched['total'], 'pages' => $unfetched['pages']),
		'robots_ai_rules' => !empty($settings['rules']),
		'llms_txt'        => !empty($settings['llms']),
		'referrals'       => array(
			'totals'     => api_ai_referral_figures($referrals['totals']),
			'assistants' => $assistants,
			'summary_to' => $referrals['summary_to']
		)
	));

}

function api_ai_referral_figures($row) {

	return array(
		'visits'           => (int)$row['visits'],
		'page_views'       => (int)$row['page_views'],
		'forms_submitted'  => (int)$row['forms_submitted'],
		'orders_completed' => (int)$row['orders_completed'],
		'order_total'      => api_money($row['order_total'])
	);

}

function api_ai_referral_figures_schema() {

	return array(
		'visits'           => 'integer',
		'page_views'       => 'integer',
		'forms_submitted'  => 'integer',
		'orders_completed' => 'integer',
		'order_total'      => 'integer'
	);

}

function api_ai_visibility_report_schema() {

	return array(
		'from'            => 'string',
		'to'              => 'string',
		'bots'            => array(array('bot' => 'string', 'kind' => 'string', 'fetches' => 'integer', 'firewall_allowed' => 'boolean')),
		'days'            => array(array('day' => 'string', 'bot' => 'string', 'fetches' => 'integer')),
		'top_pages'       => array(array('bot' => 'string', 'page_id' => 'integer', 'page_name' => 'string', 'label' => 'string', 'url' => 'string', 'fetches' => 'integer')),
		'unfetched_pages' => array('total' => 'integer', 'pages' => array(array('page_id' => 'integer', 'page_name' => 'string'))),
		'robots_ai_rules' => 'boolean',
		'llms_txt'        => 'boolean',
		'referrals'       => array(
			'totals'     => api_ai_referral_figures_schema(),
			'assistants' => array(array_merge(array('assistant' => 'string'), api_ai_referral_figures_schema())),
			'summary_to' => 'date?'
		)
	);

}

// Google's figures for the site in the window, from what the Search Console
// job downloaded (includes/fn/search_console.php): totals, each day, the top
// searches and the top pages. Google publishes two or three days late:
// latest_day is the last day it has figures for, and the days after it read
// as zeros. linked false is a site not linked to Search Console, answered
// with empty figures rather than an error.
function api_reports_search($params) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/search_console.php');

	$window = api_visitors_window($params, 400);

	$limit = isset($params['limit']) ? (int)$params['limit'] : 25;

	$sort = isset($params['sort']) ? (string)$params['sort'] : 'clicks';

	$linked = pg_gsc_schema_ready() && pg_gsc_linked();

	$latest = $linked ? pg_gsc_latest_day() : '';

	$out = array(
		'linked'     => $linked,
		'from'       => $window['first'],
		'to'         => $window['last'],
		'latest_day' => ($latest !== '') ? $latest : null,
		'totals'     => api_search_figures(array('clicks' => 0, 'impressions' => 0, 'ctr' => 0, 'position' => 0)),
		'days'       => array(),
		'queries'    => array(),
		'pages'      => array()
	);

	if ($linked) {

		$out['totals'] = api_search_figures(pg_gsc_totals($window['first'], $window['last']));

		foreach (pg_gsc_daily($window['first'], $window['last']) as $day => $figures) {

			$out['days'][] = array('date' => $day, 'clicks' => (int)$figures['clicks'], 'impressions' => (int)$figures['impressions']);

		}

		foreach (pg_gsc_top('query', $window['first'], $window['last'], $limit, $sort) as $row) {

			$out['queries'][] = array_merge(array('query' => (string)$row['name']), api_search_figures($row));

		}

		foreach (pg_gsc_top('page', $window['first'], $window['last'], $limit, $sort) as $row) {

			$out['pages'][] = array_merge(array('url' => (string)$row['name']), api_search_figures($row));

		}

	}

	api_ok($out);

}

// Clicks, impressions, the click rate as a fraction and the average position,
// rounded so a client does not get float noise.
function api_search_figures($row) {

	return array(
		'clicks'      => (int)$row['clicks'],
		'impressions' => (int)$row['impressions'],
		'ctr'         => round((float)$row['ctr'], 4),
		'position'    => round((float)$row['position'], 2)
	);

}

function api_search_figures_schema() {

	return array(
		'clicks'      => 'integer',
		'impressions' => 'integer',
		'ctr'         => 'number',
		'position'    => 'number'
	);

}

function api_search_report_schema() {

	return array(
		'linked'     => 'boolean',
		'from'       => 'string',
		'to'         => 'string',
		'latest_day' => 'date?',
		'totals'     => api_search_figures_schema(),
		'days'       => array(array('date' => 'date', 'clicks' => 'integer', 'impressions' => 'integer')),
		'queries'    => array(array_merge(array('query' => 'string'), api_search_figures_schema())),
		'pages'      => array(array_merge(array('url' => 'string'), api_search_figures_schema()))
	);

}

// Each page of the site with Google's figures beside the visits that began
// on it, their forms and orders, its page views and its SEO score
// (includes/fn/visitor_pages.php). A Google address and a site page meet on
// their path; pages only one side knows are listed too, with null for the
// side that does not know them.
function api_reports_pages($params) {

	api_reports_pages_for(api_reads_for(), $params);

}

// The same for the person whose rights it is read with: a record the owner is
// not told by name has no row and is not in total.
function api_reports_pages_for($owner, $params) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_pages.php');

	$window = api_visitors_window($params, 400);

	$limit = isset($params['limit']) ? (int)$params['limit'] : 50;

	$sort = (isset($params['sort']) && in_array($params['sort'], array('clicks', 'visits', 'score'), true)) ? $params['sort'] : 'clicks';

	$page_id = isset($params['page_id']) ? (int)$params['page_id'] : 0;

	// One page: its row alone, with its views by day and its busiest day.
	if (($page_id > 0) && !db_value("SELECT page_id FROM page WHERE page_id = '" . $page_id . "'")) {

		api_fail_not_found(lang('Page'));

	}

	$linked = pg_gsc_schema_ready() && pg_gsc_linked();

	$answer = pg_visitor_pages($window['first'], $window['last'], $linked, $owner);

	$all = ($page_id > 0) ? api_reports_pages_of($answer['rows'], $page_id, pg_visitor_pages_records(array())) : $answer['rows'];

	$rows = array();

	$shown = array_slice(pg_visitor_pages_sort($all, $sort), 0, $limit);

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_record.php');

	$fresh = pg_seo_record_scores(array_column($shown, 'record_id'), true);

	foreach ($shown as $row) {

		// A record's score is its own, and is told while it is about the
		// record as it is.
		if (!empty($row['record_id'])) {

			$row['score_stale'] = !isset($fresh[(int)$row['record_id']]);

		}

		$rows[] = api_page_figures($row);

	}

	$days = ($page_id > 0) ? pg_visitor_page_days($page_id, $window['first'], $window['last']) : array();

	api_ok(array(
		'linked'       => $linked,
		'from'         => $window['first'],
		'to'           => $window['last'],
		'sort'         => $sort,
		'page_id'      => ($page_id > 0) ? $page_id : null,
		'total'        => count($all),
		'rows'         => $rows,
		'days'         => $days,
		'busiest_day'  => pg_visitor_page_busiest($days),
		'summary_to'   => $answer['summary_to'],
		'summary_days' => $answer['summary_days']
	));

}

// The rows of GET /reports/pages a page_id names: the page's own address,
// its record addresses not included. Every page marked as home is counted on
// the root's one row, which carries the id and score of the first of them:
// asked for another home page, that row takes the id and score of the page
// asked for. $homes is pg_visitor_pages_records() of the home pages. Pure.
function api_reports_pages_of($rows, $page_id, $homes = array()) {

	$rows = (array)$rows;

	foreach ((array)$homes as $home) {

		if (((int)$home['page_id'] === (int)$page_id) && ((string)$home['page_home'] === 'yes') && isset($rows[''])) {

			$rows['']['page_id'] = (int)$page_id;

			$rows['']['score'] = !empty($home['scored']) ? (int)$home['seo_score'] : null;

			$rows['']['score_stale'] = !empty($home['stale']);

		}

	}

	$out = array();

	foreach ($rows as $key => $row) {

		if (((int)($row['page_id'] ?? 0) === (int)$page_id) && empty($row['record_id'])) {

			$out[$key] = $row;

		}

	}

	return $out;

}

// One row of GET /reports/pages.
function api_page_figures($row) {

	$key = (string)$row['key'];

	return array(
		'path'        => '/' . $key,
		'home'        => ($key === ''),
		'page_id'     => ($row['page_id'] > 0) ? (int)$row['page_id'] : null,
		'clicks'      => ($row['clicks'] !== null) ? (int)$row['clicks'] : null,
		'impressions' => ($row['impressions'] !== null) ? (int)$row['impressions'] : null,
		'ctr'         => ($row['ctr'] !== null) ? round((float)$row['ctr'], 4) : null,
		'position'    => ($row['position'] !== null) ? round((float)$row['position'], 2) : null,
		'visits'      => (int)$row['visits'],
		'page_views'  => (int)$row['page_views'],
		'forms_submitted'  => (int)$row['forms'],
		'orders_completed' => (int)$row['orders'],
		// None while the page changed since it was scored.
		'seo_score'   => (($row['score'] !== null) && empty($row['score_stale'])) ? (int)$row['score'] : null,
		'title'       => isset($row['title']) ? $row['title'] : null,
		'record_id'   => !empty($row['record_id']) ? (int)$row['record_id'] : null,
		'form_name'   => (isset($row['form_name']) && ($row['form_name'] !== '')) ? (string)$row['form_name'] : null
	);

}

function api_page_figures_schema() {

	return array(
		'path'        => 'string',
		'home'        => 'boolean',
		'page_id'     => 'integer?',
		'clicks'      => 'integer?',
		'impressions' => 'integer?',
		'ctr'         => 'number?',
		'position'    => 'number?',
		'visits'      => 'integer',
		'page_views'  => 'integer',
		'forms_submitted'  => 'integer',
		'orders_completed' => 'integer',
		'seo_score'   => 'integer?',
		'title'       => 'string?',
		'record_id'   => 'integer?',
		'form_name'   => 'string?'
	);

}

// A day of one page's views in GET /reports/pages with page_id.
function api_page_day_schema() {

	return array(
		'date'       => 'date',
		'page_views' => 'integer'
	);

}

function api_pages_report_schema() {

	return array(
		'linked'       => 'boolean',
		'from'         => 'string',
		'to'           => 'string',
		'sort'         => 'string',
		'page_id'      => 'integer?',
		'total'        => 'integer',
		'rows'         => array(api_page_figures_schema()),
		'days'         => 'PageDay[]',
		'busiest_day'  => 'PageDay?',
		'summary_to'   => 'date?',
		'summary_days' => 'integer'
	);

}
