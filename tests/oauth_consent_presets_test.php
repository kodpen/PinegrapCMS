<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the consent screen's presets (pg_oauth_consent_presets() and
 * its helpers in includes/oauth/rules.php): every preset lets the
 * application propose a record change, one alone ticks the record writes,
 * and the boxes ticked never go beyond what the application asked for.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_OAUTH_ENTRY')) {
	define('PG_OAUTH_ENTRY', true);
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/oauth/rules.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');

// Permission groups the way api_scope_groups() writes them on a site with
// the Workspace, ERP and Translations modules switched on (no module is loaded here).
function oauth_consent_presets_test_groups()
{
	return array(
		'products'       => array('label' => 'Products',       'read' => 'products:read',       'write' => 'products:write'),
		'inventory'      => array('label' => 'Inventory',      'read' => '',                    'write' => 'inventory:write'),
		'orders'         => array('label' => 'Orders',         'read' => 'orders:read',         'write' => 'orders:write'),
		'customers'      => array('label' => 'Customers',      'read' => 'customers:read',      'write' => 'customers:write'),
		'comments'       => array('label' => 'Comments',       'read' => 'comments:read',       'write' => 'comments:write'),
		'offers'         => array('label' => 'Offers',         'read' => 'offers:read',         'write' => 'offers:write'),
		'key_codes'      => array('label' => 'Key Codes',      'read' => 'key_codes:read',      'write' => 'key_codes:write'),
		'gift_cards'     => array('label' => 'Gift Cards',     'read' => 'gift_cards:read',     'write' => 'gift_cards:write'),
		'commissions'    => array('label' => 'Commissions',    'read' => 'commissions:read',    'write' => ''),
		'campaigns'      => array('label' => 'Campaigns',      'read' => 'campaigns:read',      'write' => 'campaigns:write'),
		'contact_groups' => array('label' => 'Contact Groups', 'read' => 'contact_groups:read', 'write' => 'contact_groups:write'),
		'webhooks'       => array('label' => 'Webhooks',       'read' => '',                    'write' => 'webhooks:manage'),
		'meta'           => array('label' => 'Site info',      'read' => 'meta:read',           'write' => ''),
		'system'         => array('label' => 'System',         'read' => 'system:read',         'write' => ''),
		'site_log'       => array('label' => 'Site Log',       'read' => 'site_log:read',       'write' => ''),
		'account'        => array('label' => 'Own account',    'read' => 'account:read',        'write' => 'account:write'),
		'pages'          => array('label' => 'Pages',          'read' => 'pages:read',          'write' => 'pages:write'),
		'design'         => array('label' => 'Page design',    'read' => 'design:read',         'write' => 'design:write'),
		'experiments'    => array('label' => 'Experiments',    'read' => 'experiments:read',    'write' => 'experiments:write'),
		'files'          => array('label' => 'Files',          'read' => 'files:read',          'write' => 'files:write'),
		'calendars'      => array('label' => 'Calendars',      'read' => 'calendars:read',      'write' => 'calendars:write'),
		'forms'          => array('label' => 'Forms',          'read' => 'forms:read',          'write' => 'forms:write'),
		'seo'            => array('label' => 'SEO',            'read' => 'seo:read',            'write' => ''),
		'content_review' => array('label' => 'Content review', 'read' => 'content_review:read', 'write' => 'content_review:write'),
		'translations'   => array('label' => 'Translations',   'read' => 'translations:read',   'write' => 'translations:write'),
		'workspace'      => array('label' => 'Workspace',      'read' => 'workspace:read',      'write' => 'workspace:write'),
		'tasks'          => array('label' => 'Tasks',          'read' => 'tasks:read',          'write' => 'tasks:write'),
		'erp'            => array('label' => 'ERP',            'read' => 'erp:read',            'write' => 'erp:write'),
		'erp_cash'       => array('label' => 'ERP cash',       'read' => 'erp_cash:read',       'write' => 'erp_cash:write'),
	);
}

