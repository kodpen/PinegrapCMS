<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// What an integration needs to know before it sends anything.
//
// Chiefly the currency and its minor unit, because every money field in this API
// is an integer count of minor units and a client that assumes two decimal
// places is wrong in several currencies; and the order status vocabulary, so
// nobody hard codes a list that a later release adds to.
//
// The old surface exposed the whole settings row here, writable - a key could
// change the site's hostname and its payment gateway. Nothing about a
// marketplace integration needs that, so this replacement is read-only and
// narrow on purpose.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

function api_meta_read($params) {

	require_once(dirname(__FILE__) . '/changes.php');
	require_once(dirname(__FILE__) . '/orders.php');
	require_once(dirname(__FILE__) . '/store.php');

	$currency_code = defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : 'USD';

	$meta = array(
		'api_version'    => api_version(),
		'software'       => 'Pinegrap',
		'language'       => api_text_language(),
		'site' => array(
			'title'    => defined('TITLE') ? TITLE : '',
			'hostname' => defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '',
			'timezone' => api_meta_timezone()
		),
		'ecommerce' => array(
			'enabled'  => (defined('ECOMMERCE') && ECOMMERCE === true),
			'taxable'  => (defined('ECOMMERCE_TAX') && ECOMMERCE_TAX == true),
			// What a product with no rate of its own is charged at in this
			// shop's own country. A listing needs a rate per article, so a
			// connector reads product.tax_rate and falls back to this when it
			// is null; without the figure here that fallback is a guess.
			//
			// Null when the site's country sits in no tax zone and is not on
			// the EU list in use, which is the same as saying no tax is
			// charged there.
			'default_tax_rate' => (pg_shop_own_rate() !== false)
				? (float)pg_shop_own_rate()
				: null,
			// What the shop's own screens show and take a weight and a size in
			// (Units of measure). A product is written and read in pounds and
			// inches unless a unit is named.
			'weight_unit'    => pg_site_metric_units() ? 'kg' : 'lb',
			'dimension_unit' => pg_site_metric_units() ? 'cm' : 'in',
			'currency' => array(
				'code'          => $currency_code,
				// Plain text (₺, not &#8378;), as GET /store/currencies gives it.
				'symbol'        => defined('BASE_CURRENCY_SYMBOL') ? api_currency_symbol_text(BASE_CURRENCY_SYMBOL) : '',
				'minor_units'   => api_currency_minor_units($currency_code),
				// Spelled out because it is the single most common way to get an
				// integration wrong: 1999 is 19.99, not 1999.00. minor_units says how
				// many decimals the currency is shown with; it does not scale amounts.
				'money_format'  => 'Money is in minor units: hundredths, also in yen. 1999 is 19.99, 500000 is 5000 yen, and 1255 is 12.550 Kuwaiti dinars: a third decimal other than 0 cannot be sent.'
			)
		),
		'order_statuses' => api_order_statuses(),
		'version'        => api_meta_version(),
		'features'       => api_meta_features(),
		'security'       => api_meta_security(),
		'jobs'           => api_meta_jobs(),
		'uploads'        => api_meta_uploads(),
		// The types GET /changes/deleted answers, and those it knows but
		// cannot: their deletes are not recorded on every path.
		'deleted_records' => api_changes_deleted_coverage(),
		'scopes'         => api_current_scopes(),
		'server_time'    => api_time(time())
	);

	$workspace = api_meta_workspace();

	if ($workspace !== null) {

		$meta['workspace'] = $workspace;

	}

	api_ok($meta);

}

// The Workspace values a team device shows before it opens a form: the
// minutes the planning board counts for a task with no estimate, and the
// working day a person's profile falls back to (both read in init.php).
// Null, and so left out, while the Workspace is off.
function api_meta_workspace() {

	if (!defined('WORKSPACE_ENABLED') || WORKSPACE_ENABLED != true) {

		return null;

	}

	return api_meta_workspace_values(
		defined('WS_DEFAULT_TASK_MINUTES') ? WS_DEFAULT_TASK_MINUTES : null,
		defined('WS_DAY_MINUTES') ? WS_DAY_MINUTES : null
	);

}

