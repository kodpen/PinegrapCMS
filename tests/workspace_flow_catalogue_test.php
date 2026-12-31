<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a flow is built from (includes/workspace/flow_catalogue.php):
 * every kind of box with its outcomes, outputs and settings, the settings read
 * from the normalizers a save keeps the draft through, each listed word kept
 * by its normalizer and any other one replaced by the first; and, read from
 * the source, the validation of a draft that runs the publish check for the
 * owner alone, and the two routes offered as MCP tools.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_catalogue.php');

// The source of a function, comments taken out.
function ws_flow_catalogue_test_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());
	$source = implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));

	return (string) preg_replace('~^\s*(//|\*|/\*).*$~m', '', $source);
}

// The catalogue by kind.
function ws_flow_catalogue_test_kinds()
{
	$out = array();

	foreach (ws_flow_kind_catalogue() as $kind) {
		$out[$kind['kind']] = $kind;
	}

	return $out;
}

// Every kind ws_flow_kinds() knows, but one the canvas does not draw yet, is
// in the catalogue once, with its outcomes and outputs, and its settings are the keys its normalizer keeps.
function test_workspace_flow_catalogue_covers_every_kind()
{
	$kinds = ws_flow_catalogue_test_kinds();

	$known = array_diff_key(ws_flow_kinds(), array_flip(ws_flow_kinds_unfinished()));

	pg_assert_same(array_keys($known), array_keys($kinds));
	pg_assert_same(count($known), count(ws_flow_kind_catalogue()), 'each kind once');

	foreach ($known as $kind => $info) {
		$entry = $kinds[$kind];

		pg_assert_same(!empty($info['trigger']), $entry['starts'], $kind . ' starts');
		pg_assert_same(array_values($info['outcomes']), $entry['outcomes'], $kind . ' outcomes');
		pg_assert_same(array_column($info['outputs'], 'key'), array_column($entry['outputs'], 'key'), $kind . ' outputs');

		$keys = array_column($entry['settings'], 'key');

		// A start box's tell is kept by the graph's normalizer, after the box's own.
		if (!empty($info['trigger'])) {
			pg_assert_same('tell', array_pop($keys), $kind . ' lists tell last');
		}

		// Kept with one event alone, so an empty box does not show them.
		if ($kind === 'event') {
			pg_assert_same('days_before', array_pop($keys));
			pg_assert_same('untracked', array_pop($keys));
		}

		pg_assert_same(array_map('strval', array_keys(ws_flow_config_normalize($kind, array()))), $keys, $kind . ' settings');

		// A setting sent as the catalogue says is kept by the normalizer.
		pg_assert_same($keys, array_map('strval', array_keys(ws_flow_config_normalize($kind, array_fill_keys($keys, '')))), $kind . ' keeps its keys');
	}

	pg_assert_true($kinds['manual']['starts'] && !$kinds['manual']['step']);
	pg_assert_true($kinds['post']['step']);
	pg_assert_same(array('body'), $kinds['post']['texts']);
	pg_assert_same('ssl', array_column($kinds['web_check']['outputs'], 'mode', 'key')['days_left']);
}

// The types read from the empty settings, and the ones set by hand.
function test_workspace_flow_catalogue_setting_types()
{
	$kinds = ws_flow_catalogue_test_kinds();
	$setting = function ($kind, $key) use ($kinds) {
		foreach ($kinds[$kind]['settings'] as $one) {
			if ($one['key'] === $key) {
				return $one;
			}
		}

		return null;
	};

	pg_assert_same('text', $setting('post', 'body')['type']);
	pg_assert_same('integer', $setting('post', 'channel_id')['type']);
	pg_assert_same('boolean', $setting('web_check', 'redirect')['type']);
	pg_assert_same(array('list', 'integer'), array($setting('notify', 'user_ids')['type'], $setting('notify', 'user_ids')['of']));
	pg_assert_same('object', $setting('report', 'metrics')['of']);
	pg_assert_same('object', $setting('change', 'fields')['type']);
	pg_assert_same('object', $setting('condition', 'rule')['type']);
	pg_assert_same(array('integer', true), array($setting('task', 'due_in')['type'], $setting('task', 'due_in')['blank']));
	pg_assert_same(null, $setting('post', 'body')['of']);
	pg_assert_same(null, $setting('post', 'body')['values']);

	// Typed as their normalizers keep them, not as their empty value looks.
	pg_assert_same('text', $setting('change', 'id')['type'], 'a record number or one value');
	pg_assert_same('object', $setting('assist', 'scope')['type']);
	pg_assert_same(array('list', 'object'), array($setting('assist', 'never')['type'], $setting('assist', 'never')['of']));
	pg_assert_same('text', $setting('assist', 'web')['of']);
	pg_assert_same('text', $setting('assist', 'checks')['of']);
	pg_assert_same(array('every', 'failures', 'never'), $setting('schedule', 'tell')['values']);
	pg_assert_same('none', $setting('schedule', 'repeat')['values'][0]);
	pg_assert_same(array('add', 'remove'), $setting('contact_group', 'way')['values']);
	pg_assert_same(array('skip', 'queue'), $setting('assist', 'overlap')['values']);

	// What the normalizers keep of those, as typed.
	pg_assert_same(array('page_info' => array('folder' => 12)), ws_flow_config_normalize('assist', array('scope' => array('page_info' => array('folder' => 12))))['scope']);
	pg_assert_same(array(array('type' => 'page', 'id' => 3, 'label' => 'Home')), ws_flow_config_normalize('assist', array('never' => array(array('type' => 'page', 'id' => 3, 'label' => 'Home'))))['never']);
	pg_assert_same('{{trigger.record_id}}', ws_flow_config_normalize('change', array('id' => '{{trigger.record_id}}'))['id']);

	// Every hand-set type names a setting that is there.
	foreach (array_keys(ws_flow_setting_overrides()) as $name) {
		list($kind, $key) = explode('.', $name, 2);

		if ($kind === '*') {
			continue;
		}

		pg_assert_true($setting($kind, $key) !== null, $name . ' is a setting');
	}
}