// The presets as the consent screen builds them.
function oauth_consent_presets_test_site($groups = null)
{
	$groups = ($groups === null) ? oauth_consent_presets_test_groups() : $groups;

	return pg_oauth_consent_presets($groups, api_assistant_scopes($groups, api_assistant_scopes_left_out()));
}

// Seven presets, in the order the screen shows them.
function test_oauth_consent_presets_keys_and_order()
{
	pg_assert_same(array('workspace', 'design', 'content', 'store', 'accounting', 'all', 'writes'), array_keys(oauth_consent_presets_test_site()), 'presets');
}

// The propose route needs workspace:write; every preset ticks it, and the
// Tasks write beside it.
function test_oauth_consent_presets_always_let_the_application_propose()
{
	foreach (oauth_consent_presets_test_site() as $key => $preset) {
		pg_assert_contains('workspace:write', $preset['scopes'], $key . ': workspace:write');
		pg_assert_contains('tasks:write', $preset['scopes'], $key . ': tasks:write');
	}
}

// No preset but the one made for it ticks a record write.
function test_oauth_consent_presets_tick_no_record_write()
{
	foreach (array_diff_key(oauth_consent_presets_test_site(), array('writes' => 1)) as $key => $preset) {
		foreach ($preset['scopes'] as $scope) {
			if (substr($scope, -5) !== ':read') {
				pg_assert_true(in_array($scope, array('workspace:write', 'tasks:write'), true), $key . ': ' . $scope . ' is a record write');
			}
		}
	}
}

// Every scope a preset ticks is one of the groups'; a site without the
// Workspace or ERP modules gets no scope of theirs.
function test_oauth_consent_presets_name_known_scopes()
{
	foreach (array(oauth_consent_presets_test_groups(), api_scope_groups()) as $groups) {
		$all = array();

		foreach ($groups as $group) {
			$all[] = $group['read'];
			$all[] = $group['write'];
		}

		foreach (oauth_consent_presets_test_site($groups) as $key => $preset) {
			foreach ($preset['scopes'] as $scope) {
				pg_assert_true(in_array($scope, $all, true), $key . ': ' . $scope . ' is no scope of the site');
			}
		}
	}
}

// The store, design and content groups are groups of the site with a read,
// so a renamed group cannot drop out of a preset unnoticed. Translations is
// a module's group, read from its own file.
function test_oauth_consent_presets_store_groups_exist()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/translate/api.php');

	$groups = api_scope_groups() + translate_scope_groups();
	$lists = array(
		'store'   => pg_oauth_consent_store_groups(),
		'design'  => pg_oauth_consent_design_groups(),
		'content' => pg_oauth_consent_content_groups(),
	);

	foreach ($lists as $preset => $keys) {
		foreach ($keys as $key) {
			pg_assert_true(isset($groups[$key]) && ($groups[$key]['read'] !== ''), $preset . ': ' . $key . ' is a group with a read');
		}
	}
}

// What each preset reads.
function test_oauth_consent_presets_contents()
{
	$presets = oauth_consent_presets_test_site();

	pg_assert_same(array('workspace:read', 'workspace:write', 'tasks:read', 'tasks:write'), $presets['workspace']['scopes'], 'workspace');

	pg_assert_same(array('workspace:read', 'workspace:write', 'tasks:read', 'tasks:write', 'design:read', 'pages:read', 'files:read', 'experiments:read'), $presets['design']['scopes'], 'design');

	pg_assert_same(array('workspace:read', 'workspace:write', 'tasks:read', 'tasks:write', 'pages:read', 'files:read', 'calendars:read', 'forms:read', 'seo:read', 'content_review:read', 'comments:read', 'translations:read'), $presets['content']['scopes'], 'content');

	pg_assert_contains('orders:read', $presets['store']['scopes'], 'store reads orders');
	pg_assert_contains('products:read', $presets['store']['scopes'], 'store reads products');
	pg_assert_false(in_array('erp:read', $presets['store']['scopes'], true), 'store reads no accounts');
	pg_assert_false(in_array('gift_cards:read', $presets['store']['scopes'], true), 'store holds no gift card codes');

	pg_assert_contains('erp:read', $presets['accounting']['scopes'], 'accounting reads the ERP');
	pg_assert_contains('erp_cash:read', $presets['accounting']['scopes'], 'accounting reads the cash');
	pg_assert_false(in_array('orders:read', $presets['accounting']['scopes'], true), 'accounting reads no orders');

	foreach (api_assistant_scopes_left_out() as $scope) {
		pg_assert_false(in_array($scope, $presets['all']['scopes'], true), 'all leaves out ' . $scope);
	}

	pg_assert_contains('erp:read', $presets['all']['scopes'], 'all reads the ERP');
	pg_assert_contains('orders:read', $presets['all']['scopes'], 'all reads orders');
}

