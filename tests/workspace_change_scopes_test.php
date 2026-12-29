<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the scope each kind of record named in a proposed change is read
 * with (includes/workspace/change_scopes.php): every kind of change and every
 * field that points at a record stands in the one list, and an application
 * without the scope is given kind and number.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/auth.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Every kind a site can have (tests/helpers/change_kinds_all.php), in a
// process of its own: the constants of the modules are not this one's.
function workspace_change_scopes_test_kinds()
{
	static $kinds = null;

	if ($kinds === null) {
		$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_kinds_all.php') . ' 2>&1');
		$kinds = json_decode($out, true);

		if (!is_array($kinds)) {
			throw new RuntimeException('The kinds of change could not be listed: ' . substr($out, 0, 300));
		}
	}

	return $kinds;
}

// The scopes of every kind the list knows.
function workspace_change_scopes_test_all()
{
	return array_values(array_unique(array_column(ws_change_named_kinds(), 'scope')));
}

// Fields that hold numbers, lists or objects and name no other record, by
// name for every kind, or as kind.field. A new field of such a shape is put
// here or in ws_change_named_fields().
function workspace_change_scopes_test_no_record()
{
	return array(
		// Amounts, sizes, places and counts.
		'minimum_quantity', 'maximum_quantity', 'maximum_quantity_scope', 'maximum_quantity_days', 'default_quantity', 'quantity', 'reward_points', 'bundle_discount_bp', 'primary_weight_points',
		'secondary_weight_points', 'preparation_time', 'start_days', 'number_of_payments', 'form_label_column_width', 'handling_days', 'transit_days',
		'transit_adjustment_days', 'sort_order', 'days', 'transition_duration', 'interval', 'width', 'height', 'delay', 'frequency', 'open_scroll',
		'estimate_minutes', 'remind_minutes', 'minutes', 'work_limit', 'todo_limit', 'doing_limit', 'waiting_limit', 'decimals', 'color', 'position',
		'repeat_every', 'repeat_count', 'overdue_notify_days', 'payment_days', 'board_field.tasks',
		// An item of the message or the task itself, a revision of the page.
		'task_item.item', 'message_task.item', 'item_checked', 'item_cleared', 'revision',
		// What a product contains, an amount with its unit.
		'content.product',
		// Words of the record's own.
		'images', 'image_alts', 'address', 'keywords', 'search_keywords', 'answers', 'words', 'fields.form_new', 'cells', 'paragraphs', 'checklist', 'checklist_add',
		'options.product_attribute', 'remove_options', 'option_colors', 'option_pictures', 'option_meanings', 'choices', 'lists', 'tracking_numbers', 'parcels', 'steps', 'role', 'code',
		'member_id', 'base_rates', 'first_item_excluded', 'offered_on', 'handling_on', 'transit_on', 'excluded_transit_dates', 'days_out_of_use', 'closed_hours', 'shipping_cutoffs', 'weekdays',
		// A tax's name and rate, typed on its zone.
		'taxes.tax_zone',
		// Codes of countries and states, no record of the store.
		'origin_country', 'country_codes', 'states',
		// Ids and amounts as they were sent, with no name beside them.
		'conditions', 'actions', 'erp_quote.lines', 'erp_invoice.lines',
		// Shown as tags, which are kind and number.
		'task.refs',
		// Times, events and tokens of a duty.
		'keeper_rhythm.rhythm', 'keeper_rhythm.cost',
	);
}

// A field whose value may be a record: every shape but the plain ones, and a
// plain one whose name says it is an id.
function workspace_change_scopes_test_points($name, $field)
{
	$plain = array('bool', 'date', 'datetime', 'money', 'decimal', 'enum', 'email', 'text', 'long', 'code', 'texts');

	return !in_array($field[0], $plain, true) || preg_match('/_ids?$/', $name) || preg_match('/_ids?$/', $field[3]);
}

function test_workspace_change_scopes_every_field()
{
	$kinds = workspace_change_scopes_test_kinds();
	$plain = array_flip(workspace_change_scopes_test_no_record());
	$known = ws_change_named_kinds();
	$used = array();

	pg_assert_true(count($kinds) > 90, 'the whole catalogue is read');
	pg_assert_same(array(), array_values(array_diff(array_keys(ws_ai_parity_kinds()), array_keys($kinds))), 'every kind of the register');

	foreach ($kinds as $type => $entry) {
		foreach ($entry['fields'] as $name => $field) {
			$kind = ws_change_names_kind($type, $name, $field);

			if ($kind !== '') {
				pg_assert_true(isset($known[$kind]), $type . '.' . $name . ' names a ' . $kind . ': ws_change_named_kinds() has its scope');
				$used[$type][$name] = true;
				continue;
			}

			$listed = isset($plain[$name]) || isset($plain[$type . '.' . $name]) || isset($plain[$name . '.' . $type]);
			pg_assert_true($listed || !workspace_change_scopes_test_points($name, $field),
				$type . '.' . $name . ' (' . $field[0] . ') is in ws_change_named_fields(), or names no record');
		}
	}

	// And no line of the list without its field.
	foreach (ws_change_named_fields() as $type => $fields) {
		pg_assert_true(isset($kinds[$type]), $type . ' is a kind of change');

		foreach (array_keys($fields) as $name) {
			// A new product takes some of a product's fields.
			pg_assert_true(isset($used[$type][$name]) || ($type === 'product_new'), $type . '.' . $name . ' is a field');
		}
	}
}

