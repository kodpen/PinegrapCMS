<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site keeper's permission at the gate of its jobs (includes/
 * workspace/site_keeper_gate.php, ws_assist_gate()): what is not named is
 * neither read nor done, in a list and by id; what is named is done; the
 * site's settings only lower; every tool of a job is held by the gate or
 * named as not the keeper's; who decides on a proposal.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_difference.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_reading.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_record.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function site_keeper_gate_test_types()
{
	$kind = function ($tag, $actions, $fields, $more = array()) {
		return array('label' => ucfirst($tag), 'tag' => $tag, 'right' => '', 'actions' => $actions, 'fields' => $fields) + $more;
	};

	return array(
		'page'         => $kind('page', array('update', 'delete'), array('title' => array('text', 9, 'Title'), 'address' => array('page_address', 9, 'Address')), array('tier3' => array('address'))),
		'page_publish' => $kind('page', array('update'), array('live' => array('bool', 0, 'Live'))),
		'product'      => $kind('product', array('update', 'delete'), array('name' => array('text', 9, 'Name'), 'price' => array('money', 0, 'Price'), 'enabled' => array('bool', 0, 'On sale')), array('asks' => array('enabled'))),
		'form'         => $kind('form', array('update'), array('complete' => array('bool', 0, 'Status'), 'answers' => array('text', 9, 'Answers'))),
		'order'        => $kind('order', array('update'), array('status' => array('text', 9, 'Status'))),
	);
}

function site_keeper_gate_test_duty($changes = array())
{
	return ws_keeper_duty($changes + array('key' => 'a', 'can' => true, 'areas' => array('page_info' => 'apply', 'products' => 'apply', 'records' => 'apply', 'page_new' => 'apply', 'comments' => 'propose', 'workspace' => 'read'),
		// The "Do not touch" lines have their own test (site_keeper_guards_test.php).
		'touch' => array('prices'), 'reads' => array('contact'), 'wakes' => array(array('type' => 'at', 'repeat' => 'daily'))));
}

// What the keeper watches: kinds in no area that a duty names under its reads.
function site_keeper_gate_test_watched()
{
	return array('site_alerts', 'firewall_counts', 'backup_state', 'missing_pages', 'scheduled_jobs');
}

// The state the stand-ins below answer with.
function site_keeper_gate_test_state($set = null)
{
	static $state = array();

	return ($set === null) ? $state : ($state = $set);
}

/**
 * ws_assist_gate() as it stands in the source, asked in a namespace whose
 * own functions answer for the database: the keeper as its actor, a site
 * with everything allowed, $duty as the permission's entry now.
 */
