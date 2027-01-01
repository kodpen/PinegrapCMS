<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// What an application's event subscriptions may be sent: never more than its
// own calls may read. The permissions in force come from the reader the calls
// use (api_effective_scopes() with api_load_owner()), and both a subscription's
// own permission and the one that reads the event's data have to be in them.
//
// Loaded by webhooks.php, so wherever something is announced. The scope list
// and the owner are read only once a subscription listens to the event.

if (!defined('PG_INIT_LOADED')) {
	exit;
}

// The permission a subscription itself stands on, as the /webhooks routes ask.
const PG_WEBHOOK_SCOPE = 'webhooks:manage';

// The permissions in force for an application: $stored (its scopes as stored)
// within what $owner (api_load_owner(), null when there is none) may hand on.
// An application people sign in to (kind oauth or device) has none: a person's
// connection is never given the permission of subscriptions, whoever it is.
function api_webhook_scopes_in_force($stored, $kind, $owner) {

	if (in_array((string)$kind, array('oauth', 'device'), true) || !is_array($owner)) {

		return array();

	}

	require_once(dirname(__FILE__) . '/../scopes.php');

	return api_effective_scopes(is_array($stored) ? $stored : array(), $owner);

}

// The owner of an application, read once a request however many events are
// announced in it.
function api_webhook_app_owner($owner_user_id) {

	static $owners = array();

	$owner_user_id = (int)$owner_user_id;

	if (!array_key_exists($owner_user_id, $owners)) {

		require_once(dirname(__FILE__) . '/../owner.php');

		$owners[$owner_user_id] = api_load_owner($owner_user_id);

	}

	return $owners[$owner_user_id];

}

// api_webhook_scopes_in_force() for an application's row: id, scopes (JSON as
// stored), kind and owner_user_id. Worked out once a request for a row that
// did not change.
function api_webhook_app_scopes($app) {

	static $held = array();

	$kind = isset($app['kind']) ? (string)$app['kind'] : '';

	$key = (int)$app['id'] . '|' . (int)$app['owner_user_id'] . '|' . $kind . '|' . (string)$app['scopes'];

	if (!isset($held[$key])) {

		$held[$key] = api_webhook_scopes_in_force(json_decode((string)$app['scopes'], true), $kind, api_webhook_app_owner($app['owner_user_id']));

	}

	return $held[$key];

}

// The application's columns api_webhook_app_scopes() needs, out of a
// subscription's row read with api_app_state_columns('app_'), app_scopes and
// app_owner_user_id. Pure.
function api_webhook_hook_app($hook) {

	return array(
		'id'             => (int)$hook['app_id'],
		'scopes'         => isset($hook['app_scopes']) ? (string)$hook['app_scopes'] : '',
		'kind'           => isset($hook['app_kind']) ? (string)$hook['app_kind'] : '',
		'owner_user_id'  => isset($hook['app_owner_user_id']) ? (int)$hook['app_owner_user_id'] : 0,
		'owner_username' => isset($hook['app_owner_username']) ? (string)$hook['app_owner_username'] : ''
	);

}