// "Change records too" on the site's own permission list, the modules' rows
// with it: all that "All" ticks and every write, but for the rows that say a
// person ticks them and what sign-in gives nobody. A write added to the list
// later is in it without a word here.
function test_oauth_consent_writes_preset_holds_every_write()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/missing_permission.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/translate/api.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');

	$groups = api_scope_groups() + ws_scope_groups() + translate_scope_groups() + erp_scope_groups();
	$groups['later'] = array('label' => 'Later', 'read' => 'later:read', 'write' => 'later:write');

	$never = api_missing_never('oauth');
	$presets = pg_oauth_consent_presets($groups, api_assistant_scopes($groups, api_assistant_scopes_left_out()), $never);
	$ticked = $presets['writes']['scopes'];

	// The mark keeps a write out and says why; so does a read it brings that
	// All leaves out. Nothing else does.
	foreach ($groups as $group) {
		$read = isset($group['brings']) ? $group['brings'] : $group['read'];
		$tied = ($read !== '') && !in_array($read, $presets['all']['scopes'], true);

		if (!in_array($group['write'], array_merge(array(''), $never), true)) {
			pg_assert_same(!isset($group['no_preset']) && !$tied, in_array($group['write'], $ticked, true), $group['write']);
		}

		if (($read !== '') && in_array($group['write'], $ticked, true)) {
			pg_assert_contains($read, $presets['all']['scopes'], $group['write'] . ' brings a read of All');
		}

		if (($group['write'] !== '') && $tied) {
			pg_assert_true(!empty($group['no_preset']) || !empty($group['read_note']), $group['write'] . ' says why it is left out');
		}

		if (isset($group['no_preset']) || !empty($group['by_hand'])) {
			pg_assert_same(1, substr_count((string) $group['no_preset'], '.'), $group['write'] . ' has its reason, one sentence');
		}
	}

	$left_out = array('account:write', 'customers:addresses', 'campaigns:sms', 'forms:reply', 'gift_cards:write', 'key_codes:write', 'memory:write', 'privacy:write', 'records:delete_permanently', 'users:write', 'webhooks:manage', 'workspace:mail_send', 'workspace:screen');
	$missing = array();

	foreach ($groups as $group) {
		if (($group['write'] !== '') && !in_array($group['write'], $ticked, true)) {
			$missing[] = $group['write'];
		}
	}

	sort($left_out);
	sort($missing);
	pg_assert_same($left_out, $missing, 'the writes it leaves to the person');
	pg_assert_contains('later:write', $ticked, 'a write added later');
	pg_assert_same(array(), array_values(array_diff($presets['all']['scopes'], $ticked)), 'all that All ticks');
	pg_assert_same(count($ticked), count(array_unique($ticked)), 'each once');

	// The tie follows All's list: with a read added to it the write enters.
	$wider = pg_oauth_consent_presets($groups, array_merge($presets['all']['scopes'], array('gift_cards:read', 'memory:read')), $never);
	pg_assert_contains('gift_cards:write', $wider['writes']['scopes'], 'All reads the gift cards');
	pg_assert_contains('memory:write', $wider['writes']['scopes'], 'All reads the memory');
	pg_assert_false(in_array('key_codes:write', $wider['writes']['scopes'], true), 'All still leaves out the key codes');

	// It brings no read All leaves out.
	$reads = function ($scopes) {
		return array_values(array_filter($scopes, function ($scope) { return substr($scope, -5) === ':read'; }));
	};

	pg_assert_same($reads($presets['all']['scopes']), $reads($ticked), 'the reads are the ones of All');

	// Only what the application asked for and the site can give is ticked.
	pg_assert_same(array('pages:read', 'pages:write'), pg_oauth_consent_ticked(array('pages:read', 'pages:write', 'records:delete_permanently'), $ticked), 'a smaller request');
}

