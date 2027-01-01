<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Helpers for Application Access (api_settings.php): which OAuth application
// the site serves, and each application's own request log for the drawer. The
// state of an application (api_app_state()) is also what the webhook
// dispatcher and the Workspace ask before anything goes out to it.

if (!defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
	exit;
}

// The id of the OAuth application pg_oauth_app() serves, read from api_apps
// rows (id, kind, status, expires_at): the oldest active one. When that one
// has expired no application is served (0), as pg_oauth_app() does not fall
// through to the next.
function api_app_oauth_served_id($rows, $now) {

	$oldest = null;

	foreach ((array)$rows as $row) {

		if (!isset($row['kind'], $row['status'], $row['id'])
			|| ($row['kind'] !== 'oauth') || ($row['status'] !== 'active')) {

			continue;

		}

		if (($oldest === null) || ((int)$row['id'] < (int)$oldest['id'])) {

			$oldest = $row;

		}

	}

	if ($oldest === null) {

		return 0;

	}

	$expires = isset($oldest['expires_at']) ? (int)$oldest['expires_at'] : 0;

	if (($expires !== 0) && ($expires <= (int)$now)) {

		return 0;

	}

	return (int)$oldest['id'];

}

// An active OAuth application the site does not serve: its scopes reach no
// connection, so the screen says so instead of listing it as working.
function api_app_oauth_unused($row, $served_id) {

	return isset($row['kind'], $row['status'], $row['id'])
		&& ($row['kind'] === 'oauth')
		&& ($row['status'] === 'active')
		&& ((int)$row['id'] !== (int)$served_id);

}

// Why nothing leaves the site for the subscriptions of an application, or ''
// when they are delivered: 'gone' (no row, $app null), 'expired', 'off'
// (switched off) or 'owner' (a key whose owner is disabled or deleted), as
// api_app_state() tells them. The dispatcher asks it
// (api_webhook_app_usable()), so the screen neither shows "Active" beside a
// subscription nothing is sent to nor queues a sample or a retry the
// dispatcher then deletes. An OAuth application the site does not serve is
// no reason. $app holds the columns of api_app_state_columns(). Pure.
function api_app_hooks_blocked($app, $now) {

	if (!is_array($app)) {

		return 'gone';

	}

	$state = api_app_state($app, $now, 0);

	return in_array($state, array('expired', 'off', 'owner'), true) ? $state : '';

}

// The columns api_app_state() tells an application's state from, for a query
// that reads api_apps with api_app_state_join(); each name begins with
// $prefix where the query has a status of its own. A column its upgrade has
// not added yet is read as null.
function api_app_state_columns($prefix = '') {

	$kind = pg_schema_has('api_apps', 'kind') ? 'api_apps.kind' : 'NULL';

	$disabled = pg_user_has_disabled_at() ? 'user.user_disabled_at' : 'NULL';

	return 'api_apps.status AS ' . $prefix . 'status, api_apps.expires_at AS ' . $prefix . 'expires_at, '
		. $kind . ' AS ' . $prefix . 'kind, user.user_username AS ' . $prefix . 'owner_username, '
		. $disabled . ' AS ' . $prefix . 'owner_disabled_at';

}

// The join api_app_state_columns() needs, after api_apps.
function api_app_state_join() {

	return ' LEFT JOIN user ON user.user_id = api_apps.owner_user_id';

}

// The application's own columns of a row read with a prefix, as
// api_app_state() takes them. Pure.
function api_app_state_row($row, $prefix) {

	$app = array();

	foreach (array('status', 'expires_at', 'kind', 'owner_username', 'owner_disabled_at') as $name) {

		$app[$name] = isset($row[$prefix . $name]) ? $row[$prefix . $name] : null;

	}

	return $app;

}