// The rows api_webhook_app_scopes() takes for the applications $ids, by id,
// each with its owner's name.
function api_webhook_app_rows($ids) {

	$ids = array_filter(array_unique(array_map('intval', (array)$ids)));

	if (empty($ids)) {

		return array();

	}

	$rows = db_items("SELECT api_apps.id, api_apps.scopes, api_apps.owner_user_id, " . api_app_state_columns() . "
		FROM api_apps" . api_app_state_join() . "
		WHERE api_apps.id IN (" . implode(',', $ids) . ")");

	$out = array();

	foreach ((array)$rows as $row) {

		$out[(int)$row['id']] = $row;

	}

	return $out;

}

// The permission that keeps $event from a subscription whose application holds
// $in_force: the subscription's own, then the one that reads the event's data.
// '' when the event may be sent. $map is api_webhook_event_scopes(); an event
// outside it (webhook.test) carries no data of the site. Pure.
function api_webhook_scope_lost($in_force, $event, $map) {

	foreach (array(PG_WEBHOOK_SCOPE, isset($map[$event]) ? (string)$map[$event] : '') as $needed) {

		if (!api_webhook_scope_held($in_force, $needed)) {

			return $needed;

		}

	}

	return '';

}

// The fields of an event that need a permission beside the event's own: event
// => field => the permission its value is read with. One row is one field; its
// description in webhook_payloads.php names the permission too. Pure.
function api_webhook_event_field_scopes() {

	return array(
		'credit.issued'  => array('name' => 'customers:read'),
		'credit.used'    => array('name' => 'customers:read'),
		'credit.expired' => array('name' => 'customers:read')
	);

}

// The fields of $event an application holding $in_force is told empty. $map is
// api_webhook_event_field_scopes(). Pure.
function api_webhook_fields_withheld($in_force, $event, $map) {

	$withheld = array();

	foreach (isset($map[$event]) ? $map[$event] : array() as $field => $scope) {

		if (!api_webhook_scope_held($in_force, $scope)) {

			$withheld[] = (string)$field;

		}

	}

	return $withheld;

}

// $data of $event as an application holding $in_force is told it: a text it
// may not read is '' in its place, so the body keeps its shape. Pure.
function api_webhook_data_as_held($data, $in_force, $event, $map) {

	foreach (api_webhook_fields_withheld($in_force, $event, $map) as $field) {

		if (is_array($data) && isset($data[$field])) {

			$data[$field] = '';

		}

	}

	return $data;

}

// A queued body as an application holding $in_force is sent it: a permission
// taken away while the row waited empties its fields here too. A body with
// nothing to empty is answered byte for byte. Decoded to objects, so an empty
// object stays {}. Null when it cannot be written again. Pure.
function api_webhook_body_as_held($body, $in_force, $event, $map) {

	$withheld = api_webhook_fields_withheld($in_force, $event, $map);

	$envelope = empty($withheld) ? null : json_decode((string)$body);

	if (!is_object($envelope) || !isset($envelope->data) || !is_object($envelope->data)) {

		return (string)$body;

	}

	$changed = false;

	foreach ($withheld as $field) {

		if (isset($envelope->data->$field) && ($envelope->data->$field !== '')) {

			$envelope->data->$field = '';

			$changed = true;

		}

	}

	return $changed ? pg_json_encode_answer($envelope) : (string)$body;

}

// Why an application lacks $scope: 'connection' (it is one people sign in to),
// 'module' (its module is switched off, so nobody holds it), 'owner' (the
// account that owns the application may not hand it on) or 'application' (it
// was not given the permission). $owner_scopes is api_owner_scopes(). Pure.
function api_webhook_lost_cause($scope, $kind, $owner_scopes, $module_off) {

	if (in_array((string)$kind, array('oauth', 'device'), true)) {

		return 'connection';

	}

	if ($module_off) {

		return 'module';

	}

	return api_webhook_scope_held($owner_scopes, $scope) ? 'application' : 'owner';

}

// api_webhook_lost_cause() for an application's row, on this site.
function api_webhook_app_lost_cause($app, $scope) {

	require_once(dirname(__FILE__) . '/../scopes.php');

	$owner = api_webhook_app_owner($app['owner_user_id']);

	$module_off = api_scope_module_off($scope, api_scope_shop_open($scope), !defined('CALENDARS') || (CALENDARS === true)) !== '';

	return api_webhook_lost_cause($scope, isset($app['kind']) ? $app['kind'] : '', is_array($owner) ? api_owner_scopes($owner) : array(), $module_off);

}

// What keeps the events of one subscription from it, for the panel.
//   stopped      nothing of it is delivered
//   application  the permissions the application itself was not given
//   text         the one sentence for any other cause, '' for none
// While the subscription's own permission is out of the owner's hands, that
// sentence stands alone: giving the application more would change nothing.
function api_webhook_hook_state($app, $events) {

	$in_force = api_webhook_app_scopes($app);

	$map = api_webhook_event_scopes();

	$lacking = array_map('strval', array_keys(api_webhook_hook_blocked($events, $in_force, $map)));

	$stopped = !api_webhook_scope_held($in_force, PG_WEBHOOK_SCOPE);

	if ($stopped) {

		array_unshift($lacking, PG_WEBHOOK_SCOPE);

	} elseif (!empty($lacking)) {

		$stopped = true;

		foreach ((array)$events as $event) {

			$stopped = $stopped && (api_webhook_scope_lost($in_force, (string)$event, $map) !== '');

		}

	}

	$causes = array();

	foreach ($lacking as $scope) {

		$causes[api_webhook_app_lost_cause($app, $scope)][] = $scope;

	}

	$out = array('stopped' => $stopped, 'application' => isset($causes['application']) ? $causes['application'] : array(), 'text' => '');

	foreach (array('connection', 'owner', 'module') as $cause) {

		if (isset($causes[$cause])) {

			$out['text'] = api_webhook_lost_text($cause, $causes[$cause],
				is_array(api_webhook_app_owner($app['owner_user_id'])) ? $app['owner_username'] : '');

			if (in_array(PG_WEBHOOK_SCOPE, $causes[$cause], true)) {

				$out['application'] = array();

			}

			break;

		}

	}

	return $out;

}

// Why, and the way out, in one sentence for the panel. $scopes are the
// permissions lacking for that cause; $owner_name is '' when the account that
// owns the application is disabled or deleted.
function api_webhook_lost_text($cause, $scopes, $owner_name) {

	$scopes = implode(', ', $scopes);

	if ($cause === 'connection') {

		return lang('An application people sign in to is sent no events.');

	}

	if ($cause === 'module') {

		return lang(array('string' => '{var:1} belongs to a module that is switched off in Site Settings.', 'vars' => $scopes));

	}

	if ($cause === 'owner') {

		if ((string)$owner_name === '') {

			return lang('Nothing is sent while the account that owns this application is disabled or deleted.');

		}

		return lang(array(
			'string' => '{var:1}, the account that owns this application, has no right to {var:2}. Give the account its role back, or create the application again from an account that has the right.',
			'vars'   => array((string)$owner_name, $scopes)
		));

	}

	return lang(array('string' => 'The application lacks {var:1}, which an event subscription needs. Give it that permission first.', 'vars' => $scopes));

}

// The panel's refusal of a new subscription to $events, of a sample or of Send
// again, or '': the sentence of api_webhook_hook_state(), for a permission the
// checks shared with the API name too, but whose way out is another one here,
// and for the subscription's own permission, which the API asks of the call.
function api_webhook_panel_refusal($app, $events) {

	$events = array_filter((array)$events, 'is_scalar');

	$state = api_webhook_hook_state($app, $events);

	if ($state['text'] !== '') {

		return $state['text'];

	}

	return in_array(PG_WEBHOOK_SCOPE, $state['application'], true)
		? api_webhook_lost_text('application', array(PG_WEBHOOK_SCOPE), '')
		: '';

}