// The values as GET /meta gives them, with init.php's own fallbacks (60 and
// 480) when a constant is missing. Pure.
function api_meta_workspace_values($task_minutes, $day_minutes) {

	return array(
		'default_task_minutes' => ($task_minutes === null) ? 60 : (int)$task_minutes,
		'day_minutes'          => ($day_minutes === null) ? 480 : (int)$day_minutes
	);

}

// The language error messages, role names and notification texts come in: the
// code lang() picks, when that language has a file of its own.
function api_text_language() {

	return api_text_language_pick(
		defined('FRONTEND_LANGUAGE') ? FRONTEND_LANGUAGE : '',
		function_exists('pg_tr_suspend') && pg_tr_suspend(),
		defined('ENFORCEMENT_SOFTWARE_LANGUAGE') ? ENFORCEMENT_SOFTWARE_LANGUAGE : '',
		defined('SOFTWARE_LANGUAGE') ? SOFTWARE_LANGUAGE : '',
		'pg_tr_ui_has_file'
	);

}

// The order lang() picks its language in, kept apart so it is testable. A
// language with no file (a front-end language reached through ?pg_lang=) keeps
// lang()'s English source text, so it is answered as 'en'.
function api_text_language_pick($frontend, $suspended, $enforced, $software, $has_file) {

	$code = 'en';

	if ((string)$frontend !== '' && !$suspended) {

		$code = (string)$frontend;

	} elseif ((string)$enforced !== '') {

		$code = (string)$enforced;

	} elseif ((string)$software !== '') {

		$code = (string)$software;

	}

	if (($code !== 'en') && !call_user_func($has_file, $code)) {

		return 'en';

	}

	return $code;

}

// The zone the site's days are counted in: the site setting init.php sets, or
// the server's own when the setting is empty. PHP always has one, so this is
// never ''.
function api_meta_timezone() {

	return date_default_timezone_get();

}

// Which software this is answering, and whether the operator has an upgrade
// waiting. An integration that has to work against several installations reads
// this instead of probing for the endpoints it hopes are there.
function api_meta_version() {

	return array(
		'number'           => defined('VERSION') ? VERSION : '',
		'channel'          => defined('SOFTWARE_UPDATE_CHANNEL') ? SOFTWARE_UPDATE_CHANNEL : 'stable',
		'update_available' => (defined('SOFTWARE_UPDATE_AVAILABLE') && SOFTWARE_UPDATE_AVAILABLE)
	);

}

// The modules an operator can switch on, as plain on and off. A client that
// finds forms switched off knows the empty answer it just received is the
// site's configuration rather than a fault.
//
// The shop is not in this list: it has a block of its own above, with the
// currency and the tax setting a connector actually needs.
function api_meta_features() {

	return array(
		'forms'               => (defined('FORMS') && FORMS == true),
		'calendars'           => (defined('CALENDARS') && CALENDARS == true),
		'ads'                 => (defined('ADS') && ADS == true),
		'affiliate_program'   => (defined('AFFILIATE_PROGRAM') && AFFILIATE_PROGRAM == true),
		'visitor_tracking'    => (defined('VISITOR_TRACKING') && VISITOR_TRACKING == true),
		'chat'                => (defined('CHAT_ENABLED') && CHAT_ENABLED == true),
		'barcode'             => (defined('BARCODE_ENABLED') && BARCODE_ENABLED == true),
		'erp'                 => (defined('ERP_ENABLED') && ERP_ENABLED == true),
		'mobile'              => (defined('MOBILE') && MOBILE == true),
		'captcha'             => (defined('CAPTCHA') && CAPTCHA == true),
		'performance_monitor' => (defined('PERF_MONITOR_ENABLED') && PERF_MONITOR_ENABLED == true),
		'native_push'         => api_meta_native_push(),
		'quiet_hours'         => api_meta_quiet_hours()
	);

}