// The state an application's row shows in the list and the drawer, from its
// api_apps row with the owner's user_username (null when the account was
// deleted) and user_disabled_at: 'off' (switched off), 'expired', 'unused'
// (an active OAuth application the site does not serve), 'owner' (a key
// whose owner is disabled or deleted: auth.php refuses each of its calls,
// 401 or 403 owner_unavailable) or 'on'. A device or OAuth application calls
// as the person who signs in, so only a key looks at its owner. Pure.
function api_app_state($app, $now, $served_id) {

	$expires = isset($app['expires_at']) ? (int)$app['expires_at'] : 0;

	if (($expires > 0) && ($expires < (int)$now)) {

		return 'expired';

	}

	if (!isset($app['status']) || ($app['status'] !== 'active')) {

		return 'off';

	}

	if (api_app_oauth_unused($app, $served_id)) {

		return 'unused';

	}

	$kind = isset($app['kind']) ? (string)$app['kind'] : 'server';

	$owner_gone = array_key_exists('owner_username', $app) && ($app['owner_username'] === null);

	$owner_disabled = !empty($app['owner_disabled_at']);

	if (($kind !== 'device') && ($kind !== 'oauth') && ($owner_gone || $owner_disabled)) {

		return 'owner';

	}

	return 'on';

}

// The site serves one OAuth application (pg_oauth_app()), so a new one is
// refused while another is active: its scopes would never be used. Returns
// the message, or '' when the row may be made.
function api_app_oauth_create_refusal($kind, $existing_name) {

	if (($kind !== 'oauth') || ((string)$existing_name === '')) {

		return '';

	}

	return lang(array(
		'string' => 'This site already has an OAuth app: {var:1}; change its scopes there.',
		'vars'   => h((string)$existing_name)
	));

}

// Every entry of an IP allow list that is no address, CIDR range or IPv4
// wildcard, in the order typed; empty when every entry is one, or when the
// list is not a string. Judged the firewall's way.
function api_app_ip_allowlist_bad_all($allowlist) {

	if (!is_string($allowlist) || !function_exists('waf_valid_ip_pattern')) {

		return array();

	}

	$bad = array();

	foreach (preg_split('/[\s,;]+/', trim($allowlist), -1, PREG_SPLIT_NO_EMPTY) as $entry) {

		if (!waf_valid_ip_pattern($entry) && !in_array($entry, $bad, true)) {

			$bad[] = $entry;

		}

	}

	return $bad;

}

// The first entry of an IP allow list that is no address, CIDR range or
// IPv4 wildcard, or '' when every entry is one. api_ip_allowlist_admits()
// matches nothing for such an entry, so a list holding only bad entries
// would refuse every call made with the key.
function api_app_ip_allowlist_bad($allowlist) {

	$bad = api_app_ip_allowlist_bad_all($allowlist);

	return $bad ? $bad[0] : '';

}

// The drawer's rate limit, typed: the whole number of requests a minute
// from 1 to 6000, null for an empty box (the stored value is kept), or false
// for anything else. An empty box used to be stored as 1 a minute.
function api_app_rate_limit_in($text) {

	$text = is_string($text) ? trim($text) : '';

	if ($text === '') {

		return null;

	}

	if (!preg_match('/^[0-9]{1,4}$/', $text) || ((int)$text < 1) || ((int)$text > 6000)) {

		return false;

	}

	return (int)$text;

}

// The first of the drawer's text fields that is longer than its api_apps
// column, or '' when all fit. The session is non-strict, so MySQL would cut
// a longer value without an error; for the IP allow list a cut inside its
// last range (10.0.0.0/16 -> 10.0.0.0/1) admits addresses never listed.
// Counted in characters, as varchar(N) in utf8mb4 is.
function api_app_text_too_long($fields) {

	$widths = array('name' => 190, 'description' => 500, 'ip_allowlist' => 500);

	foreach ($widths as $field => $width) {

		if (isset($fields[$field]) && is_string($fields[$field])
			&& (mb_strlen($fields[$field], 'UTF-8') > $width)) {

			return $field;

		}

	}

	return '';

}

// One query for the drawer's Logs tab: for every application its own latest
// requests and its own latest errors, each a bounded subquery read backwards
// on the (app_id, timestamp) index, so a busy application cannot push the
// others' requests out of view. The column `list` says which list a row is in.
function api_app_log_sql($app_ids, $limit) {

	$ids = array();

	foreach ((array)$app_ids as $id) {

		$id = (int)$id;

		if ($id > 0) {

			$ids[$id] = true;

		}

	}

	$limit = max(1, (int)$limit);

	$parts = array();

	foreach (array_keys($ids) as $id) {

		$columns = "app_id, method, path, status_code, error_code, duration_ms, timestamp FROM api_request_log WHERE app_id = '" . $id . "'";

		$order = " ORDER BY timestamp DESC, id DESC LIMIT " . $limit;

		$parts[] = "(SELECT 'all' AS list, " . $columns . $order . ")";

		$parts[] = "(SELECT 'errors' AS list, " . $columns . " AND status_code >= 400" . $order . ")";

	}

	return implode(' UNION ALL ', $parts);

}