// A preset the request does not name, or names wrongly, opens as "all".
function test_oauth_consent_preset_key()
{
	$presets = oauth_consent_presets_test_site();

	pg_assert_same('all', pg_oauth_consent_preset_key('', $presets), 'none');
	pg_assert_same('all', pg_oauth_consent_preset_key('everything', $presets), 'unknown');
	pg_assert_same('all', pg_oauth_consent_preset_key(array('store'), $presets), 'not a string');
	pg_assert_same('writes', pg_oauth_consent_preset_key('writes', $presets), 'writes');
	pg_assert_same('store', pg_oauth_consent_preset_key('store', $presets), 'store');
	pg_assert_same('design', pg_oauth_consent_preset_key('design', $presets), 'design');
	pg_assert_same('content', pg_oauth_consent_preset_key('content', $presets), 'content');
}

// The ticked boxes: what the preset ticks of what was asked, in the asked
// order; never a scope the application did not ask for.
function test_oauth_consent_ticked_never_widens()
{
	$asked = array('products:write', 'orders:read', 'workspace:write');

	pg_assert_same(array('orders:read', 'workspace:write'), pg_oauth_consent_ticked($asked, array('workspace:write', 'tasks:write', 'orders:read')), 'common part');
	pg_assert_same(array(), pg_oauth_consent_ticked(array('products:write'), array('workspace:write')), 'only a record write asked');
}

// A sign-in application that holds the Workspace but not the Tasks (a row of
// its own on Application Access) leaves every preset without them: the
// screen says so, and why, rather than dropping the box in silence.
function test_oauth_consent_base_missing_names_what_cannot_be_given()
{
	$groups = oauth_consent_presets_test_groups();
	$all = array('workspace:read', 'workspace:write', 'tasks:read', 'tasks:write');
	$no_tasks = array('workspace:read', 'workspace:write');

	pg_assert_same(array(), pg_oauth_consent_base_missing($groups, $all, $all, $all), 'nothing missing');
	pg_assert_same(array('tasks' => 'site'), pg_oauth_consent_base_missing($groups, $no_tasks, $no_tasks, $all), 'the sign-in application lacks them');
	pg_assert_same(array('tasks' => 'account'), pg_oauth_consent_base_missing($groups, $no_tasks, $all, $no_tasks), 'the account lacks them');
	pg_assert_same(array('tasks' => 'asked'), pg_oauth_consent_base_missing($groups, $no_tasks, $all, $all), 'the application did not ask');

	unset($groups['tasks']);
	pg_assert_false(pg_oauth_consent_base_on($groups), 'the Workspace is switched off');
	pg_assert_same(array(), pg_oauth_consent_base_missing($groups, array(), array(), array()), 'a site without the Workspace misses nothing');
}

// The scopes of every group: what a person with every right may hand over.
function oauth_consent_presets_test_scopes($without = array())
{
	$all = array();

	foreach (oauth_consent_presets_test_groups() as $group) {
		$all[] = $group['read'];
		$all[] = $group['write'];
	}

	return array_values(array_diff($all, array(''), $without));
}

// What the sign-in application lacks, as the screen asks for it: $ceiling is
// what it holds, $owner what the person may give, $scope the request's.
function oauth_consent_presets_test_not_held($ceiling, $owner, $scope = '', $preset = 'all', $told = array(), $groups = null)
{
	$groups = ($groups === null) ? oauth_consent_presets_test_groups() : $groups;
	$presets = oauth_consent_presets_test_site($groups);
	$wanted = pg_oauth_consent_wanted($scope, oauth_consent_presets_test_scopes(), $ceiling);

	return pg_oauth_consent_not_held($groups, $wanted, $ceiling, $owner, array('webhooks:manage'), $told, $presets[$preset]['scopes']);
}