// Whether a person can read and set their own quiet hours over the API
// (quiet_hours on GET /auth/me, POST /workspace/quiet-hours): the Workspace
// is on and its database step has run.
function api_meta_quiet_hours() {

	return defined('WORKSPACE_ENABLED') && (WORKSPACE_ENABLED == true)
		&& function_exists('ws_quiet_hours_ready') && ws_quiet_hours_ready();

}

// Whether a team device can register for native push (POST /push/devices):
// a push service address, a VAPID key and the database step are all there.
function api_meta_native_push() {

	require_once(PG_FUNCTIONS_DIR . '/includes/push.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/push_broker.php');

	return pg_push_broker_ready();

}

// Whether the site is defending itself, and nothing about how.
//
// The firewall's own settings - its sensitivity, the request ceilings, the
// exclusion and trusted-proxy lists, the automatic ban threshold - are a map of
// the defence and stay inside. What an integration legitimately needs is the
// posture: a request of its own that disappears is explained by 'block' here,
// and by nothing else it can see.
function api_meta_security() {

	$settings = api_settings();

	return array(
		'firewall'           => function_exists('waf_mode') ? waf_mode() : 'off',
		'security_headers'   => (function_exists('waf_setting') && (waf_setting('security_headers', '1') == true)),
		'api_requires_https' => !empty($settings['require_https'])
	);

}

// The scheduled jobs and whether they are actually running.
//
// Half of what this API reports is produced by those jobs rather than by a
// request: the structure half of an SEO score, the webhook queue, the
// marketplace sync. A client that sees a score that never moves has no way to
// tell a healthy site with nothing to fix from an installation whose cron was
// never set up, and this is that answer.
function api_meta_jobs() {

	if (!function_exists('pg_cron_jobs')) {

		return array();

	}

	// The time each job last finished, not the dispatcher's stamp, which it
	// writes after every tick, crashed or cut at its budget too
	// (pg_cron_health_runs()).
	$runs = pg_cron_health_last_runs();

	// null means the table the answer is read from does not exist, which is an
	// installation that has not run the upgrade. Reported as "not known" rather
	// than as "never ran".
	$known = is_array($runs);

	$now = time();

	$out = array();

	foreach (pg_cron_jobs() as $name => $job) {

		// The general job is not selected from a list: it is the dispatcher, and
		// the server's own scheduler is what starts it. There is no switch here
		// to report for it, so it answers null rather than a false that would
		// read as "switched off".
		$dispatched = (!empty($job['dispatch']) || !empty($job['inline']));

		$enabled = $dispatched
			? (function_exists('pg_cron_job_is_enabled') && pg_cron_job_is_enabled($name))
			: null;

		$last = ($known && isset($runs[$name])) ? (int)$runs[$name] : 0;

		// A job the operator has not switched on is not late; it is off.
		$stale = false;

		if ($known && ($enabled !== false)) {

			$stale = ($last === 0) || (($now - $last) > (int)$job['stale_after']);

		}

		$out[] = array(
			'name'        => $name,
			'label'       => $job['label'],
			'enabled'     => $enabled,
			'last_run_at' => ($known && ($last > 0)) ? api_time($last) : null,
			'stale'       => $stale
		);

	}

	return $out;

}

// What a file sent to this site may weigh, and what happens to an image when it
// arrives. Read before an upload rather than after a refusal.
function api_meta_uploads() {

	$out = array(
		'max_file_bytes'    => null,
		'max_request_bytes' => null,
		'max_json_bytes'    => null,
		'image'             => null
	);

	if (function_exists('pg_upload_limits')) {

		$limits = pg_upload_limits();

		$out['max_file_bytes']    = isset($limits['file_max']) ? (int)$limits['file_max'] : null;
		$out['max_request_bytes'] = isset($limits['request_max']) ? (int)$limits['request_max'] : null;
		$out['max_json_bytes']    = isset($limits['json_max']) ? (int)$limits['json_max'] : null;

	}

	if (function_exists('pg_image_settings')) {

		$image = pg_image_settings();

		$out['image'] = array(
			// Pixels on the longest side. An image sent larger than this is
			// scaled down on arrival when the product profile is used.
			'product_max_dimension' => isset($image['product_max_dimension']) ? (int)$image['product_max_dimension'] : null,
			'file_max_dimension'    => isset($image['file_max_dimension']) ? (int)$image['file_max_dimension'] : null,
			'quality'               => isset($image['resize_quality']) ? (int)$image['resize_quality'] : null
		);

	}

	return $out;

}