// The rows of api_app_log_sql() as the drawer reads them: per application an
// 'all' and an 'errors' list. $time_label turns a timestamp into its text.
function api_app_log_group($rows, $time_label) {

	$grouped = array();

	foreach ((array)$rows as $row) {

		$key = (int)$row['app_id'];

		if (!isset($grouped[$key])) {

			$grouped[$key] = array('all' => array(), 'errors' => array());

		}

		$list = ($row['list'] === 'errors') ? 'errors' : 'all';

		$grouped[$key][$list][] = array(
			'method'   => (string)$row['method'],
			'path'     => (string)$row['path'],
			'status'   => (int)$row['status_code'],
			'error'    => (string)$row['error_code'],
			'duration' => (int)$row['duration_ms'],
			'time'     => call_user_func($time_label, (int)$row['timestamp'])
		);

	}

	return $grouped;

}

// How a log row's moment is written: the time alone for today, the date as
// well for an older one, its year only when it is another year's. The day is
// told in $zone, the zone get_absolute_time() prints the label in (the
// person's own or the site's); '' is PHP's default zone. The result is the
// type and year get_absolute_time() is asked for.
function api_app_log_time_type($timestamp, $now, $zone = '') {

	try {
		$tz = new DateTimeZone(($zone !== '') ? (string)$zone : date_default_timezone_get());
	} catch (Exception $exception) {
		$tz = new DateTimeZone(date_default_timezone_get());
	}

	$day = function ($moment, $format) use ($tz) {
		$date = new DateTime('@' . (int)$moment);
		$date->setTimezone($tz);
		return $date->format($format);
	};

	if ($day($timestamp, 'Y-m-d') === $day($now, 'Y-m-d')) {

		return array('type' => 'time', 'year' => false);

	}

	return array('type' => '', 'year' => ($day($timestamp, 'Y') !== $day($now, 'Y')));

}

// The text of a log row's moment, in the site's date and time format and the
// zone get_absolute_time() uses (pg_time_uses_user_zone()).
function api_app_log_time_label($timestamp) {

	$zone = pg_time_uses_user_zone(array()) ? (string)USER_TIMEZONE : '';

	$shape = api_app_log_time_type($timestamp, time(), $zone);

	return get_absolute_time(array(
		'timestamp' => (int)$timestamp,
		'type'      => $shape['type'],
		'year'      => $shape['year'],
		'format'    => 'plain_text'
	));

}

// The permission rows New application's "Automation platform" starting point
// ticks: each scope of $scopes (pg_automation_contract_scopes()) on the row of
// api_scope_groups() that offers it, as 'read' or 'write'; a row offering
// both takes write, which holds read. A scope no row offers (a module that is
// off) is left out. Group key => choice, in the rows' order. Pure.
function api_app_start_choices($scopes, $groups) {

	$scopes = (array)$scopes;

	$choices = array();

	foreach ((array)$groups as $key => $group) {

		if (!empty($group['write']) && in_array($group['write'], $scopes, true)) {

			$choices[$key] = 'write';

		} elseif (!empty($group['read']) && in_array($group['read'], $scopes, true)) {

			$choices[$key] = 'read';

		}

	}

	return $choices;

}

