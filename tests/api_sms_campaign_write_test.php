<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the SMS campaign writes of the Site API: the routes and the money
 * mark of the release, what may change in which status, and the rehearsal a
 * dry run answers, for numbers of three countries. No database and no
 * provider.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_MCP_ENTRY')) {
	define('PG_MCP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_permissions_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/missing_permission.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/campaigns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_campaigns.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function api_sms_campaign_write_test_routes()
{
	$routes = array();

	foreach (api_schema() as $route) {
		if (strpos($route['id'], 'campaigns.sms.') === 0) {
			$routes[$route['id']] = $route;
		}
	}

	return $routes;
}

// A shop in the UK: a trade name, no MERSİS number, an English label.
function api_sms_campaign_write_test_shop()
{
	return array('trade_name' => 'Harbour Books Ltd', 'mersis' => '', 'label' => 'Promotional message. Reply STOP to end.');
}

function api_sms_campaign_write_test_rehearse($body, $audience, $refusals = array(), $options = array())
{
	return pg_sms_campaign_rehearse($body, $audience, $options + array(
		'marketing' => api_sms_campaign_write_test_shop(),
		'refusals'  => function ($numbers) use ($refusals) {
			$out = array();

			foreach ($numbers as $number) {
				$out[$number] = isset($refusals[$number]) ? $refusals[$number] : '';
			}

			return $out;
		},
		'site'      => '',
		'reachable' => function ($number) {
			return true;
		},
	));
}

// Three writes beside the list, all rehearsable; only the release costs money.
function test_api_sms_campaign_write_routes()
{
	$routes = api_sms_campaign_write_test_routes();

	foreach (array('create' => '/campaigns/sms', 'update' => '/campaigns/sms/{id}', 'schedule' => '/campaigns/sms/{id}/schedule') as $name => $path) {
		$route = isset($routes['campaigns.sms.' . $name]) ? $routes['campaigns.sms.' . $name] : array();

		pg_assert_same($path, isset($route['path']) ? $route['path'] : null, $name);
		pg_assert_same('POST', isset($route['method']) ? $route['method'] : null, $name);
		pg_assert_same(($name === 'schedule') ? 'campaigns:sms' : 'campaigns:write', isset($route['scope']) ? $route['scope'] : null, $name);
		pg_assert_true(!empty($route['dry_run']), $name . ' can be rehearsed');
		pg_assert_same($name === 'schedule', !empty($route['moves_money']), $name . ': the money mark');
	}
}

// The release is no tool for a sign-in connection; making, changing and
// cancelling are.
function test_api_sms_campaign_release_is_closed_to_a_sign_in()
{
	$names = function ($money) {
		return array_column(pg_mcp_routes_for(api_schema(), array('campaigns:read', 'campaigns:write', 'campaigns:sms'), false, $money), 'id');
	};

	$signed_in = $names(false);

	pg_assert_true(in_array('campaigns.sms.create', $signed_in, true), 'making a draft is offered');
	pg_assert_true(in_array('campaigns.sms.update', $signed_in, true), 'changing and cancelling are offered');
	pg_assert_false(in_array('campaigns.sms.schedule', $signed_in, true), 'the release is not');
	pg_assert_true(in_array('campaigns.sms.schedule', $names(true), true), 'an own key is offered it');
}

function api_sms_campaign_write_test_owner($role, $emails)
{
	return array('id' => 7, 'role' => $role, 'manage_ecommerce' => '', 'manage_contacts' => '', 'manage_forms' => '', 'manage_emails' => $emails, 'manage_calendars' => '', 'manage_visitors' => '');
}

// A key ticked for Campaigns before the release had a permission of its own
// drafts, changes and cancels, and releases nothing until its owner ticks the
// new row.
function test_api_sms_campaign_release_has_a_permission_of_its_own()
{
	$owner = api_sms_campaign_write_test_owner(0, '');
	$old = api_effective_scopes(array('campaigns:write'), $owner);
	$ids = array_column(pg_mcp_routes_for(api_schema(), $old), 'id');

	pg_assert_true(api_has_scope($old, api_sms_campaign_write_test_routes()['campaigns.sms.create']['scope']), 'still drafts');
	pg_assert_true(api_has_scope($old, api_sms_campaign_write_test_routes()['campaigns.sms.update']['scope']), 'still changes and cancels');
	pg_assert_false(api_has_scope($old, api_sms_campaign_write_test_routes()['campaigns.sms.schedule']['scope']), 'releases nothing');
	pg_assert_true(in_array('campaigns.sms.update', $ids, true));
	pg_assert_false(in_array('campaigns.sms.schedule', $ids, true), 'no tool either');

	pg_assert_same(array('campaigns:sms'), api_effective_scopes(array('campaigns:sms'), $owner), 'ticked, it brings nothing else');

	$under = array();

	foreach (api_schema() as $route) {
		if (isset($route['scope']) && ($route['scope'] === 'campaigns:sms')) {
			$under[] = $route['id'];
		}
	}

	pg_assert_same(array('campaigns.sms.schedule'), $under, 'the release alone');
}

// Handed on by whoever the SMS campaign screen opens to
// (validate_email_access()).
function test_api_sms_campaign_release_follows_the_screen()
{
	pg_assert_true(in_array('campaigns:sms', api_owner_scopes(api_sms_campaign_write_test_owner(2, '')), true), 'a manager');
	pg_assert_true(in_array('campaigns:sms', api_owner_scopes(api_sms_campaign_write_test_owner(3, 'yes')), true), 'a user with the e-mail right');
	pg_assert_false(in_array('campaigns:sms', api_owner_scopes(api_sms_campaign_write_test_owner(3, '')), true), 'a user without it');
}

// The row of the permission picker: beside Campaigns, marked as moving money,
// ticked by no starting card; Campaigns has no mark and is ticked again.
function test_api_sms_campaign_release_row_of_the_picker()
{
	$groups = api_scope_groups();
	$keys = array_keys($groups);
	$money = api_app_money_scopes(api_schema());

	pg_assert_same(array('', 'campaigns:sms'), array($groups['campaigns_sms']['read'], $groups['campaigns_sms']['write']));
	pg_assert_same(array_search('campaigns', $keys, true) + 1, array_search('campaigns_sms', $keys, true), 'beside Campaigns');
	pg_assert_same('Send SMS campaigns', api_settings_group_text('campaigns_sms', $groups['campaigns_sms'])[0]);
	pg_assert_contains('bills every message', api_settings_group_text('campaigns_sms', $groups['campaigns_sms'])[1]);

	pg_assert_true(in_array('campaigns:sms', $money, true), 'moves money');
	pg_assert_false(in_array('campaigns:write', $money, true), 'drafting does not');

	pg_assert_same(array('campaigns' => 'write'), api_app_template_safe_choices(array('campaigns' => 'write', 'campaigns_sms' => 'write'), $groups, $money));
}

// The refusal names the permission and the screen its owner ticks it on.
function test_api_sms_campaign_release_missing_permission()
{
	$facts = array('kind' => 'server', 'groups' => api_scope_groups(), 'off' => array(), 'ceiling' => array(), 'owner' => array('campaigns:write', 'campaigns:sms'), 'screen' => 'Application Access');
	$map = api_missing_map(api_schema(), array('campaigns:read', 'campaigns:write'), $facts);

	pg_assert_same('campaigns:sms', $map['campaigns.sms.schedule']['permission']);
	pg_assert_contains('Send SMS campaigns', $map['campaigns.sms.schedule']['label']);
	pg_assert_contains('Application Access', $map['campaigns.sms.schedule']['where']);
}

// The release is refused in the queue's own words while the site cannot send
// at all; the screen and the queue share them.
function test_api_sms_campaign_release_needs_a_sender_and_a_provider()
{
	pg_assert_same('', pg_sms_campaign_unsendable(api_sms_campaign_write_test_shop(), ''), 'a shop in the UK, no MERSİS number');
	pg_assert_same(pg_sms_marketing_identity_missing(), pg_sms_campaign_unsendable(array(), ''), 'no sender identity');
	pg_assert_same(lang('SMS is not set up.'), pg_sms_campaign_unsendable(api_sms_campaign_write_test_shop(), lang('SMS is not set up.')), 'no provider');

	$source = pg_test_function_source('api_campaigns_sms_schedule');
	pg_assert_true(strpos($source, 'pg_sms_campaign_unsendable()') < strpos($source, 'api_dry_run_requested()'), 'a dry run is refused as the call is');
}

function api_sms_campaign_write_test_change($status, $params)
{
	return api_sms_campaign_change(
		array('name' => 'Spring', 'body' => 'Spring sale', 'status' => $status, 'start_at' => '5000'),
		array('included' => array(3), 'excluded' => array()),
		$params, 900);
}

// What the unmarked change may do: a draft takes anything, a scheduled one
// only a name until it is held, so no change without the money mark releases
// another text or audience than the one that was scheduled.
function test_api_sms_campaign_change_of_a_scheduled_one()
{
	$draft = api_sms_campaign_write_test_change('draft', array('body' => 'New text', 'contact_group_ids' => array(4), 'excluded_contact_group_ids' => array(5)));
	pg_assert_same('', $draft['code']);
	pg_assert_same(array('draft', 0, 'New text', array(4), array(5)), array($draft['values']['status'], $draft['values']['start_at'], $draft['values']['body'], $draft['values']['included'], $draft['values']['excluded']));

	foreach (array(array('body' => 'x'), array('contact_group_ids' => array(4)), array('excluded_contact_group_ids' => array(4))) as $params) {
		pg_assert_same('campaign_scheduled', api_sms_campaign_write_test_change('ready', $params)['code'], key($params));
		pg_assert_same('draft', api_sms_campaign_write_test_change('ready', $params + array('status' => 'draft'))['values']['status'], key($params) . ', held in the same call');
	}

	$renamed = api_sms_campaign_write_test_change('ready', array('name' => 'May'));
	pg_assert_same(array('', 'ready', 5000, 'May', 'Spring sale', array(3)), array($renamed['code'], $renamed['values']['status'], $renamed['values']['start_at'], $renamed['values']['name'], $renamed['values']['body'], $renamed['values']['included']));

	pg_assert_same('draft', api_sms_campaign_write_test_change('ready', array('status' => 'draft'))['values']['status'], 'hold');
	pg_assert_same('draft', api_sms_campaign_write_test_change('paused', array('name' => 'May'))['values']['status'], 'a late one is answered by the change');

	foreach (array('queued', 'cancelled') as $status) {
		pg_assert_same('campaign_not_open', api_sms_campaign_write_test_change($status, array('name' => 'x'))['code'], $status);
	}

	$long = api_sms_campaign_write_test_change('draft', array('body' => str_repeat('a', 901)));
	pg_assert_same(array('invalid', 'body'), array($long['code'], $long['field']));
}

// A UK shop and numbers of the UK, Germany and Turkey: every number is
// counted once, each refusal under its own reason.
function test_sms_campaign_rehearse_three_countries()
{
	$audience = array('447911123456' => 1, '4917612345678' => 2, '905321112233' => 3, '905449998877' => 4, '447911000111' => 5);
	$none = lang('The recipient has not consented to marketing messages by SMS.');
	$iys = lang('İYS records that the recipient refused marketing messages by SMS.');

	$out = api_sms_campaign_write_test_rehearse('Spring sale', $audience, array('4917612345678' => $none, '905449998877' => $iys, '447911000111' => $none));

	pg_assert_same(2, $out['numbers']);
	pg_assert_same(3, $out['refused']);
	pg_assert_same(array(array('reason' => $none, 'count' => 2), array('reason' => $iys, 'count' => 1)), $out['refusals']);
	pg_assert_same("Spring sale\nHarbour Books Ltd\nPromotional message. Reply STOP to end.", $out['message']['text'], 'as it is sent');
	pg_assert_same(array('gsm', 1), array($out['message']['encoding'], $out['message']['parts']));
	pg_assert_same(2, $out['total_parts']);
}

// The footer counts: a text of 150 characters alone is one part, with the
// footer two. A letter outside GSM-7 makes the parts smaller.
function test_sms_campaign_rehearse_parts()
{
	$audience = array('447911123456' => 1, '4917612345678' => 2);

	$gsm = api_sms_campaign_write_test_rehearse(str_repeat('a', 150), $audience);
	pg_assert_same(array('gsm', 2, 4), array($gsm['message']['encoding'], $gsm['message']['parts'], $gsm['total_parts']));

	$unicode = api_sms_campaign_write_test_rehearse(str_repeat('a', 149) . 'ş', $audience);
	pg_assert_same(array('ucs2', 4, 8), array($unicode['message']['encoding'], $unicode['message']['parts'], $unicode['total_parts']));
}

// The site's own reasons and the provider's reach.
function test_sms_campaign_rehearse_site_and_provider()
{
	$audience = array('447911123456' => 1, '905321112233' => 2);

	$off = api_sms_campaign_write_test_rehearse('Sale', $audience, array(), array('site' => lang('SMS is not set up.')));
	pg_assert_same(array(0, 2, lang('SMS is not set up.')), array($off['numbers'], $off['refused'], $off['refusals'][0]['reason']));

	$home_only = api_sms_campaign_write_test_rehearse('Sale', $audience, array(), array('reachable' => function ($number) {
		return strpos($number, '90') === 0;
	}));
	pg_assert_same(array(1, 1), array($home_only['numbers'], $home_only['refused']), 'a provider that sends in one country only');

	$no_identity = api_sms_campaign_write_test_rehearse('Sale', $audience, array(), array('marketing' => array()));
	pg_assert_same(array(0, pg_sms_marketing_identity_missing()), array($no_identity['numbers'], $no_identity['refusals'][0]['reason']));

	$empty = api_sms_campaign_write_test_rehearse('', array());
	pg_assert_same(array(0, 0, array(), 0, 0), array($empty['numbers'], $empty['refused'], $empty['refusals'], $empty['message']['parts'], $empty['total_parts']));
}

// The queue and the rehearsal ask one set of site checks, and the screen and
// the API cancel through one function.
function test_sms_campaign_rehearse_shares_the_checks()
{
	pg_assert_contains('pg_sms_site_refusal()', pg_test_function_source('pg_sms_enqueue'));
	pg_assert_contains('pg_sms_site_refusal()', pg_test_function_source('pg_sms_campaign_rehearse'));
	pg_assert_contains("status = 'ready'", pg_test_function_source('pg_sms_campaign_cancel'));

	foreach (array('/edit_sms_campaign.php', '/includes/api/resources/campaigns.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . $file);
		pg_assert_contains('pg_sms_campaign_cancel(', $source, $file);
		pg_assert_false(strpos($source, 'UPDATE sms_campaigns') !== false, $file . ' writes no campaign itself');
	}
}

// Group rows as pg_sms_campaign_group_contacts() reads them, of a UK, a German
// and a Turkish contact, two numbers nobody can read and one of them in the
// excluded group too.
function api_sms_campaign_write_test_contacts()
{
	$row = function ($id, $phone, $country) {
		return array('id' => (string) $id, 'mobile_phone' => $phone, 'home_country' => $country, 'business_country' => '');
	};

	return array(
		'included' => array($row(1, '07911 123 456', 'GB'), $row(2, '0176 12345678', 'DE'), $row(3, '0532 111 22 33', 'TR'), $row(4, 'ask reception', 'GB'), $row(5, '12', 'DE'), $row(5, '12', 'DE'), $row(6, 'none', 'TR')),
		'excluded' => array($row(6, 'none', 'TR'), $row(2, '0176 12345678', 'DE')),
	);
}

// The contacts whose number cannot be read are in no other count; a contact in
// two groups counts once and one of an excluded group not at all.
function test_api_sms_campaign_rehearsal_counts_unreadable_numbers()
{
	$options = array('marketing' => api_sms_campaign_write_test_shop(), 'site' => '', 'refusals' => function ($numbers) {
		return array_fill_keys($numbers, '');
	}, 'reachable' => function ($number) {
		return true;
	});
	$contacts = api_sms_campaign_write_test_contacts();
	$out = api_sms_campaign_rehearsal('Spring sale', $contacts, $options);

	pg_assert_same(array(2, 0, 2), array($out['numbers'], $out['refused'], $out['unreadable']));
	pg_assert_same(count(pg_sms_campaign_unreadable_pick($contacts['included'], $contacts['excluded'])), $out['unreadable'], 'the figure of the screen');

	$contacts['included'] = array_slice($contacts['included'], 0, 3);
	pg_assert_same(0, api_sms_campaign_rehearsal('Spring sale', $contacts, $options)['unreadable'], 'none is said as 0');
	pg_assert_same(0, api_sms_campaign_rehearsal('Spring sale', array('included' => array(), 'excluded' => array()), $options)['unreadable'], 'no group yet');
}

// The answer of a write carries the count, the list and a cancelled campaign
// null; it is a number alone, and the calls' descriptions name it.
function test_api_sms_campaign_answer_says_unreadable_numbers()
{
	$row = array(
		'id' => '4', 'name' => 'Sale', 'body' => 'Today only', 'status' => 'ready', 'start_at' => '0', 'queued_at' => '0',
		'queued_count' => '0', 'refused_count' => '0', 'created_username' => '', 'created_at' => '0', 'updated_at' => '0',
	);

	pg_assert_same(null, api_sms_campaign_present($row, array(), array())['unreadable'], 'the list');
	pg_assert_same(0, api_sms_campaign_present($row + array('unreadable' => 0), array(), array())['unreadable']);
	pg_assert_same(3, api_sms_campaign_present($row + array('unreadable' => 3), array(), array())['unreadable']);
	pg_assert_same('integer?', api_sms_campaign_schema()['unreadable']);

	pg_assert_contains('pg_sms_campaign_unreadable_pick(', pg_test_function_source('api_sms_campaign_answer'), 'the figure of the screen');
	pg_assert_same(false, strpos(pg_test_function_source('api_campaigns_sms_list_for'), 'unreadable'), 'the list reads no contacts');

	$routes = api_sms_campaign_write_test_routes();

	foreach (array('create', 'schedule') as $call) {
		pg_assert_contains('unreadable', $routes['campaigns.sms.' . $call]['description'], $call);
	}

	pg_assert_contains('unreadable', $routes['campaigns.sms.list']['details'], 'list');
}