// The permissions the sign-in application lacks are named, whichever preset
// is chosen; with all of them held there is nothing to name.
function test_oauth_consent_not_held_names_what_the_application_lacks()
{
	$all = oauth_consent_presets_test_scopes();
	$less = oauth_consent_presets_test_scopes(array('design:write', 'orders:write', 'webhooks:manage'));

	foreach (array_keys(oauth_consent_presets_test_site()) as $preset) {
		$named = oauth_consent_presets_test_not_held($less, $all, '', $preset);
		sort($named);
		pg_assert_same(array('design:write', 'orders:write'), $named, $preset);
	}

	pg_assert_same(array(), oauth_consent_presets_test_not_held(array_values(array_diff($all, array('webhooks:manage'))), $all), 'all held, and a webhook permission is never given by sign-in');
}

// A group is named once: by its write, which brings the read, or by its read
// where the person could not give the write or there is none.
function test_oauth_consent_not_held_names_a_group_once()
{
	$all = oauth_consent_presets_test_scopes();
	$less = oauth_consent_presets_test_scopes(array('orders:read', 'orders:write', 'seo:read', 'webhooks:manage'));

	pg_assert_same(array('orders:write', 'seo:read'), oauth_consent_presets_test_not_held($less, $all), 'the write stands for both');
	pg_assert_same(array('orders:read', 'seo:read'), oauth_consent_presets_test_not_held($less, array_values(array_diff($all, array('orders:write')))), 'the account may only read orders');
}

// What the person's account has no right to, what the application did not ask
// for and what the Workspace notice already tells are not named.
function test_oauth_consent_not_held_leaves_out_the_other_reasons()
{
	$all = oauth_consent_presets_test_scopes();
	$less = oauth_consent_presets_test_scopes(array('design:write', 'orders:write', 'tasks:read', 'tasks:write', 'webhooks:manage'));

	pg_assert_same(array('orders:write'), oauth_consent_presets_test_not_held($less, array_values(array_diff($all, array('design:write', 'tasks:write', 'tasks:read')))), 'no right in the account');
	pg_assert_same(array('orders:write', 'design:write'), oauth_consent_presets_test_not_held($less, $all, '', 'all', array('tasks')), 'the Tasks are told above');
	pg_assert_same(array('design:write'), oauth_consent_presets_test_not_held($less, $all, 'pages:read design:write'), 'only the design was asked for');
	pg_assert_same(array(), oauth_consent_presets_test_not_held($less, $all, 'pages:read orders:read'), 'neither was asked for');

	$groups = oauth_consent_presets_test_groups();
	unset($groups['orders']);
	pg_assert_same(array('design:write'), oauth_consent_presets_test_not_held($less, $all, '', 'all', array('tasks'), $groups), 'a module that is switched off has no group');
}

// An application that reads the site's published list asks for exactly what
// the sign-in application holds: it asked for all it was told of, so what is
// missing from that list is named to the person.
function test_oauth_consent_wanted_reads_the_published_list_as_everything()
{
	$known = array('pages:read', 'pages:write', 'orders:read', 'orders:write');
	$ceiling = array('pages:read', 'orders:read');

	pg_assert_same($known, pg_oauth_consent_wanted('', $known, $ceiling), 'nothing asked');
	pg_assert_same($known, pg_oauth_consent_wanted('openid offline_access', $known, $ceiling), 'nothing the site knows');
	pg_assert_same($known, pg_oauth_consent_wanted('orders:read pages:read offline_access', $known, $ceiling), 'the published list');
	pg_assert_same(array('pages:read', 'pages:write'), pg_oauth_consent_wanted('pages:read pages:write', $known, $ceiling), 'its own choice');
}