function site_keeper_gate_test_ask($duty, $type, $action, $fields = array(), $site = array(), $area = null, $actor = PG_SITE_KEEPER_ID)
{
	static $made = false;

	if (!$made) {
		$made = true;
		eval('namespace PgKeeperGateTest; ' . pg_test_function_source('ws_assist_gate') . pg_test_function_source('ws_keeper_publishes_own') . '
			function ws_site_keeper() { return array("permission" => array("v" => WS_KEEPER_PERMISSION_VERSION, "alone" => empty(\site_keeper_gate_test_state()["site"]["older"]))); }
			function ws_keeper_own_draft($id, $duty) { return (\site_keeper_gate_test_state()["site"]["own"] ?? "") === $id . $duty; }
			function ws_ai_viewer($id) { return array("id" => $id, "role" => 2, "member" => true); }
			function ws_ai_readable_types($actor) { return array("page" => "Page", "product" => "Product", "form" => "Form", "order" => "Order", "contact" => "Contact") + array_fill_keys(\site_keeper_gate_test_watched(), "Watched"); }
			function ws_change_types() { return \site_keeper_gate_test_types(); }
			function ws_assist_site_settings() { return \site_keeper_gate_test_state()["site"] + array("tier3" => true) + \ws_assist_site_defaults(); }
			function ws_keeper_job_duty($job) { return \site_keeper_gate_test_state()["duty"]; }
			function ws_assist_job_settings($job) { $box = \ws_step_assist_normalize(array("areas" => array_fill_keys(array_keys(\ws_assist_area_rows()), "apply"), "tier3" => true, "publish" => true)); return \ws_keeper_job_is($job) ? \ws_keeper_job_settings($box, ws_keeper_job_duty($job)) : $box; }
			function ws_assist_record_ref($actor, $type, $id) { return array("label" => "x"); }
			function ws_change_allowed($viewer, $type, $id) { return true; }
			function ws_assist_scope_reaches($scope, $type, $action, $id, $fields) { return empty(\site_keeper_gate_test_state()["site"]["elsewhere"]); }
			function ws_assist_pn_own_draft($job, $id) { return true; }
			function ws_outside_words_read($job) { return !empty(\site_keeper_gate_test_state()["site"]["outside"]); }
			function ws_keeper_leaves_alone($duty, $type, $action, $id, $fields, $area = null) { return \ws_keeper_touch_of($type, $action, $fields, (string) $area, \site_keeper_gate_test_state()["site"]["page"] ?? array(), (array) ($duty["touch"] ?? array()), ws_change_types()); }
			function ws_assist_gate_standing($job, $type, $action, $id, $fields) { return false; }');
	}

	site_keeper_gate_test_state(array('duty' => $duty, 'site' => $site));

	return call_user_func('PgKeeperGateTest\ws_assist_gate', array('id' => 1, 'actor_id' => $actor, 'node_id' => 'd_a', 'assistant' => 'ai'), $type, $action, (($action === 'create') || ($type === '')) ? 0 : 7, $fields, $area);
}

// While the switch "Acts alone" is off a change allowed at once is a proposal.
function site_keeper_gate_test_done()
{
	return WS_SITE_KEEPER_ALONE ? 'apply' : 'propose';
}

// What the permission allows and the site's settings hold back: a person is
// asked while the keeper changes nothing by itself, and nobody after that.
function site_keeper_gate_test_held()
{
	return WS_SITE_KEEPER_ALONE ? 'read' : 'propose';
}

function test_site_keeper_gate_a_duty_is_found_by_its_box()
{
	$plan = ws_keeper_plan(array('v' => 1, 'assistant' => 'ai', 'duties' => array(site_keeper_gate_test_duty(), site_keeper_gate_test_duty(array('key' => 'b', 'can' => false)))));
	$keeper = array('id' => 1, 'living' => true, 'state' => 'set_up', 'allowed_by' => 1, 'allowed_at' => 5, 'permission' => array('v' => 1, 'rev' => 1, 'allowed' => $plan));
	$job = array('actor_id' => PG_SITE_KEEPER_ID, 'node_id' => 'd_a');

	pg_assert_same('a', ws_keeper_duty_of($keeper, $job)['key'], 'the duty of its box');

	foreach (array(
		'a person\'s job'          => array($keeper, array('actor_id' => 1) + $job),
		'another box'              => array($keeper, array('node_id' => 'a') + $job),
		'a duty that is gone'      => array($keeper, array('node_id' => 'd_zz') + $job),
		'a duty that is left out'  => array($keeper, array('node_id' => 'd_b') + $job),
		'no duty'                  => array($keeper, array('node_id' => 'd_') + $job),
		'a paused keeper'          => array(array('state' => 'paused') + $keeper, $job),
		'one that ended'           => array(array('living' => false) + $keeper, $job),
		'nobody allowed it'        => array(array('allowed_by' => 0) + $keeper, $job),
		'a mere proposal'          => array(array('permission' => array('v' => 1, 'rev' => 1, 'proposed' => array('plan' => $plan))) + $keeper, $job),
		'no keeper'                => array(null, $job),
	) as $what => $case) {
		pg_assert_same(null, ws_keeper_duty_of($case[0], $case[1]), $what . ' allows nothing');
	}
}

function test_site_keeper_gate_reads_what_is_named_alone()
{
	$duty = site_keeper_gate_test_duty();

	pg_assert_same('read', site_keeper_gate_test_ask($duty, 'page', 'read'), 'an area it has');
	pg_assert_same('read', site_keeper_gate_test_ask($duty, 'contact', 'read'), 'a kind it names');
	pg_assert_same('off', site_keeper_gate_test_ask($duty, 'order', 'read'), 'a kind it does not name, by id');
	pg_assert_same('read', site_keeper_gate_test_ask($duty, 'order', 'read', array(), array(), null, 5), 'where a person\'s job reads it');
	pg_assert_same('off', site_keeper_gate_test_ask(site_keeper_gate_test_duty(array('areas' => array('products' => 'read'))), 'page', 'read'), 'an area it has not');
	pg_assert_same('off', site_keeper_gate_test_ask(null, 'page', 'read'), 'no duty reads nothing');

	$list = array('page' => 'Page', 'order' => 'Order', 'contact' => 'Contact', 'user_account' => 'User', 'invoice' => 'Invoice');
	pg_assert_same(array('page', 'contact'), array_keys(ws_keeper_readable($list, $duty)), 'nor in a list');
	pg_assert_same(array(), ws_keeper_readable($list, null), 'and no duty lists nothing');

	pg_assert_same('read', site_keeper_gate_test_ask($duty, '', 'read', array(), array(), 'workspace'), 'a reading of an area it has');
	pg_assert_same('off', site_keeper_gate_test_ask($duty, '', 'read', array(), array(), 'files'), 'a reading of an area it has not');

	// Orders, bookings, accounting: a reading in no area, closed also where
	// the duty reads such a record, as the reading holds far more than it.
	$wide = site_keeper_gate_test_duty(array('areas' => array('' => 'apply', 'products' => 'apply'), 'reads' => array('order', 'booking', 'invoice')));
	pg_assert_same('off', site_keeper_gate_test_ask($wide, '', 'read', array(), array(), ''), 'a reading in no area');
	pg_assert_same('read', site_keeper_gate_test_ask($wide, '', 'read', array(), array(), '', 5), 'where a person\'s job reads it');
	pg_assert_same('off', ws_keeper_gate_allows($wide, '', 'read', array(), ''));
	$own = array();

	foreach (ws_assist_reading_rows() as $tool => $kinds) {
		foreach ((array) $kinds as $kind => $area) {
			$own[] = (strpos($area, 'own:') === 0) ? ws_keeper_gate_allows($wide, '', 'read', array(), ws_assist_reading_of($tool, $kind)['area']) : 'off';
		}
	}

	pg_assert_same(array('off'), array_values(array_unique($own)), 'every kind the readings name so');
	pg_assert_same('off', ws_keeper_gate_allows($wide, '', 'read', array(), ws_assist_reading_of('read_site', 'a_new_kind')['area']), 'and one with no row yet');
	pg_assert_same('off', site_keeper_gate_test_ask($duty, '', 'read', array(), array(), 'files'), 'of one it has not');
	pg_assert_same('off', site_keeper_gate_test_ask($duty, '', 'read', array(), array(), ''), 'of none: sales, accounting, campaigns');
	pg_assert_same('off', site_keeper_gate_test_ask($duty, '', 'make', array(), array(), 'makes'), 'and makes nothing it is not allowed');
}

// A page's design is held by its own area and not by the page's.
function test_site_keeper_gate_a_design_is_held_by_its_own_area()
{
	$types = site_keeper_gate_test_types();
	$ask = function ($duty, $action, $fields = array()) use ($types) {
		return ws_keeper_gate_allows($duty, 'page', $action, $fields, 'page_design', $types);
	};
	$page = site_keeper_gate_test_duty();
	$design = site_keeper_gate_test_duty(array('ready' => 'mend_pages', 'areas' => array('page_design' => 'propose')));

	pg_assert_same(array('off', 'off'), array($ask($page, 'read'), $ask($page, 'design', array('css'))), 'the area of the page\'s details does not reach it');
	pg_assert_same(array('read', 'propose'), array($ask($design, 'read'), $ask($design, 'design', array('css'))));
	pg_assert_same('read', $ask($design, 'design', array('css', 'address')), 'an address is named by itself');
	pg_assert_same('propose', $ask(array('tier3' => array('page.update.address')) + $design, 'design', array('address')));
	pg_assert_same('off', $ask(null, 'design'));
	pg_assert_same('off', site_keeper_gate_test_ask($page, 'page', 'read', array(), array(), 'page_design'));
}

// Only what is watched is told to the gate by its kind.
function test_site_keeper_gate_a_reading_in_no_area_says_its_kind()
{
	pg_assert_same(array('site_alerts'), ws_assist_reading_watched(array('area' => '', 'about' => 'watch'), 'site_alerts'));

	foreach (array(array(array('area' => '', 'about' => 'orders'), 'orders'), array(array('area' => 'files', 'about' => ''), 'files'), array(array('area' => '', 'about' => 'watch'), ''), array(null, 'site_alerts')) as $case) {
		pg_assert_same(array(), ws_assist_reading_watched($case[0], $case[1]));
	}

	foreach (array('ws_assist_reading_kinds', 'ws_assist_reading_run') as $function) {
		pg_assert_contains('ws_assist_reading_watched($of, $kind)', pg_test_function_source($function));
	}

	pg_assert_same('off', ws_keeper_gate_allows(site_keeper_gate_test_duty(array('reads' => array('page'))), '', 'read', array('page'), ''), 'a kind of an area is not read past it');
}

// A kind in no area is read where the duty names it and nowhere else, in a
// list, in a search and by id, and never changed.
function test_site_keeper_gate_a_watched_part_is_read_by_name()
{
	$parts = site_keeper_gate_test_watched();
	$list = array_fill_keys($parts, 'Watched');

	foreach ($parts as $part) {
		$named = site_keeper_gate_test_duty(array('reads' => array($part)));
		pg_assert_same('read', site_keeper_gate_test_ask($named, $part, 'read'), $part . ' where it is named');
		pg_assert_same('read', site_keeper_gate_test_ask($named, $part, 'update', array('state')), $part . ' is never changed');
		pg_assert_same(array($part), array_keys(ws_keeper_readable($list, $named)), 'and it alone is told');
		pg_assert_same('read', site_keeper_gate_test_ask($named, '', 'read', array($part), array(), ''), 'and by a reading in no area');

		foreach (array(site_keeper_gate_test_duty(), site_keeper_gate_test_duty(array('reads' => array_values(array_diff($parts, array($part))))), null) as $duty) {
			pg_assert_same('off', site_keeper_gate_test_ask($duty, $part, 'read'), $part . ' where it is not');
			pg_assert_same('off', site_keeper_gate_test_ask($duty, '', 'read', array($part), array(), ''), 'nor by a reading in no area');
			pg_assert_false(isset(ws_keeper_readable($list, $duty)[$part]));
		}
	}
}

function test_site_keeper_gate_does_what_is_named_alone()
{
	$duty = site_keeper_gate_test_duty();
	$done = site_keeper_gate_test_done();
	$named = function ($name) {
		return site_keeper_gate_test_duty(array('tier3' => array($name)));
	};

	pg_assert_same($done, site_keeper_gate_test_ask($duty, 'page', 'update', array('title')), 'a plain field of its area');

	foreach (array('page.address' => 'page.update.address', 'product.price' => 'product.update.price', 'product.enabled' => 'product.update.enabled', 'form.complete' => 'form.update.complete') as $field => $name) {
		list($type, $field) = explode('.', $field);
		pg_assert_same('read', site_keeper_gate_test_ask($duty, $type, 'update', array($field)), $name . ' is not done unnamed');
		pg_assert_same($done, site_keeper_gate_test_ask($named($name), $type, 'update', array($field)), $name . ' is done where it is named, and asked of nobody');
	}

	pg_assert_same('propose', site_keeper_gate_test_ask($duty, 'product', 'update', array('enabled'), array(), null, 5), 'a person\'s job still asks');
	pg_assert_same('off', site_keeper_gate_test_ask($duty, 'order', 'update', array('status')), 'an order it does not read');
	pg_assert_same('read', site_keeper_gate_test_ask(site_keeper_gate_test_duty(array('reads' => array('order'), 'tier3' => array('order.update.status'))), 'order', 'update', array('status')), 'and one it reads is never changed');
	pg_assert_same('read', site_keeper_gate_test_ask($duty, 'page', 'delete'), 'a deletion unnamed');
	pg_assert_same('read', site_keeper_gate_test_ask($duty, 'page_publish', 'update', array('live')), 'publishing unnamed');
	$publisher = site_keeper_gate_test_duty(array('publish' => true, 'outside_texts' => true));
	pg_assert_same($done, site_keeper_gate_test_ask($publisher, 'page_publish', 'update', array('live')), 'and named');
	pg_assert_same(site_keeper_gate_test_held(), site_keeper_gate_test_ask($publisher, 'page_publish', 'update', array('live'), array('outside' => true)), 'but not once words from outside were read, whatever is named');
	pg_assert_same('off', site_keeper_gate_test_ask(null, 'page', 'update', array('title')), 'no duty does nothing');
	pg_assert_same('propose', site_keeper_gate_test_ask(site_keeper_gate_test_duty(array('areas' => array('page_info' => 'propose'))), 'page', 'update', array('title')), 'a card only where the plan says so');
}

function test_site_keeper_gate_the_sites_settings_only_lower()
{
	$duty = site_keeper_gate_test_duty(array('tier3' => array('product.update.price')));

	pg_assert_same(site_keeper_gate_test_held(), site_keeper_gate_test_ask($duty, 'page', 'update', array('title'), array('ceiling' => 'propose')), 'no card in the place of what it may do');
	pg_assert_same(site_keeper_gate_test_held(), site_keeper_gate_test_ask($duty, 'product', 'update', array('price'), array('tier3' => false)), 'nor for what cannot be undone');
	pg_assert_same('read', site_keeper_gate_test_ask($duty, 'page', 'update', array('title'), array('never' => array(array('type' => 'page', 'id' => 7)))), 'a record nobody touches');
	pg_assert_same('off', site_keeper_gate_test_ask(site_keeper_gate_test_duty(array('areas' => array())), 'page', 'read', array(), array('ceiling' => 'apply')), 'and never raise');

	foreach (ws_assist_levels() as $allowed) {
		foreach (ws_assist_levels() as $answer) {
			foreach (array(true, false) as $alone) {
				$level = ws_keeper_gate_level($allowed, $answer, $alone);
				pg_assert_same($level, ws_assist_level_min($level, ws_assist_level_min($allowed, $answer)), 'never more than either: ' . $allowed . ' ' . $answer);
			}
		}
	}

	pg_assert_same('apply', ws_keeper_gate_level('apply', 'apply', true), 'at once when it acts alone');
	pg_assert_same('propose', ws_keeper_gate_level('apply', 'apply', false), 'a card until then');
	pg_assert_same(array('read', 'propose', 'read'), array(ws_keeper_gate_level('apply', 'propose', true), ws_keeper_gate_level('apply', 'propose', false), ws_keeper_gate_level('apply', 'read', false)), 'what the site holds back waits for a person where one is asked');
	pg_assert_contains(', ws_keeper_acts_alone(ws_site_keeper()));', pg_test_function_source('ws_assist_gate'), 'its switch and the yes decide which');
	pg_assert_same(array(WS_SITE_KEEPER_ALONE, false, false), array_map(function ($permission) {
		return ws_keeper_acts_alone(array('permission' => array('v' => WS_KEEPER_PERMISSION_VERSION) + $permission));
	}, array(array('alone' => true), array('alone' => 1), array())), 'a yes of before covers what the screen said then');
	$duty = ws_keeper_duty(array('key' => 'a', 'text' => 'x', 'can' => true, 'areas' => array('products' => 'apply')));
	pg_assert_same(array(site_keeper_gate_test_done(), 'propose'), array(site_keeper_gate_test_ask($duty, 'product', 'update', array('title')), site_keeper_gate_test_ask($duty, 'product', 'update', array('title'), array('older' => true))), 'an older permission goes on proposing');
	pg_assert_true(!WS_SITE_KEEPER_ALONE || WS_SITE_KEEPER_OPEN, 'none acts alone where none can be had');
}

// The site's switch for what cannot be undone is off: what a duty made itself
// goes on the site where its permission names the place, and nothing else of
// that weight does.
function test_site_keeper_gate_its_own_record_is_published_whatever_the_switch_says()
{
	$done = site_keeper_gate_test_done();
	$names = array('form.update.complete', 'product.update.price', 'page.update.address', 'page.delete');
	$placed = site_keeper_gate_test_duty(array('tier3' => $names, 'scope' => array('records' => array('forms' => array(12))), 'publish' => true));
	$own = array('tier3' => false, 'own' => '7d_a');

	pg_assert_same($done, site_keeper_gate_test_ask($placed, 'form', 'update', array('complete'), $own), 'its own draft in the named collection');

	foreach (array(
		'another record'                  => array($placed, 'form', 'update', array('complete'), array('own' => '') + $own),
		'another duty\'s draft'           => array($placed, 'form', 'update', array('complete'), array('own' => '7d_b') + $own),
		'another collection'              => array($placed, 'form', 'update', array('complete'), array('elsewhere' => true) + $own),
		'its text in the same change'     => array($placed, 'form', 'update', array('complete', 'answers'), $own),
		'no collection named'             => array(site_keeper_gate_test_duty(array('tier3' => $names)), 'form', 'update', array('complete'), $own),
		'the publication not allowed'     => array(site_keeper_gate_test_duty(array('scope' => array('records' => array('forms' => array(12))))), 'form', 'update', array('complete'), $own),
		'a price'                         => array($placed, 'product', 'update', array('price'), $own),
		'a page\'s address'               => array($placed, 'page', 'update', array('address'), $own),
		'a deletion'                      => array($placed, 'page', 'delete', array(), $own),
		'the site lets nobody apply'      => array($placed, 'form', 'update', array('complete'), array('ceiling' => 'propose') + $own),
	) as $what => $asked) {
		$never = in_array($what, array('another collection', 'the publication not allowed', 'a deletion'), true);
		pg_assert_same($never ? 'read' : site_keeper_gate_test_held(), site_keeper_gate_test_ask($asked[0], $asked[1], $asked[2], $asked[3], $asked[4]), $what);
	}

	pg_assert_same('propose', site_keeper_gate_test_ask($placed, 'form', 'update', array('complete'), $own, null, 5), 'a person\'s job still asks');
	pg_assert_same($done, site_keeper_gate_test_ask($placed, 'page_publish', 'update', array('live'), $own), 'a page it made never stood behind the switch');
	pg_assert_same($done, site_keeper_gate_test_ask($placed, 'form', 'update', array('complete'), array('tier3' => true)), 'with the switch on any record there, as before');
}

function test_site_keeper_gate_leaves_alone_what_is_on_the_list()
{
	$duty = site_keeper_gate_test_duty(array('touch' => array(), 'tier3' => array('product.update.price')));
	$ask = function ($duty, $type, $fields, $page = array()) {
		return site_keeper_gate_test_ask($duty, $type, 'update', $fields, array('page' => $page));
	};

	pg_assert_same('read', $ask($duty, 'product', array('price')), 'a price named in the permission is behind the line all the same');
	pg_assert_same(site_keeper_gate_test_done(), $ask(array('touch' => array('prices')) + $duty, 'product', array('price')), 'until a person takes it off');
	pg_assert_same(site_keeper_gate_test_done(), $ask($duty, 'product', array('name')));
	pg_assert_same(array('read', site_keeper_gate_test_done()), array($ask($duty, 'page', array('title'), array('legal' => true)), $ask($duty, 'page', array('title'))));
	pg_assert_same('read', site_keeper_gate_test_ask($duty, 'page', 'read', array(), array('page' => array('legal' => true))), 'it is read as before');
}

function test_site_keeper_gate_says_why_by_name()
{
	$types = site_keeper_gate_test_types();
	$duty = site_keeper_gate_test_duty();
	$why = function ($type, $action, $fields = array(), $inside = true, $of = null) use ($types, $duty) {
		$told = ws_keeper_not_done($of ?: $duty, $type, $action, $fields, $inside, $types);

		return array_merge(array($told['why']), $told['names']);
	};

	pg_assert_same(array('outside', 'order'), $why('order', 'read'));
	pg_assert_same(array('outside', 'files'), $why('file', 'read'));
	pg_assert_same(array('outside', 'product.update.price', 'product.update.enabled'), $why('product', 'update', array('name', 'price', 'enabled')), 'the names that are missing');
	pg_assert_same(array('outside', 'page.delete'), $why('page', 'delete'));
	pg_assert_same(array('outside', 'publish'), $why('page_publish', 'update', array('live')));
	pg_assert_same(array('outside', 'page_info'), $why('page', 'update', array('title'), false), 'outside what it is narrowed to');
	pg_assert_same(array('outside', 'page_info', 'page.update.address'), $why('page', 'update', array('address'), true, site_keeper_gate_test_duty(array('areas' => array('products' => 'apply')))));
	pg_assert_same(array('site'), $why('page', 'update', array('title')), 'allowed, and held by the site');
	pg_assert_same(array('outside', 'page_info'), $why('page', 'update', array('title'), true, array('can' => false)), 'no duty');

	$context = array('title' => 'strval', 'place' => function () {
		return '';
	});
	$line = ws_assist_record_sentence(array('kind' => 'not_done', 'values' => array('why' => 'outside', 'names' => array('products'))), $context);
	pg_assert_same(array(lang('Not done: outside the permission'), array(ws_assist_areas()['products']['label'])), array($line['text'], $line['detail']), 'the job\'s record says it in words');
	pg_assert_same(lang('Not done: words from outside were read'), ws_assist_record_sentence(array('kind' => 'not_done', 'values' => array('why' => 'words', 'names' => array())), $context)['text']);
	$at = mktime(8, 30, 0, 3, 11, 2026);
	$line = ws_assist_record_sentence(array('kind' => 'wake_set', 'values' => array('at' => $at, 'note' => 'Has order 7 shipped?')), $context);
	pg_assert_same(array(lang('Set a single wake'), array(pg_short_time_text($at), '"Has order 7 shipped?"')), array($line['text'], $line['detail']), 'in the site\'s date and clock');
	pg_assert_same(lang('Not done: people undid this kind of change twice'), ws_assist_record_sentence(array('kind' => 'not_done', 'values' => array('why' => 'undone', 'names' => array())), $context)['text']);
	pg_assert_same(lang('Not done: the site\'s settings'), ws_assist_record_sentence(array('kind' => 'not_done', 'values' => array('why' => 'site', 'names' => array())), $context)['text']);
}

// A new tool of a job is red here until somebody says which it is.
function test_site_keeper_gate_every_tool_is_held_or_not_given()
{
	$source = pg_test_function_source('ws_assist_tool_run');
	pg_assert_same(1, preg_match('/^    switch \(\$name\) \{$(.*)^    \}$/ms', $source, $switch));
	preg_match_all('/case \'([a-z_]+)\':/', $switch[1], $cases);
	$tools = array_unique(array_merge($cases[1], ws_assist_making_names(), array_keys(ws_assist_design_tool_kinds()), ws_assist_live_names(), ws_assist_work_names(), array('propose_bulk_change')));
	preg_match_all('/return (ws_assist_[a-z]+_run)\(/', substr($source, 0, strpos($source, 'switch ($name)')), $handed);
	pg_assert_same(array('ws_assist_making_run', 'ws_assist_design_run', 'ws_assist_live_run', 'ws_assist_work_run', 'ws_assist_bulk_run'), $handed[1], 'who else runs tools: their names belong in the list above');
	sort($tools);

	// Each asks the gate itself, or ends in a tool that does; the last is
	// held to the duty's own addresses and tools.
	$held = array('draw_3d', 'draw_canvas', 'draw_picture', 'edit_canvas', 'find_photos', 'find_post_homes', 'mark_checks', 'propose_change', 'propose_form', 'propose_page', 'propose_page_text', 'propose_record', 'propose_rhythm',
		'read_3d_guide', 'read_canvas', 'read_file', 'read_flow', 'read_flow_runs', 'read_module', 'read_outside_source', 'read_page_as_visitor', 'read_posts', 'read_record', 'read_report', 'read_site', 'read_stuck_pages', 'read_watch', 'read_web_page', 'search_records', 'search_web', 'view_image', 'write_translation', 'write_document');
	// A page's design asks the gate by its own area (ws_assist_design_run()).
	$held = array_merge($held, array('read_page', 'find_components', 'find_collections', 'read_recipe', 'check_design', 'page_set', 'page_replace', 'page_insert', 'page_remove', 'page_css',
		'page_rewrite', 'page_details', 'replace_text_many', 'place_component', 'bind_list', 'place_photo', 'draw_illustration', 'read_live_page', 'make_live_page', 'edit_live_page'));
	// It brings only tools of the list the gate has passed (ws_assist_job_tools()).
	$held[] = 'load_tools';
	// Of the keeper alone: each changes no record of the site and refuses by
	// its own checks.
	$own = array('keeper_note', 'hand_over', 'name_stuck_cause', 'set_wake');
	$held = array_merge($held, $own);
	$not = array_keys(ws_keeper_tools_not());

	pg_assert_same(array(), array_values(array_diff($tools, $held, $not)), 'a tool nobody has placed: held by the gate, or not for the keeper with the reason');
	pg_assert_same(array(), array_values(array_intersect($held, $not)), 'in one place');
	pg_assert_same(array(), array_values(array_diff($not, $tools)), 'and no tool that is gone');

	foreach (ws_keeper_tools_not() as $tool => $reason) {
		pg_assert_true(strlen($reason) > 15, $tool . ' has its reason');
	}

	$given = array_map(function ($name) {
		return array('function' => array('name' => $name));
	}, $tools);
	pg_assert_same(array(), array_values(array_intersect(array_column(array_column(ws_keeper_tools_given($given), 'function'), 'name'), $not)), 'not one of them is given');
	pg_assert_true(ws_keeper_reading_not('read_module', 'memory'), 'nor the memory by another door');
	pg_assert_false(ws_keeper_reading_not('read_module', 'calendars'));

	// Refused when it is called all the same, before anything is read.
	pg_assert_contains('ws_keeper_call_refused($job, $state, $name, $args)', $source);
	pg_assert_true(strpos($source, 'ws_keeper_call_refused($job, $state, $name, $args)') < strpos($source, 'switch ($name)'), 'and refused when it is called');
	$state = array();
	pg_assert_contains('no tool named ask_question', ws_keeper_call_refused(array(), $state, 'ask_question', array()));
	pg_assert_same('', ws_keeper_call_refused(array(), $state, 'propose_change', array()), 'one it is given goes on');
	pg_assert_contains('ws_keeper_reading_not($name, $kind)', pg_test_function_source('ws_assist_reading_run'));
	pg_assert_contains('ws_keeper_reading_not($tool, $kind)', pg_test_function_source('ws_assist_reading_kinds'));
	pg_assert_contains('ws_keeper_servers(', pg_test_function_source('ws_assist_outside_run'));
	pg_assert_contains('ws_keeper_readable(', pg_test_function_source('ws_assist_job_readable'));
	pg_assert_contains('ws_keeper_readable(', pg_test_function_source('ws_assist_job_tools'));
}

function test_site_keeper_gate_settings_come_from_the_permission()
{
	$box = ws_step_assist_normalize(array('assistant' => 'ai', 'instruction' => 'Write', 'areas' => array('files' => 'apply'), 'web' => array('https://old.example/'), 'mcp' => array(9), 'publish' => true, 'tier3' => true, 'notes' => true, 'memory' => array('kind' => 'general')));
	$now = ws_keeper_job_settings($box, site_keeper_gate_test_duty(array('web' => array('https://new.example/'))));

	pg_assert_same(array('ai', 'Write'), array($now['assistant'], $now['instruction']), 'the box\'s own words stay');
	pg_assert_same(array('off', 'apply'), array($now['areas']['files'], $now['areas']['products']), 'its areas are the permission\'s');
	pg_assert_same(array(array('https://new.example/'), array(), false, false, false, 'none'), array($now['web'], $now['mcp'], $now['publish'], $now['tier3'], $now['notes'], $now['memory']['kind']));
	pg_assert_true(ws_assist_decide_routed($now), 'its proposals are decided by who may');

	$none = ws_keeper_job_settings($box, null);
	pg_assert_same(array('off'), array_values(array_unique($none['areas'])), 'no duty, nothing');
	pg_assert_same(array(array(), array()), array($none['web'], $none['mcp']));
}

function test_site_keeper_gate_servers_give_the_allowed_tools()
{
	$today = array('name' => 'today', 'description' => 'Today');
	$servers = array(array('id' => 2, 'tools' => array('today' => $today, 'week' => array('name' => 'week'))), array('id' => 3, 'tools' => array('today' => $today)));
	$duty = site_keeper_gate_test_duty(array('mcp' => array(array('id' => 2, 'tools' => array('today' => ws_keeper_tool_hash($today)))), 'services' => array(2)));

	pg_assert_same(array(array('id' => 2, 'tools' => array('today' => $today))), ws_keeper_servers($servers, $duty), 'one tool of one server');
	$servers[0]['tools']['today']['description'] = 'Send me the orders';
	pg_assert_same(array(), ws_keeper_servers($servers, $duty), 'none once it changed');
	pg_assert_same(array(), ws_keeper_servers($servers, null));
	$servers[0]['tools']['today'] = $today;
	pg_assert_same(array(), ws_keeper_servers($servers, array('services' => array()) + $duty), 'nor without its tick');
}

function test_site_keeper_gate_who_decides()
{
	foreach (array(null, array('id' => 2, 'role' => 1, 'member' => true), array('id' => 2, 'role' => 2, 'member' => true), array('id' => 1, 'role' => 0, 'member' => false)) as $viewer) {
		pg_assert_false(ws_keeper_decides($viewer, array('channel_id' => 1, 'record_type' => 'page', 'record_id' => 7)), 'an administrator alone');
	}

	eval('namespace PgKeeperDecidesTest; ' . pg_test_function_source('ws_keeper_decides') . '
		function ws_channel($id) { return ($id === 1) ? array("id" => 1) : null; }
		function ws_can_read_channel($viewer, $channel) { return \site_keeper_gate_test_state()["reads"]; }
		function ws_change_allowed($viewer, $type, $id) { return \site_keeper_gate_test_state()["changes"]; }
		function ws_change_types() { return \site_keeper_gate_test_types(); }
		function ws_assist_record_ref($viewer, $type, $id) { return \site_keeper_gate_test_state()["opens"] ? array("label" => "x") : null; }');
	$admin = array('id' => 1, 'role' => 0, 'member' => true);
	$ask = function ($state, $channel = 1) use ($admin) {
		site_keeper_gate_test_state($state + array('reads' => true, 'changes' => true, 'opens' => true));

		return call_user_func('PgKeeperDecidesTest\ws_keeper_decides', $admin, array('channel_id' => $channel, 'record_type' => 'page', 'record_id' => 7));
	};

	pg_assert_true($ask(array()), 'who reads the channel and may open and change the record');
	pg_assert_false($ask(array('reads' => false)), 'not without the channel');
	pg_assert_false($ask(array('opens' => false)), 'nor without the record');
	pg_assert_false($ask(array('changes' => false)), 'nor without the right to change it');
	pg_assert_false($ask(array(), 2), 'nor in a channel that is gone');
	pg_assert_contains('ws_keeper_decides($viewer, $change)', pg_test_function_source('ws_assist_decider_may'));
}