// A number left empty for none is listed as one on every box that keeps
// it so (a step's retry_after, the change box's closes_in), and the rows of
// a constants box as objects, as their normalizers keep them.
function test_workspace_flow_catalogue_types_of_kept_numbers_and_rows()
{
	foreach (ws_flow_kind_catalogue() as $kind) {
		foreach ($kind['settings'] as $setting) {
			if (in_array($setting['key'], array('retry_after', 'closes_in'), true) && (ws_flow_config_normalize($kind['kind'], array())[$setting['key']] === '')) {
				pg_assert_same(array('integer', true), array($setting['type'], $setting['blank']), $kind['kind'] . '.' . $setting['key'] . ' is a number left empty for none');
				pg_assert_same(15, ws_flow_config_normalize($kind['kind'], array($setting['key'] => 15))[$setting['key']], $kind['kind'] . '.' . $setting['key'] . ' keeps a number');
			}

			if ($setting['key'] === 'rows') {
				pg_assert_same(array('list', 'object'), array($setting['type'], $setting['of']), $kind['kind'] . '.rows holds objects');
			}
		}
	}

	$row = array('key' => 'vat', 'type' => 'number', 'value' => '18');

	pg_assert_same(array($row), ws_flow_config_normalize('constants', array('rows' => array($row)))['rows']);
}

// A text setting its normalizer turns into another word when the word is
// unknown takes a few words: the catalogue lists them, the default first.
function test_workspace_flow_catalogue_lists_every_fixed_word_setting()
{
	foreach (ws_flow_kind_catalogue() as $kind) {
		foreach ($kind['settings'] as $setting) {
			if (($setting['type'] !== 'text') || ($setting['key'] === 'tell')) {
				continue;
			}

			$kept = ws_flow_config_normalize($kind['kind'], array($setting['key'] => 'zzqq'))[$setting['key']] ?? '';

			if (($kept !== 'zzqq') && ($kept !== '')) {
				pg_assert_true(is_array($setting['values']), $kind['kind'] . '.' . $setting['key'] . ' lists its words');
			}
		}
	}

	pg_assert_same(array('none', 'text', 'number'), ws_flow_setting_values()['approval.answer']);
	pg_assert_same(array('dismiss', 'apply'), ws_flow_setting_values()['assist.on_close']);
	pg_assert_same(array('go', 'none'), ws_flow_setting_values()['assist.partial']);
}

// Each listed word is kept as sent; any other one becomes the first.
function test_workspace_flow_catalogue_values_match_the_normalizers()
{
	foreach (ws_flow_setting_values() as $name => $words) {
		list($kind, $key) = explode('.', $name, 2);

		foreach ($words as $word) {
			pg_assert_same($word, ws_flow_config_normalize($kind, array($key => $word))[$key], $name . ' keeps ' . $word);
		}

		// An unknown repeat is kept for the time rule's check to refuse.
		if ($name !== 'schedule.repeat') {
			pg_assert_same($words[0], ws_flow_config_normalize($kind, array($key => 'no-such-word'))[$key], $name . ' replaces an unknown word');
		}

		pg_assert_same($words[0], ws_flow_config_normalize($kind, array())[$key], $name . ' starts at its first word');
	}
}