// How many decimals the currency is shown with: two for almost every one.
// Amounts are hundredths all the same, in a currency without decimals too,
// so a client divides by a hundred and then rounds to these.
function api_currency_minor_units($code) {

	$code = strtoupper(trim((string)$code));

	$zero_decimal = array('JPY', 'KRW', 'VND', 'CLP', 'ISK', 'XAF', 'XOF', 'XPF', 'RWF', 'UGX', 'PYG', 'DJF', 'GNF', 'KMF', 'MGA', 'BIF', 'VUV');

	if (in_array($code, $zero_decimal, true)) {

		return 0;

	}

	if (pg_currency_thousandths($code)) {

		return 3;

	}

	return 2;

}

// What this endpoint returns, declared for the OpenAPI document. It is the one
// object with no presenter of its own - the handler builds it inline - so this
// is written against that handler and the four helpers it calls.
function api_meta_schema() {

	return array(
		'api_version' => 'integer',
		'software'    => 'string',
		'language'    => 'string',
		'site' => array(
			'title'    => 'string',
			'hostname' => 'string',
			'timezone' => 'string'
		),
		'ecommerce' => array(
			'enabled'          => 'boolean',
			'taxable'          => 'boolean',
			'default_tax_rate' => 'number?',
			'weight_unit'      => 'string',
			'dimension_unit'   => 'string',
			'currency' => array(
				'code'         => 'string',
				'symbol'       => 'string',
				'minor_units'  => 'integer',
				'money_format' => 'string'
			)
		),
		'order_statuses' => 'string[]',
		'version' => array(
			'number'           => 'string',
			'channel'          => 'string',
			'update_available' => 'boolean'
		),
		'features' => array(
			'forms'               => 'boolean',
			'calendars'           => 'boolean',
			'ads'                 => 'boolean',
			'affiliate_program'   => 'boolean',
			'visitor_tracking'    => 'boolean',
			'chat'                => 'boolean',
			'barcode'             => 'boolean',
			'erp'                 => 'boolean',
			'mobile'              => 'boolean',
			'captcha'             => 'boolean',
			'performance_monitor' => 'boolean',
			'native_push'         => 'boolean',
			'quiet_hours'         => 'boolean'
		),
		'security' => array(
			'firewall'          => 'string',
			'security_headers'  => 'boolean',
			'api_requires_https' => 'boolean'
		),
		'jobs' => array(array(
			'name'        => 'string',
			'label'       => 'string',
			'enabled'     => 'boolean?',
			'last_run_at' => 'datetime?',
			'stale'       => 'boolean'
		)),
		'uploads' => array(
			'max_file_bytes'    => 'integer',
			'max_request_bytes' => 'integer',
			'max_json_bytes'    => 'integer',
			'image' => array(
				'product_max_dimension' => 'integer',
				'file_max_dimension'    => 'integer',
				'quality'               => 'integer'
			)
		),
		'deleted_records' => array(
			'covered'     => 'string[]',
			'not_covered' => 'string[]'
		),
		'scopes'      => 'string[]',
		// Left out while the Workspace is off.
		'workspace'   => 'MetaWorkspace?',
		'server_time' => 'datetime'
	);

}

function api_meta_workspace_schema() {

	return array(
		'default_task_minutes' => 'integer',
		'day_minutes'          => 'integer'
	);

}