// The chosen preset's own groups come first, so they stay in sight when a
// long list is folded.
function test_oauth_consent_not_held_puts_the_preset_first()
{
	$all = oauth_consent_presets_test_scopes();
	$less = oauth_consent_presets_test_scopes(array('design:write', 'orders:write', 'customers:write', 'webhooks:manage'));

	pg_assert_same(array('design:write', 'orders:write', 'customers:write'), oauth_consent_presets_test_not_held($less, $all, '', 'design'), 'design');
	pg_assert_same(array('orders:write', 'customers:write', 'design:write'), oauth_consent_presets_test_not_held($less, $all, '', 'store'), 'store');
}

// The line names the permissions as the boxes are written, escapes them, and
// gives the link only to a person who opens Application Access.
function test_oauth_consent_not_held_line()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/oauth/authorize.php');

	$labels = array('Page design · Read and write', 'Orders <b> · Read and write');

	pg_assert_same('', pg_oauth_authorize_not_held_html(array(), 'api_settings.php', false), 'nothing to name');

	$admin = pg_oauth_authorize_not_held_html($labels, '/a&b/api_settings.php', false);
	pg_assert_contains('Page design · Read and write, Orders &lt;b&gt; · Read and write', $admin);
	pg_assert_contains('href="/a&amp;b/api_settings.php"', $admin);
	pg_assert_false(strpos($admin, '<details'), 'no ' . '<details');

	$person = pg_oauth_authorize_not_held_html($labels, '', false);
	pg_assert_false(strpos($person, '<a '), 'no ' . '<a ');
	pg_assert_contains('administrator', $person);

	// The Workspace notice above has said who ticks it and to connect again.
	$told = pg_oauth_authorize_not_held_html($labels, '', true);
	pg_assert_false(strpos($told, 'administrator'), 'no ' . 'administrator');
	pg_assert_false(strpos($told, 'connect'), 'no ' . 'connect');
	pg_assert_contains('api_settings.php', pg_oauth_authorize_not_held_html($labels, 'api_settings.php', true));

	$many = array();

	for ($i = 1; $i <= 30; $i++) {
		$many[] = 'Right ' . $i . '.';
	}

	$long = pg_oauth_authorize_not_held_html($many, '', false);
	pg_assert_contains('<details', $long);
	pg_assert_contains('24', $long);

	foreach ($many as $name) {
		pg_assert_same(1, substr_count($long, $name), $name);
	}
}

// Each preset has a sentence of its own on what is written at once and what
// arrives as a card; the Workspace preset reads no record, so it promises none.
function test_oauth_consent_preset_sentences()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/oauth/authorize.php');

	$sentences = array();

	foreach (array_keys(oauth_consent_presets_test_site()) as $key) {
		$sentences[$key] = pg_oauth_authorize_preset_sentence($key);
		pg_assert_contains('written at once', $sentences[$key], $key . ' says what is written at once');
		pg_assert_contains('card', $sentences[$key], $key . ' says what comes as a card');
		pg_assert_same(1, substr_count($sentences[$key], '.'), $key . ' is one sentence');
	}

	pg_assert_same(count($sentences), count(array_unique($sentences)), 'one sentence a preset');
	pg_assert_contains('no card comes', $sentences['workspace']);
	pg_assert_contains('no card comes', $sentences['writes']);

	// A person without the reads of a preset, or a site without its module,
	// gets the Workspace's boxes alone: no card can come for a record.
	$base = oauth_consent_presets_test_site();

	foreach (array_keys($sentences) as $key) {
		pg_assert_same($sentences['workspace'], pg_oauth_authorize_preset_sentence($key, $base['workspace']['scopes']), $key . ' with no record to read');
		pg_assert_same($sentences['workspace'], pg_oauth_authorize_preset_sentence($key, array_merge($base['workspace']['scopes'], array('meta:read', 'content_review:read'))), $key . ' with the reads everybody has');
	}

	pg_assert_same($sentences['design'], pg_oauth_authorize_preset_sentence('design', array_merge($base['workspace']['scopes'], array('pages:read'))), 'one record is enough');
}