// The label an event row of "New subscription" carries beside its name: the
// part of the site it is about, read from the name's first segment
// (order.created: Orders). A module's event takes the module's label; a
// segment with no area of its own takes $module_label (often ''). Pure.
function api_app_event_area($name, $module_label = '') {

	$first = strtok((string)$name, '.');

	$areas = array(
		'order'           => 'Orders',
		'marketplace'     => 'Marketplaces',
		'shipment'        => 'Orders',
		'cart_quote'      => 'Cart quotes',
		'mail'            => 'E-mail',
		'whatsapp'        => 'WhatsApp',
		'booking'         => 'Bookings',
		'queue'           => 'Queue',
		'subscription'    => 'Subscriptions',
		'credit'          => 'Store credit',
		'referral'        => 'Store credit',
		'commission'      => 'Commissions',
		'affiliate'       => 'Affiliates',
		'product'         => 'Products',
		'product_group'   => 'Products',
		'inventory'       => 'Products',
		'stock'           => 'Products',
		'customer'        => 'Customers',
		'contact_group'   => 'Customers',
		'user'            => 'Users',
		'page'            => 'Pages',
		'experiment'      => 'Pages',
		'content'         => 'Pages',
		'prototype'       => 'Pages',
		'zone'            => 'Store settings',
		'tax_zone'        => 'Store settings',
		'shipping_method' => 'Store settings',
		'currency'        => 'Store settings',
		'offer'           => 'Offers',
		'file'            => 'Files',
		'form'            => 'Forms',
		'application'     => 'Forms',
		'calendar_event'  => 'Calendars',
		'calendar_day'    => 'Calendars',
		'ticket'          => 'Calendars',
		'campaign'        => 'Campaigns',
		'course'          => 'Courses',
		'feedback'        => 'Surveys',
		'volunteer'       => 'Volunteers',
		'shift'           => 'Volunteers',
		'erp'             => 'ERP',
		'workspace'       => 'Workspace'
	);

	return isset($areas[$first]) ? lang($areas[$first]) : (string)$module_label;

}

// The scopes a save of the picker stores. $posted is the posted
// scope[group] => '', 'read' or 'write'; each choice is checked against
// $groups (api_scope_groups()), so a value the row was not drawn with stores
// nothing. Pure.
function api_app_posted_scopes($groups, $posted) {

	$scopes = array();

	if (is_array($posted)) {

		foreach ($groups as $key => $group) {

			$choice = isset($posted[$key]) ? $posted[$key] : '';

			if ((($choice === 'read') || ($choice === 'write')) && ($group[$choice] !== '')) {

				$scopes[] = $group[$choice];

			}

		}

	}

	return api_scopes_normalise($scopes);

}

// What a bulk button of the picker, or an area's rail, gives every row of
// $groups (api_scope_groups()): group key => '' (None), 'read' or 'write'.
// $which:
//   none  - nothing;
//   read  - read where the row offers it, nothing where it has only write;
//   write - the highest level of every row (write where offered, else read).
//           A row given by hand alone ('by_hand') is left out: it stays as it is.
// Its twin is pgAppAccess.bulkChoice() in assets/js/api_app_access.js. Pure.
function api_app_bulk_choice($groups, $which) {

	$choices = array();

	foreach ((array)$groups as $key => $group) {

		$read = !empty($group['read']);

		$write = !empty($group['write']);

		// Given by hand alone: left where it stands.
		if (($which === 'write') && !empty($group['by_hand'])) {

			continue;

		}

		if ($which === 'read') {

			$choices[$key] = $read ? 'read' : '';

		} elseif ($which === 'write') {

			$choices[$key] = $write ? 'write' : ($read ? 'read' : '');

		} else {

			$choices[$key] = '';

		}

	}

	return $choices;

}

// Where the rail of an area stands: the level that would give its rows
// exactly $choices (group key => '', 'read' or 'write'), or 'custom' when
// none does. $groups holds the area's rows alone. Its twin is
// pgAppAccess.areaChoice(). Pure.
function api_app_area_choice($groups, $choices) {

	foreach (array('' => 'none', 'read' => 'read', 'write' => 'write') as $level => $which) {

		$same = true;

		foreach (api_app_bulk_choice($groups, $which) as $key => $choice) {

			if ($choice !== (isset($choices[$key]) ? (string)$choices[$key] : '')) {

				$same = false;

				break;

			}

		}

		if ($same) {

			return $level;

		}

	}

	return 'custom';

}

// How many of $choices hold a scope that moves money. $money is group key =>
// api_app_permission_money() of the row ('read', 'write' or ''): a row whose
// read moves money holds it at either level, one whose write does only at
// write. Its twin is pgAppAccess.moneyCount(). Pure.
function api_app_bulk_money_count($choices, $money) {

	$count = 0;

	foreach ((array)$choices as $key => $choice) {

		$level = isset($money[$key]) ? (string)$money[$key] : '';

		if ((($choice === 'write') && ($level !== '')) || (($choice === 'read') && ($level === 'read'))) {

			$count++;

		}

	}

	return $count;

}