// The API's catalogue carries a shape for each object setting a client
// cannot guess, from Pinegrap AI's hints or ws_flow_setting_shapes(), and
// each shape names a setting that is there.
function test_workspace_flow_catalogue_hints_give_shapes()
{
	$hinted = array();

	foreach (ws_flow_kind_catalogue_hinted(ws_flow_kind_catalogue(), array('order', 'contact')) as $kind) {
		$hinted[$kind['kind']] = $kind;
	}

	$hint = function ($kind, $key) use ($hinted) {
		foreach ($hinted[$kind]['settings'] as $one) {
			if ($one['key'] === $key) {
				return isset($one['hint']) ? (string) $one['hint'] : null;
			}
		}

		return null;
	};

	foreach (array('condition.rule', 'split.arms', 'change.fields', 'report.metrics', 'web.fields', 'post.hours', 'assist.areas', 'assist.scope', 'assist.never', 'assist.memory', 'assist.filters', 'assist.tokens', 'assist.deciders', 'assist.fallback', 'assist.second', 'assist.hours', 'assist.checks', 'manual.tell', 'web.tell', 'task.timeout', 'constants.rows') as $name) {
		list($kind, $key) = explode('.', $name, 2);

		pg_assert_true((string) $hint($kind, $key) !== '', $name . ' has a shape');
	}

	pg_assert_contains('"type":"value"', $hint('condition', 'rule'));
	pg_assert_contains('"outside":"wait"', $hint('post', 'hours'), 'a sending box\'s hours');
	pg_assert_contains('changes may be applied', $hint('assist', 'hours'), 'not the sending hours');
	pg_assert_contains('page_info', $hint('assist', 'areas'));
	pg_assert_contains('failures', $hint('schedule', 'tell'));
	pg_assert_true(isset($hinted['web']['hint']), 'a kind keeps its hint');

	foreach (array_keys(ws_flow_setting_shapes()) as $name) {
		list($kind, $key) = explode('.', $name, 2);

		if ($kind === '*') {
			continue;
		}

		pg_assert_true($hint($kind, $key) !== null, $name . ' is a setting');
	}

	// Pinegrap AI reads the box's own hours too.
	$ai = array();

	foreach (ws_flow_ai_catalogue_hints(ws_flow_kind_catalogue(), array()) as $kind) {
		$ai[$kind['kind']] = array_column($kind['settings'], 'hint', 'key');
	}

	pg_assert_contains('changes may be applied', $ai['assist']['hours']);
}

// Get and validate answer the canvas's problems and warnings.
function test_workspace_flow_draft_checks_as_the_canvas()
{
	pg_assert_contains('ws_flow_draft_checks($viewer, $flow, $draft)', ws_flow_catalogue_test_source('ws_flow_detail'));
	pg_assert_contains('ws_flow_draft_checks(ws_api_viewer(), $flow, $draft)', ws_flow_catalogue_test_source('ws_api_flow_present'));
	pg_assert_contains('ws_flow_draft_checks($viewer, $flow,', ws_flow_catalogue_test_source('ws_flow_validate'));

	$source = ws_flow_catalogue_test_source('ws_flow_draft_checks');

	foreach (array('ws_flow_problems(', 'ws_flow_workspace_problems(', 'ws_flow_member_problems(', 'ws_flow_warnings(') as $call) {
		pg_assert_contains($call, $source);
	}

	pg_assert_true(isset(ws_api_flow_schema()['warnings']));
	pg_assert_true(isset(ws_api_flow_validation_schema()['warnings']));

	// A role-3 owner reading their own flow sees the box they may not hold.
	$graph = array('nodes' => array(array('id' => 's', 'kind' => 'manual', 'config' => array()), array('id' => 'w', 'kind' => 'webhook', 'config' => array('url' => 'https://example.com/'))), 'edges' => array(array('from' => 's', 'to' => 'w', 'on' => 'next')));
	$member = array('id' => 7, 'member' => true, 'role' => 3);
	$codes = function ($problems) {
		return array_column($problems, 'code');
	};

	pg_assert_true(in_array('member_kind', $codes(ws_flow_draft_checks($member, array('owner_id' => 7), $graph)['problems']), true));
	pg_assert_false(in_array('member_kind', $codes(ws_flow_draft_checks($member, array('owner_id' => 8), $graph)['problems']), true), 'only for the owner');
}

// The publish check, with the owner's rights, runs for the owner alone and
// only when the draft has no problem; nothing is written.
function test_workspace_flow_validate_checks_rights_for_the_owner()
{
	$source = ws_flow_catalogue_test_source('ws_flow_validate');

	pg_assert_contains("ws_flow_access(\$viewer, \$flow) !== 'edit'", $source);
	pg_assert_contains('if ($owner && empty($problems))', $source);
	pg_assert_contains('ws_flow_publish_check($viewer, $flow)', $source);
	pg_assert_false((bool) preg_match('~\bdb\(|UPDATE|INSERT~', $source), 'nothing is written');
}

// Both routes write nothing and are tools; validation needs edit.
function test_workspace_flow_catalogue_routes()
{
	$routes = array();

	foreach (ws_api_routes() as $route) {
		$routes[$route['id']] = $route;
	}

	foreach (array('workspace.flow_kinds.list', 'workspace.flows.validate') as $id) {
		pg_assert_true(isset($routes[$id]), $id . ' is a route');
		pg_assert_same('workspace:read', $routes[$id]['scope']);
		pg_assert_true(pg_mcp_route_is_offered($routes[$id]), $id . ' is a tool');
	}

	pg_assert_contains('ws_api_flow_editable(', ws_flow_catalogue_test_source('ws_api_flows_validate'));
	pg_assert_same(array_keys(ws_api_flow_kind_schema()), array_keys(ws_api_flow_kind_present(ws_flow_kind_catalogue()[0])));
}