// Each scope is one the API has, and a kind that is changed too has the same
// scope there.
function test_workspace_change_scopes_are_the_apis()
{
	$scopes = array_column(api_scope_groups(), 'read');
	$kinds = workspace_change_scopes_test_kinds();

	// The modules bring theirs where they run.
	foreach (array('workspace', 'erp') as $module) {
		preg_match_all("/'read'\s*=>\s*'([a-z_]+:read)'/", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/' . $module . '/api.php'), $found);
		$scopes = array_merge($scopes, $found[1]);
	}

	foreach (ws_change_named_kinds() as $kind => $named) {
		pg_assert_true(in_array($named['scope'], $scopes, true), $kind . ': ' . $named['scope']);
		pg_assert_true($named['label'] !== '', $kind . ' has a word');

		// A page of a form is a submitted form's kind by another name.
		if (isset($kinds[$kind]) && ($kind !== 'note')) {
			pg_assert_same(ws_change_own_scope($kinds[$kind]), $named['scope'], $kind);
		}
	}

	foreach ($kinds as $type => $entry) {
		pg_assert_true(ws_change_own_scope($entry) !== '', $type . ' is read with a scope');
	}

	pg_assert_same('users:read', ws_change_own_scope($kinds['user']), 'a user account is not the Workspace\'s own');
}

// Every field that points at a record, with and without the scope of that
// record: without it, kind and number.
function test_workspace_change_scopes_every_value()
{
	$all = workspace_change_scopes_test_all();
	$known = ws_change_named_kinds();
	$samples = array('market_prices' => array(41 => 1250), 'sale_values' => array(array('form_field_id' => 41, 'value' => 'x')), 'lines' => array('41 x 2'),
		'record_files' => array('cover' => array('id' => 41, 'name' => 'a.jpg')), 'page_picture' => array('tags' => array(array('name' => 'og:image', 'content' => 'https://example.com/a.jpg')), 'file' => 41, 'name' => 'a.jpg'));

	foreach (workspace_change_scopes_test_kinds() as $type => $entry) {
		foreach ($entry['fields'] as $name => $field) {
			$kind = ws_change_names_kind($type, $name, $field);

			// A kind read with the change's own scope is hidden with it.
			if (($kind === '') || ($known[$kind]['scope'] === ws_change_own_scope($entry))) {
				continue;
			}

			$value = $samples[$field[0]] ?? (($field[0] === 'ids') ? array(41) : 41);
			$value = ($type . '.' . $name === 'return.goods') ? array('41 fit=1') : $value;
			$without = array_values(array_diff($all, array($known[$kind]['scope'])));
			$shown = (string) ws_change_scoped_show($type, $name, $field, $value, $without);

			pg_assert_contains('41', $shown, $type . '.' . $name . ' keeps the number');

			if ($type !== 'return') {
				pg_assert_same(0, strpos($shown, $known[$kind]['label'] . ' #41'), $type . '.' . $name . ': ' . $shown);
			}

			pg_assert_same(null, ws_change_scoped_show($type, $name, $field, $value, $all), $type . '.' . $name . ' with the scope reads as everybody reads it');
			pg_assert_same(null, ws_change_scoped_show($type, $name, $field, $value, null), $type . '.' . $name . ' for a person');
			pg_assert_same(null, ws_change_scoped_show($type, $name, $field, 0, $without), $type . '.' . $name . ' left empty');
		}
	}
}

function test_workspace_change_scopes_field()
{
	$field = array('int', array(0, 2147483647), 'Customer', 'contact_id');
	$item = array('name' => 'contact_id', 'from' => 7, 'to' => 9);
	$shown = array('name' => 'contact_id', 'label' => 'Customer', 'from_shown' => 'Ada', 'to_shown' => 'Bora');
	$contact = ws_change_named_kinds()['contact']['label'];

	pg_assert_same($shown, ws_change_scoped_field('plan_item', $field, $item, $shown, null), 'a person');
	pg_assert_same($shown, ws_change_scoped_field('plan_item', $field, $item, $shown, array('tasks:read', 'customers:read')), 'with the scope');
	pg_assert_same(array('name' => 'contact_id', 'label' => 'Customer', 'from_shown' => $contact . ' #7', 'to_shown' => $contact . ' #9'),
		ws_change_scoped_field('plan_item', $field, $item, $shown, array('tasks:read')));

	$shown['from_shown'] = null;
	pg_assert_same(null, ws_change_scoped_field('plan_item', $field, $item, $shown, array('tasks:read'))['from_shown'], 'a new record had none');

	// A record that is not made yet has no number.
	$groups = array('ids', 'contact_group', 'Contact Groups', '');
	$made = ws_change_scoped_field('campaign', $groups, array('name' => 'contact_group_ids', 'from' => null, 'to' => array(5), 'new' => array('change:3')),
		array('name' => 'contact_group_ids', 'label' => 'Contact Groups', 'from_shown' => null, 'to_shown' => 'New: Friends, Buyers'), array('campaigns:read'));
	pg_assert_false(strpos($made['to_shown'], 'Friends') !== false);
	pg_assert_false(strpos($made['to_shown'], 'Buyers') !== false);
	pg_assert_contains('#5', $made['to_shown']);

	// A kind in no list is named to no application.
	pg_assert_false(ws_change_kind_read('nothing', workspace_change_scopes_test_all()));
	pg_assert_true(ws_change_kind_read('nothing', null));
}

function test_workspace_change_scopes_refs()
{
	$refs = array(
		'contact:4' => array('type' => 'contact', 'id' => 4, 'label' => 'Ada', 'known' => true),
		'task:5'    => array('type' => 'task', 'id' => 5, 'label' => 'Call', 'known' => true),
		'user:6'    => array('type' => 'user', 'id' => 6, 'label' => 'Bora', 'known' => true),
	);

	$scoped = ws_change_scoped_refs($refs, array('tasks:read'));
	pg_assert_same(ws_change_named_kinds()['contact']['label'] . ' #4', $scoped['contact:4']['label']);
	pg_assert_same('Call', $scoped['task:5']['label']);
	pg_assert_same('Bora', $scoped['user:6']['label'], 'a mention of a person');
	pg_assert_same($refs, ws_change_scoped_refs($refs, null));
	pg_assert_same($refs, ws_change_scoped_refs($refs, workspace_change_scopes_test_all()));
}

function test_workspace_change_scopes_lack()
{
	$types = workspace_change_scopes_test_kinds();
	$row = function ($type, $fields, $action = 'create') {
		return array('record_type' => $type, 'action' => $action, 'fields' => json_encode($fields));
	};
	$visit = $row('plan_item', array(array('name' => 'title', 'to' => 'Visit'), array('name' => 'contact_id', 'to' => 9)));

	pg_assert_true(ws_change_scopes_lack($types, $visit, array('tasks:read')));
	pg_assert_false(ws_change_scopes_lack($types, $visit, array('tasks:read', 'customers:read')));
	pg_assert_true(ws_change_scopes_lack($types, $visit, array('customers:read')), 'the record itself');
	pg_assert_false(ws_change_scopes_lack($types, $row('plan_item', array(array('name' => 'contact_id', 'to' => 0))), array('tasks:read')), 'left empty');

	$bulk = array('type' => 'page', 'action' => 'update', 'scope' => 'ids', 'field' => 'style', 'fields' => array());
	pg_assert_true(ws_change_scopes_lack($types, $row('page', $bulk, 'bulk'), array('pages:read')));
	pg_assert_false(ws_change_scopes_lack($types, $row('page', $bulk, 'bulk'), array('pages:read', 'design:read')));
}

// Only a key or an OAuth connection is held to its scopes.
function test_workspace_change_scopes_reader()
{
	$app = api_current_app();
	$scopes = api_current_scopes();

	api_current_app(false);
	pg_assert_same(null, ws_change_reader_scopes(), 'the panel, and an assistant that runs a route in its person\'s request');

	api_current_app(array('id' => 3));
	api_current_scopes(array('tasks:read'));
	pg_assert_same(array('tasks:read'), ws_change_reader_scopes(), 'an application key');
	pg_assert_contains("(int) (\$device['oauth_client_id'] ?? 0) <= 0)) ? null", pg_test_function_source('ws_change_reader_scopes'), 'a person\'s own device');

	api_current_app(($app === null) ? false : $app);
	api_current_scopes($scopes);
}

// Each answer that names a record of a change asks the list.
function test_workspace_change_scopes_are_asked()
{
	pg_assert_contains('ws_change_own_scope(', pg_test_function_source('ws_proposal_scopes'), 'the scope a proposal is refused without');
	pg_assert_contains('ws_change_scoped_entry(', pg_test_function_source('ws_api_changes_present'), 'the proposal, the list, the answers of apply, dismiss and undo');
	pg_assert_contains('ws_change_scoped_field(', pg_test_function_source('ws_api_change_fields_present'));

	foreach (array('ws_api_decision_present', 'ws_api_message_present') as $function) {
		pg_assert_contains('ws_change_scoped_message(', pg_test_function_source($function), $function);
	}

	foreach (array('ws_api_proposal_present' => 'ws_api_changes_present(', 'ws_api_change_answer' => 'ws_api_changes_present(', 'ws_api_changes_list' => 'ws_api_changes_present(') as $function => $call) {
		pg_assert_contains($call, pg_test_function_source($function), $function);
	}
}