// What the preset left unticked is named with its reason, only while its box
// is on the screen; a read that comes with a ticked write is not.
function test_oauth_consent_left_out_names_the_unticked()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/oauth/authorize.php');

	$groups = api_scope_groups();
	$asked = array('gift_cards:read', 'gift_cards:write', 'orders:write', 'records:delete_permanently', 'site_log:read', 'system:read', 'users:read', 'users:write');
	$left = pg_oauth_consent_left_out($groups, $asked, array('gift_cards:write', 'orders:write'));

	pg_assert_same(array('system:read', 'users:write', 'site_log:read', 'records:delete_permanently'), array_keys($left), 'the unticked boxes, one a group');
	pg_assert_same($groups['users']['no_preset'], $left['users:write'], 'the reason of its row');
	pg_assert_same(array('gift_cards:write' => $groups['gift_cards']['read_note']), pg_oauth_consent_left_out($groups, array('gift_cards:read', 'gift_cards:write'), array()), 'the read it brings');
	pg_assert_same(array('users:read' => ''), pg_oauth_consent_left_out($groups, array('users:read'), array()), 'the write cannot be given');
	pg_assert_same(array(), pg_oauth_consent_left_out($groups, array('orders:write'), array('orders:write')), 'nothing left out');

	$html = pg_oauth_authorize_left_out_html($groups, $left);
	pg_assert_same(3, substr_count($html, '<li>'), 'the reads share a line');
	pg_assert_contains('href="#grant_users_write"', $html);
	pg_assert_same('', pg_oauth_authorize_left_out_html($groups, array()), 'no list');
}

// Only the preset that ticks record writes, and only while one is ticked,
// has the warning before the button; the others keep their line.
function test_oauth_consent_writes_warning()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/oauth/authorize.php');

	$groups = oauth_consent_presets_test_groups();
	$reads = array('workspace:read', 'workspace:write', 'tasks:write', 'orders:read');
	$writes = array_merge($reads, array('orders:write'));

	pg_assert_true(pg_oauth_consent_writes_records('writes', $writes, $groups), 'a record write is ticked');
	pg_assert_false(pg_oauth_consent_writes_records('writes', $reads, $groups), 'the site can give no record write');

	foreach (array('workspace', 'design', 'content', 'store', 'accounting', 'all') as $key) {
		pg_assert_false(pg_oauth_consent_writes_records($key, $writes, $groups), $key);
	}

	pg_assert_contains('theme-warning', pg_oauth_authorize_writes_note(true));
	pg_assert_contains('approval card', pg_oauth_authorize_writes_note(true));
	pg_assert_false(strpos(pg_oauth_authorize_writes_note(false), 'theme-warning'), 'no warning');
	pg_assert_contains('Tick a write permission only if', pg_oauth_authorize_writes_note(false));

	$source = pg_test_function_source('pg_oauth_authorize_consent');
	pg_assert_true(strpos($source, 'pg_oauth_authorize_writes_note($writes)') < strpos($source, 'value="allow"'), 'it stands before the button');
}

// Deleting for good is a permission no preset ticks, "All" neither, and its
// box alone has a sentence under it.
function test_oauth_consent_no_preset_ticks_deleting_for_good()
{
	$groups = oauth_consent_presets_test_groups() + array('delete_permanently' => api_scope_groups()['delete_permanently']);

	foreach (oauth_consent_presets_test_site($groups) as $key => $preset) {
		pg_assert_false(in_array('records:delete_permanently', pg_oauth_consent_ticked(array('products:read', 'pages:write', 'records:delete_permanently'), $preset['scopes']), true), $key . ' leaves it to the person');
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/oauth/authorize.php');

	pg_assert_contains("(\$scope === 'records:delete_permanently')\n		? lang('If this is ticked, the application can delete records beyond recovery.", $source);
	pg_assert_contains('$note = pg_oauth_authorize_grant_note($scope);', $source, 'the box asks for its sentence');
}
